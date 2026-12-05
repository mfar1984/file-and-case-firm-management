<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// For firms created before reference data was copied automatically.
Artisan::command('firm:copy-reference-data {to : ID of the firm to fill} {--from=1 : ID of the firm to copy from}', function () {
    $to = \App\Models\Firm::findOrFail($this->argument('to'));
    $copied = app(\App\Services\FirmReferenceData::class)->copy((int) $this->option('from'), $to);

    foreach ($copied as $table => $count) {
        $this->line(str_pad($table, 20) . " {$count} row(s)");
    }
    $this->info($copied ? 'Done.' : 'Nothing copied: the firm already has reference data.');
})->purpose('Copy case types, statuses, file types, etc. from one firm to another');
