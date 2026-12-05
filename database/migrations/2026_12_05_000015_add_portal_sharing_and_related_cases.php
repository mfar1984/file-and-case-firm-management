<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal clients only see documents that staff share with them
 * (case_files.shared_with_client). A case can be opened from another one
 * (appeal, bankruptcy, winding-up, enforcement): cases.related_case_id and
 * cases.relation_type record the link.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_files', function (Blueprint $t) {
            $t->boolean('shared_with_client')->default(false)->after('is_latest')
                ->comment('Visible to the client in the client portal');
        });

        Schema::table('cases', function (Blueprint $t) {
            $t->foreignId('related_case_id')->nullable()->after('case_template_id')
                ->comment('Case this one was opened from')
                ->constrained('cases')->nullOnDelete();
            $t->string('relation_type', 30)->nullable()->after('related_case_id');
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $t) {
            $t->dropConstrainedForeignId('related_case_id');
            $t->dropColumn('relation_type');
        });

        Schema::table('case_files', function (Blueprint $t) {
            $t->dropColumn('shared_with_client');
        });
    }
};
