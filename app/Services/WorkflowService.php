<?php

namespace App\Services;

use App\Models\CaseFile;
use App\Models\CaseTemplate;
use App\Models\CaseWorkflow;
use App\Models\CaseWorkflowStep;
use App\Models\CourtCase;
use App\Models\FileType;
use App\Models\User;
use App\Models\CaseTimeline;
use App\Models\WorkflowTemplate;
use App\Scopes\FirmScope;
use App\Support\DefaultWorkflowTemplates;
use App\Support\Judgment;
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
 *
 * Branches: a step can offer outcomes when it is marked done. Each outcome
 * opens ("activate") and/or skips other steps by step_key. Steps that some
 * outcome opens start as "waiting": not counted, no due date, no reminders.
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

            $this->copySteps($workflow, $template, 0, null);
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

        // A related case (appeal, bankruptcy, ...) only gets the workflow of its chosen case
        // template: the section's usual workflow (e.g. a full civil claim) would not fit it.
        if ($case->related_case_id && ! $case->case_template_id) {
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

    /**
     * Copy a template's steps onto a workflow, after its existing steps. Keys that
     * the workflow already uses get a suffix (outcomes follow the new keys).
     * $slaStart: steps without a base step count from this date instead of the
     * workflow start (used for stages added later).
     */
    private function copySteps(CaseWorkflow $workflow, WorkflowTemplate $template, int $sortBase, ?Carbon $slaStart): void
    {
        $taken = $workflow->steps()->whereNotNull('step_key')->pluck('step_key')->flip()->all();
        $rename = []; // template key => case key
        foreach ($template->steps as $tStep) {
            if ($tStep->step_key === null || isset($rename[$tStep->step_key])) {
                continue;
            }
            $key = $tStep->step_key;
            for ($n = 2; isset($taken[$key]); $n++) {
                $key = mb_substr($tStep->step_key, 0, 45).'_'.$n;
            }
            $taken[$key] = true;
            $rename[$tStep->step_key] = $key;
        }
        $mapKeys = fn ($keys) => array_values(array_unique(array_map(fn ($k) => $rename[$k] ?? $k, array_filter((array) $keys, 'is_string'))));
        $waiting = array_flip(DefaultWorkflowTemplates::activatedKeys($template->steps->pluck('outcomes')));

        $map = [];   // template step id => case step id
        $links = []; // case step id => template base step id
        foreach ($template->steps->values() as $i => $tStep) {
            $outcomes = null;
            foreach ((array) $tStep->outcomes as $o) {
                if (is_array($o) && trim((string) ($o['label'] ?? '')) !== '') {
                    $outcomes[] = [
                        'label' => trim($o['label']),
                        'activate' => $mapKeys($o['activate'] ?? []),
                        'skip' => $mapKeys($o['skip'] ?? []),
                        'result' => isset(Judgment::RESULTS[$o['result'] ?? '']) ? $o['result'] : null,
                    ];
                }
            }
            $step = $workflow->steps()->create([
                'firm_id' => $workflow->firm_id,
                'step_key' => $tStep->step_key !== null ? $rename[$tStep->step_key] : null,
                'stage' => $tStep->stage,
                'title' => $tStep->title,
                'description' => $tStep->description,
                'sla_days' => $tStep->sla_days,
                'sla_months' => $tStep->sla_months,
                'sla_working_days' => (bool) $tStep->sla_working_days,
                'sla_start_date' => $slaStart?->toDateString(),
                'is_optional' => $tStep->is_optional,
                'requires_attachment' => (bool) $tStep->requires_attachment,
                'attachment_hint' => $tStep->attachment_hint,
                'attachment_file_type' => $tStep->attachment_file_type,
                'outcomes' => $outcomes,
                'records_judgment' => (bool) $tStep->records_judgment,
                'appeal_deadline' => (bool) $tStep->appeal_deadline,
                'status' => $tStep->step_key !== null && isset($waiting[$tStep->step_key]) ? 'waiting' : 'pending',
                'sort_order' => $sortBase + ($i + 1) * 10,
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
    }

    /**
     * Add another template's steps to the end of a running workflow (e.g. the
     * enforcement stage after judgment). Returns the number of steps added.
     */
    public function appendTemplate(CaseWorkflow $workflow, WorkflowTemplate $template, Carbon $startDate): int
    {
        return DB::transaction(function () use ($workflow, $template, $startDate) {
            CaseWorkflow::whereKey($workflow->id)->lockForUpdate()->first();
            $this->copySteps($workflow, $template, (int) $workflow->steps()->max('sort_order'), $startDate);
            $this->recalculate($workflow);

            return $template->steps->count();
        });
    }

    public function recalculate(CaseWorkflow $workflow): void
    {
        $steps = $workflow->steps()->get()->keyBy('id');
        $calendar = WorkingCalendar::forFirm($workflow->firm_id);
        $case = null;

        foreach ($steps as $step) {
            if ($step->status === 'waiting' && $step->due_date && ! $step->due_date_manual) {
                $step->update(['due_date' => null, 'reminded_at' => null, 'overdue_notified_at' => null]);
            }
            if ($step->status !== 'pending' || $step->due_date_manual) {
                continue;
            }

            $due = null;
            if ($step->appeal_deadline) {
                // Notice of Appeal: counted from the judgment, by the court that gave it
                $case ??= CourtCase::withoutGlobalScopes()->find($workflow->case_id) ?? false;
                $deadline = $case ? Judgment::caseDeadline($case) : null;
                $due = $deadline?->toDateString();
            }
            if ($due === null && ($step->sla_days !== null || $step->sla_months !== null)) {
                $base = null;
                if ($step->sla_base_step_id === null) {
                    $base = $step->sla_start_date ?? $workflow->started_at;
                } elseif (($baseStep = $steps->get($step->sla_base_step_id)) && $baseStep->status === 'done') {
                    $base = $baseStep->completed_at;
                }
                if ($base) {
                    $date = Carbon::parse($base);
                    if ($step->sla_months) {
                        $date = $date->addMonthsNoOverflow($step->sla_months);
                    }
                    if ($step->sla_days) {
                        $date = $step->sla_working_days
                            ? $calendar->addWorkingDays($date, $step->sla_days)
                            : $date->addDays($step->sla_days);
                    }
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

    /**
     * Mark a step done. With an outcome (one of the step's choices), the steps it
     * names are opened (waiting -> pending) or skipped (waiting/pending -> skipped).
     */
    public function complete(CaseWorkflowStep $step, Carbon $date, ?string $notes, ?int $userId, ?string $outcome = null): void
    {
        DB::transaction(function () use ($step, $date, $notes, $userId, $outcome) {
            $choice = $step->findOutcome($outcome);
            $step->update([
                'status' => 'done',
                'outcome' => $choice['label'] ?? null,
                'completed_at' => $date->toDateString(),
                'completed_by' => $userId,
                'notes' => $notes ?? $step->notes,
            ]);

            if ($choice) {
                $this->applyOutcome($step, $choice, $date, $userId);
            }

            $this->recalculate($step->workflow);
        });
    }

    /**
     * Open / skip the steps an outcome names (done steps are never changed).
     * $linkSkipped: steps already skipped (e.g. carried over by Change workflow)
     * get linked to this step, so reopening it can still revert them.
     */
    private function applyOutcome(CaseWorkflowStep $step, array $choice, Carbon $date, ?int $userId, bool $linkSkipped = false): void
    {
        $others = CaseWorkflowStep::where('case_workflow_id', $step->case_workflow_id)
            ->whereKeyNot($step->id)->whereNotNull('step_key')->get();
        foreach ($others as $other) {
            $skips = in_array($other->step_key, $choice['skip'] ?? [], true);
            if ($skips && in_array($other->status, ['waiting', 'pending'], true)) {
                $other->update(['status' => 'skipped', 'completed_at' => $date->toDateString(), 'completed_by' => $userId, 'branch_step_id' => $step->id]);
            } elseif ($skips && $linkSkipped && $other->status === 'skipped' && $other->branch_step_id === null) {
                $other->update(['branch_step_id' => $step->id]);
            } elseif (in_array($other->step_key, $choice['activate'] ?? [], true) && $other->status === 'waiting') {
                $other->update(['status' => 'pending', 'branch_step_id' => $step->id]);
            }
        }
    }

    public function skip(CaseWorkflowStep $step, ?int $userId): void
    {
        $step->update(['status' => 'skipped', 'completed_at' => today()->toDateString(), 'completed_by' => $userId, 'branch_step_id' => null]);
        $this->recalculate($step->workflow);
    }

    /** Open a waiting step by hand (it applies to this case after all). */
    public function activate(CaseWorkflowStep $step): void
    {
        $step->update(['status' => 'pending', 'branch_step_id' => null]);
        $this->recalculate($step->workflow);
    }

    /**
     * Back to open. The steps this step's outcome opened or skipped go back to how
     * they started (waiting or pending), unless they have been done since.
     */
    public function reopen(CaseWorkflowStep $step): void
    {
        DB::transaction(function () use ($step) {
            $all = CaseWorkflowStep::where('case_workflow_id', $step->case_workflow_id)->get();
            $affected = $all->where('branch_step_id', $step->id)->where('status', '!=', 'done');
            if ($affected->isNotEmpty()) {
                $waitingKeys = array_flip(DefaultWorkflowTemplates::activatedKeys($all->pluck('outcomes')));
                // Outcomes of other done steps still apply
                $inForce = $all->filter(fn ($s) => $s->id !== $step->id && $s->status === 'done' && $s->findOutcome($s->outcome));
                foreach ($affected as $other) {
                    $skipper = $inForce->first(fn ($s) => in_array($other->step_key, $s->findOutcome($s->outcome)['skip'] ?? [], true));
                    $opener = $inForce->first(fn ($s) => in_array($other->step_key, $s->findOutcome($s->outcome)['activate'] ?? [], true));
                    $other->update(match (true) {
                        $skipper !== null => ['status' => 'skipped', 'completed_at' => $skipper->completed_at?->toDateString(), 'completed_by' => $skipper->completed_by, 'branch_step_id' => $skipper->id],
                        $opener !== null => ['status' => 'pending', 'completed_at' => null, 'completed_by' => null, 'branch_step_id' => $opener->id],
                        default => ['status' => isset($waitingKeys[$other->step_key]) ? 'waiting' : 'pending', 'completed_at' => null, 'completed_by' => null, 'branch_step_id' => null],
                    });
                }
            }
            CaseWorkflowStep::where('case_workflow_id', $step->case_workflow_id)
                ->where('branch_step_id', $step->id)->update(['branch_step_id' => null]);

            // The step keeps its own link to the outcome that opened it
            $step->update(['status' => 'pending', 'outcome' => null, 'completed_at' => null, 'completed_by' => null]);
            $this->recalculate($step->workflow);
        });
    }

    /**
     * Record the court judgment on the case (latest judgment; each one is also a
     * timeline entry) and refresh the workflow's appeal deadline.
     *
     * @param  array{judgment_date: string, judgment_result: string, court_level: string, judgment_notes?: ?string}  $data
     */
    public function recordJudgment(CourtCase $case, array $data, ?int $userId): void
    {
        DB::transaction(function () use ($case, $data, $userId) {
            $case->forceFill([
                'judgment_date' => Carbon::parse($data['judgment_date'])->toDateString(),
                'judgment_result' => $data['judgment_result'],
                'court_level' => $data['court_level'],
                'judgment_notes' => $data['judgment_notes'] ?? null,
            ])->save();

            $deadline = Judgment::caseDeadline($case);
            CaseTimeline::create([
                'case_id' => $case->id,
                'event_type' => 'judgment',
                'title' => 'Judgment: '.(Judgment::RESULTS[$case->judgment_result] ?? $case->judgment_result),
                'description' => (Judgment::COURT_LEVELS[$case->court_level] ?? $case->court_level)
                    .', '.$case->judgment_date->format('d M Y').'.'
                    .($deadline ? ' Notice of Appeal by '.$deadline->format('d M Y').' ('.Judgment::appealRule($case->court_level).').' : '')
                    .(! empty($data['judgment_notes']) ? ' '.$data['judgment_notes'] : ''),
                'status' => 'completed',
                'event_date' => $case->judgment_date->copy()->setTimeFrom(now()),
                'metadata' => ['judgment_result' => $case->judgment_result, 'court_level' => $case->court_level],
                'created_by' => $userId,
                'firm_id' => $case->firm_id,
            ]);

            $workflow = CaseWorkflow::withoutGlobalScopes()->where('case_id', $case->id)->first();
            if ($workflow) {
                $this->recalculate($workflow);
            }
        });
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
            'requires_attachment' => ! empty($data['requires_attachment']),
            'attachment_hint' => $data['attachment_hint'] ?? null,
            'sort_order' => ((int) $workflow->steps()->max('sort_order')) + 10,
        ]);
        $this->recalculate($workflow);

        return $step;
    }

    /**
     * Swap the case's workflow for another template. Steps already done or
     * skipped carry over to the new step with the same title (when asked), and
     * attachments follow to that step; files of steps with no match stay in
     * the case files, just no longer linked to a step.
     */
    public function replace(CourtCase $case, WorkflowTemplate $template, Carbon $startDate, ?int $userId, bool $keepFinished = true): CaseWorkflow
    {
        return DB::transaction(function () use ($case, $template, $startDate, $userId, $keepFinished) {
            $old = CaseWorkflow::where('case_id', $case->id)->lockForUpdate()->first();

            // Before the old workflow goes (one workflow per case), remember each
            // step by title: finished ones carry their status over, and the files
            // of every step move to the matching new step. Repeated titles are
            // matched in order.
            $carry = [];
            $wasOpen = []; // titles of steps that were open (to do) in the old workflow
            if ($old) {
                foreach ($old->steps()->get() as $prev) {
                    $files = CaseFile::withoutGlobalScopes()->where('workflow_step_id', $prev->id)->pluck('id')->all();
                    $finished = $keepFinished && in_array($prev->status, ['done', 'skipped'], true);
                    if ($prev->status === 'pending') {
                        $wasOpen[mb_strtolower(trim($prev->title))] = true;
                    }
                    if ($finished || $files) {
                        $carry[mb_strtolower(trim($prev->title))][] = ['step' => $prev, 'finished' => $finished, 'files' => $files];
                    }
                }
            }
            $old?->delete(); // file links of its steps are nulled by the FK

            $workflow = $this->start($case, $template, $startDate, $userId);

            if ($carry) {
                // With repeated titles, finished steps are matched first
                foreach ($carry as &$bucket) {
                    usort($bucket, fn ($a, $b) => $b['finished'] <=> $a['finished']);
                }
                unset($bucket);

                $matched = []; // title => last new step id that took a match
                foreach ($workflow->steps()->get() as $step) {
                    $key = mb_strtolower(trim($step->title));
                    if (empty($carry[$key])) {
                        continue;
                    }
                    $item = array_shift($carry[$key]);
                    $matched[$key] = $step->id;
                    $prev = $item['step'];
                    if ($item['finished']) {
                        $step->update([
                            'status' => $prev->status,
                            'outcome' => $step->findOutcome($prev->outcome) ? $prev->outcome : null,
                            'completed_at' => $prev->completed_at?->toDateString(),
                            'completed_by' => $prev->completed_by,
                            'notes' => $prev->notes,
                        ]);
                    }
                    if ($item['files']) {
                        CaseFile::withoutGlobalScopes()->whereIn('id', $item['files'])->update(['workflow_step_id' => $step->id]);
                    }
                }
                // Outcomes carried over open / skip their steps in the new workflow as well
                foreach ($workflow->steps()->get() as $step) {
                    if ($step->status === 'done' && ($choice = $step->findOutcome($step->outcome))) {
                        $this->applyOutcome($step, $choice, $step->completed_at ?? today(), $step->completed_by, true);
                    }
                }
                // A step that was to do in the old workflow stays to do, even if the new
                // template would have it wait for an outcome that was never chosen
                foreach ($workflow->steps()->where('status', 'waiting')->get() as $step) {
                    if (isset($wasOpen[mb_strtolower(trim($step->title))])) {
                        $step->update(['status' => 'pending']);
                    }
                }
                // More old steps than new ones with that title: their files go to the last match
                foreach ($carry as $key => $left) {
                    $files = array_merge([], ...array_column($left, 'files'));
                    if ($files && isset($matched[$key])) {
                        CaseFile::withoutGlobalScopes()->whereIn('id', $files)->update(['workflow_step_id' => $matched[$key]]);
                    }
                }
                $this->recalculate($workflow);
            }

            return $workflow;
        });
    }

    /**
     * Store uploaded files as case documents linked to the step, and/or link
     * files the case already has. Returns the number of files attached.
     *
     * @param  \Illuminate\Http\UploadedFile[]  $uploads
     * @param  int[]  $existingIds
     */
    public function attach(CourtCase $case, CaseWorkflowStep $step, array $uploads, array $existingIds, ?string $fileTypeCode, ?int $userId): int
    {
        $categoryId = $this->fileTypeId($case->firm_id, $fileTypeCode ?: $step->attachment_file_type);
        $userName = $userId ? User::find($userId)?->name : null;
        $stored = [];

        try {
            return DB::transaction(function () use ($case, $step, $uploads, $existingIds, $categoryId, $userId, $userName, &$stored) {
                $count = 0;
                foreach ($uploads as $file) {
                    $path = $file->store('case-files', CaseFile::DISK);
                    if (! $path) {
                        throw new \RuntimeException('The file could not be saved.');
                    }
                    $stored[] = $path;
                    CaseFile::create([
                        'case_ref' => $case->case_number,
                        'workflow_step_id' => $step->id,
                        'file_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'category_id' => $categoryId,
                        'file_size' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'description' => $step->title,
                        'purpose' => 'Workflow: '.$step->title,
                        'status' => 'IN',
                        'taken_by' => $userName,
                        'uploaded_by' => $userId,
                        'rack_location' => 'Digital Storage',
                        'firm_id' => $case->firm_id,
                    ]);
                    $count++;
                }

                if ($existingIds) {
                    $count += CaseFile::where('case_ref', $case->case_number)
                        ->where('firm_id', $case->firm_id)
                        ->whereIn('id', $existingIds)
                        ->where(fn ($q) => $q->whereNull('workflow_step_id')->orWhere('workflow_step_id', $step->id))
                        ->update(['workflow_step_id' => $step->id]);
                }

                return $count;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $path) {
                CaseFile::storage()->delete($path);
            }
            throw $e;
        }
    }

    private function fileTypeId(int $firmId, ?string $code): ?int
    {
        $types = FileType::withoutGlobalScope(FirmScope::class)->where('firm_id', $firmId);
        if ($code && ($id = (clone $types)->where('code', $code)->value('id'))) {
            return (int) $id;
        }
        $fallback = (clone $types)->whereIn('code', ['other', 'correspondence'])->orderByRaw("code = 'other' desc")->value('id');

        return $fallback ? (int) $fallback : null;
    }
}
