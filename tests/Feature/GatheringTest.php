<?php

use App\Models\FamilyMember;
use App\Models\Gathering;
use App\Models\User;

function party(User $owner, array $a = []): Gathering
{
    $g = new Gathering(['title' => 'Mia birthday', 'starts_at' => now()->addWeek(), 'potluck' => true, 'host_name' => 'The Czirrs', ...$a]);
    $g->user_id = $owner->id;
    $token = $g->issueToken();
    $g->save();

    return $g->setAttribute('plain', $token);
}

test('a gathering is created in the host timezone and listed', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/New_York'])->save();
    $id = $this->actingAs($owner)->postJson('/gatherings', ['title' => 'BBQ', 'starts_local' => '2027-07-04T17:00', 'potluck' => true])->assertCreated()->json('id');
    expect(Gathering::find($id)->starts_at->toDateTimeString())->toBe('2027-07-04 21:00:00');
    $this->actingAs($owner)->get('/gatherings')->assertOk()->assertInertia(fn ($p) => $p->component('gatherings/Index'));
    $this->actingAs($owner)->get("/gatherings/{$id}")->assertInertia(fn ($p) => $p->where('gathering.starts_local', '2027-07-04T17:00')->where('gathering.potluck', true));
    $this->actingAs($owner)->postJson('/gatherings', ['title' => '', 'starts_local' => 'soon'])->assertUnprocessable();
});

test('the token is only stored hashed and the link can be replaced', function () {
    $owner = createAdminUser();
    $g = party($owner);
    expect($g->rsvp_token_hash)->not->toBe($g->plain)->and($g->token())->toBe($g->plain);
    $old = $g->plain;
    $new = $this->actingAs($owner)->postJson("/gatherings/{$g->id}/link")->assertOk()->json('rsvp_url');
    expect($new)->not->toContain($old);
    $this->get("/rsvp/{$old}")->assertNotFound();
    $this->get($new)->assertOk();
});

test('guests answer through the public link without logging in, and only see what the host shared', function () {
    $owner = createAdminUser();
    $g = party($owner, ['location' => 'The park', 'description' => 'Bring a chair']);
    $g->guests()->create(['name' => 'Secret Neighbour']);

    $this->get("/rsvp/{$g->plain}")->assertOk()->assertInertia(fn ($p) => $p
        ->component('rsvp/Show')->where('party.title', 'Mia birthday')->where('party.host_name', 'The Czirrs')->where('closed', false)->missing('guests'));
    expect(json_encode($this->get("/rsvp/{$g->plain}")->viewData('page')))->not->toContain('Secret Neighbour');

    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Aunt Jo', 'status' => 'yes', 'party_size' => 3, 'new_dish' => 'Potato salad', 'new_dish_category' => 'side'])->assertOk();
    $guest = $g->guests()->where('name', 'Aunt Jo')->first();
    expect($guest->status)->toBe('yes')->and($guest->party_size)->toBe(3)->and($guest->source)->toBe('link')
        ->and($g->dishes()->where('guest_id', $guest->id)->value('name'))->toBe('Potato salad');

    // Same name (any case) updates the same row.
    $this->postJson("/rsvp/{$g->plain}", ['name' => 'aunt jo', 'status' => 'maybe'])->assertOk();
    expect($g->guests()->where('name', 'like', '%jo%')->count())->toBe(1)->and($guest->fresh()->status)->toBe('maybe');
});

test('potluck dishes can be claimed once, and saying no frees them', function () {
    $owner = createAdminUser();
    $g = party($owner);
    $dish = $g->dishes()->create(['name' => 'Salad']);

    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Ann', 'status' => 'yes', 'dish_id' => $dish->id])->assertOk();
    expect($dish->fresh()->isTaken())->toBeTrue();
    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Bob', 'status' => 'yes', 'dish_id' => $dish->id])->assertUnprocessable();

    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Ann', 'status' => 'no'])->assertOk();
    expect($dish->fresh()->isTaken())->toBeFalse();
    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Bob', 'status' => 'yes', 'dish_id' => $dish->id])->assertOk();
});

