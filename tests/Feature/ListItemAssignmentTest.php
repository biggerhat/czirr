<?php

use App\Models\FamilyList;
use App\Models\FamilyMember;
use App\Notifications\PushAlert;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Carbon::setTestNow('2026-06-10 09:10:00'));
afterEach(fn () => Carbon::setTestNow());

function todoList($owner): FamilyList
{
    return $owner->familyLists()->create(['name' => 'Honey-do', 'type' => 'todo', 'visibility' => 'everyone']);
}

test('items can be assigned and given a due date, and a rename leaves them alone', function () {
    $owner = createAdminUser();
    $list = todoList($owner);
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id]);

    $res = $this->actingAs($owner)->postJson("/lists/{$list->id}/items", [
        'name' => 'Fix the gate', 'assigned_member_id' => $kid->id, 'due_on' => '2026-06-12',
    ])->assertCreated()->assertJsonPath('assigned_member_id', $kid->id)->assertJsonPath('due_on', '2026-06-12');

    $id = $res->json('id');
    $this->actingAs($owner)->putJson("/list-items/{$id}", ['name' => 'Fix the back gate'])->assertOk();
    $this->actingAs($owner)->putJson("/list-items/{$id}", ['name' => 'x', 'assigned_member_id' => null, 'due_on' => null])->assertOk()
        ->assertJsonPath('assigned_member_id', null)->assertJsonPath('due_on', null);
});

test('you cannot assign to another family\'s member', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);

    $this->actingAs($owner)->postJson('/lists/'.todoList($owner)->id.'/items', ['name' => 'a', 'assigned_member_id' => $theirs->id])
        ->assertUnprocessable();
});

test('people are reminded once a day about their own due items', function () {
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC'])->save();
    $me = FamilyMember::where('linked_user_id', $owner->id)->first();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $list = todoList($owner);

    $list->items()->create(['name' => 'Overdue thing', 'assigned_member_id' => $me->id, 'due_on' => '2026-06-08', 'position' => 0]);
    $list->items()->create(['name' => 'Later', 'assigned_member_id' => $me->id, 'due_on' => '2026-06-20', 'position' => 1]);
    $list->items()->create(['name' => 'Not mine', 'assigned_member_id' => $kid->id, 'due_on' => '2026-06-08', 'position' => 2]);
    $done = $list->items()->create(['name' => 'Done', 'assigned_member_id' => $me->id, 'due_on' => '2026-06-08', 'position' => 3]);
    $done->update(['is_completed' => true]);

    $this->artisan('lists:remind')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === '1 task due' && $n->body === 'Overdue thing');

    $this->artisan('lists:remind')->assertSuccessful();
    Notification::assertSentToTimes($owner, PushAlert::class, 1);
});
