<?php

use Illuminate\Support\Facades\Cache;

function checkStatus($page, string $key): string
{
    return collect($page['props']['checks'])->firstWhere('key', $key)['status'];
}

test('health page is for admins only', function () {
    $this->actingAs(createUserWithRole('parent'))->get('/admin/health')->assertForbidden();
    $this->actingAs(createUserWithRole('child'))->get('/admin/health')->assertForbidden();
    $this->actingAs(createAdminUser())->get('/admin/health')->assertOk();
});

test('it flags a missing scheduler heartbeat and an absent backup, then clears them', function () {
    $admin = createAdminUser();

    $res = $this->actingAs($admin)->get('/admin/health');
    $checks = collect($res->viewData('page')['props']['checks'])->keyBy('key');
    expect($checks['scheduler']['status'])->toBe('fail')->and($checks['backup']['status'])->toBe('fail');

    Cache::put('scheduler:heartbeat', now()->timestamp);
    $this->actingAs($admin)->postJson('/admin/health/backup')->assertOk();

    $checks = collect($this->actingAs($admin)->get('/admin/health')->viewData('page')['props']['checks'])->keyBy('key');
    expect($checks['scheduler']['status'])->toBe('ok')->and($checks['backup']['status'])->toBe('ok');
});

test('a stale heartbeat is a problem', function () {
    Cache::put('scheduler:heartbeat', now()->subMinutes(30)->timestamp);
    $checks = collect($this->actingAs(createAdminUser())->get('/admin/health')->viewData('page')['props']['checks'])->keyBy('key');
    expect($checks['scheduler']['status'])->toBe('fail');
});

test('the scheduler runs the nightly backup', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('db:backup')->assertSuccessful();
});

test('a backup can be read back and compared with the live data without changing anything', function () {
    $admin = createAdminUser();
    $this->actingAs($admin)->postJson('/admin/health/backup/verify')->assertNotFound(); // nothing yet
    $this->actingAs($admin)->postJson('/admin/health/backup')->assertOk();
    $users = \App\Models\User::count();

    $r = $this->actingAs($admin)->postJson('/admin/health/backup/verify')->assertOk()->assertJson(['ok' => true, 'problems' => []]);
    expect($r->json('rows'))->toBeGreaterThan(0)->and($r->json('tables'))->toBeGreaterThan(5)->and(\App\Models\User::count())->toBe($users);
    $name = $r->json('name');
    $this->actingAs($admin)->postJson('/admin/health/backup/verify', ['name' => $name])->assertOk()->assertJson(['name' => $name]);
    $this->actingAs($admin)->postJson('/admin/health/backup/verify', ['name' => '../../.env'])->assertUnprocessable();
    $this->actingAs(createUserWithRole('parent'))->postJson('/admin/health/backup/verify')->assertForbidden();
});

test('a truncated or damaged backup is reported, not trusted', function () {
    $admin = createAdminUser();
    $svc = app(\App\Services\DatabaseBackup::class);
    $disk = app(\App\Services\GalleryStorage::class)->disk();

    $good = $svc->run()['path'];
    $raw = gzdecode($disk->get($good));
    $cut = preg_replace('/\n\{"end".*$/s', "\n", $raw); // no end marker
    $disk->put('backups/backup-20200101-000000.jsonl.gz', gzencode($cut));
    $bad = $svc->verify('backups/backup-20200101-000000.jsonl.gz');
    expect($bad['ok'])->toBeFalse()->and(implode(' ', $bad['problems']))->toContain('end marker');

    $disk->put('backups/backup-20200102-000000.jsonl.gz', gzencode("{\"meta\":{}}\nnot json\n"));
    expect($svc->verify('backups/backup-20200102-000000.jsonl.gz')['ok'])->toBeFalse();

    $disk->put('backups/backup-20200103-000000.jsonl.gz', 'not a gzip at all');
    expect($svc->verify('backups/backup-20200103-000000.jsonl.gz')['ok'])->toBeFalse();
    expect($svc->verify('../etc/passwd')['ok'])->toBeFalse();
});

test('the nightly backup reads itself back and the health page says so', function () {
    Cache::put('scheduler:heartbeat', now()->timestamp);
    $this->artisan('db:backup')->assertSuccessful();
    expect(Cache::get('backup:verified')['ok'])->toBeTrue();

    $checks = collect($this->actingAs(createAdminUser())->get('/admin/health')->viewData('page')['props']['checks'])->keyBy('key');
    expect($checks['backup']['status'])->toBe('ok')->and($checks['backup']['detail'])->toContain('Read back and checked');
});
