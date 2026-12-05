<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * case_types.code, case_statuses.name and file_types.code were unique across
 * the whole system, so a second firm could never have its own "Active"
 * status or "CA" case type. Make them unique per firm instead.
 *
 * Guarded, so it is safe on databases where this was already changed.
 */
return new class extends Migration
{
    private array $columns = [
        'case_types' => 'code',
        'case_statuses' => 'name',
        'file_types' => 'code',
    ];

    public function up(): void
    {
        foreach ($this->columns as $table => $column) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'firm_id')) {
                continue;
            }

            $global = "{$table}_{$column}_unique";
            $perFirm = "{$table}_{$column}_firm_id_unique";

            Schema::table($table, function (Blueprint $t) use ($table, $column, $global, $perFirm) {
                if (Schema::hasIndex($table, $global)) {
                    $t->dropUnique($global);
                }
                if (! Schema::hasIndex($table, $perFirm)) {
                    $t->unique([$column, 'firm_id'], $perFirm);
                }
            });
        }
    }

    public function down(): void
    {
        // Not reversed: restoring the global unique index fails as soon as two
        // firms share a code.
    }
};
