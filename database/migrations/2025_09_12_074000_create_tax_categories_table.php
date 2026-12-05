<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tax_categories table was referenced by later migrations, models and
 * controllers but its create migration was never committed. Existing
 * databases already have the table, so this is a no-op there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_categories')) {
            return;
        }

        Schema::create('tax_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->integer('sort_order')->default(0);
            $table->foreignId('firm_id')->nullable()->constrained('firms')->onDelete('cascade');
            $table->timestamps();

            $table->index(['firm_id', 'status']);
            // Dropped again by 2025_09_12_082137_remove_unique_constraint_from_tax_categories_table
            $table->unique(['name', 'firm_id'], 'tax_categories_name_firm_id_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_categories');
    }
};