test('closed, unknown and malformed links', function () {
    $owner = createAdminUser();
    $g = party($owner, ['rsvp_open' => false]);
    $this->get("/rsvp/{$g->plain}")->assertOk()->assertInertia(fn ($p) => $p->where('closed', true));
    $this->postJson("/rsvp/{$g->plain}", ['name' => 'Ann', 'status' => 'yes'])->assertUnprocessable();
    $this->get('/rsvp/'.str_repeat('a', 40))->assertNotFound();
    $this->get('/rsvp/short')->assertNotFound();
    $this->postJson('/rsvp/'.str_repeat('a', 40), ['name' => 'Ann', 'status' => 'yes'])->assertNotFound();
});

test('a guest cannot claim a dish from another gathering', function () {
    $owner = createAdminUser();
    $a = party($owner);
    $b = party($owner, ['title' => 'Other']);
    $dish = $b->dishes()->create(['name' => 'Cake']);
    $this->postJson("/rsvp/{$a->plain}", ['name' => 'Ann', 'status' => 'yes', 'dish_id' => $dish->id])->assertUnprocessable();
    expect($dish->fresh()->isTaken())->toBeFalse();
});

test('host tools are scoped to the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $g = party($owner);
    $guest = $g->guests()->create(['name' => 'Ann']);
    $dish = $g->dishes()->create(['name' => 'Salad']);

    $this->actingAs($other)->get('/gatherings')->assertInertia(fn ($p) => $p->has('upcoming', 0));
    $this->actingAs($other)->get("/gatherings/{$g->id}")->assertForbidden();
    $this->actingAs($other)->postJson("/gatherings/{$g->id}/guests", ['name' => 'x'])->assertForbidden();
    $this->actingAs($other)->putJson("/gatherings/{$g->id}/guests/{$guest->id}", ['status' => 'no'])->assertForbidden();
    $this->actingAs($other)->deleteJson("/gatherings/{$g->id}/dishes/{$dish->id}")->assertForbidden();
    // A guest id from the other family's gathering never resolves under your own gathering.
    $mine = party($other, ['title' => 'Mine']);
    $this->actingAs($other)->putJson("/gatherings/{$mine->id}/guests/{$guest->id}", ['status' => 'no'])->assertNotFound();
    expect($guest->fresh()->status)->toBe('pending');
});

test('hosts manage guests and dishes, and put it on the calendar once', function () {
    $owner = createAdminUser();
    $g = party($owner);
    $gid = $this->actingAs($owner)->postJson("/gatherings/{$g->id}/guests", ['name' => 'Grandma', 'party_size' => 2])->assertCreated()->json('id');
    $this->actingAs($owner)->putJson("/gatherings/{$g->id}/guests/{$gid}", ['status' => 'yes'])->assertNoContent();
    $did = $this->actingAs($owner)->postJson("/gatherings/{$g->id}/dishes", ['name' => 'Pie', 'category' => 'dessert'])->assertCreated()->json('id');
    $this->actingAs($owner)->putJson("/gatherings/{$g->id}/dishes/{$did}", ['brought_by' => 'Grandma'])->assertNoContent();
    $this->actingAs($owner)->get("/gatherings/{$g->id}")->assertInertia(fn ($p) => $p->where('counts.yes', 2)->where('dishes.0.brought_by', 'Grandma'));

    $this->actingAs($owner)->postJson("/gatherings/{$g->id}/calendar")->assertOk();
    $this->actingAs($owner)->postJson("/gatherings/{$g->id}/calendar")->assertOk();
    expect($owner->events()->where('title', 'Mia birthday')->count())->toBe(1);

    $this->actingAs($owner)->deleteJson("/gatherings/{$g->id}/guests/{$gid}")->assertNoContent();
    $this->actingAs($owner)->deleteJson("/gatherings/{$g->id}")->assertNoContent();
    expect(Gathering::count())->toBe(0);
});

test('kids can view gatherings but not create them', function () {
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kid->id]);
    $g = party($owner);
    $this->actingAs($kid)->get("/gatherings/{$g->id}")->assertOk();
    $this->actingAs($kid)->postJson('/gatherings', ['title' => 'x', 'starts_local' => '2027-01-01T10:00'])->assertForbidden();
});

test('gatherings show in search', function () {
    $owner = createAdminUser();
    party($owner, ['title' => 'Summer barbecue']);
    $res = $this->actingAs($owner)->getJson('/search?q=barbecue')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'gatherings')['items'][0]['title'] ?? null)->toBe('Summer barbecue');
});
