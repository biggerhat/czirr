<?php

use App\Models\FamilyMember;
use App\Models\Memory;
use Illuminate\Support\Carbon;

beforeEach(fn () => Carbon::setTestNow('2026-06-15 12:00:00'));
afterEach(fn () => Carbon::setTestNow());

function memoryKid($owner, array $attrs = []): FamilyMember
{
    return FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null, 'birthdate' => '2022-04-01', ...$attrs]);
}

test('a quote records who said it and how old they were', function () {
    $admin = createAdminUser();
    $kid = memoryKid($admin);

    $this->actingAs($admin)->postJson('/memories', [
        'kind' => 'quote', 'body' => 'The moon is following our car.', 'happened_on' => '2026-06-10', 'family_member_id' => $kid->id,
    ])->assertCreated()->assertJsonPath('age', '4y 2m')->assertJsonPath('speaker.name', 'Sam');

    $memory = Memory::first();
    expect($memory->user_id)->toBe($admin->id)->and($memory->author_id)->toBe($admin->id);
});

test('ages read naturally for babies', function () {
    $admin = createAdminUser();
    $baby = memoryKid($admin, ['birthdate' => '2025-11-20']);

    $this->actingAs($admin)->postJson('/memories', [
        'kind' => 'quote', 'body' => 'Dada!', 'happened_on' => '2026-06-15', 'family_member_id' => $baby->id,
    ])->assertCreated()->assertJsonPath('age', '6 months');
});

test('a quote needs a speaker, text and a real date', function () {
    $admin = createAdminUser();

    $this->actingAs($admin)->postJson('/memories', ['kind' => 'quote', 'body' => 'Hi', 'happened_on' => '2026-06-10'])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', ['kind' => 'memory', 'body' => '', 'happened_on' => '2026-06-10'])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', ['kind' => 'nope', 'body' => 'x', 'happened_on' => '2026-06-10'])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', ['kind' => 'memory', 'body' => 'x', 'happened_on' => '2030-01-01'])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', ['kind' => 'memory', 'body' => 'First day at the beach', 'happened_on' => '2026-06-10'])->assertCreated();
});

test('other families\' members cannot be named or tagged', function () {
    $admin = createAdminUser();
    $other = createAdminUser();
    $theirs = memoryKid($other);
    $mine = memoryKid($admin);

    $this->actingAs($admin)->postJson('/memories', ['kind' => 'quote', 'body' => 'x', 'happened_on' => '2026-06-10', 'family_member_id' => $theirs->id])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', ['kind' => 'memory', 'body' => 'x', 'happened_on' => '2026-06-10', 'people' => [$mine->id, $theirs->id]])->assertUnprocessable();
});

test('the timeline filters by person, kind, year and search', function () {
    $admin = createAdminUser();
    $sam = memoryKid($admin);
    $mia = memoryKid($admin, ['name' => 'Mia']);
    $owner = $admin->familyOwner();
    $owner->memories()->create(['kind' => 'quote', 'body' => 'Pizza is a circle sandwich', 'happened_on' => '2026-05-01', 'family_member_id' => $sam->id]);
    $owner->memories()->create(['kind' => 'milestone', 'body' => 'Lost a tooth', 'happened_on' => '2025-03-01', 'family_member_id' => $mia->id]);
    $tagged = $owner->memories()->create(['kind' => 'memory', 'body' => 'Beach day', 'happened_on' => '2025-07-04']);
    $tagged->people()->sync([$sam->id]);

    $count = function (string $qs) use ($admin) {
        $total = null;
        $this->actingAs($admin)->get('/memories'.$qs)->assertInertia(function ($page) use (&$total) {
            $total = $page->toArray()['props']['total'];
        });

        return $total;
    };

    expect($count(''))->toBe(3)
        ->and($count("?member={$sam->id}"))->toBe(2) // said it, or was in it
        ->and($count('?kind=milestone'))->toBe(1)
        ->and($count('?year=2025'))->toBe(2)
        ->and($count('?q=pizza'))->toBe(1)
        ->and($count('?q=%25'))->toBe(0); // LIKE wildcards are escaped
});

test('kids can read and add but not edit or delete', function () {
    $child = createUserWithRole('child');
    $memory = $child->familyOwner()->memories()->create(['kind' => 'memory', 'body' => 'Old one', 'happened_on' => '2026-01-01']);

    $this->actingAs($child)->get('/memories')->assertOk()->assertInertia(fn ($p) => $p
        ->component('memories/Index')->where('can.create', true)->where('can.edit', false));
    $this->actingAs($child)->postJson('/memories', ['kind' => 'memory', 'body' => 'Mine', 'happened_on' => '2026-06-01'])->assertCreated();
    $this->actingAs($child)->putJson("/memories/{$memory->id}", ['kind' => 'memory', 'body' => 'Changed', 'happened_on' => '2026-01-01'])->assertForbidden();
    $this->actingAs($child)->deleteJson("/memories/{$memory->id}")->assertForbidden();
});

test('parents edit entries and re-tag people, and deleting works', function () {
    $admin = createAdminUser();
    $sam = memoryKid($admin);
    $memory = $admin->familyOwner()->memories()->create(['kind' => 'memory', 'body' => 'Beach', 'happened_on' => '2026-06-01']);

    $this->actingAs($admin)->putJson("/memories/{$memory->id}", [
        'kind' => 'milestone', 'title' => 'First swim', 'body' => 'Beach', 'happened_on' => '2026-06-01', 'people' => [$sam->id],
    ])->assertOk()->assertJsonPath('kind', 'milestone')->assertJsonPath('people.0', $sam->id);

    $this->actingAs($admin)->deleteJson("/memories/{$memory->id}")->assertNoContent();
    expect(Memory::count())->toBe(0);
});

