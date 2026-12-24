<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : How many backups to keep}';

    protected $description = 'Write a compressed copy of the database to the gallery disk (Backblaze in production)';

    public function handle(DatabaseBackup $backup): int
    {
        try {
            $r = $backup->run((int) $this->option('keep'));
        } catch (Throwable $e) {
            report($e);
            $this->error('Backup failed: '.$e->getMessage());

            // Tell the people who can do something about it.
            User::permission('roles.manage')->get()->each(fn (User $u) => $u->notify(new PushAlert(
                'Database backup failed', mb_strimwidth($e->getMessage(), 0, 140, '…'), '/admin/health', 'backup-failed',
            )));

            return self::FAILURE;
        }

        // Read the new file straight back: a backup nobody can open is worse than none. The result feeds
        // the admin health page and warns the people who can fix it.
        try {
            $check = $backup->verify($r['path']);
        } catch (Throwable $e) {
            report($e);
            $check = ['ok' => false, 'name' => basename($r['path']), 'problems' => [$e->getMessage()], 'rows' => 0];
        }
        Cache::forever('backup:verified', ['name' => $check['name'], 'ok' => $check['ok'], 'rows' => $check['rows'], 'problems' => $check['problems'], 'at' => now()->timestamp]);
        if (! $check['ok']) {
            $this->error('The new backup did not pass its check: '.implode(' ', $check['problems']));
            User::permission('roles.manage')->get()->each(fn (User $u) => $u->notify(new PushAlert(
                'Backup could not be read back', mb_strimwidth(implode(' ', $check['problems']), 0, 140, '…'), '/admin/health', 'backup-unreadable',
            )));

            return self::FAILURE;
        }

        $this->info(sprintf('Backed up %d rows from %d tables to %s (%s KB).', $r['rows'], $r['tables'], $r['path'], number_format($r['bytes'] / 1024, 1)));

        return self::SUCCESS;
    }
}
