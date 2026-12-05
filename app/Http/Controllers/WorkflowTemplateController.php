<?php

namespace App\Http\Controllers;

use App\Models\CaseWorkflow;
use App\Models\PublicHoliday;
use App\Models\SectionType;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateStep;
use App\Scopes\FirmScope;
use App\Services\WorkflowService;
use App\Services\WorkingCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Settings > Workflow: the checklist templates a case can start from. Changes do not touch workflows already started. */
class WorkflowTemplateController extends Controller
{
    public function index(): View
    {
        $templates = WorkflowTemplate::withCount('steps')->orderBy('sort_order')->orderBy('name')->get();
        $sections = $this->sections();
        $firmId = $this->firmId();
        $weekend = WorkingCalendar::parseWeekend((string) (DB::table('firms')->where('id', $firmId)->value('weekend_days') ?? '0,6'));
        $holidays = PublicHoliday::orderBy('holiday_date')->get();

        return view('settings.workflow.index', compact('templates', 'sections', 'weekend', 'holidays', 'firmId'));
    }

    /** Weekend days for SLA deadlines. */
    public function updateWeekend(Request $request): RedirectResponse
    {
        $data = $request->validate(['weekend' => ['nullable', 'array'], 'weekend.*' => ['integer', 'between:0,6']]);
        $days = array_values(array_unique(array_map('intval', $data['weekend'] ?? [])));
        abort_if(count($days) >= 7, 422, 'At least one working day is needed.');
        $firmId = $this->firmId() ?? abort(422, 'Select a firm first.');

        DB::table('firms')->where('id', $firmId)->update(['weekend_days' => implode(',', $days)]);
        $this->recalculateOpenWorkflows($firmId);

        return redirect()->to(route('settings.workflow.index').'#calendar')->with('success', 'Weekend days saved. Open deadlines were recalculated.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $firmId = $this->firmId() ?? abort(422, 'Select a firm first.');
        $data = $request->validate([
            'holiday_date' => ['required', 'date', Rule::unique('public_holidays')->where('firm_id', $firmId)],
            'name' => ['required', 'string', 'max:255'],
        ], ['holiday_date.unique' => 'There is already a holiday on that date.']);

        PublicHoliday::create($data + ['firm_id' => $firmId]);
        $this->recalculateOpenWorkflows($firmId);

        return redirect()->to(route('settings.workflow.index').'#calendar')->with('success', 'Public holiday added. Open deadlines were recalculated.');
    }

    public function destroyHoliday(PublicHoliday $holiday): RedirectResponse
    {
        $firmId = $holiday->firm_id;
        $holiday->delete();
        $this->recalculateOpenWorkflows($firmId);

        return redirect()->to(route('settings.workflow.index').'#calendar')->with('success', 'Public holiday removed. Open deadlines were recalculated.');
    }

    private function recalculateOpenWorkflows(int $firmId): void
    {
        WorkingCalendar::forget($firmId);
        $service = app(WorkflowService::class);
        CaseWorkflow::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)
            ->whereNull('completed_at')
            ->get()
            ->each(fn ($wf) => $service->recalculate($wf));
    }

    private function firmId(): ?int
    {
        $id = session('current_firm_id') ?? auth()->user()->firm_id;

        return $id ? (int) $id : null;
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateTemplate($request);
        $data['sort_order'] = ((int) WorkflowTemplate::max('sort_order')) + 10;
        $template = WorkflowTemplate::create($data);

        return redirect()->route('settings.workflow.show', $template)->with('success', 'Workflow template created. Add its steps below.');
    }

    public function show(WorkflowTemplate $template): View
    {
        $template->load('steps.baseStep');
        $sections = $this->sections();

        return view('settings.workflow.show', compact('template', 'sections'));
    }

