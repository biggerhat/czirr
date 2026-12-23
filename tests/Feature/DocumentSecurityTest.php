<?php

use App\Models\DocumentAccessLog;
use App\Models\FamilyDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const SECRET = 'SSN 078-05-1120 front and back';

function secretPdf(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('card.pdf', '%PDF-1.4 '.SECRET);
}

function confirmed(): array
{
    return ['auth.password_confirmed_at' => time()];
}

test('uploaded files are encrypted on disk and decrypted for an authorised, recently confirmed parent', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->post('/documents', ['title' => 'SS card', 'category' => 'identity', 'file' => secretPdf()], ['Accept' => 'application/json'])->assertCreated()->json('id');
    $doc = FamilyDocument::find($id);

    expect($doc->encrypted)->toBeTrue();
    $stored = Storage::disk(config('gallery.disk'))->get($doc->path);
    expect($stored)->not->toContain('078-05-1120')->and($stored)->not->toContain('%PDF');

    $res = $this->withSession(confirmed())->get("/documents/{$id}/file")->assertOk();
    expect($res->getContent())->toBe('%PDF-1.4 '.SECRET);
    expect($res->headers->get('Cache-Control'))->toContain('no-store');
    expect($res->headers->get('Content-Type'))->toContain('application/pdf');
    expect($res->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

test('opening a file needs the password again, then is remembered', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->post('/documents', ['title' => 'Passport', 'category' => 'identity', 'file' => secretPdf()], ['Accept' => 'application/json'])->json('id');

    $this->get("/documents/{$id}/file")->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => time() - 20000])->get("/documents/{$id}/file")->assertRedirect(route('password.confirm')); // lapsed
    $this->withSession(confirmed())->get("/documents/{$id}/file")->assertOk();
});

test('notes are sealed in the database but read normally', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->postJson('/documents', ['title' => 'Policy', 'category' => 'insurance', 'notes' => 'Policy no. 99-AB-1234'])->assertCreated()->assertJson(['notes' => 'Policy no. 99-AB-1234'])->json('id');

    $raw = DB::table('family_documents')->where('id', $id)->value('notes');
    expect($raw)->not->toContain('99-AB-1234')->and(FamilyDocument::find($id)->notes)->toBe('Policy no. 99-AB-1234');
    $this->get('/documents')->assertInertia(fn ($p) => $p->where('documents.0.notes', 'Policy no. 99-AB-1234'));

    // Titles are searchable; sealed notes are not.
    $this->getJson('/search?q=Policy')->assertOk();
    $this->getJson('/search?q=99-AB')->assertOk()->assertJsonMissing(['title' => 'Policy']);
});

test('every open, change and delete is logged, and the trail survives the document', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->post('/documents', ['title' => 'Visa', 'category' => 'travel', 'file' => secretPdf()], ['Accept' => 'application/json'])->json('id');
    $this->withSession(confirmed())->get("/documents/{$id}/file")->assertOk();
    $this->post("/documents/{$id}", ['title' => 'Visa', 'category' => 'travel', 'notes' => 'renewed'], ['Accept' => 'application/json'])->assertOk();
    $this->post("/documents/{$id}", ['title' => 'Visa', 'category' => 'travel', 'file' => secretPdf()], ['Accept' => 'application/json'])->assertOk();
    $this->deleteJson("/documents/{$id}")->assertNoContent();

    $log = $this->getJson('/documents/activity')->assertOk()->json();
    expect(collect($log)->pluck('action')->all())->toBe(['deleted', 'replaced', 'edited', 'opened', 'added'])
        ->and($log[0]['who'])->toBe($owner->name)->and($log[0]['title'])->toBe('Visa');

    // Another family sees nothing of it; kids can't read the trail at all.
    $this->actingAs(createAdminUser())->getJson('/documents/activity')->assertOk()->assertExactJson([]);
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $owner->familyOwner()->familyMembers()->create(['name' => 'Kid', 'linked_user_id' => $kid->id]);
    $this->actingAs($kid)->getJson('/documents/activity')->assertForbidden();
    expect(DocumentAccessLog::count())->toBe(5);
});

