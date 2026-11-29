<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * A portable logical backup: every table as JSON lines in one gzip file, stored on the
 * gallery disk (Backblaze in production, so it lives off the server).
 *
 * Format: line 1 = {"meta": {...}}, then {"t": "table", "r": {row}} per row.
 * Works on MySQL and SQLite alike (no mysqldump needed). Restore with `db:restore`.
 */
class DatabaseBackup
{
    public const DIR = 'backups';

    /** Ephemeral tables that are pointless (or harmful) to restore. */
    private const SKIP = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs'];

    public function __construct(private GalleryStorage $storage) {}

    /** @return array{path: string, bytes: int, tables: int, rows: int} */
    public function run(int $keep = 14): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dbbk');
        $gz = gzopen((string) $tmp, 'wb6');
        if (! $gz) {
            throw new RuntimeException('Could not open a temporary file for the backup.');
        }

        $tables = 0;
        $rows = 0;

        try {
            gzwrite($gz, json_encode(['meta' => [
                'app' => config('app.name'),
                'created_at' => now()->toIso8601String(),
                'connection' => DB::getDriverName(),
            ]], JSON_THROW_ON_ERROR)."\n");

            foreach ($this->tables() as $table) {
                $tables++;
                foreach (DB::table($table)->cursor() as $row) {
                    gzwrite($gz, json_encode(['t' => $table, 'r' => $row], JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
                    $rows++;
                }
            }
            gzwrite($gz, json_encode(['end' => ['tables' => $tables, 'rows' => $rows]], JSON_THROW_ON_ERROR)."\n");
            gzclose($gz);

            $path = self::DIR.'/backup-'.now()->utc()->format('Ymd-His').'.jsonl.gz';
            $stream = fopen((string) $tmp, 'rb');
            $this->storage->disk()->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $bytes = (int) filesize((string) $tmp);
        } finally {
            @unlink((string) $tmp);
        }

        $this->prune($keep);

        return ['path' => $path, 'bytes' => $bytes, 'tables' => $tables, 'rows' => $rows];
    }

    /**
     * Newest first.
     *
     * @return list<array{path: string, name: string, bytes: int, at: int}>
     */
    public function list(): array
    {
        $disk = $this->storage->disk();

        return collect($disk->files(self::DIR))
            ->filter(fn (string $f) => str_ends_with($f, '.jsonl.gz'))
            ->map(fn (string $f) => ['path' => $f, 'name' => basename($f), 'bytes' => (int) $disk->size($f), 'at' => (int) $disk->lastModified($f)])
            ->sortByDesc('at')->values()->all();
    }

    /**
     * Load a backup over the current database (replacing every table it contains).
     *
     * @return array{tables: int, rows: int}
     */
    public function restore(string $path): array
    {
        $disk = $this->storage->disk();
        if (! $disk->exists($path)) {
            throw new RuntimeException("No such backup: {$path}");
        }

        $tmp = tempnam(sys_get_temp_dir(), 'dbrs');
        file_put_contents((string) $tmp, $disk->readStream($path));
        $gz = gzopen((string) $tmp, 'rb');
        if (! $gz) {
            throw new RuntimeException('Could not read the backup.');
        }

        $existing = array_flip($this->tables());
        $seen = [];
        /** @var list<array<string, mixed>> $batch */
        $batch = [];
        $rows = 0;
        $sawEnd = false;

        Schema::disableForeignKeyConstraints();
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA defer_foreign_keys = ON'); // PRAGMA foreign_keys is a no-op inside a transaction
        }

        try {
            // Empty every table first: deleting a parent after its children were loaded would cascade
            // and wipe them. Tables the backup doesn't contain simply end up empty.
            foreach (array_keys($existing) as $table) {
                DB::table($table)->delete();
            }

            $flush = function (string $table) use (&$batch) {
                foreach (array_chunk($batch, 200) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
                $batch = [];
            };
            $current = null;

            while (($line = gzgets($gz)) !== false) {
                $rec = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (isset($rec['meta'])) {
                    continue;
                }
                if (isset($rec['end'])) {
                    $sawEnd = true;

                    continue;
                }

                $table = $rec['t'];
                if (! isset($existing[$table])) {
                    continue; // table no longer exists in this schema
                }
                if ($current !== null && $current !== $table) {
                    $flush($current);
                }
                $current = $table;
                $seen[$table] = true;
                $batch[] = $rec['r'];
                $rows++;
            }
            if ($current !== null) {
                $flush($current);
            }

            if (! $sawEnd) {
                throw new RuntimeException('The backup file is incomplete (no end marker); the restore may be partial.');
            }
        } finally {
            Schema::enableForeignKeyConstraints();
            gzclose($gz);
            @unlink((string) $tmp);
        }

        return ['tables' => count($seen), 'rows' => $rows];
    }

    /** @return list<string> */
    public function tables(): array
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $t) => in_array($t, self::SKIP, true) || $t === 'migrations' || str_starts_with($t, 'sqlite_'))
            ->values()->all();
    }

    private function prune(int $keep): void
    {
        foreach (array_slice($this->list(), max(1, $keep)) as $old) {
            $this->storage->disk()->delete($old['path']);
        }
    }
}
