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
        // With permission.teams = true the create_permission_tables migration
        // already adds firm_id (team_foreign_key), so only add it when missing.
        foreach (['roles', 'model_has_roles', 'model_has_permissions'] as $tableName) {
            if (Schema::hasColumn($tableName, 'firm_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('firm_id')->nullable()->constrained('firms')->onDelete('cascade');
                $table->index('firm_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropForeign(['firm_id']);
            $table->dropColumn('firm_id');
        });

        Schema::table('model_has_roles', function (Blueprint $table) {
            $table->dropForeign(['firm_id']);
            $table->dropColumn('firm_id');
        });

        Schema::table('model_has_permissions', function (Blueprint $table) {
            $table->dropForeign(['firm_id']);
            $table->dropColumn('firm_id');
        });
    }
};
