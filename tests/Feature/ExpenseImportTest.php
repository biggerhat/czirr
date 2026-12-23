<?php

use App\Models\BudgetCategory;
use App\Models\Expense;
use Illuminate\Http\UploadedFile;

function importCsv(string $csv, $user)
{
    $file = UploadedFile::fake()->createWithContent('bank.csv', $csv);

    return test()->actingAs($user)->post('/expenses/import', ['file' => $file], ['Accept' => 'application/json']);
}

function importSetup(): array
{
    $owner = createAdminUser();
    $other = BudgetCategory::factory()->create(['user_id' => $owner->id, 'name' => 'Other']);
    $food = BudgetCategory::factory()->create(['user_id' => $owner->id, 'name' => 'Food']);

    return [$owner, $other, $food];
}

test('negative amounts are spending and credits are skipped', function () {
    [$owner, $other] = importSetup();
    $csv = "Date,Description,Amount\n03/01/2026,KROGER #12,-54.20\n03/02/2026,PAYCHECK,2000.00\n03/03/2026,\"COFFEE, INC\",-4.50\n";

    importCsv($csv, $owner)->assertOk()->assertJson(['imported' => 2, 'skipped' => 1, 'duplicates' => 0]);

    expect(Expense::where('user_id', $owner->id)->count())->toBe(2)
        ->and(Expense::where('name', 'COFFEE, INC')->first()->amount)->toEqual('4.50')
        ->and(Expense::first()->budget_category_id)->toBe($other->id)
        ->and(Expense::where('name', 'KROGER #12')->first()->date->toDateString())->toBe('2026-03-01');
});

test('files with only positive amounts treat them all as spending, and categories are matched by name', function () {
    [$owner, , $food] = importSetup();
    $csv = "Transaction Date;Merchant;Debit;Category\n2026-03-01;Market;12,50;food\n2026-03-02;Gas;40.00;Unknown\n";

    importCsv($csv, $owner)->assertOk()->assertJson(['imported' => 2]);

    $market = Expense::where('name', 'Market')->first();
    expect($market->budget_category_id)->toBe($food->id)   // matched case-insensitively
        ->and((float) $market->amount)->toBe(12.5)           // decimal comma, not 1250
        ->and((float) Expense::where('name', 'Gas')->first()->amount)->toBe(40.0);
});

test('thousands separators are not mistaken for decimal commas', function () {
    [$owner] = importSetup();

    importCsv("date,description,amount\n2026-03-01,Rent,\"-1,250.00\"\n2026-03-02,Car,\"-1,250\"\n2026-03-03,Fee,(15.25)\n", $owner)
        ->assertOk()->assertJson(['imported' => 3]);

    expect(Expense::pluck('amount', 'name')->map(fn ($a) => (float) $a)->all())
        ->toBe(['Rent' => 1250.0, 'Car' => 1250.0, 'Fee' => 15.25]);
});

test('re-importing the same file does not duplicate expenses', function () {
    [$owner] = importSetup();
    $csv = "date,description,amount\n2026-03-01,Store,-10.00\n";

    importCsv($csv, $owner)->assertJson(['imported' => 1]);
    importCsv($csv, $owner)->assertJson(['imported' => 0, 'duplicates' => 1]);

    expect(Expense::count())->toBe(1);
});

test('unreadable files and rows are reported without crashing', function () {
    [$owner] = importSetup();

    importCsv("foo,bar\n1,2\n", $owner)->assertStatus(422);
    importCsv("date,description,amount\nnot-a-date,X,-5\n2026-03-01,Y,-6\n", $owner)
        ->assertOk()->assertJson(['imported' => 1])->assertJsonPath('errors.0', 'Line 2 could not be read.');
});

test('importing is limited to people who can add budget entries and lands in their own family', function () {
    [$owner] = importSetup();
    $child = createUserWithRole('child');
    $csv = "date,description,amount\n2026-03-01,Store,-10.00\n";

    importCsv($csv, $child)->assertForbidden();

    $stranger = createAdminUser();
    BudgetCategory::factory()->create(['user_id' => $stranger->id, 'name' => 'Other']);
    importCsv($csv, $stranger)->assertOk();
    expect(Expense::where('user_id', $owner->id)->count())->toBe(0);
});

