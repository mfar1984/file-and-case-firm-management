<?php

namespace App\Models;

use App\Traits\HasFirmScope;
use Illuminate\Database\Eloquent\Model;

/** Starting point for a new case: pre-fills the Add Case form and picks the workflow. */
class CaseTemplate extends Model
{
    use HasFirmScope;

    protected $fillable = [
        'firm_id', 'name', 'description', 'section_code', 'case_type_code', 'initiating_document',
        'jurisdiction', 'priority_level', 'client_side', 'client_role', 'workflow_template_id',
        'generate_wta', 'engagement_scope', 'fee_basis', 'professional_fee', 'deposit',
        'document_checklist', 'instructions', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'generate_wta' => 'boolean',
        'is_active' => 'boolean',
        'professional_fee' => 'decimal:2',
        'deposit' => 'decimal:2',
        'document_checklist' => 'array',
    ];

    public function workflowTemplate()
    {
        return $this->belongsTo(WorkflowTemplate::class);
    }

    public function cases()
    {
        return $this->hasMany(CourtCase::class, 'case_template_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
