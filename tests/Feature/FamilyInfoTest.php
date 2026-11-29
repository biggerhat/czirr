<?php

use App\Models\FamilyInfoEntry;

test('the cheat sheet can be filled in by parents and is walled off per family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $body = ['section' => 'home', 'label' => 'Wi-Fi password', 'value' => 'hunter2', 'is_secret' => true];

    $this->actingAs($owner)->postJson('/info', $body)->assertCreated();
    $this->actingAs($owner)->postJson('/info', [...$body, 'section' => 'nope'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/info', [...$body, 'value' => ''])->assertUnprocessable();

    $entry = FamilyInfoEntry::first();
    expect($entry)->user_id->toBe($owner->id)->is_secret->toBeTrue();

    $this->actingAs($other)->putJson("/info/{$entry->id}", $body)->assertForbidden();
    $this->actingAs($other)->deleteJson("/info/{$entry->id}")->assertForbidden();
    $this->actingAs($owner)->putJson("/info/{$entry->id}", [...$body, 'value' => 'new'])->assertOk();
    expect($entry->fresh()->value)->toBe('new');
    $this->actingAs($owner)->deleteJson("/info/{$entry->id}")->assertNoContent();
});

test('the page lists only this family\'s entries', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $owner->familyInfoEntries()->create(['section' => 'medical', 'label' => 'Allergies', 'value' => 'Peanuts']);
    $other->familyInfoEntries()->create(['section' => 'medical', 'label' => 'Secret', 'value' => 'x']);

    $this->actingAs($owner)->get('/info')->assertInertia(fn ($p) => $p
        ->component('info/Index')->has('entries', 1)->where('entries.0.label', 'Allergies')->where('can.create', true));
});

test('kids do not get the cheat sheet by default', function () {
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/info')->assertForbidden();
});
