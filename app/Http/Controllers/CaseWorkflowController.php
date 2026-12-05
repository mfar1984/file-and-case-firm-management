<?php

namespace App\Http\Controllers;

use App\Helpers\PermissionHelper;
use App\Models\CaseFile;
use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;
use App\Services\WorkflowService;
use App\Support\Judgment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Workflow checklist on a case: start from a template, tick off steps, adjust due dates. */
class CaseWorkflowController extends Controller
{
    public function __construct(private WorkflowService $workflows)
    {
    }

    public function start(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $replace = $request->boolean('replace');
        if ($case->workflow && ! $replace) {
            return $this->back($case, 'This case already has a workflow. Use "Change workflow" to load another template.', 'error');
        }

        $data = $request->validate([
            'workflow_template_id' => ['required', 'integer'],
            'started_at' => ['required', 'date'],
        ]);

        $template = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $case->firm_id)
            ->active()
            ->with('steps')
            ->findOrFail($data['workflow_template_id']);

        if ($template->steps->isEmpty()) {
            return $this->back($case, "The template \"{$template->name}\" has no steps yet. Add steps in Settings > Template > Workflow Templates first.", 'error');
        }

        if ($case->workflow) {
            $this->workflows->replace($case, $template, Carbon::parse($data['started_at']), auth()->id(), $request->boolean('keep_finished'));

            return $this->back($case, "Workflow changed to \"{$template->name}\".");
        }

        $this->workflows->start($case, $template, Carbon::parse($data['started_at']), auth()->id());

