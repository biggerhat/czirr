<?php

use App\Models\BoardPost;
use App\Models\FamilyMember;
use App\Models\User;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Notification;

function boardFamily(): array
{
    $owner = createAdminUser();
    $kid = User::factory()->create();
    $kid->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'role' => 'child', 'linked_user_id' => $kid->id]);

    return [$owner, $kid];
}

test('family members can post and everyone else is notified', function () {
    Notification::fake();
    [$owner, $kid] = boardFamily();
    $owner->updatePushSubscription('https://push.example.com/o', 'k', 'a');

    $this->actingAs($kid)->postJson('/board', ['body' => 'Pizza tonight?'])->assertCreated();

    expect(BoardPost::first())->user_id->toBe($owner->id)->author_id->toBe($kid->id);
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->body, 'Pizza'));
    Notification::assertNotSentTo($kid, PushAlert::class);
});

test('the board only shows the family\'s own posts, pinned first', function () {
    [$owner, $kid] = boardFamily();
    $other = createAdminUser();
    BoardPost::create(['user_id' => $owner->id, 'author_id' => $owner->id, 'body' => 'older pinned', 'is_pinned' => true, 'created_at' => now()->subDay()]);
    BoardPost::create(['user_id' => $owner->id, 'author_id' => $kid->id, 'body' => 'newer']);
    BoardPost::create(['user_id' => $other->id, 'author_id' => $other->id, 'body' => 'SECRET']);

    $this->actingAs($kid)->get('/board')->assertInertia(fn ($p) => $p
        ->has('posts', 2)
        ->where('posts.0.body', 'older pinned')
        ->where('posts.1.mine', true));
});

test('kids can delete their own posts but not pin or delete others', function () {
    [$owner, $kid] = boardFamily();
    $mine = BoardPost::create(['user_id' => $owner->id, 'author_id' => $kid->id, 'body' => 'mine']);
    $theirs = BoardPost::create(['user_id' => $owner->id, 'author_id' => $owner->id, 'body' => 'theirs']);

    $this->actingAs($kid)->patchJson("/board/{$mine->id}/pin")->assertForbidden();
    $this->actingAs($kid)->deleteJson("/board/{$theirs->id}")->assertForbidden();
    $this->actingAs($kid)->deleteJson("/board/{$mine->id}")->assertNoContent();

    $this->actingAs($owner)->patchJson("/board/{$theirs->id}/pin")->assertOk()->assertJson(['is_pinned' => true]);
    $this->actingAs($owner)->deleteJson("/board/{$theirs->id}")->assertNoContent();
});

test('other families cannot touch a post, and bodies are validated', function () {
    [$owner] = boardFamily();
    $post = BoardPost::create(['user_id' => $owner->id, 'author_id' => $owner->id, 'body' => 'x']);
    $stranger = createAdminUser();

    $this->actingAs($stranger)->patchJson("/board/{$post->id}/pin")->assertForbidden();
    $this->actingAs($stranger)->deleteJson("/board/{$post->id}")->assertForbidden();
    $this->actingAs($owner)->postJson('/board', ['body' => ''])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/board', ['body' => str_repeat('a', 10001)])->assertUnprocessable();
});

test('a post can be a poll; everyone votes once and can change or withdraw', function () {
    $owner = createAdminUser();
    $kid = createUserWithRole('child');
    $this->actingAs($owner)->postJson('/board', ['body' => 'Dinner?', 'poll_options' => ['Pizza', 'Tacos', 'Soup']])->assertCreated();
    $post = \App\Models\BoardPost::first();
    expect($post->poll_options)->toBe(['Pizza', 'Tacos', 'Soup']);

    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", ['option' => 1])->assertOk()->assertJsonPath('my_vote', 1)->assertJsonPath('options.1.votes', 1);
    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", ['option' => 2])->assertOk()
        ->assertJsonPath('options.1.votes', 0)->assertJsonPath('options.2.votes', 1)->assertJsonPath('total', 1);
    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", ['option' => null])->assertOk()->assertJsonPath('total', 0)->assertJsonPath('my_vote', null);

    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", ['option' => 3])->assertUnprocessable();
    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", [])->assertUnprocessable();
    expect(\App\Models\BoardPollVote::count())->toBe(0);
});

test('polls need two to six distinct options, and plain posts cannot be voted on', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->postJson('/board', ['body' => 'x', 'poll_options' => ['Only one']])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/board', ['body' => 'x', 'poll_options' => ['A', 'A']])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/board', ['body' => 'x', 'poll_options' => range(1, 7)])->assertUnprocessable();

    $this->actingAs($owner)->postJson('/board', ['body' => 'plain'])->assertCreated();
    $this->actingAs($owner)->postJson('/board/'.\App\Models\BoardPost::first()->id.'/vote', ['option' => 0])->assertNotFound();
});

test('the board shows tallies and who voted, and other families cannot vote', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $this->actingAs($owner)->postJson('/board', ['body' => 'Movie?', 'poll_options' => ['Yes', 'No']]);
    $post = \App\Models\BoardPost::first();
    $this->actingAs($owner)->postJson("/board/{$post->id}/vote", ['option' => 0]);

    $this->actingAs($other)->postJson("/board/{$post->id}/vote", ['option' => 0])->assertForbidden();
    $this->actingAs($owner)->get('/board')->assertInertia(fn ($p) => $p
        ->where('posts.0.poll.total', 1)->where('posts.0.poll.my_vote', 0)->where('posts.0.poll.options.0.voters.0', $owner->name));
});
