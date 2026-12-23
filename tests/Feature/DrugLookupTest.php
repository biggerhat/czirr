<?php

use App\Models\FamilyMember;
use App\Notifications\PushAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

function rxnavReply(): array
{
    return ['drugGroup' => ['conceptGroup' => [
        ['tty' => 'SBD', 'conceptProperties' => [['name' => 'ibuprofen 200 MG Oral Tablet [Advil]']]],
        ['tty' => 'SCD', 'conceptProperties' => [
            ['name' => 'ibuprofen 200 MG Oral Tablet'],
            ['name' => 'ibuprofen 400 MG Oral Tablet'],
            ['name' => 'ibuprofen 100 MG/5ML Oral Suspension'],
        ]],
        ['tty' => 'IN', 'conceptProperties' => [['name' => 'ignored']]],
    ]]];
}

function fdaReply(): array
{
    return ['results' => [[
        'recall_number' => 'D-0001-2027', 'report_date' => '20270105', 'classification' => 'Class II',
        'product_description' => 'Ibuprofen tablets 200 mg', 'reason_for_recall' => 'Failed dissolution', 'recalling_firm' => 'Acme Pharma',
    ]]];
}

test('a typed drug name is completed with its strengths, sending only the text', function () {
    Http::fake(['rxnav.nlm.nih.gov/*' => Http::response(rxnavReply())]);
    $owner = createAdminUser();

    $this->actingAs($owner)->getJson('/health/medications/lookup?q=ibup')->assertOk()
        ->assertJsonPath('drugs.0.name', 'Ibuprofen')
        ->assertJsonPath('drugs.0.strengths.0', '200 mg')
        ->assertJsonCount(1, 'drugs');
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://rxnav.nlm.nih.gov/') && $r->hasHeader('User-Agent', 'FamilyApp/1.0') && ! str_contains($r->url(), $owner->email));
});

test('short text asks nothing, an outage is a 503 and is not remembered', function () {
    $owner = createAdminUser();
    $reply = ['body' => 'down', 'status' => 500];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $this->actingAs($owner)->getJson('/health/medications/lookup?q=ib')->assertOk()->assertJson(['drugs' => []]);
    Http::assertNothingSent();

    $this->actingAs($owner)->getJson('/health/medications/lookup?q=ibup')->assertStatus(503);
    $reply = ['body' => rxnavReply(), 'status' => 200];
    $this->actingAs($owner)->getJson('/health/medications/lookup?q=ibup')->assertOk()->assertJsonPath('drugs.0.name', 'Ibuprofen');
});

test('recent FDA recalls alert the parents once, naming only the drug', function () {
    Notification::fake();
    Cache::flush();
    Http::fake(['api.fda.gov/*' => Http::response(fdaReply())]);
    $owner = createAdminUser();
    $owner->pushSubscriptions()->create(['endpoint' => 'https://example.test/x', 'public_key' => 'k', 'auth_token' => 't', 'content_encoding' => 'aesgcm']);
    $member = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $owner->medications()->create(['family_member_id' => $member->id, 'name' => 'Ibuprofen', 'times' => ['08:00'], 'starts_on' => now()->subDay()->toDateString(), 'is_active' => true]);

    $this->artisan('medications:recalls --force')->assertSuccessful();
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => str_contains($n->title, 'Ibuprofen'));
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.fda.gov/') && ! str_contains(urldecode($r->url()), $member->name) && ! str_contains($r->url(), $owner->email));

    // The same recall never alerts twice.
    Notification::fake();
    Cache::forget('fda:'.md5('ibuprofen90'));
    $this->artisan('medications:recalls --force')->assertSuccessful();
    Notification::assertNothingSent();
});

test('no recalls (FDA answers 404) is a real answer, an outage skips the drug', function () {
    Notification::fake();
    Cache::flush();
    $owner = createAdminUser();
    $member = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $owner->medications()->create(['family_member_id' => $member->id, 'name' => 'Ibuprofen', 'times' => ['08:00'], 'starts_on' => now()->subDay()->toDateString(), 'is_active' => true]);

    $reply = ['body' => ['error' => ['code' => 'NOT_FOUND']], 'status' => 404];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $this->artisan('medications:recalls --force')->assertSuccessful();
    Notification::assertNothingSent();
    expect(app(App\Services\DrugLookup::class)->recalls('Ibuprofen'))->toBe([]);

    Cache::flush();
    $reply = ['body' => 'down', 'status' => 500];
    $this->artisan('medications:recalls --force')->assertSuccessful();
    Notification::assertNothingSent();
    expect(fn () => app(App\Services\DrugLookup::class)->recalls('Ibuprofen'))->toThrow(RuntimeException::class);
});