        return $this->back($case, "Workflow \"{$template->name}\" started.");
    }

    public function destroy($id): RedirectResponse
    {
        $case = $this->findCase($id);
        $case->workflow?->delete();

        return $this->back($case, 'Workflow removed.');
    }

    public function storeStep(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $workflow = $case->workflow ?? abort(404);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'stage' => ['nullable', 'string', 'max:150'],
            'due_date' => ['nullable', 'date'],
            'attachment_hint' => ['nullable', 'string', 'max:255'],
        ]);
        $data['requires_attachment'] = $request->boolean('requires_attachment');
        if (! $data['requires_attachment']) {
            $data['attachment_hint'] = null;
        }

        $this->workflows->addStep($workflow, $data);

        return $this->back($case, 'Step added.');
    }

    public function complete(Request $request, $id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        if (! $step->isOpen()) {
            return $this->back($case, $step->isWaiting()
                ? "\"{$step->title}\" is waiting for another step's outcome. Use \"Open now\" first if it applies."
                : "\"{$step->title}\" is already {$step->status}.", 'error');
        }

        $outcomes = $step->outcomeOptions();
        $chosen = $step->findOutcome(is_string($request->input('outcome')) ? $request->input('outcome') : null);
        $data = $request->validate([
            'completed_at' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'outcome' => $outcomes ? ['required', 'string', Rule::in(array_column($outcomes, 'label'))] : ['nullable'],
            'judgment_result' => $step->records_judgment
                ? [empty($chosen['result']) ? 'required' : 'nullable', Rule::in(array_keys(Judgment::RESULTS))] : ['nullable'],
            'court_level' => $step->records_judgment ? ['required', Rule::in(array_keys(Judgment::COURT_LEVELS))] : ['nullable'],
        ] + $this->attachmentRules(), [
            'outcome.required' => 'Choose the outcome of this step.',
        ]);

        [$uploads, $existing] = $this->attachmentInput($request, $case, $step);
        $hasFiles = $step->attachments()->exists();
        if ($step->requires_attachment && ! $hasFiles && ! $uploads && ! $existing) {
            return $this->backWithErrors($case, ['attachments' => 'This step needs a document: '.($step->attachment_hint ?: 'attach the file for this step').'.']);
        }

        $attached = $this->workflows->attach($case, $step, $uploads, $existing, $data['file_type'] ?? null, auth()->id());
        if ($step->requires_attachment && ! $hasFiles && $attached === 0) {
            return $this->backWithErrors($case, ['attachments' => 'The chosen file could not be attached. Please choose the document again.']);
        }
        DB::transaction(function () use ($case, $step, $data, $chosen) {
            if ($step->records_judgment) {
                $judgment = [
                    'judgment_date' => $data['completed_at'],
                    'judgment_result' => ($data['judgment_result'] ?? null) ?: $chosen['result'],
                    'court_level' => $data['court_level'],
                    'judgment_notes' => ($data['notes'] ?? null) ?: $case->judgment_notes,
                ];
                // Already recorded with the same facts (e.g. from the case card): no second entry
                $same = $case->judgment_date?->toDateString() === Carbon::parse($judgment['judgment_date'])->toDateString()
                    && $case->judgment_result === $judgment['judgment_result']
                    && $case->court_level === $judgment['court_level']
                    && (string) $case->judgment_notes === (string) $judgment['judgment_notes'];
                if (! $same) {
                    $this->workflows->recordJudgment($case, $judgment, auth()->id());
                }
            }
            $this->workflows->complete($step, Carbon::parse($data['completed_at']), $data['notes'] ?? null, auth()->id(), $chosen['label'] ?? null);
        });

        $message = "\"{$step->title}\" marked as done" . ($chosen ? " ({$chosen['label']})" : '') . '.';
        if ($chosen) {
            $step->refresh();
            $opened = CaseWorkflowStep::where('branch_step_id', $step->id)->where('status', 'pending')->count();
            $skipped = CaseWorkflowStep::where('branch_step_id', $step->id)->where('status', 'skipped')->count();
            $message .= ($opened ? " {$opened} step(s) opened." : '') . ($skipped ? " {$skipped} step(s) no longer needed were skipped." : '');
        }
        if ($step->records_judgment && ($deadline = Judgment::caseDeadline($case->refresh()))) {
            $message .= ' Judgment recorded. Notice of Appeal deadline: ' . $deadline->format('d M Y') . '.';
        }

        return $this->back($case, $message);
    }

    /** Open a step that was waiting for another step's outcome. */
    public function activate($id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        if (! $step->isWaiting()) {
            return $this->back($case, "\"{$step->title}\" is not waiting.", 'error');
        }
        $this->workflows->activate($step);

        return $this->back($case, "\"{$step->title}\" opened.");
    }

    /** Add another template's steps to the end of this workflow (e.g. enforcement after judgment). */
    public function append(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $workflow = $case->workflow ?? abort(404);

        $data = $request->validate([
            'workflow_template_id' => ['required', 'integer'],
            'started_at' => ['required', 'date'],
        ]);
        $template = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $case->firm_id)->active()->with('steps')
            ->findOrFail($data['workflow_template_id']);
        if ($template->steps->isEmpty()) {
            return $this->back($case, "The template \"{$template->name}\" has no steps yet.", 'error');
        }

        $count = $this->workflows->appendTemplate($workflow, $template, Carbon::parse($data['started_at']));

        return $this->back($case, "{$count} steps from \"{$template->name}\" added to this workflow.");
    }

    /** Record or correct the court judgment from the case page. */
    public function judgment(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        $data = $request->validate([
            'judgment_date' => ['required', 'date', 'before_or_equal:today'],
            'judgment_result' => ['required', Rule::in(array_keys(Judgment::RESULTS))],
            'court_level' => ['required', Rule::in(array_keys(Judgment::COURT_LEVELS))],
            'judgment_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->workflows->recordJudgment($case, $data, auth()->id());
        $deadline = Judgment::caseDeadline($case);
        $openStep = $case->workflow?->steps()->where('records_judgment', true)->where('status', 'pending')->first();

        return redirect()->to(route('case.show', $case->id) . '#judgment')
            ->with('success', 'Judgment recorded.' . ($deadline ? ' Notice of Appeal deadline: ' . $deadline->format('d M Y') . '.' : '')
                . ($openStep ? " Mark the workflow step \"{$openStep->title}\" done and choose the outcome to open the next steps (appeal or enforcement)." : ''));
    }

    /** Attach documents to a step without changing its status. */
    public function attach(Request $request, $id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        $data = $request->validate($this->attachmentRules());

        [$uploads, $existing] = $this->attachmentInput($request, $case, $step);
        if (! $uploads && ! $existing) {
            return $this->backWithErrors($case, ['attachments' => 'Choose a file to upload or a case file to link.']);
        }

        $count = $this->workflows->attach($case, $step, $uploads, $existing, $data['file_type'] ?? null, auth()->id());

        return $this->back($case, $count === 1 ? "1 file attached to \"{$step->title}\"." : "{$count} files attached to \"{$step->title}\".");
    }

    /** Unlink a document from a step; the file stays in the case files. */
    public function detach($id, $stepId, $fileId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        $file = $step->attachments()->findOrFail($fileId);
        $file->update(['workflow_step_id' => null]);

        return $this->back($case, "\"{$file->file_name}\" unlinked from the step. It is still in the case files.");
    }

    public function skip($id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        if (! $step->isOpen() && ! $step->isWaiting()) {
            return $this->back($case, "\"{$step->title}\" is already {$step->status}.", 'error');
        }
        $this->workflows->skip($step, auth()->id());

        return $this->back($case, "\"{$step->title}\" skipped.");
    }

    public function reopen($id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        if (! in_array($step->status, ['done', 'skipped'], true)) {
            return $this->back($case, "\"{$step->title}\" is not done or skipped.", 'error');
        }
        $this->workflows->reopen($step);

        return $this->back($case, "\"{$step->title}\" reopened.");
    }

    public function updateStep(Request $request, $id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);

        $data = $request->validate([
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $due = ! empty($data['due_date']) ? Carbon::parse($data['due_date']) : null;
        $this->workflows->setDueDate($step, $due, $data['notes'] ?? null);

        return $this->back($case, 'Step updated.');
    }

    private function findCase($id): CourtCase
    {
        $user = auth()->user();
        $query = $user->hasRole('Super Administrator') && ! session('current_firm_id')
            ? CourtCase::withoutFirmScope()
            : CourtCase::query();

        return $query->with('workflow')->findOrFail($id);
    }

    /** @return array{0: CourtCase, 1: CaseWorkflowStep} */
    private function findStep($id, $stepId): array
    {
        $case = $this->findCase($id);
        $workflow = $case->workflow ?? abort(404);
        $step = CaseWorkflowStep::where('case_workflow_id', $workflow->id)->findOrFail($stepId);
        $step->setRelation('workflow', $workflow);

        return [$case, $step];
    }

    /** Upload limits match File Management. */
    private function attachmentRules(): array
    {
        return [
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,zip,rar', 'max:10240'],
            'existing_files' => ['nullable', 'array', 'max:20'],
            'existing_files.*' => ['integer'],
            'file_type' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * Uploaded files (only for users allowed to upload) and the ids of files
     * of this case that can be linked to the step (not linked to another step).
     *
     * @return array{0: array, 1: int[]}
     */
    private function attachmentInput(Request $request, CourtCase $case, CaseWorkflowStep $step): array
    {
        $uploads = array_values(array_filter((array) $request->file('attachments', [])));
        if ($uploads && ! PermissionHelper::hasPermission('upload-files')) {
            abort(403, 'You do not have permission to upload files.');
        }
        $ids = array_values(array_filter(array_unique(array_map('intval', (array) $request->input('existing_files', [])))));
        $existing = $ids ? CaseFile::withoutGlobalScopes()
            ->where('firm_id', $case->firm_id)
            ->where('case_ref', $case->case_number)
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('workflow_step_id')->orWhere('workflow_step_id', $step->id))
            ->pluck('id')->map(fn ($id) => (int) $id)->all() : [];

        return [$uploads, $existing];
    }

    private function backWithErrors(CourtCase $case, array $errors): RedirectResponse
    {
        return redirect()->to(route('case.show', $case->id) . '#workflow')->withErrors($errors)->with('error', reset($errors));
    }

    private function back(CourtCase $case, string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->to(route('case.show', $case->id) . '#workflow')->with($type, $message);
    }
}
