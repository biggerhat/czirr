<?php

use App\Models\FamilyMember;
use App\Models\GiftIdea;
use App\Services\HeadsUp;
use Carbon\Carbon;

test('gifts are parents only: kids cannot even open the page', function () {
    $owner = createAdminUser();
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/gifts')->assertForbidden();
    $this->actingAs($kid)->postJson('/gifts', ['recipient_name' => 'Mom', 'title' => 'Scarf'])->assertForbidden();
    $this->actingAs($owner)->get('/gifts')->assertOk();
});

test('a gift can be for a family member or a typed name, with a price and a safe link', function () {
    $owner = createAdminUser();
    $sam = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    $this->actingAs($owner)->postJson('/gifts', ['family_member_id' => $sam->id, 'recipient_name' => 'ignored', 'title' => 'LEGO', 'price' => '24.99', 'url' => 'https://example.com/lego'])->assertCreated();
    $this->actingAs($owner)->postJson('/gifts', ['recipient_name' => 'Grandma', 'title' => 'Scarf'])->assertCreated();
    $this->actingAs($owner)->postJson('/gifts', ['title' => 'Nobody'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/gifts', ['recipient_name' => 'X', 'title' => 'Bad link', 'url' => 'javascript:alert(1)'])->assertUnprocessable();

    $lego = GiftIdea::where('title', 'LEGO')->first();
    expect($lego->price_cents)->toBe(2499)->and($lego->recipient_name)->toBeNull();
    $this->actingAs($owner)->get('/gifts')->assertInertia(fn ($p) => $p->has('gifts', 2)->where('gifts.0.price', fn ($v) => $v === 24.99 || $v === null));
});

test('a birthday gift for a member defaults to their next birthday', function () {
    Carbon::setTestNow('2027-03-03 12:00:00');
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $sam = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null, 'birthdate' => '2015-03-20']);
    $this->actingAs($owner)->postJson('/gifts', ['family_member_id' => $sam->id, 'title' => 'Bike', 'occasion' => 'Birthday'])->assertCreated();
    expect(GiftIdea::first()->occasion_on->toDateString())->toBe('2027-03-20');

    $this->actingAs($owner)->get('/gifts')->assertInertia(fn ($p) => $p->where('birthdays.0.days', 17));
    Carbon::setTestNow();
});

test('status moves along and given gifts can be hidden; other families are shut out', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $gift = $owner->giftIdeas()->create(['recipient_name' => 'Mom', 'title' => 'Scarf']);

    $this->actingAs($owner)->patchJson("/gifts/{$gift->id}/status", ['status' => 'wrapped'])->assertNoContent();
    $this->actingAs($owner)->patchJson("/gifts/{$gift->id}/status", ['status' => 'lost'])->assertUnprocessable();
    expect($gift->fresh()->status)->toBe('wrapped');

    $this->actingAs($other)->patchJson("/gifts/{$gift->id}/status", ['status' => 'given'])->assertForbidden();
    $this->actingAs($other)->deleteJson("/gifts/{$gift->id}")->assertForbidden();
    $this->actingAs($other)->putJson("/gifts/{$gift->id}", ['recipient_name' => 'x', 'title' => 'x'])->assertForbidden();
    $this->actingAs($other)->get('/gifts')->assertInertia(fn ($p) => $p->has('gifts', 0));
    $this->actingAs($owner)->deleteJson("/gifts/{$gift->id}")->assertNoContent();
});

test('heads up warns about a gift that is not bought yet and is close', function () {
    Carbon::setTestNow('2027-03-03 12:00:00');
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $owner->giftIdeas()->create(['recipient_name' => 'Mom', 'title' => 'Scarf', 'occasion_on' => '2027-03-08']);
    $owner->giftIdeas()->create(['recipient_name' => 'Dad', 'title' => 'Far away', 'occasion_on' => '2027-09-01']);
    $bought = $owner->giftIdeas()->create(['recipient_name' => 'Sis', 'title' => 'Done', 'occasion_on' => '2027-03-05']);
    $bought->update(['status' => 'bought']);

    $item = collect(app(HeadsUp::class)->for($owner))->firstWhere('key', 'gift-soon');
    expect($item['text'])->toContain('Mom')->and($item['text'])->toContain('5 days');
    Carbon::setTestNow();
});

test('gifts show in search for parents only', function () {
    $owner = createAdminUser();
    $owner->giftIdeas()->create(['recipient_name' => 'Mom', 'title' => 'Telescope']);
    $res = $this->actingAs($owner)->getJson('/search?q=telescope')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'gifts')['items'][0]['title'] ?? null)->toBe('Telescope');

    $kid = createUserWithRole('child');
    $res = $this->actingAs($kid)->getJson('/search?q=telescope')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'gifts'))->toBeNull();
});

test('the birthday hint counts to the NEXT birthday, never a negative number', function () {
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'America/Chicago'])->save();
    \Carbon\Carbon::setTestNow('2027-06-10 03:00:00'); // still June 9 in Chicago
    foreach ([['Past', '2015-03-02'], ['Today', '2015-06-09'], ['Soon', '2015-06-20'], ['Leap', '2016-02-29']] as [$n, $b]) {
        \App\Models\FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => $n, 'nickname' => null, 'birthdate' => $b]);
    }
    $this->actingAs($owner)->get('/gifts')->assertInertia(function ($p) {
        $days = collect($p->toArray()['props']['birthdays'])->pluck('days', 'name');
        expect($days['Today'])->toBe(0)->and($days['Soon'])->toBe(11)->and($days->has('Past'))->toBeFalse()
            ->and($days->every(fn ($d) => $d >= 0))->toBeTrue();
    });
    \Carbon\Carbon::setTestNow();
});
