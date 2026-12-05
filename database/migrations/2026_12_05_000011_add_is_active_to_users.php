<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lets a login be blocked without deleting it (client portal access).
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('firm_id');
            // Set when staff email a portal invitation; only such a password reset
            // confirms the email address (other resets leave verification alone).
            $table->timestamp('portal_invited_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(array_values(array_filter(['is_active', 'portal_invited_at'], fn ($c) => Schema::hasColumn('users', $c))));
        });
    }
};
