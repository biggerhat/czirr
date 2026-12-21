<?php

use App\Console\Commands\ChangelogExport;
use Illuminate\Support\Carbon;

test('every signed-in person can read what is new, newest first', function () {
    $child = createUserWithRole('child');

    $this->actingAs($child)->get('/whats-new')->assertOk()->assertInertia(fn ($page) => $page
        ->component('WhatsNew')
        ->has('releases', count(config('changelog')))
        ->where('releases.0.id', config('changelog.0.id'))
        ->has('releases.0.items.0', fn ($i) => $i->has('type')->has('text')));

    auth()->logout();
    $this->get('/whats-new')->assertRedirect('/login');
});

test('the latest release id is shared so the sidebar can show a dot', function () {
    $this->actingAs(createAdminUser())->get('/dashboard')->assertInertia(fn ($page) => $page->where('latestRelease', config('changelog.0.id')));
});

test('the changelog is well formed', function () {
    $releases = config('changelog');
    $ids = array_column($releases, 'id');
    $dates = array_column($releases, 'date');
    $prs = collect($releases)->flatMap(fn ($r) => $r['prs'] ?? []);

    expect($ids)->toBe(array_values(array_unique($ids)), 'release ids must be unique')
        ->and($prs->all())->toBe($prs->unique()->values()->all(), 'a PR can only appear in one release');

    // Newest first.
    $sorted = $dates;
    rsort($sorted);
    expect($dates)->toBe($sorted);

    foreach ($releases as $r) {
        expect(Carbon::createFromFormat('Y-m-d', $r['date'])->format('Y-m-d'))->toBe($r['date'])
            ->and($r['title'])->not->toBe('')
            ->and($r['items'])->not->toBeEmpty("{$r['id']} needs at least one family-facing item");
        foreach ($r['items'] as [$type, $text]) {
            expect($type)->toBeIn(['new', 'better', 'fixed'])->and(trim($text))->not->toBe('');
        }
    }
});

test('CHANGELOG.md matches config/changelog.php', function () {
    expect(file_get_contents(ChangelogExport::path()))->toBe(
        ChangelogExport::render(),
        'CHANGELOG.md is out of date — run `php artisan changelog:export`',
    );

    $this->artisan('changelog:export', ['--check' => true])->assertSuccessful();
});
