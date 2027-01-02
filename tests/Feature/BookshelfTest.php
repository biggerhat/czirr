<?php

use App\Models\Book;
use App\Models\FamilyMember;
use App\Models\ReadingGoal;
use App\Models\ShelfEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

function bookFamily(): array
{
    $kid = createUserWithRole('child');
    $owner = $kid->familyOwner();
    $owner->assignRole('admin');
    $sam = $kid->myFamilyMember();
    $ada = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Ada']);

    return [$owner, $kid, $sam, $ada];
}

test('a book is shared by the family, each person has their own shelf, and it goes when nobody has it', function () {
    Carbon::setTestNow('2027-01-05 18:00:00');
    [$owner, , $sam, $ada] = bookFamily();
    $this->actingAs($owner);

    $this->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'Holes', 'author' => 'Louis Sachar', 'cover_id' => 12, 'status' => 'reading'])->assertCreated();
    $this->postJson('/books', ['family_member_id' => $ada->id, 'title' => 'holes', 'author' => 'louis sachar', 'status' => 'want'])->assertCreated();
    $this->postJson('/books', ['family_member_id' => $ada->id, 'title' => 'Holes', 'author' => 'Louis Sachar', 'status' => 'want'])->assertStatus(422);
    expect(Book::count())->toBe(1)->and(ShelfEntry::count())->toBe(2);

    $entry = ShelfEntry::where('family_member_id', $sam->id)->firstOrFail();
    $this->patchJson("/books/shelf/{$entry->id}", ['status' => 'finished', 'rating' => 5, 'review' => 'Great'])->assertNoContent();
    expect($entry->refresh()->finished_on->toDateString())->toBe('2027-01-05')->and($entry->rating)->toBe(5);
    $this->patchJson("/books/shelf/{$entry->id}", ['status' => 'reading'])->assertNoContent();
    expect($entry->refresh()->finished_on)->toBeNull()->and($entry->rating)->toBe(5);

    $this->get('/books')->assertOk()->assertInertia(fn ($p) => $p->component('books/Index')->has('books', 1)->has('entries', 2));

    $this->deleteJson("/books/shelf/{$entry->id}")->assertNoContent();
    expect(Book::count())->toBe(1);
    $this->deleteJson('/books/shelf/'.ShelfEntry::firstOrFail()->id)->assertNoContent();
    expect(Book::count())->toBe(0);
});

test('a child looks after their own shelf only, but can suggest a book to anyone', function () {
    [$owner, $kid, $sam, $ada] = bookFamily();

    $this->actingAs($kid)->postJson('/books', ['family_member_id' => $ada->id, 'title' => 'Matilda', 'status' => 'want'])->assertForbidden();
    $this->actingAs($kid)->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'Matilda', 'status' => 'finished'])->assertCreated();
    $book = Book::firstOrFail();

    $this->actingAs($kid)->postJson("/books/{$book->id}/recommend", ['family_member_id' => $sam->id])->assertStatus(422);
    $this->actingAs($kid)->postJson("/books/{$book->id}/recommend", ['family_member_id' => $ada->id])->assertNoContent();
    $theirs = ShelfEntry::where('family_member_id', $ada->id)->firstOrFail();
    expect($theirs->status)->toBe('want')->and($theirs->recommended_by)->toBe($sam->id);

    $this->actingAs($kid)->patchJson("/books/shelf/{$theirs->id}", ['rating' => 1])->assertForbidden();
    $this->actingAs($kid)->deleteJson("/books/shelf/{$theirs->id}")->assertForbidden();
    $this->actingAs($kid)->putJson('/books/goal', ['family_member_id' => $ada->id, 'target' => 3])->assertForbidden();
    $this->actingAs($owner)->patchJson("/books/shelf/{$theirs->id}", ['status' => 'reading'])->assertNoContent();
    // Suggesting never moves someone who is already reading it.
    $this->actingAs($kid)->postJson("/books/{$book->id}/recommend", ['family_member_id' => $ada->id])->assertStatus(422);
});

test('a reading goal is set, changed and removed', function () {
    [, $kid, $sam] = bookFamily();
    $this->actingAs($kid);

    $this->putJson('/books/goal', ['family_member_id' => $sam->id, 'target' => 12])->assertNoContent();
    $this->putJson('/books/goal', ['family_member_id' => $sam->id, 'target' => 20])->assertNoContent();
    expect(ReadingGoal::count())->toBe(1)->and(ReadingGoal::first()->target)->toBe(20);
    $this->putJson('/books/goal', ['family_member_id' => $sam->id, 'target' => 0])->assertNoContent();
    expect(ReadingGoal::count())->toBe(0);
});

test('another family cannot see or touch the bookshelf', function () {
    [$owner, , $sam] = bookFamily();
    $this->actingAs($owner)->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'Holes', 'status' => 'want'])->assertCreated();
    $book = Book::firstOrFail();
    $entry = ShelfEntry::firstOrFail();

    $other = createAdminUser();
    $theirs = FamilyMember::factory()->create(['user_id' => $other->id]);
    $this->actingAs($other)->get('/books')->assertInertia(fn ($p) => $p->has('books', 0)->has('entries', 0));
    $this->actingAs($other)->patchJson("/books/shelf/{$entry->id}", ['status' => 'finished'])->assertForbidden();
    $this->actingAs($other)->deleteJson("/books/shelf/{$entry->id}")->assertForbidden();
    $this->actingAs($other)->postJson("/books/{$book->id}/recommend", ['family_member_id' => $theirs->id])->assertForbidden();
    $this->actingAs($other)->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'X', 'status' => 'want'])->assertStatus(422);
});

test('searching returns covers and remembers a searched ISBN', function () {
    Http::fake(['openlibrary.org/*' => Http::response(['docs' => [['title' => 'Holes', 'author_name' => ['Louis Sachar'], 'cover_i' => 99]]])]);
    [$owner] = bookFamily();

    $this->actingAs($owner)->getJson('/books/search?q=holes')->assertOk()
        ->assertJsonPath('books.0.cover_id', 99)->assertJsonPath('books.0.isbn', null);
    $this->actingAs($owner)->getJson('/books/search?q=9780440414803')->assertOk()->assertJsonPath('books.0.isbn', '9780440414803');
});

test('books turn up in search', function () {
    [$owner, , $sam] = bookFamily();
    $this->actingAs($owner)->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'Holes', 'status' => 'want']);

    expect($this->getJson('/search?q=hole')->assertOk()->getContent())->toContain('Bookshelf');
});

test('a book we have at home is marked, and stays when it leaves every shelf', function () {
    [$owner, $kid, $sam] = bookFamily();
    $this->actingAs($kid)->postJson('/books', ['family_member_id' => $sam->id, 'title' => 'Holes', 'status' => 'want', 'owned' => true])->assertCreated();
    $book = Book::firstOrFail();
    expect($book->owned)->toBeTrue();

    $this->deleteJson('/books/shelf/'.ShelfEntry::firstOrFail()->id)->assertNoContent();
    $this->get('/books')->assertInertia(fn ($p) => $p->has('books', 1)->where('books.0.owned', true)->has('entries', 0));

    $other = createAdminUser();
    $this->actingAs($other)->patchJson("/books/{$book->id}/owned", ['owned' => false])->assertForbidden();
    // Not ours any more and on nobody's shelf: gone.
    $this->actingAs($owner)->patchJson("/books/{$book->id}/owned", ['owned' => false])->assertNoContent();
    expect(Book::count())->toBe(0);
});
