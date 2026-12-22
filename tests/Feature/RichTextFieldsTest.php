<?php

use App\Models\Event;
use App\Models\MaintenanceTask;

test('event descriptions are sanitised and the calendar feed carries them as plain text', function () {
    $user = createAdminUser();
    $event = Event::factory()->create([
        'user_id' => $user->id, 'title' => 'Potluck',
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
        'description' => '<p onclick="x()">Bring <strong>salad</strong></p><ul><li>forks</li><li>plates</li></ul><script>alert(1)</script>',
    ]);

    expect($event->fresh()->description)
        ->toBe('<p>Bring <strong>salad</strong></p><ul><li>forks</li><li>plates</li></ul>');

    $url = $this->actingAs($user)->postJson(route('calendar-feed.regenerate'))->json('url');
    $body = $this->get($url)->assertOk()->getContent();

    expect($body)->toContain('DESCRIPTION:Bring salad')->toContain('• forks')->not->toContain('<strong>')->not->toContain('script');
});

test('plain text descriptions from before the editor still work unchanged', function () {
    $user = createAdminUser();
    $event = Event::factory()->create([
        'user_id' => $user->id, 'description' => "Line one\nLine two <b>",
        'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
    ]);

    expect($event->fresh()->description)->toBe("Line one\nLine two <b>");
});

test('maintenance and contact notes are sanitised too', function () {
    $user = createAdminUser();

    $this->actingAs($user)->postJson('/maintenance', [
        'name' => 'Furnace filter', 'category' => 'home', 'interval_count' => 3, 'interval_unit' => 'months', 'next_due_on' => now()->addMonth()->toDateString(),
        'notes' => '<p>Size <em>16x25</em><img src=x onerror=alert(1)></p>',
    ])->assertSuccessful();
    expect(MaintenanceTask::where('name', 'Furnace filter')->value('notes'))->toBe('<p>Size <em>16x25</em></p>');

    $contact = $user->contacts()->create(['first_name' => 'Pat', 'notes' => '<p>Likes <a href="javascript:x">tea</a></p>']);
    expect($contact->fresh()->notes)->toBe('<p>Likes tea</p>');
});

test('family info, board posts, chore and meal descriptions are sanitised', function () {
    $user = createAdminUser();

    $this->actingAs($user)->postJson('/info', [
        'section' => 'home', 'label' => 'Wi-Fi', 'is_secret' => true,
        'value' => '<p>Pass: <strong>x&lt;y</strong></p><script>alert(1)</script>',
    ])->assertSuccessful();
    expect($user->familyInfoEntries()->first()->value)->toBe('<p>Pass: <strong>x&lt;y</strong></p>');

    $this->actingAs($user)->postJson('/info', ['section' => 'home', 'label' => 'Empty', 'value' => '<p></p>'])
        ->assertUnprocessable()->assertJsonValidationErrors('value');

    $this->actingAs($user)->postJson('/board', ['body' => '<p onclick="x()">Pizza <em>Friday</em></p>'])->assertSuccessful();
    expect(App\Models\BoardPost::first()->body)->toBe('<p>Pizza <em>Friday</em></p>');
    $this->actingAs($user)->postJson('/board', ['body' => '<p><br></p>'])->assertUnprocessable();

    $this->actingAs($user)->postJson('/meal-plan-entries', [
        'date' => now()->toDateString(), 'meal_type' => 'dinner', 'name' => 'Tacos',
        'description' => '<ul><li>shells</li></ul><iframe src="x"></iframe>',
    ])->assertSuccessful();
    expect(App\Models\MealPlanEntry::first()->description)->toBe('<ul><li>shells</li></ul>');

    $chore = $user->chores()->create(['name' => 'Dishes', 'description' => '<ol><li>Rinse</li></ol><style>x{}</style>']);
    expect($chore->fresh()->description)->toBe('<ol><li>Rinse</li></ol>');
});

test('board push alerts and dashboard previews use plain text', function () {
    $user = createAdminUser();
    App\Models\BoardPost::create(['user_id' => $user->id, 'author_id' => $user->id, 'body' => '<p>Pick up <strong>milk</strong></p>']);

    $this->actingAs($user)->get('/dashboard')->assertInertia(fn ($p) => $p->where('latestPost.body', 'Pick up milk'));
});
