<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Public holidays and weekend days per firm (working-day SLA deadlines)
 * - "Count working days only" flag on workflow steps
 * - Vouchers and bills linked to a case (disbursements)
 * - Original documents held for a case (received / returned)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_holidays')) {
            Schema::create('public_holidays', function (Blueprint $t) {
                $t->id();
                $t->foreignId('firm_id')->index();
                $t->date('holiday_date');
                $t->string('name');
                $t->timestamps();
                $t->unique(['firm_id', 'holiday_date']);
            });
        }

        if (! Schema::hasColumn('firms', 'weekend_days')) {
            Schema::table('firms', function (Blueprint $t) {
                $t->string('weekend_days', 20)->default('0,6')->comment('Carbon dayOfWeek numbers, 0 = Sunday');
            });
        }

        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            if (! Schema::hasColumn($table, 'sla_working_days')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->boolean('sla_working_days')->default(false)->after('sla_days');
                });
            }
        }

        foreach (['vouchers', 'bills'] as $table) {
            if (! Schema::hasColumn($table, 'case_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreignId('case_id')->nullable()->index()->after('id');
                });
            }
        }

        if (! Schema::hasTable('case_original_documents')) {
            Schema::create('case_original_documents', function (Blueprint $t) {
                $t->id();
                $t->foreignId('firm_id')->nullable()->index();
                $t->foreignId('case_id')->constrained('cases')->cascadeOnDelete();
                $t->string('description');
                $t->date('received_at');
                $t->string('received_from')->nullable();
                $t->string('location')->nullable();
                $t->date('returned_at')->nullable();
                $t->string('returned_to')->nullable();
                $t->string('returned_to_ic', 50)->nullable();
                $t->foreignId('returned_by')->nullable()->constrained('users')->nullOnDelete();
                $t->text('notes')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('case_original_documents');
        foreach (['vouchers', 'bills'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('case_id'));
        }
        foreach (['workflow_template_steps', 'case_workflow_steps'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('sla_working_days'));
        }
        Schema::table('firms', fn (Blueprint $t) => $t->dropColumn('weekend_days'));
        Schema::dropIfExists('public_holidays');
    }
};