test('documents:secure encrypts older files and notes, and trims the trail', function () {
    $owner = createAdminUser();
    $disk = Storage::disk(config('gallery.disk'));
    $disk->put('documents/'.$owner->id.'/old.pdf', 'LEGACY '.SECRET);
    $doc = new FamilyDocument(['title' => 'Old', 'category' => 'identity']);
    $doc->user_id = $owner->id;
    $doc->path = 'documents/'.$owner->id.'/old.pdf';
    $doc->mime = 'application/pdf';
    $doc->save();
    DB::table('family_documents')->where('id', $doc->id)->update(['notes' => 'plain legacy note']); // as saved before sealing existed
    $old = (new DocumentAccessLog)->forceFill(['user_id' => $owner->id, 'title' => 'x', 'action' => 'opened']);
    $old->save();
    DB::table('document_access_logs')->where('id', $old->id)->update(['created_at' => now()->subYears(2)]);

    // Legacy rows still open before conversion.
    expect(FamilyDocument::find($doc->id)->notes)->toBe('plain legacy note');
    $this->actingAs($owner)->withSession(confirmed())->get("/documents/{$doc->id}/file")->assertOk();

    $this->artisan('documents:secure')->expectsOutputToContain('Encrypted 1 file(s) and 1 note(s); pruned 1')->assertSuccessful();
    $fresh = FamilyDocument::find($doc->id);
    expect($fresh->encrypted)->toBeTrue()->and($fresh->notes)->toBe('plain legacy note')
        ->and(DB::table('family_documents')->where('id', $doc->id)->value('notes'))->not->toContain('legacy');
    $disk->assertMissing('documents/'.$owner->id.'/old.pdf');
    expect($disk->get($fresh->path))->not->toContain('LEGACY');
    expect($this->withSession(confirmed())->get("/documents/{$doc->id}/file")->getContent())->toBe('LEGACY '.SECRET);

    // Second run has nothing left to do.
    $this->artisan('documents:secure')->expectsOutputToContain('Encrypted 0 file(s) and 0 note(s)')->assertSuccessful();
});

test('a document can be linked to one of the family\'s own vehicles, and shows on the vehicle', function () {
    $owner = createAdminUser();
    $van = $owner->vehicles()->create(['name' => 'Van']);
    $theirs = createAdminUser()->familyOwner()->vehicles()->create(['name' => 'Truck']);

    $this->actingAs($owner)->postJson('/documents', ['title' => 'Insurance card', 'category' => 'vehicle', 'vehicle_id' => $theirs->id])->assertStatus(422);
    $id = $this->postJson('/documents', ['title' => 'Insurance card', 'category' => 'vehicle', 'vehicle_id' => $van->id, 'expires_on' => '2030-01-01'])->assertCreated()->json('id');

    $this->get('/vehicles')->assertInertia(fn ($p) => $p->where('vehicles.0.documents.0.title', 'Insurance card')->where('vehicles.0.documents.0.id', $id));
    $this->get('/documents')->assertInertia(fn ($p) => $p->where('documents.0.vehicle_id', $van->id)->where('vehicles.0.name', 'Van'));

    // Deleting the vehicle keeps the document.
    $van->delete();
    expect(FamilyDocument::find($id)->vehicle_id)->toBeNull();
});

test('kids reach neither the vehicles page nor the documents', function () {
    $owner = createAdminUser();
    $van = $owner->vehicles()->create(['name' => 'Van']);
    $id = $this->actingAs($owner)->postJson('/documents', ['title' => 'Registration', 'category' => 'vehicle', 'vehicle_id' => $van->id])->json('id');
    $kid = User::factory()->create();
    $kid->assignRole('child');
    $owner->familyOwner()->familyMembers()->create(['name' => 'Kid', 'linked_user_id' => $kid->id]);

    $this->actingAs($kid)->get('/vehicles')->assertForbidden();
    $this->get('/documents')->assertForbidden();
    $this->withSession(confirmed())->get("/documents/{$id}/file")->assertForbidden();
});

test('pet documents are encrypted on disk, served decrypted, logged, and older ones are converted', function () {
    $owner = createAdminUser();
    $pet = $owner->familyOwner()->pets()->create(['name' => 'Rex', 'species' => 'dog']);
    $disk = Storage::disk(config('gallery.disk'));

    $this->actingAs($owner)->post("/pets/{$pet->id}/documents", ['title' => 'Rabies', 'file' => UploadedFile::fake()->createWithContent('r.pdf', '%PDF vet records')])->assertCreated();
    $doc = App\Models\PetDocument::first();
    expect($doc->encrypted)->toBeTrue()->and($disk->get($doc->path))->not->toContain('vet records');
    $res = $this->get("/pet-documents/{$doc->id}")->assertOk();
    expect($res->getContent())->toBe('%PDF vet records')->and($res->headers->get('Cache-Control'))->toContain('no-store');

    // A file saved before encryption existed is still readable, and documents:secure converts it.
    $disk->put('pet-documents/'.$owner->id.'/old.pdf', 'LEGACY pet');
    $old = $pet->documents()->make(['title' => 'Old', 'original_name' => 'old.pdf', 'mime' => 'application/pdf', 'size' => 10]);
    $old->user_id = $owner->id;
    $old->path = 'pet-documents/'.$owner->id.'/old.pdf';
    $old->save();
    expect($this->get("/pet-documents/{$old->id}")->streamedContent())->toBe('LEGACY pet');
    $this->artisan('documents:secure')->expectsOutputToContain('Encrypted 1 file(s)')->assertSuccessful();
    $disk->assertMissing('pet-documents/'.$owner->id.'/old.pdf');
    expect($old->fresh()->encrypted)->toBeTrue()->and($this->get("/pet-documents/{$old->id}")->getContent())->toBe('LEGACY pet');

    $this->deleteJson("/pet-documents/{$doc->id}")->assertNoContent();
    $actions = collect($this->getJson('/documents/activity')->json())->pluck('action')->all();
    expect($actions)->toContain('pet_added', 'pet_opened', 'pet_deleted');
});
