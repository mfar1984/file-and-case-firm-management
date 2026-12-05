<?php

namespace App\Services;

use App\Models\Firm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives a new firm its own copy of the reference data (case types, case
 * statuses, file types, ...) so its dropdowns are not empty. Rows are copied
 * from an existing firm; tables where the new firm already has rows are left
 * alone. Section types are not copied: global ones (firm_id null) are shared.
 */
class FirmReferenceData
{
    public const TABLES = [
        'case_types',
        'case_statuses',
        'file_types',
        'specializations',
        'expense_categories',
        'event_statuses',
        'tax_categories',
    ];

    /** @return array<string,int> rows copied per table */
    public function copy(int $fromFirmId, Firm $to): array
    {
        $copied = [];

        DB::transaction(function () use ($fromFirmId, $to, &$copied) {
            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'firm_id')) {
                    continue;
                }

                if (DB::table($table)->where('firm_id', $to->id)->exists()) {
                    continue;
                }

                $now = now();
                $rows = DB::table($table)->where('firm_id', $fromFirmId)->orderBy('id')->get()
                    ->map(function ($row) use ($to, $now) {
                        $data = (array) $row;
                        unset($data['id']);
                        $data['firm_id'] = $to->id;
                        if (array_key_exists('created_at', $data)) {
                            $data['created_at'] = $now;
                        }
                        if (array_key_exists('updated_at', $data)) {
                            $data['updated_at'] = $now;
                        }

                        return $data;
                    })->all();

                if ($rows) {
                    DB::table($table)->insert($rows);
                }

                $copied[$table] = count($rows);
            }
        });

        return $copied;
    }
}
