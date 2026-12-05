<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workflow engine: per-firm checklist templates (by case section and the
 * client's role) that are copied onto a case, with SLA due dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->nullable()->index();
            $t->string('name');
            $t->string('section_code', 20)->nullable()->comment('Matches section_types.code; null = any section');
            $t->string('client_role', 100)->nullable()->comment('Role of our client, e.g. Plaintiff, Purchaser');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('workflow_template_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workflow_template_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 150)->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('sla_days')->nullable();
            $t->foreignId('sla_base_step_id')->nullable()->comment('Null = counted from workflow start')
                ->constrained('workflow_template_steps')->nullOnDelete();
            $t->boolean('is_optional')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('case_workflows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->nullable()->index();
            $t->foreignId('case_id')->unique()->constrained('cases')->cascadeOnDelete();
            $t->foreignId('workflow_template_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('client_role', 100)->nullable();
            $t->date('started_at');
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('case_workflow_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('case_workflow_id')->constrained()->cascadeOnDelete();
            $t->foreignId('firm_id')->nullable()->index();
            $t->string('stage', 150)->nullable();
            $t->string('title');
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('sla_days')->nullable();
            $t->foreignId('sla_base_step_id')->nullable()
                ->constrained('case_workflow_steps')->nullOnDelete();
            $t->boolean('is_optional')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->enum('status', ['pending', 'done', 'skipped'])->default('pending');
            $t->date('due_date')->nullable()->index();
            $t->boolean('due_date_manual')->default(false);
            $t->date('completed_at')->nullable();
            $t->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('notes')->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('overdue_notified_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_workflow_steps');
        Schema::dropIfExists('case_workflows');
        Schema::dropIfExists('workflow_template_steps');
        Schema::dropIfExists('workflow_templates');
    }
};
