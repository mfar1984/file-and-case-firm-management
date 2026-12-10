<?php

namespace App\Services;

use App\Models\Firm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gives a new firm its own copy of the reference data (case types, case
 * statuses, file types, ...) so its dropdowns are not empty. Rows are copied
 * from an existing firm; tables where the new firm already has rows are left
 * alone. Section types are copied with their initiating documents and custom
 * fields (the firm scope never shows rows with a null firm_id).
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
        'units_of_measure',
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

        $sections = $this->copySections($fromFirmId, $to->id);
        if ($sections) {
            $copied['section_types'] = $sections;
        }

        return $copied;
    }

    /** Copy section types, their initiating documents and custom fields. Returns sections copied. */
    public function copySections(int $fromFirmId, int $toFirmId): int
    {
        if (DB::table('section_types')->where('firm_id', $toFirmId)->exists()) {
            return 0;
        }

        return DB::transaction(function () use ($fromFirmId, $toFirmId) {
            $now = now();
            $count = 0;
            foreach (DB::table('section_types')->where('firm_id', $fromFirmId)->orderBy('id')->get() as $section) {
                $data = (array) $section;
                $oldId = $data['id'];
                unset($data['id']);
                $newId = DB::table('section_types')->insertGetId(['firm_id' => $toFirmId, 'created_at' => $now, 'updated_at' => $now] + $data);

                foreach (['case_initiating_documents', 'section_custom_fields'] as $child) {
                    $rows = DB::table($child)->where('section_type_id', $oldId)->orderBy('id')->get()
                        ->map(function ($row) use ($newId, $toFirmId, $now) {
                            $row = (array) $row;
                            unset($row['id']);

                            return ['section_type_id' => $newId, 'firm_id' => $toFirmId, 'created_at' => $now, 'updated_at' => $now] + $row;
                        })->all();
                    if ($rows) {
                        DB::table($child)->insert($rows);
                    }
                }
                $count++;
            }

            return $count;
        });
    }
}
