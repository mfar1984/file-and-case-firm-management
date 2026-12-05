<?php

namespace App\Services;

use App\Models\CaseTemplate;
use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Copies a workflow template onto a case and keeps the SLA due dates right.
 *
 * A step's due date is its base date + sla_days, where the base date is the
 * workflow start date, or the completion date of the step it depends on
 * (no due date until that step is done). Steps can count working days only,
 * and a due date on a weekend or public holiday moves to the next working
 * day. Due dates set by hand are kept.
 */
class WorkflowService
{
    public function start(CourtCase $case, WorkflowTemplate $template, Carbon $startDate, ?int $userId): CaseWorkflow
    {
        return DB::transaction(function () use ($case, $template, $startDate, $userId) {
            $workflow = CaseWorkflow::create([
                'firm_id' => $case->firm_id,
                'case_id' => $case->id,
                'workflow_template_id' => $template->id,
                'name' => $template->name,
                'client_role' => $template->client_role,
                'started_at' => $startDate->toDateString(),
                'created_by' => $userId,
            ]);

            $map = [];   // template step id => case step id
            $links = []; // case step id => template base step id
            foreach ($template->steps as $i => $tStep) {
                $step = $workflow->steps()->create([
                    'firm_id' => $case->firm_id,
                    'stage' => $tStep->stage,
                    'title' => $tStep->title,
                    'description' => $tStep->description,
                    'sla_days' => $tStep->sla_days,
                    'sla_working_days' => (bool) $tStep->sla_working_days,
                    'is_optional' => $tStep->is_optional,
                    'sort_order' => ($i + 1) * 10,
                ]);
                $map[$tStep->id] = $step->id;
                if ($tStep->sla_base_step_id) {
                    $links[$step->id] = $tStep->sla_base_step_id;
                }
            }

            foreach ($links as $stepId => $templateBaseId) {
                if (isset($map[$templateBaseId])) {
                    CaseWorkflowStep::whereKey($stepId)->update(['sla_base_step_id' => $map[$templateBaseId]]);
                }
            }

            $this->recalculate($workflow);

            return $workflow;
        });
    }

    /**
     * Start the right workflow for a new case without asking: the one linked to the
     * case template, otherwise the only active template for the case section and the
     * side we act for. Returns null when there is no single match (the case page
     * then keeps suggesting templates) or the case already has a workflow.
     */
    public function autoStart(CourtCase $case, ?int $userId): ?CaseWorkflow
    {
        if (CaseWorkflow::where('case_id', $case->id)->exists()) {
            return null;
        }

        $templates = WorkflowTemplate::withoutGlobalScope(FirmScope::class)
            ->where('firm_id', $case->firm_id)->active()->with('steps');

        $template = null;
        if ($case->case_template_id) {
            $linked = CaseTemplate::withoutGlobalScope(FirmScope::class)
                ->where('firm_id', $case->firm_id)->find($case->case_template_id);
            if ($linked && $linked->workflow_template_id) {
                $template = (clone $templates)->find($linked->workflow_template_id);
            }
        }

        $section = $case->sectionCode();
        if (! $template && $section) {
            $candidates = (clone $templates)->where('section_code', $section)->get();
            $sideMatches = $case->client_side ? $candidates->where('client_side', $case->client_side) : collect();
            $anySide = $candidates->whereNull('client_side');
            if ($sideMatches->count() === 1) {
                $template = $sideMatches->first();
            } elseif ($sideMatches->isEmpty() && $anySide->count() === 1) {
                $template = $anySide->first();
            }
        }

        if (! $template || $template->steps->isEmpty()) {
            return null;
        }

        return $this->start($case, $template, Carbon::parse($case->created_at ?? now())->startOfDay(), $userId);
    }

    public function recalculate(CaseWorkflow $workflow): void
    {
        $steps = $workflow->steps()->get()->keyBy('id');
        $calendar = WorkingCalendar::forFirm($workflow->firm_id);

        foreach ($steps as $step) {
            if ($step->status !== 'pending' || $step->due_date_manual) {
                continue;
            }

            $due = null;
            if ($step->sla_days !== null) {
                $base = null;
                if ($step->sla_base_step_id === null) {
                    $base = $workflow->started_at;
                } elseif (($baseStep = $steps->get($step->sla_base_step_id)) && $baseStep->status === 'done') {
                    $base = $baseStep->completed_at;
                }
                if ($base) {
                    $date = $step->sla_working_days
                        ? $calendar->addWorkingDays(Carbon::parse($base), $step->sla_days)
                        : Carbon::parse($base)->addDays($step->sla_days);
                    // A deadline on a weekend or holiday moves to the next working day (ROC O.3 r.4)
                    $due = $calendar->rollForward($date)->toDateString();
                }
            }

            if ($step->due_date?->toDateString() !== $due) {
                $step->update(['due_date' => $due, 'reminded_at' => null, 'overdue_notified_at' => null]);
            }
        }

        $open = $steps->where('status', 'pending')->count();
        $completedAt = $open === 0 ? ($workflow->completed_at ?? now()) : null;
        if ($workflow->completed_at?->toDateTimeString() !== $completedAt?->toDateTimeString()) {
            $workflow->update(['completed_at' => $completedAt]);
        }
    }

    public function complete(CaseWorkflowStep $step, Carbon $date, ?string $notes, ?int $userId): void
    {
        $step->update([
            'status' => 'done',
            'completed_at' => $date->toDateString(),
            'completed_by' => $userId,
            'notes' => $notes ?? $step->notes,
        ]);
        $this->recalculate($step->workflow);
    }

    public function skip(CaseWorkflowStep $step, ?int $userId): void
    {
        $step->update(['status' => 'skipped', 'completed_at' => today()->toDateString(), 'completed_by' => $userId]);
        $this->recalculate($step->workflow);
    }

    public function reopen(CaseWorkflowStep $step): void
    {
        $step->update(['status' => 'pending', 'completed_at' => null, 'completed_by' => null]);
        $this->recalculate($step->workflow);
    }

    /** Null due date = go back to the SLA rule. */
    public function setDueDate(CaseWorkflowStep $step, ?Carbon $due, ?string $notes): void
    {
        $step->update([
            'due_date' => $due?->toDateString(),
            'due_date_manual' => $due !== null,
            'reminded_at' => null,
            'overdue_notified_at' => null,
            'notes' => $notes,
        ]);
        $this->recalculate($step->workflow);
    }

    public function addStep(CaseWorkflow $workflow, array $data): CaseWorkflowStep
    {
        $step = $workflow->steps()->create([
            'firm_id' => $workflow->firm_id,
            'stage' => $data['stage'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'due_date_manual' => ! empty($data['due_date']),
            'sort_order' => ((int) $workflow->steps()->max('sort_order')) + 10,
        ]);
        $this->recalculate($workflow);

        return $step;
    }
}
