<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsCase;
use App\Models\CaseOriginalDocument;
use App\Models\CourtCase;
use App\Scopes\FirmScope;
use App\Services\CaseDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Register of original documents received from and returned to the client. */
class CaseOriginalDocumentController extends Controller
{
    use FindsCase;

    public function __construct(private CaseDocumentService $documents)
    {
    }

    public function store(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'received_at' => ['required', 'date', 'before_or_equal:today'],
            'received_from' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        CaseOriginalDocument::create($data + [
            'firm_id' => $case->firm_id,
            'case_id' => $case->id,
            'created_by' => auth()->id(),
        ]);

        return $this->backToCase($case, 'originals', 'Original document recorded.');
    }

    public function markReturned(Request $request, $id, $docId): RedirectResponse
    {
        [$case, $doc] = $this->findDocument($id, $docId);
        if ($doc->isReturned()) {
            return $this->backToCase($case, 'originals', 'This document is already marked as returned.', 'error');
        }

        $data = $request->validate([
            'returned_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:' . $doc->received_at->toDateString()],
            'returned_to' => ['required', 'string', 'max:255'],
            'returned_to_ic' => ['nullable', 'string', 'max:50'],
        ]);

        $doc->update($data + ['returned_by' => auth()->id()]);

        return $this->backToCase($case, 'originals', 'Document marked as returned.');
    }

    public function destroy($id, $docId): RedirectResponse
    {
        [$case, $doc] = $this->findDocument($id, $docId);
        $doc->delete();

        return $this->backToCase($case, 'originals', 'Original document removed from the register.');
    }

    /** Acknowledgement of receipt (firm received) or of return (client collected) for selected documents. */
    public function acknowledgement(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'type' => ['required', 'in:receipt,return'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $docs = CaseOriginalDocument::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $case->id)
            ->whereIn('id', $data['ids'])
            ->when($data['type'] === 'return', fn ($q) => $q->whereNotNull('returned_at'))
            ->orderBy('received_at')
            ->get();

        if ($docs->isEmpty()) {
            return $this->backToCase($case, 'originals', $data['type'] === 'return'
                ? 'Select documents that have been marked as returned.'
                : 'Select at least one document.', 'error');
        }

        $client = $this->documents->clientParty($case);
        $isReturn = $data['type'] === 'return';
        $file = $this->documents->fileAsCaseDocument($case, 'pdf.original-documents-acknowledgement', [
            'docs' => $docs,
            'isReturn' => $isReturn,
            'client' => $client,
            'staff' => auth()->user(),
        ], $isReturn ? 'Acknowledgement of Return of Original Documents' : 'Acknowledgement of Receipt of Original Documents',
            $isReturn ? 'Akuan terima (pemulangan dokumen asal)' : 'Akuan terima (dokumen asal)');

        return $this->backToCase($case, 'originals', 'Acknowledgement generated and saved to Documents.')
            ->with('download_file_id', $file->id);
    }

    /** @return array{0: CourtCase, 1: CaseOriginalDocument} */
    private function findDocument($id, $docId): array
    {
        $case = $this->findCase($id);
        $doc = CaseOriginalDocument::withoutGlobalScope(FirmScope::class)
            ->where('case_id', $case->id)
            ->findOrFail($docId);

        return [$case, $doc];
    }
}
