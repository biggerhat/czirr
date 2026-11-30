<?php

use App\Models\FamilyMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function avatarPost($test, $user, FamilyMember $m, $file = null)
{
    return $test->actingAs($user)->post("/family/{$m->id}/avatar", ['photo' => $file ?? UploadedFile::fake()->image('me.jpg')], ['Accept' => 'application/json']);
}

test('a parent can set a member\'s photo; the page gets a URL, never the storage path', function () {
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam']);

    avatarPost($this, $owner, $kid)->assertCreated();

    $kid->refresh();
    Storage::disk(config('gallery.disk'))->assertExists($kid->avatar_path);
    expect($kid->avatar_url)->toStartWith("/family/{$kid->id}/avatar?v=");
    expect($kid->toArray())->toHaveKey('avatar_url')->not->toHaveKey('avatar_path');

    $this->actingAs($owner)->get("/family/{$kid->id}/avatar")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
});

test('replacing and removing delete the old file; deleting the member deletes it too', function () {
    $owner = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id]);
    $disk = Storage::disk(config('gallery.disk'));

    avatarPost($this, $owner, $kid);
    $first = $kid->fresh()->avatar_path;
    avatarPost($this, $owner, $kid);
    $second = $kid->fresh()->avatar_path;
    $disk->assertMissing($first);
    $disk->assertExists($second);

    $this->actingAs($owner)->deleteJson("/family/{$kid->id}/avatar")->assertNoContent();
    $disk->assertMissing($second);
    expect($kid->fresh()->avatar_url)->toBeNull();

    avatarPost($this, $owner, $kid);
    $path = $kid->fresh()->avatar_path;
    $kid->fresh()->delete();
    $disk->assertMissing($path);
});

test('kids can set only their own photo; other families are walled off; only images', function () {
    $kidUser = createUserWithRole('child');
    $mine = FamilyMember::where('linked_user_id', $kidUser->id)->first();
    $sibling = FamilyMember::factory()->create(['user_id' => $mine->user_id]);
    $stranger = createAdminUser();

    avatarPost($this, $kidUser, $mine)->assertCreated();
    avatarPost($this, $kidUser, $sibling)->assertForbidden();
    avatarPost($this, $stranger, $mine)->assertForbidden();
    $this->actingAs($stranger)->get("/family/{$mine->id}/avatar")->assertForbidden();
    avatarPost($this, $kidUser, $mine, UploadedFile::fake()->create('x.html', 5, 'text/html'))->assertUnprocessable();
});
