<?php

test('a person can pick a simple menu and their own bottom tabs', function () {
    $user = createAdminUser();

    $this->actingAs($user)->putJson('/settings/navigation', ['simple' => true, 'tabs' => ['/calendar', '/gallery']])->assertNoContent();

    expect($user->fresh()->nav_prefs)->toBe(['simple' => true, 'tabs' => ['/calendar', '/gallery']]);
    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p
        ->where('navPrefs.simple', true)->where('navPrefs.tabs', ['/calendar', '/gallery']));
});

test('navigation choices are validated', function () {
    $user = createAdminUser();

    $this->actingAs($user)->putJson('/settings/navigation', ['simple' => true, 'tabs' => ['/admin/health']])->assertUnprocessable();
    $this->actingAs($user)->putJson('/settings/navigation', ['simple' => false, 'tabs' => ['/calendar', '/lists', '/chores', '/gallery', '/pets']])->assertUnprocessable();
    $this->actingAs($user)->putJson('/settings/navigation', ['simple' => false, 'tabs' => ['/lists', '/lists']])->assertUnprocessable();
    $this->actingAs($user)->putJson('/settings/navigation', ['tabs' => []])->assertUnprocessable();
});

test('with nothing saved the defaults apply', function () {
    $this->actingAs(createAdminUser())->get('/dashboard')->assertInertia(fn ($p) => $p
        ->where('navPrefs.simple', false)->where('navPrefs.tabs', []));
});
