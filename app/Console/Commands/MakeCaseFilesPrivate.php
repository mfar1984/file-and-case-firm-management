<?php

namespace App\Console\Commands;

use App\Models\CaseFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Moves case documents uploaded before private storage existed from the
 * public disk (reachable at /storage/...) to the private case-files disk.
 * The relative path is kept, so database rows and view links do not change.
 */
class MakeCaseFilesPrivate extends Command
{
    protected $signature = 'case-files:make-private {--dry-run : Only list what would be moved}';

    protected $description = 'Move uploaded case files from the public disk to private storage';

    public function handle(): int
    {
        $public = Storage::disk('public');
        $private = CaseFile::storage();
        $moved = $skipped = $missing = 0;

        CaseFile::withoutGlobalScopes()->orderBy('id')->chunkById(200, function ($files) use ($public, $private, &$moved, &$skipped, &$missing) {
            foreach ($files as $file) {
                $path = $file->file_path;

                if (empty($path) || $private->exists($path)) {
                    $skipped++;
                    continue;
                }

                if (! $public->exists($path)) {
                    $missing++;
                    $this->warn("Missing on both disks: #{$file->id} {$path}");
                    continue;
                }

                if ($this->option('dry-run')) {
                    $this->line("Would move #{$file->id} {$path}");
                    $moved++;
                    continue;
                }

                $private->writeStream($path, $public->readStream($path));

                if ($private->size($path) !== $public->size($path)) {
                    $private->delete($path);
                    $this->error("Size mismatch, left on public disk: #{$file->id} {$path}");
                    continue;
                }

                $public->delete($path);
                $moved++;
            }
        });

        $verb = $this->option('dry-run') ? 'Would move' : 'Moved';
        $this->info("{$verb}: {$moved}, already private / no path: {$skipped}, missing: {$missing}");

        return self::SUCCESS;
    }
}