test('another family\'s entries are off limits', function () {
    $admin = createAdminUser();
    $other = createAdminUser();
    $theirs = $other->familyOwner()->memories()->create(['kind' => 'memory', 'body' => 'Private', 'happened_on' => '2026-06-01']);

    $this->actingAs($admin)->putJson("/memories/{$theirs->id}", ['kind' => 'memory', 'body' => 'x', 'happened_on' => '2026-06-01'])->assertForbidden();
    $this->actingAs($admin)->deleteJson("/memories/{$theirs->id}")->assertForbidden();
    $this->actingAs($admin)->get('/memories')->assertInertia(fn ($p) => $p->where('total', 0)->has('memories', 0));
});

test('the weekly recap lists the quotes from this week', function () {
    Carbon::setTestNow('2026-06-14 22:00:00'); // a Sunday
    $owner = createAdminUser();
    $sam = memoryKid($owner);
    $o = $owner->familyOwner();
    $o->memories()->create(['kind' => 'quote', 'body' => 'Clouds are sky pillows', 'happened_on' => '2026-06-10', 'family_member_id' => $sam->id]);
    $o->memories()->create(['kind' => 'quote', 'body' => 'Too old', 'happened_on' => '2026-05-01', 'family_member_id' => $sam->id]);
    $o->memories()->create(['kind' => 'memory', 'body' => 'Not a quote', 'happened_on' => '2026-06-10']);

    $recap = app(App\Services\WeeklyRecapService::class)->build($owner);

    expect($recap['quotes'])->toHaveCount(1)->and($recap['quotes'][0])->toMatchArray(['who' => 'Sam', 'age' => '4y 2m', 'text' => 'Clouds are sky pillows']);
});

test('the dashboard throws back what was said on this day in earlier years', function () {
    $owner = createAdminUser();
    $sam = memoryKid($owner);
    $o = $owner->familyOwner();
    $today = $owner->localNow();
    $o->memories()->create(['kind' => 'quote', 'body' => 'Two years ago today', 'happened_on' => $today->copy()->subYears(2)->toDateString(), 'family_member_id' => $sam->id]);
    $o->memories()->create(['kind' => 'quote', 'body' => 'Today itself', 'happened_on' => $today->toDateString(), 'family_member_id' => $sam->id]);
    $o->memories()->create(['kind' => 'quote', 'body' => 'Another day', 'happened_on' => $today->copy()->subYear()->addDays(3)->toDateString(), 'family_member_id' => $sam->id]);

    $this->actingAs($owner)->get('/dashboard')->assertInertia(fn ($p) => $p
        ->missing('memoryThrowbacks')
        ->loadDeferredProps(fn ($p) => $p->has('memoryThrowbacks', 1)->where('memoryThrowbacks.0.body', 'Two years ago today')->where('memoryThrowbacks.0.years_ago', 2)));
});

function galleryItem($owner, string $status = 'ready'): App\Models\MediaItem
{
    $m = new App\Models\MediaItem;
    $m->forceFill([
        'user_id' => $owner->id, 'type' => 'image', 'status' => $status, 'path' => 'gallery/x.jpg', 'thumb_path' => 'gallery/x-t.jpg',
        'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'uploaded_by' => $owner->id,
    ])->save();

    return $m;
}

test('gallery photos can be attached to an entry and are returned with signed urls', function () {
    $admin = createAdminUser();
    $a = galleryItem($admin);
    $b = galleryItem($admin);

    $res = $this->actingAs($admin)->postJson('/memories', [
        'kind' => 'milestone', 'title' => 'First steps', 'body' => 'Walked to the couch', 'happened_on' => '2026-06-10', 'photos' => [$a->id, $b->id],
    ])->assertCreated();
    expect($res->json('photos'))->toHaveCount(2)->and($res->json('photos.0.thumb_url'))->not->toBeNull();

    $id = $res->json('id');
    // Updating without the key leaves them alone; sending a shorter list detaches.
    $this->actingAs($admin)->putJson("/memories/{$id}", ['kind' => 'milestone', 'body' => 'Walked', 'happened_on' => '2026-06-10'])->assertOk()->assertJsonCount(2, 'photos');
    $this->actingAs($admin)->putJson("/memories/{$id}", ['kind' => 'milestone', 'body' => 'Walked', 'happened_on' => '2026-06-10', 'photos' => [$a->id]])->assertOk()->assertJsonCount(1, 'photos');

    $this->actingAs($admin)->get('/memories')->assertInertia(fn ($p) => $p->where('canPickPhotos', true)->has('memories.0.photos', 1));
});

test('only your own finished gallery items can be attached', function () {
    $admin = createAdminUser();
    $other = createAdminUser();
    $ok = ['kind' => 'memory', 'body' => 'x', 'happened_on' => '2026-06-10'];

    $this->actingAs($admin)->postJson('/memories', [...$ok, 'photos' => [galleryItem($other)->id]])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', [...$ok, 'photos' => [galleryItem($admin, 'pending')->id]])->assertUnprocessable();
    $this->actingAs($admin)->postJson('/memories', [...$ok, 'photos' => range(1, 13)])->assertUnprocessable();
});

test('deleting a gallery item detaches it and leaves the entry', function () {
    $admin = createAdminUser();
    $item = galleryItem($admin);
    $m = $admin->familyOwner()->memories()->create(['kind' => 'memory', 'body' => 'x', 'happened_on' => '2026-06-10']);
    $m->photos()->attach($item->id);

    $item->delete();

    expect($m->refresh()->photos)->toHaveCount(0)->and(App\Models\Memory::count())->toBe(1);
});
