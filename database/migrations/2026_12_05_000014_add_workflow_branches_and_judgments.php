<?php

use App\Support\DefaultWorkflowTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B4: workflow steps can branch on an outcome (e.g. Defendant appeared / failed
 * to appear). Steps that only apply after an outcome wait ("waiting") until it
 * is chosen. SLA can be counted in months, and a step added later can count
 * from its own start date.
 * B5: the court judgment (date, result, court level) is kept on the case and
 * drives the Notice of Appeal deadline.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('step_key', 50)->nullable()->after('id');
                $t->json('outcomes')->nullable()->after('attachment_file_type')
                    ->comment('[{label, activate: [step_key], skip: [step_key], result}]');
                $t->unsignedTinyInteger('sla_months')->nullable()->after('sla_days');
                $t->boolean('records_judgment')->default(false)->after('outcomes');
                $t->boolean('appeal_deadline')->default(false)->after('records_judgment')
                    ->comment('Due date follows the court level of the judgment');
            });
        }

        Schema::table('case_workflow_steps', function (Blueprint $t) {
            $t->string('status', 20)->default('pending')->change(); // + waiting
            $t->string('outcome', 100)->nullable()->after('status');
            $t->foreignId('branch_step_id')->nullable()->after('outcome')
                ->comment('Step whose outcome opened or skipped this one')
                ->constrained('case_workflow_steps')->nullOnDelete();
            $t->date('sla_start_date')->nullable()->after('sla_base_step_id')
                ->comment('Counted from this date instead of the workflow start (steps added later)');
        });

        Schema::table('cases', function (Blueprint $t) {
            $t->date('judgment_date')->nullable()->after('retention_until');
            $t->string('judgment_result', 20)->nullable()->after('judgment_date');
            $t->string('court_level', 20)->nullable()->after('judgment_result');
            $t->text('judgment_notes')->nullable()->after('court_level');
        });

        foreach (DB::table('firms')->pluck('id') as $firmId) {
            DefaultWorkflowTemplates::upgradeBranches((int) $firmId);
            DefaultWorkflowTemplates::installMissingAddons((int) $firmId);
        }
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $t) {
            $t->dropColumn(['judgment_date', 'judgment_result', 'court_level', 'judgment_notes']);
        });

        DB::table('case_workflow_steps')->where('status', 'waiting')->update(['status' => 'pending']);
        Schema::table('case_workflow_steps', function (Blueprint $t) {
            $t->dropConstrainedForeignId('branch_step_id');
            $t->dropColumn(['outcome', 'sla_start_date']);
        });
        Schema::table('case_workflow_steps', function (Blueprint $t) {
            $t->enum('status', ['pending', 'done', 'skipped'])->default('pending')->change();
        });

        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropColumn(['step_key', 'outcomes', 'sla_months', 'records_judgment', 'appeal_deadline']);
            });
        }
        // The add-on templates installed by up() are firm data now; they are kept.
    }
};
