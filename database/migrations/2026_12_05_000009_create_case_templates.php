<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Case templates: a starting point for a new case (section, case type, side we act
 * for, client role, workflow, engagement letter terms, document checklist).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('case_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firm_id')->constrained('firms')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('section_code', 20)->nullable();
            $table->string('case_type_code', 20)->nullable();
            $table->string('initiating_document', 100)->nullable();
            $table->string('jurisdiction', 50)->nullable();
            $table->string('priority_level', 10)->default('medium');
            $table->string('client_side', 20)->nullable();
            $table->string('client_role', 100)->nullable();
            $table->foreignId('workflow_template_id')->nullable()->constrained('workflow_templates')->nullOnDelete();
            $table->boolean('generate_wta')->default(true);
            $table->text('engagement_scope')->nullable();
            $table->string('fee_basis')->nullable();
            $table->decimal('professional_fee', 12, 2)->nullable();
            $table->decimal('deposit', 12, 2)->nullable();
            $table->json('document_checklist')->nullable();
            $table->text('instructions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['firm_id', 'is_active']);
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->foreignId('case_template_id')->nullable()->after('client_side')->constrained('case_templates')->nullOnDelete();
        });

        Schema::table('workflow_templates', function (Blueprint $table) {
            $table->string('client_side', 20)->nullable()->after('client_role');
        });
    }

    public function down(): void
    {
        Schema::table('workflow_templates', function (Blueprint $table) {
            $table->dropColumn('client_side');
        });
        Schema::table('cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('case_template_id');
        });
        Schema::dropIfExists('case_templates');
    }
};
