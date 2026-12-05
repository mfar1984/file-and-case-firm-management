<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsCase;
use App\Models\CaseOriginalDocument;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Scopes\FirmScope;
use App\Services\CaseDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Engagement and closing letters for a case, generated as PDFs and filed under the case documents. */
class CaseLetterController extends Controller
{
    use FindsCase;

    public function __construct(private CaseDocumentService $documents)
    {
    }

    public function engagement(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'scope' => ['required', 'string', 'max:5000'],
            'fee_basis' => ['nullable', 'string', 'max:255'],
            'professional_fee' => ['nullable', 'numeric', 'min:0'],
            'deposit' => ['nullable', 'numeric', 'min:0'],
            'additional_terms' => ['nullable', 'string', 'max:5000'],
            'signatory' => ['required', 'string', 'max:255'],
        ]);

        $client = $this->documents->clientParty($case);
        $file = $this->documents->fileAsCaseDocument($case, 'pdf.engagement-letter', [
            'client' => $client,
            'address' => $this->documents->partyAddress($case, $client),
            'scope' => $data['scope'],
            'fee_basis' => $data['fee_basis'] ?? null,
            'professional_fee' => isset($data['professional_fee']) ? (float) $data['professional_fee'] : null,
            'deposit' => isset($data['deposit']) ? (float) $data['deposit'] : null,
            'additional_terms' => $data['additional_terms'] ?? null,
            'signatory' => $data['signatory'],
        ], 'Letter of Engagement', 'Engagement letter');

        return $this->backToCase($case, 'documents', 'Engagement letter generated and saved to Documents.')
            ->with('download_file_id', $file->id);
    }

    public function closing(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'signatory' => ['required', 'string', 'max:255'],
        ]);

        $client = $this->documents->clientParty($case);
        $file = $this->documents->fileAsCaseDocument($case, 'pdf.closing-letter', [
            'client' => $client,
            'address' => $this->documents->partyAddress($case, $client),
            'outcome' => $data['outcome'],
            'notes' => $data['notes'] ?? null,
            'signatory' => $data['signatory'],
            'totals' => $this->totals($case),
            'originals' => CaseOriginalDocument::withoutGlobalScope(FirmScope::class)
                ->where('case_id', $case->id)->orderBy('received_at')->get(),
        ], 'Closing Letter', 'Closing letter');

        return $this->backToCase($case, 'documents', 'Closing letter generated and saved to Documents.')
            ->with('download_file_id', $file->id);
    }

    private function totals($case): array
    {
        $invoiced = (float) TaxInvoice::withoutGlobalScope(FirmScope::class)->where('case_id', $case->id)->sum('total');
        $paid = (float) Receipt::withoutGlobalScope(FirmScope::class)->where('case_id', $case->id)->sum('amount_paid');
        $clientAccount = class_exists(\App\Models\ClientAccountTransaction::class)
            ? \App\Models\ClientAccountTransaction::balanceForCase($case->id)
            : null;

        return [
            'invoiced' => $invoiced,
            'paid' => $paid,
            'balance' => max($invoiced - $paid, 0),
            'client_account' => $clientAccount,
        ];
    }
}
