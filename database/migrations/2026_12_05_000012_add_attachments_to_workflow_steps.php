<?php

use App\Support\DefaultWorkflowTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow steps can ask for a document when they are completed (e.g. the LOD
 * that was sent), and the uploaded file is kept with the case files, linked
 * to the step.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->boolean('requires_attachment')->default(false)->after('is_optional');
                $t->string('attachment_hint', 255)->nullable()->after('requires_attachment');
                $t->string('attachment_file_type', 50)->nullable()->after('attachment_hint');
            });
        }

        Schema::table('case_files', function (Blueprint $t) {
            $t->foreignId('workflow_step_id')->nullable()->after('case_ref')
                ->constrained('case_workflow_steps')->nullOnDelete();
        });

        // Ask for the usual documents on the starter templates firms already have,
        // and on steps of running case workflows that are still open.
        foreach (DefaultWorkflowTemplates::attachmentsByTitle() as $title => [$type, $hint]) {
            $values = ['requires_attachment' => true, 'attachment_hint' => $hint, 'attachment_file_type' => $type];
            DB::table('workflow_template_steps')->where('title', $title)->update($values);
            DB::table('case_workflow_steps')->where('title', $title)->where('status', 'pending')->update($values);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('case_files', 'workflow_step_id')) {
            Schema::table('case_files', function (Blueprint $t) {
                $t->dropConstrainedForeignId('workflow_step_id');
            });
        }

        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            $columns = array_values(array_filter(
                ['requires_attachment', 'attachment_hint', 'attachment_file_type'],
                fn ($c) => Schema::hasColumn($table, $c)
            ));
            if ($columns) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
            }
        }
    }
};
