<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** "What's new": the release notes from config/changelog.php, for everyone signed in. */
class ChangelogController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('WhatsNew', [
            'releases' => collect(config('changelog'))->map(fn (array $r) => [
                'id' => $r['id'],
                'date' => $r['date'],
                'title' => $r['title'],
                'summary' => $r['summary'] ?? null,
                'items' => collect($r['items'])->map(fn (array $i) => ['type' => $i[0], 'text' => $i[1]])->values(),
                'behind' => $r['behind'] ?? [],
            ])->values(),
        ]);
    }
}
