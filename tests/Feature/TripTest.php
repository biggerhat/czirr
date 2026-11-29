<?php

use App\Models\Event;
use App\Models\FamilyList;
use App\Models\FamilyMember;

function tripBody($owner, array $over = []): array
{
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return ['destination' => 'Lake Tahoe', 'kind' => 'beach', 'start' => '2026-07-10', 'end' => '2026-07-14', 'member_ids' => [$kid->id], ...$over];
}

test('planning a trip builds a to-do list with per-person items due the day before', function () {
    $owner = createAdminUser();
    $body = tripBody($owner);

    $res = $this->actingAs($owner)->postJson('/trips', $body)->assertCreated();
    $list = FamilyList::find($res->json('id'));

    expect($list->name)->toBe('Trip: Lake Tahoe (Jul 10–14)')->and($list->type->value)->toBe('todo')->and($list->user_id)->toBe($owner->id);

    $items = $list->items;
    $socks = $items->firstWhere('name', 'Sam: Socks');
    expect($socks->quantity)->toBe('5')                                  // 4 nights + 1
        ->and($socks->assigned_member_id)->toBe($body['member_ids'][0])
        ->and($socks->due_on->toDateString())->toBe('2026-07-09')
        ->and($items->firstWhere('name', 'Sam: Swimsuit'))->not->toBeNull()   // beach extras
        ->and($items->firstWhere('name', 'Sunscreen')->assigned_member_id)->toBeNull(); // shared item
});

test('every chosen person gets their own items and kinds differ', function () {
    $owner = createAdminUser();
    $a = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ann', 'nickname' => null]);
    $b = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Bo', 'nickname' => null]);

    $id = $this->actingAs($owner)->postJson('/trips', ['destination' => 'Yosemite', 'kind' => 'camping', 'start' => '2026-08-01', 'end' => '2026-08-01', 'member_ids' => [$a->id, $b->id]])->json('id');
    $names = FamilyList::find($id)->items->pluck('name');

    expect($names)->toContain('Ann: Sleeping bag', 'Bo: Sleeping bag', 'Tent', 'Camp stove & fuel')
        ->and($names)->not->toContain('Sunscreen')
        ->and(FamilyList::find($id)->name)->toBe('Trip: Yosemite (Aug 1)');
});

test('a day trip packs one of each', function () {
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $id = $this->actingAs($owner)->postJson('/trips', ['destination' => 'Zoo', 'kind' => 'city', 'start' => '2026-08-01', 'end' => '2026-08-01', 'member_ids' => [$kid->id]])->json('id');

    expect(FamilyList::find($id)->items->firstWhere('name', 'Sam: Socks')->quantity)->toBe('1');
});

test('it can add the trip to the calendar', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->postJson('/trips', tripBody($owner, ['add_to_calendar' => true]))->assertCreated();

    $event = Event::first();
    expect($event->title)->toBe('Trip: Lake Tahoe')->and($event->is_all_day)->toBeTrue()->and($event->user_id)->toBe($owner->id);
    $this->actingAs($owner)->postJson('/trips', tripBody($owner))->assertCreated();
    expect(Event::count())->toBe(1);
});

test('validation and family isolation', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);
    $body = tripBody($owner);

    $this->actingAs($owner)->postJson('/trips', [...$body, 'member_ids' => [$theirs->id]])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/trips', [...$body, 'member_ids' => []])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/trips', [...$body, 'kind' => 'moonbase'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/trips', [...$body, 'end' => '2026-07-01'])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/trips', [...$body, 'end' => '2027-07-01'])->assertUnprocessable();
});
