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
        Schema::table('cases', function (Blueprint $table) {
            if (! Schema::hasColumn('cases', 'file_ref')) {
                $table->string('file_ref')->nullable()->after('case_number');
            }
            if (! Schema::hasColumn('cases', 'court_ref')) {
                $table->string('court_ref')->nullable()->after('file_ref');
            }
            if (! Schema::hasColumn('cases', 'jurisdiction')) {
                $table->string('jurisdiction')->nullable()->after('court_ref');
            }
            if (! Schema::hasColumn('cases', 'section')) {
                $table->string('section')->nullable()->after('jurisdiction');
            }
            if (! Schema::hasColumn('cases', 'initiating_document')) {
                $table->string('initiating_document')->nullable()->after('section');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn(['file_ref', 'court_ref', 'jurisdiction', 'section', 'initiating_document']);
        });
    }
};
