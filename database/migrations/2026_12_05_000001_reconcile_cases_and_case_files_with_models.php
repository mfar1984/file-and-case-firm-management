<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Several create migrations were edited after they had already been run, so a
 * database built from scratch ended up with a different `cases` / `case_files`
 * structure than the one App\Models\CourtCase and App\Models\CaseFile write to.
 *
 * Every step is guarded, so on a database that already matches the models
 * (e.g. production) this migration changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        // --- cases -----------------------------------------------------------
        $renames = [
            'case_title' => 'title',
            'case_description' => 'description',
            'court_name' => 'court_location',
        ];

        foreach ($renames as $from => $to) {
            if (Schema::hasColumn('cases', $from) && ! Schema::hasColumn('cases', $to)) {
                Schema::table('cases', fn (Blueprint $table) => $table->renameColumn($from, $to));
            }
        }

        // case_ref is never written by the app (case_number is used instead),
        // so a NOT NULL constraint makes every insert fail.
        if (Schema::hasColumn('cases', 'case_ref')) {
            Schema::table('cases', fn (Blueprint $table) => $table->string('case_ref')->nullable()->change());
        }

        // file_ref was renamed to person_in_charge but kept its unique index,
        // which blocks two cases with the same person in charge.
        if (Schema::hasIndex('cases', 'cases_file_ref_unique')) {
            Schema::table('cases', fn (Blueprint $table) => $table->dropUnique('cases_file_ref_unique'));
        }

        // --- case_files ------------------------------------------------------
        if (! Schema::hasColumn('case_files', 'category_id')) {
            Schema::table('case_files', function (Blueprint $table) {
                $table->foreignId('category_id')->nullable()->after('file_path')
                    ->constrained('file_types')->nullOnDelete();
            });
        }

        // The model stores the type in category_id; file_type is legacy.
        if (Schema::hasColumn('case_files', 'file_type')) {
            Schema::table('case_files', fn (Blueprint $table) => $table->string('file_type')->nullable()->change());
        }
    }

    public function down(): void
    {
        // Intentionally not reversible: reverting would re-break inserts.
    }
};
