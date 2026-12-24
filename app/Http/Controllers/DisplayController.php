<?php

namespace App\Http\Controllers;

use App\Models\BoardPost;
use App\Models\ChoreAssignment;
use App\Models\ChoreCompletion;
use App\Models\FamilyMember;
use App\Models\MediaItem;
use App\Services\DailyDigestService;
use App\Services\GalleryStorage;
use App\Services\RideSchedule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** A read-only, full-screen "wall tablet" view of today. Polled by the page every minute. */
class DisplayController extends Controller
{
    public function __construct(private DailyDigestService $digest, private GalleryStorage $storage) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();

        $now = $this->digest->build($user, $today);
        $tomorrow = $this->digest->build($user, $today->copy()->addDay());

        return Inertia::render('display/Index', [
            'date' => $today->toDateString(),
            'events' => $now['events'],
            'tomorrowEvents' => $tomorrow['events'],
            'rides' => $user->can('events.view') ? $this->rides($ownerId, $today) : [],
            'meals' => $now['meals'],
            'tomorrowMeals' => $tomorrow['meals'],
            'birthdays' => $now['birthdays'],
            'chores' => $user->can('chores.view') ? $this->chores($ownerId, $today) : [],
            'post' => $user->can('lists.view') ? $this->pinnedPost($ownerId) : null,
            'poll' => $user->can('lists.view') ? $this->latestPoll($ownerId) : null,
            'goal' => $user->can('chores.view') ? app(\App\Services\FamilyGoalService::class)->current($ownerId) : null,
            'movement' => $user->can('chores.view') ? app(\App\Services\MovementService::class)->current($user) : null,
            'sky' => app(\App\Services\SkyService::class)->forUser($user, withTides: false),
            'photos' => $user->can('gallery.view') ? $this->photos($ownerId, $today) : [],
        ]);
    }

    /** @return list<array{id: int, name: string, color: string, items: list<array{name: string, done: bool}>}> */
    private function chores(int $ownerId, \Carbon\Carbon $today): array
    {
        $assignments = ChoreAssignment::where('day_of_week', $today->dayOfWeek)
            ->whereHas('chore', fn ($q) => $q->where('user_id', $ownerId)->where('is_active', true))
            ->with(['chore:id,name', 'familyMember:id,name,nickname,color,avatar_path,updated_at'])
            ->get();

        $done = ChoreCompletion::whereIn('chore_assignment_id', $assignments->pluck('id'))
            ->whereCalendarDay('completed_date', $today->toDateString())
            ->pluck('chore_assignment_id')
            ->flip();

        return $assignments->groupBy('family_member_id')
            ->map(fn ($rows) => [
                'id' => $rows->first()->familyMember->id,
                'name' => $rows->first()->familyMember->display_name,
                'color' => $rows->first()->familyMember->color,
                'avatar_url' => $rows->first()->familyMember->avatar_url,
                'items' => $rows->map(fn ($a) => ['name' => $a->chore->name, 'done' => $done->has($a->id)])->values()->all(),
            ])
            ->sortBy('name')->values()->all();
    }

    /** @return list<array{time: string, title: string, driver: string|null, kind: string}> */
    private function rides(int $ownerId, \Carbon\Carbon $today): array
    {
        $names = FamilyMember::where('user_id', $ownerId)->get()->keyBy('id');

        return app(RideSchedule::class)->occurrences($ownerId, $today, 1)->map(fn ($o) => [
            'time' => $o['time'],
            'title' => $o['ride']->title,
            'kind' => $o['ride']->kind,
            'driver' => $o['driver_member_id'] ? $names->get($o['driver_member_id'])?->display_name : null,
        ])->values()->all();
    }

    /**
     * The newest poll from the last two weeks, so the family can see (and answer, on the board) what's being decided.
     *
     * @return array{question: string, options: list<array{label: string, votes: int}>, total: int}|null
     */
    private function latestPoll(int $ownerId): ?array
    {
        $post = BoardPost::where('user_id', $ownerId)->whereNotNull('poll_options')
            ->where('created_at', '>=', now()->subDays(14))->with('votes')->latest()->first();
        if (! $post || ! $post->poll_options) {
            return null;
        }

        return [
            'question' => \App\Support\RichText::excerpt($post->body, 120),
            'options' => collect($post->poll_options)->map(fn (string $label, int $i) => [
                'label' => $label, 'votes' => $post->votes->where('option_index', $i)->count(),
            ])->values()->all(),
            'total' => $post->votes->count(),
        ];
    }

    /** @return array{body: string, author: string|null}|null */
    private function pinnedPost(int $ownerId): ?array
    {
        $post = BoardPost::where('user_id', $ownerId)->with('author:id,name')
            ->whereNull('poll_options')->orderByDesc('is_pinned')->latest()->first();

        return $post ? ['body' => \App\Support\RichText::excerpt($post->body, 220), 'author' => $post->author?->name] : null;
    }

    /**
     * Up to 12 photos for the slideshow: "on this day" first, then a random sample.
     *
     * @return list<array{id: int, url: string, caption: string|null, years_ago: int|null}>
     */
    private function photos(int $ownerId, \Carbon\Carbon $today): array
    {
        $base = MediaItem::where('user_id', $ownerId)->ready()->where('type', 'photo')->whereNotNull('thumb_path');

        $onThisDay = (clone $base)->whereMonth('taken_at', $today->month)->whereDay('taken_at', $today->day)
            ->whereYear('taken_at', '<', $today->year)->limit(6)->get();
        $random = (clone $base)->whereNotIn('id', $onThisDay->pluck('id'))->inRandomOrder()->limit(12 - $onThisDay->count())->get();

        return $onThisDay->concat($random)->map(fn (MediaItem $m) => [
            'id' => $m->id,
            // The display is big; the thumbnail would look soft, the original is what we have.
            'url' => $this->storage->url($m, 'original'),
            'caption' => $m->caption,
            'years_ago' => $m->taken_at && $m->taken_at->month === $today->month && $m->taken_at->day === $today->day && $m->taken_at->year < $today->year
                ? $today->year - $m->taken_at->year : null,
        ])->filter(fn ($p) => (bool) $p['url'])->values()->all();
    }
}
