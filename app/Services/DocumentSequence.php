<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Per-firm number sequences (document_sequences), handed out under a row lock.
 *
 * Call take() inside the transaction that saves the document: the counter row
 * stays locked until that transaction ends, so a second writer waits and then
 * reads the counter already moved on. If the save rolls back, the counter does
 * too, so no number is skipped.
 *
 * The counter is read with FOR UPDATE, which always sees the latest committed
 * value. (Computing MAX() of the documents instead would read the transaction's
 * snapshot under MySQL REPEATABLE READ, which can be older than the lock.)
 */
class DocumentSequence
{
    /**
     * The next number of $name for the firm, and move the counter past it.
     * $floor is the lowest number that may be handed out (one above the highest
     * number already used), so numbers made outside the counter are never reused.
     */
    public static function take(int $firmId, string $name, int $floor = 1): int
    {
        $row = self::lockRow($firmId, $name);
        if (! $row) {
            // A firm made after the migration: start its counter. Insert-or-ignore so a
            // second writer racing to create the same row does not fail on the unique key.
            $now = now();
            DB::table('document_sequences')->insertOrIgnore([
                'firm_id' => $firmId, 'name' => $name, 'next_number' => max($floor, 1),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $row = self::lockRow($firmId, $name);
        }

        $number = max((int) $row->next_number, $floor, 1);
        DB::table('document_sequences')->where('id', $row->id)
            ->update(['next_number' => $number + 1, 'updated_at' => now()]);

        return $number;
    }

    private static function lockRow(int $firmId, string $name): ?object
    {
        return DB::table('document_sequences')
            ->where('firm_id', $firmId)->where('name', $name)
            ->lockForUpdate()->first();
    }
}
