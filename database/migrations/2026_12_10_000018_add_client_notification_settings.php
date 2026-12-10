<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-firm switches for the emails sent to clients about their cases. All start
 * off, so no client gets an email until the firm turns it on.
 */
return new class extends Migration
{
    private array $columns = ['notify_client_case_opened', 'notify_client_case_status', 'notify_client_documents', 'notify_client_invoices'];

    public function up(): void
    {
        Schema::table('email_settings', function (Blueprint $table) {
            foreach ($this->columns as $column) {
                if (! Schema::hasColumn('email_settings', $column)) {
                    $table->boolean($column)->default(false);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_settings', function (Blueprint $table) {
            foreach ($this->columns as $column) {
                if (Schema::hasColumn('email_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
