<?php

namespace App\Http\Controllers;

use App\Models\CaseParty;
use App\Models\Client;
use App\Support\LegalConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Conflict check for the case form: looks for the parties (by IC/passport/
 * company no., or exact name) in the firm's other cases and client records.
 *
 * Each party is "ours" (the side the firm acts for) or "opposing". In another
 * case a party is ours when it stands on that case's client_side (or, for old
 * cases without a side, when it is linked to a client record). Then:
 *  - an opposing party who is (or was) our client          => conflict
 *  - our client who was the opposing party elsewhere       => conflict
 *  - the same role elsewhere                                => related matter (info)
 * When a side is not known (old cases without client_side, or the form has no
 * "We act for" yet) the old rule applies: the opposite side elsewhere is a
 * possible conflict. KYC warnings are only given for parties on our side.
 */
class ConflictCheckController extends Controller
{
    private const STORED_SIDE = ['applicant' => 'plaintiff', 'respondent' => 'defendant'];

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'parties' => ['required', 'array', 'max:50'],
            'parties.*.name' => ['nullable', 'string', 'max:255'],
            'parties.*.ic' => ['nullable', 'string', 'max:100'],
            'parties.*.side' => ['required', 'in:applicant,respondent'],
            'parties.*.ours' => ['nullable', 'boolean'],
            'parties.*.client_id' => ['nullable', 'integer'],
            'exclude_case_id' => ['nullable', 'integer'],
        ]);

        $matches = [];
        $seen = [];
        $kyc = [];

        foreach ($data['parties'] as $index => $party) {
            $ic = self::normalizeId($party['ic'] ?? '');
            $name = self::normalizeName($party['name'] ?? '');
            // A linked client (firm scope applies, so only this firm's clients)
            $linked = ! empty($party['client_id']) ? Client::find($party['client_id']) : null;
            if ($linked && $ic === '') {
                $ic = self::normalizeId((string) $linked->ic_passport);
            }
            if ($ic === '' && mb_strlen($name) < 3) {
                continue;
            }
            $label = trim($party['name'] ?? '') ?: ($party['ic'] ?? '');
            $mySide = $party['side']; // applicant | respondent
            // true = our side, false = opposing, null = not known yet
            $ours = array_key_exists('ours', $party) && $party['ours'] !== null ? (bool) $party['ours'] : null;
            // A linked client is on our side unless the form puts it on the other side
            // (then it is a firm client entered as an opposing party: a conflict below).
            if ($linked && $ours === null) {
                $ours = true;
            }

            // Parties in other cases
            $rows = CaseParty::with('case')
                ->when($data['exclude_case_id'] ?? null, fn ($q, $id) => $q->where('case_id', '!=', $id))
                ->where(function ($q) use ($ic, $name, $linked) {
                    if ($linked) {
                        $q->orWhere('client_id', $linked->id);
                    }
                    if ($ic !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(ic_passport), '-', ''), ' ', ''), '/', '') = ?", [$ic]);
                    }
                    if (mb_strlen($name) >= 3) {
                        $q->orWhereRaw('UPPER(TRIM(name)) = ?', [$name]);
                    }
                })
                ->limit(50)
                ->get();

            foreach ($rows as $row) {
                if (! $row->case || isset($seen[$index.'|case|'.$row->case_id])) {
                    continue;
                }
                $seen[$index.'|case|'.$row->case_id] = true;

                $rowSide = in_array($row->party_type, ['defendant', 'respondent'], true) ? 'respondent' : 'applicant';
                $sides = LegalConfig::sides($row->case->sectionCode());
                $as = $row->role ?: $sides[$rowSide]['label'];
                $how = $row->client_id && $linked && (int) $row->client_id === (int) $linked->id ? 'same client'
                    : ($ic !== '' && self::normalizeId((string) $row->ic_passport) === $ic ? 'same ID' : 'same name');

                // The party's role in that case: ours / opposing / unknown. The side the firm
                // acted for decides; a client link only helps when that case has no side.
                $rowOurs = $row->case->client_side ? $rowSide === $row->case->client_side
                    : ($row->client_id ? true : null);

                if ($ours !== null && $rowOurs !== null) {
                    if ($ours && ! $rowOurs) {
                        [$level, $message] = ['conflict', "was the opposing party ({$as}, {$how}) in case"];
                    } elseif (! $ours && $rowOurs) {
                        [$level, $message] = ['conflict', "is our client ({$as}, {$how}) in case"];
                    } elseif ($ours) {
                        [$level, $message] = ['info', "is also our client ({$as}, {$how}) in case"];
                    } else {
                        [$level, $message] = ['info', "is also an opposing party ({$as}, {$how}) in case"];
                    }
                } else {
                    $opposite = $rowSide !== $mySide;
                    [$level, $message] = [$opposite ? 'conflict' : 'info',
                        ($opposite ? 'was on the opposite side' : 'is also a party')." ({$as}, {$how}) in case"];
                }

                $matches[] = [
                    'level' => $level,
                    'party' => $label,
                    'message' => $message,
                    'case_number' => $row->case->case_number,
                    'url' => route('case.show', $row->case_id),
                ];
            }

            // A firm client typed in on the opposing side
            if ($ours === false) {
                $clients = self::matchingClients($ic, $name)->limit(10)->get();
                foreach ($clients as $client) {
                    if (isset($seen[$index.'|client|'.$client->id])) {
                        continue;
                    }
                    $seen[$index.'|client|'.$client->id] = true;
                    $matches[] = [
                        'level' => 'conflict',
                        'party' => $label,
                        'message' => "is a client of the firm ({$client->client_code}) but is entered as an opposing party",
                        'case_number' => null,
                        'url' => route('client.show', $client->id),
                    ];
                }

                continue; // no KYC for the other side: due diligence is only on our own clients
            }

            // KYC: our client without current due diligence (or PEP / high risk)
            $kycClient = $linked ?? self::matchingClients($ic, $name)->first();
            if ($kycClient && ! isset($seen['kyc|'.$kycClient->id]) && (! $kycClient->kycIsCurrent() || $kycClient->is_pep || $kycClient->risk_rating === 'high')) {
                $seen['kyc|'.$kycClient->id] = true;
                $badge = $kycClient->kycBadge();
                $flags = array_filter([
                    $kycClient->kycIsCurrent() ? null : $badge['label'],
                    $kycClient->is_pep ? 'PEP' : null,
                    $kycClient->risk_rating === 'high' ? 'high risk' : null,
                ]);
                $kyc[] = [
                    'party' => $label,
                    'message' => implode(', ', $flags) . " ({$kycClient->client_code})",
                    'blocking' => ! $kycClient->kycIsCurrent(),
                    'url' => route('client.show', $kycClient->id) . '#kyc',
                ];
            }
        }

        // Conflicts first
        usort($matches, fn ($a, $b) => ($a['level'] === 'conflict' ? 0 : 1) <=> ($b['level'] === 'conflict' ? 0 : 1));

        return response()->json(['matches' => $matches, 'kyc' => $kyc]);
    }

    /** Firm clients with this ID number or exact name. */
    private static function matchingClients(string $ic, string $name)
    {
        return Client::where(function ($q) use ($ic, $name) {
            if ($ic !== '') {
                $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(ic_passport), '-', ''), ' ', ''), '/', '') = ?", [$ic]);
            }
            if (mb_strlen($name) >= 3) {
                $q->orWhereRaw('UPPER(TRIM(name)) = ?', [$name]);
            }
        });
    }

    public static function normalizeId(string $value): string
    {
        return strtoupper(preg_replace('/[\s\-\/]+/', '', $value));
    }

    public static function normalizeName(string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $value)));
    }
}
