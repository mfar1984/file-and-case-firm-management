<?php

use App\Support\DefaultCaseTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Side of the starter workflow templates, so a new case can pick its workflow
        // by section + the side we act for.
        $sides = [
            'Litigasi Sivil - Plaintif' => 'applicant',
            'Litigasi Sivil - Defendan' => 'respondent',
            'Probet - Ada Wasiat' => 'applicant',
            'Probet - Tiada Wasiat (Surat Kuasa Mentadbir)' => 'applicant',
            'Litigasi Jenayah - Pembelaan' => 'respondent',
        ];
        foreach ($sides as $name => $side) {
            DB::table('workflow_templates')->where('name', $name)->whereNull('client_side')->update(['client_side' => $side]);
        }

        foreach (DB::table('firms')->pluck('id') as $firmId) {
            DefaultCaseTemplates::install((int) $firmId);
        }
    }

    public function down(): void
    {
        $names = array_column(DefaultCaseTemplates::definitions(), 'name');
        DB::table('case_templates')->whereIn('name', $names)
            ->whereNotIn('id', DB::table('cases')->whereNotNull('case_template_id')->select('case_template_id'))
            ->delete();
    }
};
