<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowTemplateStep extends Model
{
    protected $fillable = ['workflow_template_id', 'stage', 'title', 'description', 'sla_days', 'sla_working_days', 'sla_base_step_id', 'is_optional', 'requires_attachment', 'attachment_hint', 'attachment_file_type', 'sort_order'];

    protected $casts = ['is_optional' => 'boolean', 'requires_attachment' => 'boolean',
        'sla_working_days' => 'boolean', 'sla_days' => 'integer'];

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkflowTemplate::class, 'workflow_template_id');
    }

    public function baseStep(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sla_base_step_id');
    }
}
