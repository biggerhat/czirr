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
