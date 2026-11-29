<?php

use App\Models\Chore;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function pendingChore(): array
{
    $kid = createUserWithRole('child');
    $member = FamilyMember::where('linked_user_id', $kid->id)->first();
    $owner = \App\Models\User::find($member->user_id);
    $owner->assignRole('admin');
    $chore = Chore::factory()->create(['user_id' => $owner->id, 'requires_approval' => true, 'points' => 10]);
    $assignment = ChoreAssignment::factory()->create(['chore_id' => $chore->id, 'family_member_id' => $member->id, 'day_of_week' => now()->dayOfWeek]);
    $completion = ChoreCompletion::create([
        'chore_assignment_id' => $assignment->id, 'family_member_id' => $member->id, 'completed_date' => now()->toDateString(),
        'points_earned' => 10, 'status' => ChoreCompletion::PENDING,
    ]);

    return [$owner, $kid, $completion];
}

test('a kid can attach a photo to their pending chore and the parent can see it', function () {
    [$owner, $kid, $completion] = pendingChore();

    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", ['photo' => UploadedFile::fake()->image('room.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJson(['proof_url' => "/chore-completions/{$completion->id}/proof"]);

    $path = $completion->fresh()->proof_path;
    expect($path)->toStartWith("proofs/{$owner->id}/");
    Storage::disk(config('gallery.disk'))->assertExists($path);

    $this->actingAs($owner)->get("/chore-completions/{$completion->id}/proof")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($owner)->get('/chores')->assertInertia(fn ($p) => $p->where('pendingApprovals.0.proof_url', "/chore-completions/{$completion->id}/proof"));
});

test('only images are accepted', function () {
    [, $kid, $completion] = pendingChore();

    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", ['photo' => UploadedFile::fake()->create('x.php', 10, 'text/x-php')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", [], ['Accept' => 'application/json'])->assertUnprocessable();
});

test('other kids and other families cannot touch it', function () {
    [, , $completion] = pendingChore();
    $sibling = createUserWithRole('child');
    $stranger = createAdminUser();
    $photo = ['photo' => UploadedFile::fake()->image('a.jpg')];

    $this->actingAs($sibling)->post("/chore-completions/{$completion->id}/proof", $photo, ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($stranger)->post("/chore-completions/{$completion->id}/proof", $photo, ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($stranger)->get("/chore-completions/{$completion->id}/proof")->assertForbidden();
});

test('rejecting the chore removes the photo, and a replacement deletes the old one', function () {
    [$owner, $kid, $completion] = pendingChore();
    $disk = Storage::disk(config('gallery.disk'));

    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", ['photo' => UploadedFile::fake()->image('1.jpg')], ['Accept' => 'application/json']);
    $first = $completion->fresh()->proof_path;
    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", ['photo' => UploadedFile::fake()->image('2.jpg')], ['Accept' => 'application/json']);
    $second = $completion->fresh()->proof_path;
    $disk->assertMissing($first);
    $disk->assertExists($second);

    $this->actingAs($owner)->patchJson("/chore-completions/{$completion->id}", ['status' => 'rejected'])->assertOk();
    $disk->assertMissing($second);
});

test('once approved a kid can no longer add photos', function () {
    [, $kid, $completion] = pendingChore();
    $completion->forceFill(['status' => ChoreCompletion::APPROVED])->save();

    $this->actingAs($kid)->post("/chore-completions/{$completion->id}/proof", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

test('my day tells the kid which completion to attach a photo to', function () {
    [, $kid, $completion] = pendingChore();

    $this->actingAs($kid)->get('/my-day')->assertInertia(fn ($p) => $p
        ->where('chores.0.completion_id', $completion->id)->where('chores.0.pending', true)->where('chores.0.proof_url', null));
});
