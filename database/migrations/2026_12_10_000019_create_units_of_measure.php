<?php

use App\Models\UnitOfMeasure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Units of measure (lot, hour, copy, ...) for quotation, invoice, bill and voucher
 * lines, kept per firm in Settings > Category > UOM instead of in each form.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('units_of_measure')) {
            Schema::create('units_of_measure', function (Blueprint $table) {
                $table->id();
                $table->string('code', 32);
                $table->string('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('status', 16)->default('active');
                $table->foreignId('firm_id')->constrained('firms')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['firm_id', 'code']);
            });
        }

        // Every existing firm starts with the units the forms used to offer, plus "copy".
        foreach (DB::table('firms')->pluck('id') as $firmId) {
            UnitOfMeasure::installDefaults((int) $firmId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('units_of_measure');
    }
};
