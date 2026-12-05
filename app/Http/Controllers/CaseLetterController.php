<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsCase;
use App\Models\CaseOriginalDocument;
use App\Models\CaseStatus;
use App\Models\CaseTimeline;
use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\Receipt;
use App\Models\TaxInvoice;
use App\Scopes\FirmScope;
use App\Services\CaseDocumentService;
use App\Services\WorkflowService;
use App\Support\LegalConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $closedStatuses = self::closedStatuses($case);
        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'signatory' => ['required', 'string', 'max:255'],
            'close_case' => ['nullable', 'boolean'],
            'closed_status_id' => ['nullable', 'integer', Rule::in($closedStatuses->pluck('id')->all())],
        ]);
        $closeCase = $request->boolean('close_case') && ! $case->isClosed();
        if ($closeCase && $closedStatuses->isEmpty()) {
            return back()->withInput()->withErrors(['closed_status_id' => 'There is no "Closed" case status for this firm. Add one in Settings > Category > Case Status first.']);
        }

        [$file, $doneStep] = DB::transaction(function () use ($case, $data, $closeCase, $closedStatuses) {
            // Close first, so the letter can state the file retention date.
            if ($closeCase) {
                $status = $closedStatuses->firstWhere('id', (int) ($data['closed_status_id'] ?? 0)) ?? $closedStatuses->first();
                $oldStatus = optional($case->caseStatus)->name ?? 'Unknown';
                $case->case_status_id = $status->id;
                if (! $case->isDirty('case_status_id')) {
                    // Already on this closed status but never closed (e.g. the status was renamed):
                    // the saving hook only reacts to a status change, so set the dates here.
                    $case->closed_at = today();
                    $case->retention_until = today()->addYears(LegalConfig::retentionYears($case->sectionCode()));
                }
                $case->save(); // a status change sets closed_at and retention_until (CourtCase saving hook)

                CaseTimeline::create([
                    'case_id' => $case->id,
                    'event_type' => 'status_change',
                    'title' => 'File closed',
                    'description' => ($oldStatus === $status->name ? "Status {$status->name}" : "Status changed from {$oldStatus} to {$status->name}")
                        . ' with the closing letter. File kept until ' . optional($case->retention_until)->format('d M Y') . '.',
                    'status' => 'completed',
                    'event_date' => now(),
                    'created_by' => auth()->id(),
                    'firm_id' => $case->firm_id,
                ]);
                activity()->performedOn($case)->causedBy(auth()->user())
                    ->withProperties(['old_status' => $oldStatus, 'new_status' => $status->name])
                    ->log("Case {$case->case_number} closed with the closing letter");
            }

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

            // Once the file is closed (now or earlier), the workflow's closing-letter step is
            // done and this letter is its document. Draft letters are not attached to it.
            $step = $case->isClosed() ? $this->closingStep($case) : null;
            if ($step) {
                $file->forceFill(['workflow_step_id' => $step->id])->save();
                app(WorkflowService::class)->complete($step, today(), $step->notes ?: 'Closing letter generated and file closed.', auth()->id());
            }

            return [$file, $step];
        });

        $message = 'Closing letter generated and saved to Documents.'
            . ($closeCase ? ' The case is now closed (file kept until ' . optional($case->fresh()->retention_until)->format('d M Y') . ').' : '')
            . ($doneStep ? ' Workflow step "' . $doneStep->title . '" marked done, with this letter attached.' : '');

        return $this->backToCase($case, 'documents', $message)->with('download_file_id', $file->id);
    }

    /** Active case statuses of the case's firm that count as closed ("Closed ..." first). */
    public static function closedStatuses(CourtCase $case)
    {
        return CaseStatus::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $case->firm_id)
            ->where('status', 'active')
            ->orderBy('id')
            ->get()
            ->filter(fn ($s) => LegalConfig::isClosedStatusName($s->name))
            ->sortBy(fn ($s) => preg_match('/clos/i', $s->name) ? 0 : (preg_match('/complet/i', $s->name) ? 1 : 2))
            ->values();
    }

    /** The open workflow step for sending the closing letter, if the case has one. */
    private function closingStep(CourtCase $case): ?CaseWorkflowStep
    {
        $workflow = CaseWorkflow::withoutGlobalScope(FirmScope::class)->where('case_id', $case->id)->first();
        if (! $workflow) {
            return null;
        }

        return CaseWorkflowStep::where('case_workflow_id', $workflow->id)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->where('title', 'like', '%Surat Tutup%')->orWhere('title', 'like', '%Closing Letter%'))
            ->orderBy('sort_order')
            ->first();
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
