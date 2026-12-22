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

test('an entry can point at an existing contact and shows its live details', function () {
    $owner = createAdminUser();
    $contact = $owner->contacts()->create(['first_name' => 'Dr', 'last_name' => 'Patel', 'phone' => '555-0100', 'city' => 'Austin']);

    $this->actingAs($owner)->postJson('/info', ['section' => 'medical', 'label' => 'Pediatrician', 'contact_id' => $contact->id])->assertCreated();

    $entry = FamilyInfoEntry::first();
    expect($entry->contact_id)->toBe($contact->id)->and($entry->value)->toContain('Dr Patel')->toContain('555-0100');

    $contact->update(['phone' => '555-0199']);
    $this->actingAs($owner)->get('/info')->assertInertia(fn ($p) => $p
        ->where('entries.0.contact.phone', '555-0199')->has('contacts', 1)->where('can.contacts', true));

    // Deleting the contact keeps the line, with the text it was linked with.
    $contact->delete();
    expect($entry->fresh()->contact_id)->toBeNull()->and($entry->fresh()->value)->toContain('555-0100');
});

test('linking needs a real, same-family contact; typed entries still need details', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $theirs = $other->contacts()->create(['first_name' => 'Not', 'last_name' => 'Ours']);

    $this->actingAs($owner)->postJson('/info', ['section' => 'home', 'label' => 'X', 'contact_id' => $theirs->id])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/info', ['section' => 'home', 'label' => 'X'])->assertUnprocessable();
});

test('a typed entry can be saved as a new contact and is linked to it', function () {
    $owner = createAdminUser();
    $entry = $owner->familyInfoEntries()->create(['section' => 'emergency', 'label' => 'Grandma', 'value' => '555-0111']);

    $this->actingAs($owner)->postJson("/info/{$entry->id}/contact", ['first_name' => 'Grandma', 'phone' => '555-0111'])->assertCreated();

    $contact = $owner->contacts()->where('first_name', 'Grandma')->first();
    expect($contact)->not->toBeNull()->and($entry->fresh()->contact_id)->toBe($contact->id);

    $this->actingAs($owner)->postJson("/info/{$entry->id}/contact", ['phone' => '1'])->assertUnprocessable();
});

test('saving as a contact is walled off per family and needs contacts permission', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $entry = $owner->familyInfoEntries()->create(['section' => 'home', 'label' => 'Neighbor', 'value' => '555']);

    $this->actingAs($other)->postJson("/info/{$entry->id}/contact", ['first_name' => 'N'])->assertForbidden();
    expect($other->contacts()->count())->toBe(0);
});
