<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CaseWorkflowStep extends Model
{
    use LogsActivity;

    protected $fillable = [
        'case_workflow_id', 'firm_id', 'step_key', 'stage', 'title', 'description', 'sla_days', 'sla_months', 'sla_working_days', 'sla_base_step_id', 'sla_start_date',
        'is_optional', 'requires_attachment', 'attachment_hint', 'attachment_file_type', 'outcomes', 'records_judgment', 'appeal_deadline',
        'sort_order', 'status', 'outcome', 'branch_step_id', 'due_date', 'due_date_manual', 'completed_at', 'completed_by',
        'notes', 'reminded_at', 'overdue_notified_at',
    ];

    /** pending = to do; waiting = only applies after another step's outcome; done; skipped. */
    public const STATUSES = ['pending', 'waiting', 'done', 'skipped'];

    protected $casts = [
        'is_optional' => 'boolean',
        'requires_attachment' => 'boolean',
        'sla_working_days' => 'boolean',
        'due_date_manual' => 'boolean',
        'sla_days' => 'integer',
        'sla_months' => 'integer',
        'sla_start_date' => 'date',
        'outcomes' => 'array',
        'records_judgment' => 'boolean',
        'appeal_deadline' => 'boolean',
        'due_date' => 'date',
        'completed_at' => 'date',
        'reminded_at' => 'datetime',
        'overdue_notified_at' => 'datetime',
    ];

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(CaseWorkflow::class, 'case_workflow_id');
    }

    public function baseStep(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sla_base_step_id');
    }

    /** The step whose outcome opened or skipped this one. */
    public function branchStep(): BelongsTo
    {
        return $this->belongsTo(self::class, 'branch_step_id');
    }

    /** Outcome choices offered when the step is marked done (may be empty). */
    public function outcomeOptions(): array
    {
        return array_values(array_filter((array) $this->outcomes, fn ($o) => is_array($o) && trim((string) ($o['label'] ?? '')) !== ''));
    }

    public function findOutcome(?string $label): ?array
    {
        foreach ($this->outcomeOptions() as $o) {
            if ($label !== null && $o['label'] === $label) {
                return $o;
            }
        }

        return null;
    }

    public function isWaiting(): bool
    {
        return $this->status === 'waiting';
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** Case files uploaded or linked as this step's documents. */
    public function attachments(): HasMany
    {
        return $this->hasMany(CaseFile::class, 'workflow_step_id');
    }

    /** True while the step still waits for the document it asks for. */
    public function missingAttachment(): bool
    {
        return $this->requires_attachment && $this->attachments->isEmpty();
    }

    public function isOpen(): bool
    {
        return $this->status === 'pending';
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_date && $this->due_date->lt(today());
    }

    /** Days until due (negative when overdue), or null without a due date. */
    public function daysLeft(): ?int
    {
        return $this->due_date ? (int) today()->diffInDays($this->due_date, false) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('workflow')
            ->logOnly(['title', 'status', 'outcome', 'due_date', 'completed_at', 'notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
