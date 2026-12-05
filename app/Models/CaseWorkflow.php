<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CaseWorkflow extends Model
{
    use HasFirmScope;

    protected $fillable = ['firm_id', 'case_id', 'workflow_template_id', 'name', 'client_role', 'started_at', 'completed_at', 'created_by'];

    protected $casts = ['started_at' => 'date', 'completed_at' => 'datetime'];

    public function case(): BelongsTo
    {
        return $this->belongsTo(CourtCase::class, 'case_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function steps(): HasMany
    {
        return $this->hasMany(CaseWorkflowStep::class)->orderBy('sort_order')->orderBy('id');
    }
}
