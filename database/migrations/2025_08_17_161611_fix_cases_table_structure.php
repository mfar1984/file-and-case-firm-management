<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Each column is checked individually: on fresh installs some of these
        // already exist in the create migration (e.g. judge_name).
        $has = fn (string $col) => Schema::hasColumn('cases', $col);

        Schema::table('cases', function (Blueprint $table) use ($has) {
            if (! $has('case_number')) {
                $table->string('case_number')->nullable()->after('id');
            }
            if (! $has('case_type_id')) {
                $table->unsignedBigInteger('case_type_id')->nullable()->after('case_type');
                $table->foreign('case_type_id')->references('id')->on('case_types')->onDelete('set null');
            }
            if (! $has('case_status_id')) {
                $table->unsignedBigInteger('case_status_id')->nullable()->after('case_status');
                $table->foreign('case_status_id')->references('id')->on('case_statuses')->onDelete('set null');
            }
            if (! $has('priority_level')) {
                $table->string('priority_level')->default('medium')->after('case_status_id');
            }
            if (! $has('judge_name')) {
                $table->string('judge_name')->nullable()->after('court_name');
            }
            if (! $has('created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('judge_name');
                $table->foreign('created_by')->references('id')->on('users')->onDelete('set null');
            }
            if (! $has('assigned_to')) {
                $table->unsignedBigInteger('assigned_to')->nullable()->after('created_by');
                $table->foreign('assigned_to')->references('id')->on('users')->onDelete('set null');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['case_type_id']);
            $table->dropForeign(['case_status_id']);
            $table->dropForeign(['created_by']);
            $table->dropForeign(['assigned_to']);
            
            // Drop columns
            $table->dropColumn([
                'case_number',
                'case_type_id', 
                'case_status_id',
                'priority_level',
                'judge_name',
                'created_by',
                'assigned_to'
            ]);
        });
    }
};
