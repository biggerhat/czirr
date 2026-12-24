<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** "Is the app quietly broken?" — scheduler, queue, backups, storage and a few config smells. Admins only (roles.manage). */
class AdminHealthController extends Controller
{
    public function __construct(private DatabaseBackup $backups) {}

    public function index(): Response
    {
        $backups = [];
        $storageOk = true;
        try {
            $backups = $this->backups->list();
        } catch (Throwable) {
            $storageOk = false;
        }

        $checks = [
            $this->scheduler(),
            $this->queue(),
            $this->backupCheck($backups, $storageOk),
            ...$this->config(),
        ];

        return Inertia::render('admin/Health', [
            'checks' => $checks,
            'backups' => collect($backups)->take(10)->map(fn ($b) => [
                'name' => $b['name'], 'kb' => round($b['bytes'] / 1024, 1), 'at' => date('c', $b['at']),
            ])->values(),
            'now' => now()->toIso8601String(),
        ]);
    }

    /** Run a backup right now (can take a moment on a big database). */
    public function backup(Request $request): JsonResponse
    {
        $code = Artisan::call('db:backup');

        return response()->json(['ok' => $code === 0, 'output' => trim(Artisan::output())], $code === 0 ? 200 : 500);
    }

    /** Read a backup back and compare it with the live data; nothing is changed. Defaults to the newest. */
    public function verify(Request $request): JsonResponse
    {
        $name = $request->validate(['name' => ['nullable', 'string', 'max:120', 'regex:/^backup-[0-9-]+\.jsonl\.gz$/']])['name'] ?? null;
        try {
            $list = $this->backups->list();
        } catch (Throwable) {
            return response()->json(['message' => 'Could not reach the backup storage.'], 503);
        }
        $pick = $name ? collect($list)->firstWhere('name', $name) : ($list[0] ?? null);
        if (! $pick) {
            return response()->json(['message' => 'No backup to check yet.'], 404);
        }

        return response()->json($this->backups->verify($pick['path']));
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function scheduler(): array
    {
        $beat = Cache::get('scheduler:heartbeat');
        if (! $beat) {
            return $this->check('scheduler', 'Scheduler', 'fail', 'No heartbeat yet. Reminders, digests and backups need `schedule:run` every minute (cron).');
        }
        $mins = (int) floor((now()->timestamp - (int) $beat) / 60);

        return $mins <= 3
            ? $this->check('scheduler', 'Scheduler', 'ok', 'Running (last tick '.($mins <= 0 ? 'just now' : "{$mins} min ago").').')
            : $this->check('scheduler', 'Scheduler', 'fail', "Last tick {$mins} minutes ago — is the cron job running?");
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function queue(): array
    {
        if (config('queue.default') === 'sync') {
            return $this->check('queue', 'Queue', 'warn', 'Using the sync driver: notifications run inside web requests.');
        }
        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs')) {
            return $this->check('queue', 'Queue', 'ok', 'Driver: '.config('queue.default').'.');
        }

        $pending = DB::table('jobs')->count();
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $oldest = DB::table('jobs')->min('created_at');
        $lagMin = $oldest ? (int) floor((now()->timestamp - (int) $oldest) / 60) : 0;

        if ($failed > 0) {
            return $this->check('queue', 'Queue', 'warn', "{$failed} failed job(s). See `php artisan queue:failed`. {$pending} waiting.");
        }
        if ($lagMin > 10) {
            return $this->check('queue', 'Queue', 'fail', "{$pending} jobs waiting, oldest {$lagMin} min — is the queue worker running?");
        }

        return $this->check('queue', 'Queue', 'ok', "{$pending} waiting, none failed.");
    }

    /**
     * @param  list<array{name: string, bytes: int, at: int}>  $backups
     * @return array{key: string, label: string, status: string, detail: string}
     */
    private function backupCheck(array $backups, bool $storageOk): array
    {
        if (! $storageOk) {
            return $this->check('backup', 'Backups', 'fail', 'Could not reach the backup storage (check the Backblaze settings).');
        }
        if ($backups === []) {
            return $this->check('backup', 'Backups', 'fail', 'No backup yet. Run one below, and make sure `db:backup` is scheduled (it runs nightly).');
        }
        $hours = (int) floor((now()->timestamp - $backups[0]['at']) / 3600);
        $verified = Cache::get('backup:verified');
        if (is_array($verified) && ($verified['name'] ?? null) === $backups[0]['name'] && ! ($verified['ok'] ?? true)) {
            return $this->check('backup', 'Backups', 'fail', 'The latest backup was written but could not be read back: '.implode(' ', $verified['problems'] ?? []));
        }
        $readable = is_array($verified) && ($verified['name'] ?? null) === $backups[0]['name'] && ($verified['ok'] ?? false) ? ' Read back and checked.' : ' Use Check on a backup to prove it can be read.';

        return $hours <= 36
            ? $this->check('backup', 'Backups', 'ok', 'Latest backup '.($hours < 1 ? 'less than an hour' : "{$hours} h").' ago; '.count($backups).' kept.'.$readable)
            : $this->check('backup', 'Backups', 'fail', "Latest backup is {$hours} hours old — the nightly job is not running.");
    }

    /** @return list<array{key: string, label: string, status: string, detail: string}> */
    private function config(): array
    {
        $prod = app()->isProduction();
        $out = [];

        $out[] = config('app.debug') && $prod
            ? $this->check('debug', 'Debug mode', 'fail', 'APP_DEBUG is on in production — error pages can leak secrets.')
            : $this->check('debug', 'Debug mode', 'ok', config('app.debug') ? 'On (not production).' : 'Off.');

        $out[] = in_array(config('mail.default'), ['log', 'array'], true)
            ? $this->check('mail', 'Email', 'warn', 'Mail goes to the log, not to inboxes (MAIL_MAILER='.config('mail.default').').')
            : $this->check('mail', 'Email', 'ok', 'Sending via '.config('mail.default').'.');

        $out[] = config('webpush.vapid.public_key')
            ? $this->check('push', 'Push notifications', 'ok', 'VAPID keys are set.')
            : $this->check('push', 'Push notifications', 'warn', 'No VAPID keys — run `php artisan webpush:vapid`.');

        $out[] = config('app.timezone') !== 'UTC'
            ? $this->check('tz', 'Timezone', 'warn', 'App timezone should stay UTC (per-user timezones are handled separately).')
            : $this->check('tz', 'Timezone', 'ok', 'UTC.');

        return $out;
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function check(string $key, string $label, string $status, string $detail): array
    {
        return compact('key', 'label', 'status', 'detail');
    }
}
