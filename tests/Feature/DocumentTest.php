<?php

use App\Models\FamilyDocument;
use App\Notifications\PushAlert;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function passport(array $over = []): array
{
    return array_merge(['title' => 'Maya passport', 'category' => 'identity', 'notes' => 'No. 12345'], $over);
}

test('parents add a document with a private file, and only the family sees it', function () {
    $user = createAdminUser();
    $other = createAdminUser();

    $res = $this->actingAs($user)->post('/documents', passport(['file' => UploadedFile::fake()->create('p.pdf', 50, 'application/pdf'), 'expires_on' => '2030-05-01']), ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonMissingPath('path')->assertJson(['has_file' => true]);
    $doc = FamilyDocument::find($res->json('id'));

    expect($doc->user_id)->toBe($user->id);
    Storage::disk(config('gallery.disk'))->assertExists($doc->path);

    $this->withSession(['auth.password_confirmed_at' => time()])->get("/documents/{$doc->id}/file")->assertOk();
    $this->actingAs($other)->withSession(['auth.password_confirmed_at' => time()])->get("/documents/{$doc->id}/file")->assertForbidden();
    $this->actingAs($other)->postJson("/documents/{$doc->id}", passport())->assertForbidden();
    $this->actingAs($other)->deleteJson("/documents/{$doc->id}")->assertForbidden();
    $this->actingAs($other)->get('/documents')->assertInertia(fn ($p) => $p->has('documents', 0));
});

test('a document can be notes only, can be edited with a new file, and deleting removes the file', function () {
    $user = createAdminUser();
    $id = $this->actingAs($user)->postJson('/documents', passport())->assertCreated()->json('id');
    expect(FamilyDocument::find($id)->path)->toBeNull();

    $this->post("/documents/{$id}", passport(['title' => 'Renamed', 'file' => UploadedFile::fake()->image('a.jpg')]), ['Accept' => 'application/json'])->assertOk();
    $doc = FamilyDocument::find($id);
    expect($doc->title)->toBe('Renamed')->and($doc->path)->not->toBeNull();
    $first = $doc->path;

    $this->post("/documents/{$id}", passport(['file' => UploadedFile::fake()->image('b.png')]), ['Accept' => 'application/json'])->assertOk();
    Storage::disk(config('gallery.disk'))->assertMissing($first);

    $path = FamilyDocument::find($id)->path;
    $this->deleteJson("/documents/{$id}")->assertNoContent();
    Storage::disk(config('gallery.disk'))->assertMissing($path);
});

test('validation: category, member scope, file type and size', function () {
    $user = createAdminUser();
    $foreign = createAdminUser()->familyOwner()->familyMembers()->first();

    $this->actingAs($user)->postJson('/documents', passport(['category' => 'nope']))->assertStatus(422);
    $this->postJson('/documents', passport(['family_member_id' => $foreign->id]))->assertStatus(422);
    $this->postJson('/documents', passport(['file' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')]))->assertStatus(422);
    $this->postJson('/documents', passport(['file' => UploadedFile::fake()->create('big.pdf', 11000, 'application/pdf')]))->assertStatus(422);
    $this->postJson('/documents', passport(['title' => '']))->assertStatus(422);
});

test('kids cannot see or add documents', function () {
    $child = createUserWithRole('child');

    $this->actingAs($child)->get('/documents')->assertForbidden();
    $this->postJson('/documents', passport())->assertForbidden();
});

test('search finds documents for people allowed to see them', function () {
    $user = createAdminUser();
    $user->familyOwner()->familyDocuments()->create(['title' => 'Home insurance policy', 'category' => 'insurance']);

    $this->actingAs($user)->getJson('/search?q=insurance')->assertOk()
        ->assertJsonFragment(['title' => 'Home insurance policy']);
});

test('expiry reminders go out at 60, 30, 7 and 0 days, once each, and renewing re-arms them', function () {
    Notification::fake();
    $user = createAdminUser();
    $user->update(['email_verified_at' => now(), 'timezone' => 'UTC']);
    $user->pushSubscriptions()->create(['endpoint' => 'https://push.example/1', 'public_key' => 'k', 'auth_token' => 't', 'content_encoding' => 'aesgcm']);

    $owner = $user->familyOwner();
    $today = $user->localNow()->startOfDay();
    $owner->familyDocuments()->create(['title' => 'Passport', 'category' => 'identity', 'expires_on' => $today->copy()->addDays(30)]);
    $owner->familyDocuments()->create(['title' => 'Far away', 'category' => 'identity', 'expires_on' => $today->copy()->addDays(45)]);
    $owner->familyDocuments()->create(['title' => 'Already gone', 'category' => 'identity', 'expires_on' => $today->copy()->subDays(3)]);

    $this->artisan('documents:remind --force')->assertSuccessful();
    Notification::assertSentToTimes($user, PushAlert::class, 1);
    Notification::assertSentTo($user, PushAlert::class, fn ($n) => $n->title === 'Passport expires in 30 days');

    $this->artisan('documents:remind --force')->assertSuccessful();
    Notification::assertSentToTimes($user, PushAlert::class, 1); // deduped

    FamilyDocument::where('title', 'Passport')->update(['expires_on' => $today->copy()->addDays(7)]);
    $this->artisan('documents:remind --force')->assertSuccessful();
    Notification::assertSentToTimes($user, PushAlert::class, 2); // new date, new warning
});
