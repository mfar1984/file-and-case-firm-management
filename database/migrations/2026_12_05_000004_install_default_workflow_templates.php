<?php

use App\Support\DefaultWorkflowTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Give every existing firm the starter workflow templates (skips firms that have some). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('firms')->pluck('id') as $firmId) {
            DefaultWorkflowTemplates::install((int) $firmId);
        }
    }

    public function down(): void
    {
        // Templates are firm data once installed; not removed.
    }
};
