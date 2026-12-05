<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-firm counters for document numbers (office receipts first). The counter
 * row is taken FOR UPDATE while a number is handed out, so two receipts saved
 * at the same time can no longer get the same number. Every firm gets its row
 * here, continuing from the highest receipt number it already has.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_sequences')) {
            Schema::create('document_sequences', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('firm_id');
                $t->string('name', 50);
                $t->unsignedBigInteger('next_number');
                $t->timestamps();
                $t->unique(['firm_id', 'name']);
            });
        }

        $now = now();
        $max = DB::table('receipts')
            ->where('receipt_no', 'like', 'RCP-%')
            ->groupBy('firm_id')
            ->selectRaw('firm_id, MAX(CAST(SUBSTR(receipt_no, 5) AS SIGNED)) as max_no')
            ->pluck('max_no', 'firm_id');

        foreach (DB::table('firms')->pluck('id') as $firmId) {
            DB::table('document_sequences')->insertOrIgnore([
                'firm_id' => $firmId,
                'name' => 'receipt',
                'next_number' => (int) ($max[$firmId] ?? 0) + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
