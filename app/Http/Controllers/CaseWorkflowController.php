<?php

namespace App\Http\Controllers;

use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;
use App\Services\WorkflowService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Workflow checklist on a case: start from a template, tick off steps, adjust due dates. */
class CaseWorkflowController extends Controller
{
    public function __construct(private WorkflowService $workflows)
    {
    }

    public function start(Request $request, $id): RedirectResponse
    {
        $case = $this->findCase($id);
        if ($case->workflow) {
            return $this->back($case, 'This case already has a workflow. Remove it first to choose another one.', 'error');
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
        ]);

        $this->workflows->addStep($workflow, $data);

        return $this->back($case, 'Step added.');
    }

    public function complete(Request $request, $id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);

        $data = $request->validate([
            'completed_at' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->workflows->complete($step, Carbon::parse($data['completed_at']), $data['notes'] ?? null, auth()->id());

        return $this->back($case, "\"{$step->title}\" marked as done.");
    }

    public function skip($id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
        $this->workflows->skip($step, auth()->id());

        return $this->back($case, "\"{$step->title}\" skipped.");
    }

    public function reopen($id, $stepId): RedirectResponse
    {
        [$case, $step] = $this->findStep($id, $stepId);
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

    private function back(CourtCase $case, string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->to(route('case.show', $case->id) . '#workflow')->with($type, $message);
    }
}
