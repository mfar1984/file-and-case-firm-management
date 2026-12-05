<?php

namespace App\Http\Controllers;

use App\Models\SectionType;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowTemplateStep;
use App\Scopes\FirmScope;
use App\Support\Judgment;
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

        return view('settings.workflow.index', compact('templates', 'sections'));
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
        $fileTypes = self::fileTypes($template->firm_id);

        return view('settings.workflow.show', compact('template', 'sections', 'fileTypes'));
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
        DB::transaction(function () use ($template, $data, $request) {
            $step = $template->steps()->create($data);
            $step->update(['outcomes' => $this->outcomesFromRequest($request, $template, $step)]);
        });

        return $this->toSteps($template, 'Step added.');
    }

    public function updateStep(Request $request, WorkflowTemplate $template, WorkflowTemplateStep $step): RedirectResponse
    {
        $this->ensureStep($template, $step);
        $data = $this->validateStep($request, $template, $step);
        DB::transaction(function () use ($template, $step, $data, $request) {
            $step->update($data + ['outcomes' => $this->outcomesFromRequest($request, $template, $step)]);
        });

        return $this->toSteps($template, 'Step saved.');
    }

    public function destroyStep(WorkflowTemplate $template, WorkflowTemplateStep $step): RedirectResponse
    {
        $this->ensureStep($template, $step);
        DB::transaction(function () use ($template, $step) {
            // Outcomes of other steps stop naming it
            if ($step->step_key !== null) {
                foreach ($template->steps()->whereKeyNot($step->id)->whereNotNull('outcomes')->get() as $other) {
                    $other->update(['outcomes' => array_map(fn ($o) => array_merge($o, [
                        'activate' => array_values(array_diff((array) ($o['activate'] ?? []), [$step->step_key])),
                        'skip' => array_values(array_diff((array) ($o['skip'] ?? []), [$step->step_key])),
                    ]), (array) $other->outcomes)]);
                }
            }
            $step->delete(); // steps counted from it fall back to the workflow start (FK nulls)
        });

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
            'client_side' => ['nullable', Rule::in(['applicant', 'respondent'])],
            'description' => ['nullable', 'string', 'max:2000'],
        ]) + ['client_side' => null];
    }

    /** A firm's active file types, code => label (used for step attachments). */
    public static function fileTypes(?int $firmId): array
    {
        return \App\Models\FileType::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $firmId)
            ->where('status', 'active')
            ->orderBy('description')
            ->pluck('description', 'code')
            ->all();
    }

    private function validateStep(Request $request, WorkflowTemplate $template, ?WorkflowTemplateStep $step = null): array
    {
        $data = $request->validate([
            'stage' => ['nullable', 'string', 'max:150'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sla_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'sla_months' => ['nullable', 'integer', 'min:0', 'max:120'],
            'sla_base_step_id' => [
                'nullable', 'integer',
                Rule::exists('workflow_template_steps', 'id')->where('workflow_template_id', $template->id),
                Rule::notIn(array_filter([$step?->id])),
            ],
            'attachment_hint' => ['nullable', 'string', 'max:255'],
            'attachment_file_type' => ['nullable', 'string', Rule::in(array_keys(self::fileTypes($template->firm_id)))],
            'outcomes' => ['nullable', 'array', 'max:8'],
            'outcomes.*.label' => ['required', 'string', 'max:100', 'distinct'],
            'outcomes.*.activate' => ['nullable', 'array'],
            'outcomes.*.activate.*' => ['integer', Rule::exists('workflow_template_steps', 'id')->where('workflow_template_id', $template->id), Rule::notIn(array_filter([$step?->id]))],
            'outcomes.*.skip' => ['nullable', 'array'],
            'outcomes.*.skip.*' => ['integer', Rule::exists('workflow_template_steps', 'id')->where('workflow_template_id', $template->id), Rule::notIn(array_filter([$step?->id]))],
            'outcomes.*.result' => ['nullable', Rule::in(array_keys(Judgment::RESULTS))],
        ], [
            'outcomes.*.label.required' => 'Each outcome needs a name.',
            'outcomes.*.label.distinct' => 'Two outcomes have the same name.',
            'outcomes.*.activate.*' => 'An outcome can only open other steps of this template.',
            'outcomes.*.skip.*' => 'An outcome can only skip other steps of this template.',
        ]);
        foreach ((array) ($data['outcomes'] ?? []) as $i => $o) {
            if (array_intersect((array) ($o['activate'] ?? []), (array) ($o['skip'] ?? []))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "outcomes.$i.label" => "Outcome \"{$o['label']}\" both opens and skips the same step.",
                ]);
            }
        }
        unset($data['outcomes']); // saved by outcomesFromRequest() once the step exists
        $data['records_judgment'] = $request->boolean('records_judgment');
        $data['appeal_deadline'] = $request->boolean('appeal_deadline');
        $data['is_optional'] = $request->boolean('is_optional');
        $data['sla_working_days'] = $request->boolean('sla_working_days');
        $data['requires_attachment'] = $request->boolean('requires_attachment');
        $data['attachment_hint'] = $data['requires_attachment'] ? ($data['attachment_hint'] ?? null) : null;
        $data['attachment_file_type'] = $data['requires_attachment'] ? ($data['attachment_file_type'] ?? null) : null;
        $data['sla_days'] = isset($data['sla_days']) ? (int) $data['sla_days'] : null;
        $data['sla_months'] = ! empty($data['sla_months']) ? (int) $data['sla_months'] : null;
        if ($data['sla_days'] === null && $data['sla_months'] === null) {
            $data['sla_base_step_id'] = null;
        }

        return $data;
    }

    /**
     * Outcomes as stored: steps are picked by id in the form and kept by step_key
     * (a step without a key gets one), so they survive copying to a case.
     */
    private function outcomesFromRequest(Request $request, WorkflowTemplate $template, WorkflowTemplateStep $step): ?array
    {
        $rows = (array) $request->input('outcomes', []);
        if (! $rows) {
            return null;
        }
        $steps = $template->steps()->whereKeyNot($step->id)->get()->keyBy('id');
        $keyOf = function ($id) use ($steps) {
            $target = $steps->get((int) $id);
            if (! $target) {
                return null;
            }
            if ($target->step_key === null) {
                $target->update(['step_key' => 'step_'.$target->id]);
            }

            return $target->step_key;
        };
        $out = [];
        foreach ($rows as $o) {
            $out[] = [
                'label' => trim((string) $o['label']),
                'activate' => array_values(array_unique(array_filter(array_map($keyOf, (array) ($o['activate'] ?? []))))),
                'skip' => array_values(array_unique(array_filter(array_map($keyOf, (array) ($o['skip'] ?? []))))),
                'result' => ($o['result'] ?? null) ?: null,
            ];
        }

        return $out;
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
