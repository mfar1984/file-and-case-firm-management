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
        Schema::table('system_settings', function (Blueprint $table) {
            // Remove default_currency column (may not exist on fresh installs)
            if (Schema::hasColumn('system_settings', 'default_currency')) {
                $table->dropColumn('default_currency');
            }

            // Add time_format column (already in create migration on fresh installs)
            if (!Schema::hasColumn('system_settings', 'time_format')) {
                $table->string('time_format', 20)->default('h:i:s A')->after('date_format');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            // Add back default_currency column
            $table->string('default_currency', 10)->default('MYR')->after('id');
            
            // Remove time_format column
            $table->dropColumn('time_format');
        });
    }
};
