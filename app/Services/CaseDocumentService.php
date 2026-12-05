<?php

namespace App\Services;

use App\Models\CaseFile;
use App\Models\CaseParty;
use App\Models\Client;
use App\Models\CourtCase;
use App\Models\FileType;
use App\Models\Firm;
use App\Models\FirmSetting;
use App\Scopes\FirmScope;
use App\Support\Ic;
use App\Support\LegalConfig;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;

/**
 * Generates firm documents for a case (engagement/closing letters, acknowledgement
 * of receipt) as PDFs and files them under the case's documents.
 */
class CaseDocumentService
{
    /** Letterhead details for the case's firm. */
    public function letterhead(CourtCase $case): object
    {
        $settings = FirmSetting::withoutGlobalScope(FirmScope::class)->where('firm_id', $case->firm_id)->first();
        $firm = Firm::find($case->firm_id);

        return (object) [
            'name' => $settings->firm_name ?? $firm->name ?? config('app.name'),
            'registration_number' => $settings->registration_number ?? $firm->registration_number ?? null,
            'address' => $settings->address ?? $firm->address ?? null,
            'phone' => $settings->phone_number ?? $firm->phone ?? null,
            'fax' => $settings->fax_number ?? null,
            'email' => $settings->email ?? $firm->email ?? null,
            'website' => $settings->website ?? null,
        ];
    }

    /**
     * The party we act for: the first party linked to a client on the side the firm
     * acts for, then any linked party, then (older cases) the party whose role is
     * the client role, otherwise the first party on that side.
     */
    public function clientParty(CourtCase $case): ?CaseParty
    {
        $parties = CaseParty::withoutGlobalScope(FirmScope::class)->where('case_id', $case->id)->orderBy('id')->get();
        if ($parties->isEmpty()) {
            return null;
        }

        $ourTypes = $case->client_side ? $case->ourPartyTypes() : null;
        if ($ourTypes && ($p = $parties->first(fn ($p) => $p->client_id && in_array($p->party_type, $ourTypes, true)))) {
            return $p;
        }
        if ($p = $parties->firstWhere('client_id', '!=', null)) {
            return $p;
        }
        if ($ourTypes && ($p = $parties->first(fn ($p) => in_array($p->party_type, $ourTypes, true)))) {
            return $p;
        }

        if ($case->client_role) {
            $exact = $parties->first(fn ($p) => strcasecmp((string) $p->role, $case->client_role) === 0);
            if ($exact) {
                return $exact;
            }

            $sides = LegalConfig::sides($case->sectionCode());
            $onRespondentSide = in_array($case->client_role, $sides['respondent']['roles'], true);
            $types = $onRespondentSide ? ['defendant', 'respondent'] : ['plaintiff', 'applicant'];
            if ($p = $parties->first(fn ($p) => in_array($p->party_type, $types, true))) {
                return $p;
            }
        }

        return $parties->first(fn ($p) => in_array($p->party_type, ['plaintiff', 'applicant'], true)) ?? $parties->first();
    }

    /** The client record behind a party: the linked client, else (older data) one with the same IC. */
    public function partyClient(CourtCase $case, ?CaseParty $party): ?Client
    {
        if (! $party) {
            return null;
        }

        $query = Client::withoutGlobalScope(FirmScope::class)->where('firm_id', $case->firm_id);
        if ($party->client_id) {
            return (clone $query)->find($party->client_id);
        }

        $ic = Ic::normalise($party->ic_passport);
        if ($ic === '') {
            return null;
        }

        return $query->whereRaw(Ic::sqlNormalised('ic_passport') . ' = ?', [$ic])->first();
    }

    /** Address lines for a party, from its client record when there is one. */
    public function partyAddress(CourtCase $case, ?CaseParty $party): array
    {
        $client = $this->partyClient($case, $party);
        if (! $client) {
            return [];
        }

        $addr = $client->addresses()->orderByDesc('is_primary')->first();
        if (! $addr) {
            return [];
        }

        return array_values(array_filter([
            $addr->address_line1,
            $addr->address_line2,
            $addr->address_line3,
            trim(($addr->postcode ?? '') . ' ' . ($addr->city ?? '')),
            trim(implode(', ', array_filter([$addr->state, $addr->country]))),
        ]));
    }

    /**
     * Render a view to PDF, store it on the private case-files disk and
     * record it as a document of the case.
     */
    public function fileAsCaseDocument(CourtCase $case, string $view, array $data, string $title, string $purpose): CaseFile
    {
        $timezone = optional(\App\Models\SystemSetting::getSystemSettings())->time_zone ?: 'Asia/Kuala_Lumpur';
        $data += [
            'case' => $case,
            'firm' => $this->letterhead($case),
            'today' => now()->setTimezone($timezone),
        ];

        $pdf = Pdf::loadView($view, $data)->setPaper('a4')->setOption('isFontSubsettingEnabled', true);
        $fileName = Str::slug($title) . '-' . Str::slug($case->case_number) . '-' . $data['today']->format('Ymd-His') . '.pdf';
        $path = 'documents/' . Str::random(40) . '.pdf';
        $content = $pdf->output();
        CaseFile::storage()->put($path, $content);

        $categoryId = FileType::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $case->firm_id)
            ->whereIn('code', ['correspondence', 'other'])
            ->orderByRaw("code = 'correspondence' desc")
            ->value('id');

        return CaseFile::create([
            'case_ref' => $case->case_number,
            'file_name' => $fileName,
            'file_path' => $path,
            'category_id' => $categoryId,
            'file_size' => strlen($content),
            'mime_type' => 'application/pdf',
            'description' => $title,
            'status' => 'IN',
            'taken_by' => auth()->user()?->name,
            'purpose' => $purpose,
            'rack_location' => 'Digital Storage',
            'firm_id' => $case->firm_id,
        ]);
    }
}