class FakeMerchantScanner extends \App\Services\DocumentScanner
{
    public static array $seen = [];

    public function isConfigured(): bool
    {
        return true;
    }

    protected function completeText(string $text, string $prompt, array $schema): array
    {
        self::$seen[] = $text;

        return ['items' => [
            ['merchant' => 'KROGER #12', 'category' => 'Food'],
            ['merchant' => 'MYSTERY LLC', 'category' => 'Not a category'],
        ]];
    }
}

test('merchant keys ignore store numbers, punctuation and bank noise', function () {
    expect(\App\Models\MerchantRule::keyFor('KROGER #12 SPRINGFIELD OH'))->toBe('kroger springfield')
        ->and(\App\Models\MerchantRule::keyFor('POS DEBIT Kroger 0042'))->toBe('kroger')
        ->and(\App\Models\MerchantRule::keyFor('1234'))->toBe('');
});

test('claude suggests categories, the person confirms once, and the next import files it by itself', function () {
    app()->bind(\App\Services\DocumentScanner::class, FakeMerchantScanner::class);
    [$owner, $other, $food] = importSetup();
    $csv = "Date,Description,Amount\n03/01/2026,KROGER #12,-54.20\n03/02/2026,MYSTERY LLC,-9.00\n";

    $res = importCsv($csv, $owner)->assertOk();
    // Without asking for suggestions nothing is sent anywhere.
    expect(FakeMerchantScanner::$seen)->toBe([]);

    Expense::query()->delete();
    $file = UploadedFile::fake()->createWithContent('bank.csv', $csv);
    $res = $this->actingAs($owner)->post('/expenses/import', ['file' => $file, 'suggest' => '1'], ['Accept' => 'application/json'])->assertOk();

    // Only merchant names were sent — no amounts or dates.
    expect(FakeMerchantScanner::$seen[0])->toBe("KROGER #12\nMYSTERY LLC");
    expect(Expense::where('name', 'KROGER #12')->first()->budget_category_id)->toBe($food->id)
        ->and(Expense::where('name', 'MYSTERY LLC')->first()->budget_category_id)->toBe($other->id);

    $review = collect($res->json('review'));
    expect($review->pluck('source')->sort()->values()->all())->toBe(['ai', 'default']);

    // The person approves (and corrects the mystery one to Food).
    $items = $review->map(fn ($r) => ['key' => $r['key'], 'expense_ids' => $r['expense_ids'], 'category_id' => $food->id])->all();
    $this->actingAs($owner)->postJson('/expenses/import/review', ['items' => $items])->assertOk()->assertJson(['remembered' => 2]);
    expect(Expense::where('budget_category_id', $food->id)->count())->toBe(2);

    // Next import: both are known, nothing is asked of Claude or the person.
    Expense::query()->delete();
    FakeMerchantScanner::$seen = [];
    $res = $this->actingAs($owner)->post('/expenses/import', ['file' => UploadedFile::fake()->createWithContent('bank.csv', $csv), 'suggest' => '1'], ['Accept' => 'application/json'])->assertOk();
    expect(FakeMerchantScanner::$seen)->toBe([])->and($res->json('review'))->toBe([]);
    expect(Expense::where('budget_category_id', $food->id)->count())->toBe(2);
});

test('reviewing cannot touch another family\'s expenses or categories', function () {
    [$owner] = importSetup();
    [$stranger, $theirOther] = importSetup();
    $theirs = Expense::factory()->create(['user_id' => $stranger->id, 'budget_category_id' => $theirOther->id]);
    $mine = BudgetCategory::where('user_id', $owner->id)->first();

    $this->actingAs($owner)->postJson('/expenses/import/review', ['items' => [['key' => 'x', 'expense_ids' => [$theirs->id], 'category_id' => $mine->id]]])
        ->assertOk()->assertJson(['moved' => 0]);
    expect($theirs->fresh()->budget_category_id)->toBe($theirOther->id);

    $this->actingAs($owner)->postJson('/expenses/import/review', ['items' => [['key' => 'x', 'expense_ids' => [1], 'category_id' => $theirOther->id]]])
        ->assertStatus(422);
});
