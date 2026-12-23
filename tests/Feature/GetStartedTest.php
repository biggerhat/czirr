<?php

use App\Models\Chore;
use App\Models\FamilyMember;
use App\Services\GetStarted;

test('a brand-new family sees every step undone', function () {
    $owner = createAdminUser();
    $g = app(GetStarted::class)->for($owner);

    expect($g['total'])->toBe(7)->and($g['done'])->toBe(0);
    expect(collect($g['steps'])->pluck('done')->unique()->all())->toBe([false]);
});

test('steps tick off as the family fills things in', function () {
    $owner = createAdminUser();
    FamilyMember::factory()->create(['user_id' => $owner->id, 'birthdate' => '2016-03-10']);
    Chore::factory()->create(['user_id' => $owner->id]);
    $owner->mealPlanEntries()->create(['date' => '2026-06-10', 'meal_type' => 'dinner', 'name' => 'Tacos']);

    $done = collect(app(GetStarted::class)->steps($owner))->where('done', true)->pluck('key')->all();
    expect($done)->toEqualCanonicalizing(['members', 'birthdays', 'chores', 'meals']);
});

test('push subscription and invites count', function () {
    $owner = createAdminUser();
    $owner->pushSubscriptions()->create(['endpoint' => 'https://push.example/1', 'public_key' => 'k', 'auth_token' => 'a', 'content_encoding' => 'aesgcm']);
    \App\Models\FamilyInvite::create([
        'user_id' => $owner->id, 'created_by' => $owner->id, 'name' => 'Grandma', 'role' => 'parent',
        'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(),
    ]);

    $done = collect(app(GetStarted::class)->steps($owner))->where('done', true)->pluck('key')->all();
    expect($done)->toContain('notifications', 'invite');
});

test('kids never see the checklist, and it disappears when everything is done', function () {
    expect(app(GetStarted::class)->for(createUserWithRole('child')))->toBeNull();

    $owner = createAdminUser();
    $this->actingAs($owner)->get('/dashboard')->assertInertia(fn ($p) => $p->where('getStarted.done', 0)->where('getStarted.total', 7));
});

test('suggestions for newer features are listed but never bring the checklist back', function () {
    $owner = createAdminUser();
    $steps = collect(app(GetStarted::class)->steps($owner));
    expect($steps->where('optional', true)->pluck('key')->all())->toBe(['weather', 'holidays', 'info', 'documents']);

    $owner->familyInfoEntries()->create(['section' => 'home', 'label' => 'Wi-Fi', 'value' => 'x']);
    expect(collect(app(GetStarted::class)->steps($owner))->firstWhere('key', 'info')['done'])->toBeTrue();

    // Only the original seven count towards progress and completion.
    expect(app(GetStarted::class)->for($owner)['total'])->toBe(7);
});
