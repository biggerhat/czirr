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
