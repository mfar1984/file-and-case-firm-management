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

Artisan::command('workflow:install-defaults {firm : ID of the firm}', function () {
    $firm = \App\Models\Firm::findOrFail($this->argument('firm'));
    $count = \App\Support\DefaultWorkflowTemplates::install($firm->id);
    $this->info($count ? "Installed {$count} workflow template(s) for {$firm->name}." : 'Nothing installed: the firm already has workflow templates.');
})->purpose('Install the starter workflow templates for a firm');

// SLA alerts for case workflow steps. Each step is alerted once per state,
// so running hourly only matters for steps that change during the day.
// Production needs the Laravel scheduler cron: * * * * * php artisan schedule:run
\Illuminate\Support\Facades\Schedule::command('workflow:reminders')->hourlyAt(5)->withoutOverlapping();