    public function update(Request $request, WorkflowTemplate $template): RedirectResponse
    {
        $template->update($this->validateTemplate($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Workflow template saved.');
    }

    public function destroy(WorkflowTemplate $template): RedirectResponse
    {
        $template->delete(); // cases keep their copied steps

        return redirect()->route('settings.workflow.index')->with('success', 'Workflow template deleted.');
    }

    public function duplicate(WorkflowTemplate $template): RedirectResponse
    {
        $copy = DB::transaction(function () use ($template) {
            $copy = $template->replicate(['steps_count']);
            $copy->name = $template->name.' (copy)';
            $copy->sort_order = ((int) WorkflowTemplate::max('sort_order')) + 10;
            $copy->save();

            $map = [];
            foreach ($template->steps as $step) {
                $new = $step->replicate();
                $new->workflow_template_id = $copy->id;
                $new->sla_base_step_id = null;
                $new->save();
                $map[$step->id] = $new;
            }
            foreach ($template->steps as $step) {
                if ($step->sla_base_step_id && isset($map[$step->sla_base_step_id])) {
                    $map[$step->id]->update(['sla_base_step_id' => $map[$step->sla_base_step_id]->id]);
                }
            }

            return $copy;
        });

        return redirect()->route('settings.workflow.show', $copy)->with('success', 'Workflow template copied.');
    }

    public function storeStep(Request $request, WorkflowTemplate $template): RedirectResponse
    {
        $data = $this->validateStep($request, $template);
        $data['sort_order'] = ((int) $template->steps()->max('sort_order')) + 10;
        $template->steps()->create($data);

        return $this->toSteps($template, 'Step added.');
    }

    public function updateStep(Request $request, WorkflowTemplate $template, WorkflowTemplateStep $step): RedirectResponse
    {
        $this->ensureStep($template, $step);
        $step->update($this->validateStep($request, $template, $step));

        return $this->toSteps($template, 'Step saved.');
    }

    public function destroyStep(WorkflowTemplate $template, WorkflowTemplateStep $step): RedirectResponse
    {
        $this->ensureStep($template, $step);
        $step->delete(); // steps counted from it fall back to the workflow start (FK nulls)

        return $this->toSteps($template, 'Step deleted.');
    }

    public function moveStep(Request $request, WorkflowTemplate $template, WorkflowTemplateStep $step): RedirectResponse
    {
        $this->ensureStep($template, $step);
        $direction = $request->input('direction') === 'up' ? 'up' : 'down';

        DB::transaction(function () use ($template, $step, $direction) {
            $steps = $template->steps()->get()->values();
            $i = $steps->search(fn ($s) => $s->id === $step->id);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($j < 0 || $j >= $steps->count()) {
                return;
            }
            $order = $steps->pluck('id')->all();
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
            foreach ($order as $pos => $id) {
                WorkflowTemplateStep::whereKey($id)->update(['sort_order' => ($pos + 1) * 10]);
            }
        });

        return $this->toSteps($template);
    }

    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'section_code' => ['nullable', 'string', 'max:20'],
            'client_role' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function validateStep(Request $request, WorkflowTemplate $template, ?WorkflowTemplateStep $step = null): array
    {
        $data = $request->validate([
            'stage' => ['nullable', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sla_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'sla_base_step_id' => [
                'nullable', 'integer',
                Rule::exists('workflow_template_steps', 'id')->where('workflow_template_id', $template->id),
                Rule::notIn(array_filter([$step?->id])),
            ],
        ]);
        $data['is_optional'] = $request->boolean('is_optional');
        $data['sla_working_days'] = $request->boolean('sla_working_days');
        if (! isset($data['sla_days'])) {
            $data['sla_days'] = null;
            $data['sla_base_step_id'] = null;
        }

        return $data;
    }

    private function ensureStep(WorkflowTemplate $template, WorkflowTemplateStep $step): void
    {
        abort_unless($step->workflow_template_id === $template->id, 404);
    }

    private function toSteps(WorkflowTemplate $template, ?string $message = null): RedirectResponse
    {
        $redirect = redirect()->to(route('settings.workflow.show', $template).'#steps');

        return $message ? $redirect->with('success', $message) : $redirect;
    }

    /** Section codes this firm can use (its own plus shared ones), code => name. */
    private function sections(): array
    {
        $firmId = session('current_firm_id') ?? auth()->user()->firm_id;

        return SectionType::withoutGlobalScope(FirmScope::class)
            ->where(fn ($q) => $q->whereNull('firm_id')->when($firmId, fn ($q) => $q->orWhere('firm_id', $firmId)))
            ->orderBy('name')
            ->get()
            ->unique('code')
            ->mapWithKeys(fn ($s) => [$s->code => $s->name])
            ->all();
    }
}
