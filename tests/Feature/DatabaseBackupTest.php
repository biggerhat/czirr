<?php

use App\Models\FamilyMember;
use App\Models\User;
use App\Services\DatabaseBackup;
use Illuminate\Support\Facades\Storage;

test('a backup can be written, listed, pruned and restored', function () {
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'birthdate' => '2016-06-01']);
    $owner->growthMeasurements()->create(['family_member_id' => $kid->id, 'measured_on' => '2026-06-01', 'height_cm' => 130]);

    $this->artisan('db:backup')->assertSuccessful();

    $svc = app(DatabaseBackup::class);
    $list = $svc->list();
    expect($list)->toHaveCount(1)->and($list[0]['bytes'])->toBeGreaterThan(100);
    Storage::disk(config('gallery.disk'))->assertExists($list[0]['path']);

    // Wreck the data, then bring it back.
    FamilyMember::query()->delete();
    $owner->growthMeasurements()->delete();
    User::where('id', '!=', $owner->id)->delete();
    expect(FamilyMember::count())->toBe(0);

    $this->artisan('db:restore', ['--force' => true])->assertSuccessful();

    expect(FamilyMember::where('name', 'Sam')->exists())->toBeTrue()
        ->and($owner->growthMeasurements()->count())->toBe(1)
        ->and(User::find($owner->id)->email)->toBe($owner->email)
        ->and(FamilyMember::where('name', 'Sam')->first()->birthdate->toDateString())->toBe('2016-06-01');
});

test('old backups are pruned', function () {
    createAdminUser();
    $disk = Storage::disk(config('gallery.disk'));
    foreach (['20250101-000000', '20250102-000000', '20250103-000000'] as $i => $stamp) {
        $disk->put("backups/backup-{$stamp}.jsonl.gz", 'x');
        touch($disk->path("backups/backup-{$stamp}.jsonl.gz"), 1_700_000_000 + $i * 100);
    }

    $this->artisan('db:backup', ['--keep' => 2])->assertSuccessful();

    expect($disk->files('backups'))->toHaveCount(2);
});

test('restoring a truncated file is refused with a clear error', function () {
    createAdminUser();
    $disk = Storage::disk(config('gallery.disk'));
    $disk->put('backups/backup-bad.jsonl.gz', gzencode(json_encode(['meta' => []])."\n"));

    $this->artisan('db:restore', ['path' => 'backups/backup-bad.jsonl.gz', '--force' => true])->assertFailed();
    $this->artisan('db:restore', ['path' => 'backups/nope.jsonl.gz', '--force' => true])->assertFailed();
});

test('backups skip sessions, cache and job tables', function () {
    expect(app(DatabaseBackup::class)->tables())->not->toContain('sessions', 'cache', 'jobs', 'migrations')->toContain('users');
});

/** A fingerprint of every table's rows, independent of row order. */
function tableFingerprints(): array
{
    $out = [];
    foreach (app(DatabaseBackup::class)->tables() as $table) {
        $rows = Illuminate\Support\Facades\DB::table($table)->get()
            ->map(fn ($r) => json_encode((array) $r, JSON_THROW_ON_ERROR))->sort()->values()->all();
        $out[$table] = ['count' => count($rows), 'hash' => md5(implode("\n", $rows))];
    }

    return $out;
}

test('restore drill: a fully populated database survives backup → wipe → restore, table by table', function () {
    $this->seed(Database\Seeders\DatabaseSeeder::class);
    $owner = User::where('email', 'test@example.com')->firstOrFail();
    $o = $owner->familyOwner();
    $kid = FamilyMember::where('user_id', $o->id)->first();

    // The newer features, with JSON columns, pivots, dates and child rows.
    $pet = $o->pets()->create(['name' => 'Biscuit', 'species' => 'dog', 'feeding_times' => ['07:30', '18:00']]);
    $m = $o->memories()->create(['kind' => 'quote', 'body' => 'Moon “quote” — émoji 🌙', 'happened_on' => '2026-06-01', 'family_member_id' => $kid->id]);
    $m->people()->sync([$kid->id]);
    $place = $o->places()->create(['name' => 'Maple Park', 'category' => 'park', 'status' => 'been', 'amenities' => ['shade', 'fenced'], 'rating' => 4]);
    $place->visits()->make(['visited_on' => '2026-06-01', 'note' => 'Fun'])->forceFill(['user_id' => $o->id])->save();
    $place->links()->make(['label' => 'Hours', 'url' => 'https://example.com'])->forceFill(['user_id' => $o->id])->save();

    $before = tableFingerprints();
    expect($before['memories']['count'])->toBe(1)->and($before['places']['count'])->toBe(1)
        ->and(collect($before)->sum('count'))->toBeGreaterThan(100);

    $this->artisan('db:backup')->assertSuccessful();

    // Disaster: every row in every table is gone.
    Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
    foreach (array_keys($before) as $table) {
        Illuminate\Support\Facades\DB::table($table)->delete();
    }
    Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
    expect(User::count())->toBe(0);

    $this->artisan('db:restore', ['--force' => true])->assertSuccessful();

    $after = tableFingerprints();
    foreach ($before as $table => $fp) {
        expect($after[$table])->toBe($fp, "table `{$table}` did not survive the restore intact");
    }
    expect(Illuminate\Support\Facades\DB::table('memories')->value('body'))->toBe('Moon “quote” — émoji 🌙');
});

test('only throwaway tables are left out of the backup', function () {
    $all = collect(Illuminate\Support\Facades\Schema::getTables())->pluck('name')
        ->reject(fn ($t) => str_starts_with($t, 'sqlite_'))->all();
    $skipped = array_values(array_diff($all, app(DatabaseBackup::class)->tables()));

    // A new table is backed up by default; if this fails you added a skip — make sure it holds nothing worth keeping.
    expect(array_diff($skipped, ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'sessions']))->toBe([]);
});
