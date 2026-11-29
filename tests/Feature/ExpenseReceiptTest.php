<?php

use App\Models\BudgetCategory;
use App\Models\Expense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function receiptExpense($owner): Expense
{
    $cat = BudgetCategory::factory()->create(['user_id' => $owner->id]);

    return $owner->expenses()->create(['budget_category_id' => $cat->id, 'name' => 'Costco', 'amount' => 42.5, 'date' => '2026-06-01']);
}

test('a receipt can be attached, viewed and removed; the raw path never leaks', function () {
    $owner = createAdminUser();
    $expense = receiptExpense($owner);
    $disk = Storage::disk(config('gallery.disk'));

    $this->actingAs($owner)->post("/expenses/{$expense->id}/receipt", ['photo' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()->assertJson(['has_receipt' => true]);

    $path = $expense->fresh()->receipt_path;
    expect($path)->toStartWith("receipts/{$owner->id}/");
    $disk->assertExists($path);
    $this->actingAs($owner)->get("/expenses/{$expense->id}/receipt")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($expense->fresh()->toArray())->toHaveKey('has_receipt', true)->not->toHaveKey('receipt_path');

    $this->actingAs($owner)->deleteJson("/expenses/{$expense->id}/receipt")->assertNoContent();
    $disk->assertMissing($path);
    $this->actingAs($owner)->get("/expenses/{$expense->id}/receipt")->assertNotFound();
});

test('deleting the expense deletes its receipt', function () {
    $owner = createAdminUser();
    $expense = receiptExpense($owner);
    $this->actingAs($owner)->post("/expenses/{$expense->id}/receipt", ['photo' => UploadedFile::fake()->image('r.jpg')], ['Accept' => 'application/json']);
    $path = $expense->fresh()->receipt_path;

    $this->actingAs($owner)->deleteJson("/expenses/{$expense->id}")->assertNoContent();
    Storage::disk(config('gallery.disk'))->assertMissing($path);
});

test('only images, and only within the family', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $expense = receiptExpense($owner);
    $json = ['Accept' => 'application/json'];

    $this->actingAs($owner)->post("/expenses/{$expense->id}/receipt", ['photo' => UploadedFile::fake()->create('x.html', 5, 'text/html')], $json)->assertUnprocessable();
    $this->actingAs($other)->post("/expenses/{$expense->id}/receipt", ['photo' => UploadedFile::fake()->image('r.jpg')], $json)->assertForbidden();
    $this->actingAs($other)->get("/expenses/{$expense->id}/receipt")->assertForbidden();
});

test('kids cannot attach receipts (no budgeting access)', function () {
    $expense = receiptExpense(createAdminUser());
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->post("/expenses/{$expense->id}/receipt", [], ['Accept' => 'application/json'])->assertForbidden();
});
