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
 * A party that appears on the opposite side elsewhere is a possible conflict;
 * the same side elsewhere is shown as a related matter.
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
            'exclude_case_id' => ['nullable', 'integer'],
        ]);

        $matches = [];
        $seen = [];
        $kyc = [];

        foreach ($data['parties'] as $party) {
            $ic = self::normalizeId($party['ic'] ?? '');
            $name = self::normalizeName($party['name'] ?? '');
            if ($ic === '' && mb_strlen($name) < 3) {
                continue;
            }
            $label = trim($party['name'] ?? '') ?: ($party['ic'] ?? '');
            $mySide = self::STORED_SIDE[$party['side']];

            // Parties in other cases
            $rows = CaseParty::with('case')
                ->when($data['exclude_case_id'] ?? null, fn ($q, $id) => $q->where('case_id', '!=', $id))
                ->where(function ($q) use ($ic, $name) {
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
                if (! $row->case || isset($seen[$label.'|case|'.$row->case_id])) {
                    continue;
                }
                $seen[$label.'|case|'.$row->case_id] = true;

                $otherSide = $row->party_type === 'defendant' || $row->party_type === 'respondent' ? 'respondent' : 'applicant';
                $sides = LegalConfig::sides($row->case->sectionCode());
                $as = $row->role ?: $sides[$otherSide]['label'];
                $opposite = self::STORED_SIDE[$otherSide] !== $mySide;
                $how = $ic !== '' && self::normalizeId((string) $row->ic_passport) === $ic ? 'same ID' : 'same name';

                $matches[] = [
                    'level' => $opposite ? 'conflict' : 'info',
                    'party' => $label,
                    'message' => ($opposite ? 'was on the opposite side' : 'is also a party')." ({$as}, {$how}) in case",
                    'case_number' => $row->case->case_number,
                    'url' => route('case.show', $row->case_id),
                ];
            }

            // KYC: a party who is a client of the firm without current due diligence
            $kycClient = Client::where(function ($q) use ($ic, $name) {
                if ($ic !== '') {
                    $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(ic_passport), '-', ''), ' ', ''), '/', '') = ?", [$ic]);
                }
                if (mb_strlen($name) >= 3) {
                    $q->orWhereRaw('UPPER(TRIM(name)) = ?', [$name]);
                }
            })->first();
            if ($kycClient && ! isset($seen[$label.'|kyc']) && (! $kycClient->kycIsCurrent() || $kycClient->is_pep || $kycClient->risk_rating === 'high')) {
                $seen[$label.'|kyc'] = true;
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

            // Client records registered for the other side
            $otherType = $party['side'] === 'applicant' ? 'respondent' : 'applicant';
            $clients = Client::where('party_type', $otherType)
                ->where(function ($q) use ($ic, $name) {
                    if ($ic !== '') {
                        $q->orWhereRaw("REPLACE(REPLACE(REPLACE(UPPER(ic_passport), '-', ''), ' ', ''), '/', '') = ?", [$ic]);
                    }
                    if (mb_strlen($name) >= 3) {
                        $q->orWhereRaw('UPPER(TRIM(name)) = ?', [$name]);
                    }
                })
                ->limit(10)
                ->get();

            foreach ($clients as $client) {
                if (isset($seen[$label.'|client|'.$client->id])) {
                    continue;
                }
                $seen[$label.'|client|'.$client->id] = true;
                $matches[] = [
                    'level' => 'conflict',
                    'party' => $label,
                    'message' => "is also registered as a client with party type \"{$otherType}\" ({$client->client_code})",
                    'case_number' => null,
                    'url' => null,
                ];
            }
        }

        // Conflicts first
        usort($matches, fn ($a, $b) => ($a['level'] === 'conflict' ? 0 : 1) <=> ($b['level'] === 'conflict' ? 0 : 1));

        return response()->json(['matches' => $matches, 'kyc' => $kyc]);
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
