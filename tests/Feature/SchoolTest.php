<?php

use App\Models\FamilyMember;
use App\Models\SchoolItem;
use App\Models\User;
use App\Notifications\PushAlert;
use App\Services\HeadsUp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

function schoolFamily(): array
{
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return [$owner, $kid];
}

test('homework and forms are added, listed per family and ticked off by kids', function () {
    [$owner, $kid] = schoolFamily();
    $this->actingAs($owner)->postJson('/school/items', ['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Fractions', 'subject' => 'Math', 'due_on' => '2027-03-05'])->assertCreated();
    $this->actingAs($owner)->postJson('/school/items', ['family_member_id' => $kid->id, 'kind' => 'form', 'title' => 'Field trip slip'])->assertCreated();
    $this->actingAs($owner)->postJson('/school/items', ['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'No date'])->assertUnprocessable();

    $this->actingAs($owner)->get('/school')->assertInertia(fn ($p) => $p->component('school/Index')->has('items', 2)->where('can.edit', true));

    $childUser = createUserWithRole('child');
    $childUser->forceFill([])->save();
    FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Kidlogin', 'linked_user_id' => $childUser->id]);
    $item = SchoolItem::where('title', 'Fractions')->first();

    $this->actingAs($childUser)->postJson("/school/items/{$item->id}/toggle")->assertForbidden(); // different family
});

test('a child in the family can add and tick off but not edit or delete', function () {
    $owner = createAdminUser();
    $kidMember = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $kidMember->update(['linked_user_id' => $kid->id]);

    $this->actingAs($kid)->postJson('/school/items', ['family_member_id' => $kidMember->id, 'kind' => 'assignment', 'title' => 'Essay', 'due_on' => '2027-03-05'])->assertCreated();
    $item = SchoolItem::first();
    expect($item->user_id)->toBe($owner->id);

    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertOk()->assertJson(['done' => true]);
    $this->actingAs($kid)->postJson("/school/items/{$item->id}/toggle")->assertJson(['done' => false]);
    $this->actingAs($kid)->putJson("/school/items/{$item->id}", ['family_member_id' => $kidMember->id, 'kind' => 'assignment', 'title' => 'x', 'due_on' => '2027-03-05'])->assertForbidden();
    $this->actingAs($kid)->deleteJson("/school/items/{$item->id}")->assertForbidden();
    $this->actingAs($kid)->postJson('/school/reading', ['family_member_id' => $kidMember->id, 'title' => 'Matilda', 'read_on' => now()->toDateString(), 'minutes' => 20])->assertCreated();
    $this->actingAs($kid)->get('/school')->assertInertia(fn ($p) => $p->where('can.create', true)->where('can.delete', false));
});

test('another family cannot see, tick off or add to your school list', function () {
    [$owner, $kid] = schoolFamily();
    $item = $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'form', 'title' => 'Slip']);
    $other = createAdminUser();

    $this->actingAs($other)->get('/school')->assertInertia(fn ($p) => $p->has('items', 0));
    $this->actingAs($other)->postJson("/school/items/{$item->id}/toggle")->assertForbidden();
    $this->actingAs($other)->deleteJson("/school/items/{$item->id}")->assertForbidden();
    $this->actingAs($other)->postJson('/school/items', ['family_member_id' => $kid->id, 'kind' => 'form', 'title' => 'x'])->assertUnprocessable();
    $this->actingAs($other)->postJson('/school/reading', ['family_member_id' => $kid->id, 'title' => 'x', 'read_on' => now()->toDateString()])->assertUnprocessable();
});

test('reading minutes add up for the week', function () {
    Carbon::setTestNow('2027-03-03 12:00:00'); // Wednesday
    [$owner, $kid] = schoolFamily();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $owner->readingLogs()->create(['family_member_id' => $kid->id, 'title' => 'A', 'read_on' => '2027-03-01', 'minutes' => 20]);
    $owner->readingLogs()->create(['family_member_id' => $kid->id, 'title' => 'B', 'read_on' => '2027-03-02', 'minutes' => 15]);
    $owner->readingLogs()->create(['family_member_id' => $kid->id, 'title' => 'Old', 'read_on' => '2027-02-20', 'minutes' => 99]);

    $this->actingAs($owner)->get('/school')->assertInertia(fn ($p) => $p->where("week_minutes.{$kid->id}", 35)->has('reading', 3));
    $this->actingAs($owner)->postJson('/school/reading', ['family_member_id' => $kid->id, 'title' => 'Future', 'read_on' => '2027-06-01'])->assertUnprocessable();
    Carbon::setTestNow();
});

test('heads up and the morning reminder cover what is due', function () {
    Carbon::setTestNow('2027-03-03 07:00:00');
    Notification::fake();
    [$owner, $kid] = schoolFamily();
    $owner->forceFill(['timezone' => 'UTC', 'email_verified_at' => now()])->save();
    $owner->pushSubscriptions()->create(['endpoint' => 'https://example.test/push', 'public_key' => 'k', 'auth_token' => 'a', 'content_encoding' => 'aesgcm']);
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Late one', 'due_on' => '2027-03-01']);
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'form', 'title' => 'Tomorrow slip', 'due_on' => '2027-03-04']);
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Far off', 'due_on' => '2027-03-20']);
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Finished', 'due_on' => '2027-03-02'])->forceFill(['done_at' => now()])->save();

    $keys = collect(app(HeadsUp::class)->for($owner))->pluck('key');
    expect($keys)->toContain('school-late')->toContain('school-soon');

    $this->artisan('school:remind')->expectsOutputToContain('Sent 1')->assertSuccessful();
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->body, 'Late one') && str_contains($n->body, 'Tomorrow slip') && ! str_contains($n->body, 'Far off') && ! str_contains($n->body, 'Finished'));

    $this->artisan('school:remind')->assertSuccessful(); // once a day
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Carbon::setTestNow();
});

test('school shows up in search', function () {
    [$owner, $kid] = schoolFamily();
    $owner->schoolItems()->create(['family_member_id' => $kid->id, 'kind' => 'assignment', 'title' => 'Volcano project', 'due_on' => '2027-03-05']);
    $res = $this->actingAs($owner)->getJson('/search?q=volcano')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'school')['items'][0]['title'] ?? null)->toBe('Volcano project');
});
