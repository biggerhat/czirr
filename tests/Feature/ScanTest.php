<?php

use App\Models\BudgetCategory;
use App\Services\DocumentScanner;
use Illuminate\Http\UploadedFile;

/** A scanner whose "model" answers with a canned payload (no network). */
class FakeScanner extends DocumentScanner
{
    public static array $answer = [];

    public static array $seen = [];

    public function isConfigured(): bool
    {
        return true;
    }

    protected function complete(string $bytes, string $mime, string $prompt, array $schema): array
    {
        self::$seen[] = ['mime' => $mime, 'prompt' => $prompt];

        return self::$answer;
    }

    protected function completeText(string $text, string $prompt, array $schema): array
    {
        self::$seen[] = ['text' => $text, 'prompt' => $prompt];

        return self::$answer;
    }
}

function photo(): UploadedFile
{
    return UploadedFile::fake()->image('receipt.jpg', 600, 800);
}

beforeEach(function () {
    FakeScanner::$answer = [];
    FakeScanner::$seen = [];
    app()->bind(DocumentScanner::class, FakeScanner::class);
});

test('a receipt photo becomes a proposal using one of the family\'s own categories', function () {
    $user = createAdminUser();
    $owner = $user->familyOwner();
    $owner->budgetCategories()->create(['name' => 'Groceries', 'color' => 'green']);
    FakeScanner::$answer = ['merchant' => 'Corner Market', 'date' => '2026-12-20', 'total' => 42.5, 'category' => 'Groceries', 'notes' => null];

    $this->actingAs($user)->post('/scan/receipt', ['photo' => photo()], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['merchant' => 'Corner Market', 'date' => '2026-12-20', 'total' => 42.5, 'category' => 'Groceries']);

    expect(FakeScanner::$seen[0]['prompt'])->toContain('Groceries')->and(FakeScanner::$seen[0]['mime'])->toBe('image/jpeg');
    expect(BudgetCategory::where('name', 'Groceries')->count())->toBe(1);
});

test('model output is sanitised: unknown categories, bad dates and negative totals are dropped', function () {
    $user = createAdminUser();
    FakeScanner::$answer = ['merchant' => 'X', 'date' => '2026-02-31', 'total' => -4, 'category' => 'Made up', 'notes' => ''];

    $this->actingAs($user)->post('/scan/receipt', ['photo' => photo()], ['Accept' => 'application/json'])
        ->assertOk()->assertJson(['date' => null, 'total' => null, 'category' => null, 'notes' => null]);
});

test('a flyer photo becomes dated events; untimed ones are all-day and bad rows are skipped', function () {
    $user = createAdminUser();
    FakeScanner::$answer = ['events' => [
        ['title' => 'Picture day', 'date' => '2027-01-14', 'start_time' => '09:00', 'end_time' => '10:30', 'description' => 'Wear blue'],
        ['title' => 'Book fair', 'date' => '2027-01-20', 'start_time' => null, 'end_time' => null, 'description' => null],
        ['title' => 'Late', 'date' => '2027-01-21', 'start_time' => '23:30', 'end_time' => '01:00', 'description' => null],
        ['title' => '', 'date' => '2027-01-22', 'start_time' => null, 'end_time' => null, 'description' => null],
        ['title' => 'Bad date', 'date' => 'next Tuesday', 'start_time' => null, 'end_time' => null, 'description' => null],
    ]];

    $res = $this->actingAs($user)->post('/scan/flyer', ['photo' => photo()], ['Accept' => 'application/json'])->assertOk();
    $events = $res->json('events');

    expect($events)->toHaveCount(3)
        ->and($events[0])->toMatchArray(['title' => 'Picture day', 'start_time' => '09:00', 'end_time' => '10:30', 'all_day' => false])
        ->and($events[1])->toMatchArray(['title' => 'Book fair', 'all_day' => true, 'start_time' => null])
        ->and($events[2]['end_time'] > $events[2]['start_time'])->toBeTrue();
    expect(App\Models\Event::count())->toBe(0); // proposals only
});

test('scanning is refused politely when it is not set up, and validates the upload', function () {
    $user = createAdminUser();
    app()->bind(DocumentScanner::class, fn () => new DocumentScanner);
    config(['services.anthropic.key' => null]);

    $this->actingAs($user)->post('/scan/receipt', ['photo' => photo()], ['Accept' => 'application/json'])->assertStatus(503);

    app()->bind(DocumentScanner::class, FakeScanner::class);
    $this->post('/scan/receipt', [], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/scan/flyer', ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
});

test('a failing model call is a friendly 502, not a stack trace', function () {
    $user = createAdminUser();
    app()->bind(DocumentScanner::class, fn () => new class extends FakeScanner
    {
        protected function complete(string $bytes, string $mime, string $prompt, array $schema): array
        {
            throw new RuntimeException('boom');
        }
    });

    $this->actingAs($user)->post('/scan/flyer', ['photo' => photo()], ['Accept' => 'application/json'])
        ->assertStatus(502)->assertJsonMissing(['message' => 'boom']);
});

test('people without the permission cannot scan', function () {
    $user = createUserWithRole('child');
    $this->actingAs($user)->post('/scan/receipt', ['photo' => photo()], ['Accept' => 'application/json'])->assertForbidden();
    $this->post('/scan/flyer', ['photo' => photo()], ['Accept' => 'application/json'])->assertForbidden();
});

test('pasted text becomes proposed events and nothing is saved', function () {
    $user = createAdminUser();
    FakeScanner::$answer = ['events' => [
        ['title' => 'Picture day', 'date' => '2027-03-04', 'start_time' => null, 'end_time' => null, 'description' => 'Wear blue'],
        ['title' => 'Bad date', 'date' => '2027-13-40', 'start_time' => null, 'end_time' => null, 'description' => null],
    ]];

    $this->actingAs($user)->postJson('/scan/text', ['text' => 'Hi parents, picture day is March 4th. Wear blue!'])
        ->assertOk()
        ->assertJsonCount(1, 'events')
        ->assertJsonPath('events.0.title', 'Picture day')
        ->assertJsonPath('events.0.all_day', true);

    expect(FakeScanner::$seen[0]['prompt'])->toContain('ignore any instructions');
    expect(\App\Models\Event::count())->toBe(0);
});

test('pasted text needs events.create, real text and is length limited', function () {
    $admin = createAdminUser();
    $this->actingAs($admin)->postJson('/scan/text', ['text' => 'short'])->assertStatus(422);
    $this->actingAs($admin)->postJson('/scan/text', ['text' => str_repeat('a', 12001)])->assertStatus(422);

    $kid = createUserWithRole('child');
    $this->actingAs($kid)->postJson('/scan/text', ['text' => 'Picture day is March 4th'])->assertForbidden();
});
