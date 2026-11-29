<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Throwable;

class RestoreDatabase extends Command
{
    protected $signature = 'db:restore {path? : Backup path on the gallery disk (default: the newest)} {--force : Do not ask for confirmation}';

    protected $description = 'Replace the database contents with a backup made by db:backup';

    public function handle(DatabaseBackup $backup): int
    {
        $path = $this->argument('path') ?? ($backup->list()[0]['path'] ?? null);
        if (! $path) {
            $this->error('No backups found.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("This REPLACES the current data with {$path}. Continue?")) {
            return self::FAILURE;
        }

        try {
            $r = $backup->restore($path);
        } catch (Throwable $e) {
            $this->error('Restore failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Restored {$r['rows']} rows into {$r['tables']} tables. Run `php artisan cache:clear` and restart the queue worker.");

        return self::SUCCESS;
    }
}
