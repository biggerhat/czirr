<?php

namespace App\Http\Controllers;

use App\Models\ChecklistItem;
use App\Models\FamilyMember;
use App\Models\SchoolItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Before we leave the house": a short list per person for today, ticked off by anyone. Reuses chores.*
 * (kids view and tick, parents write the lists). School work due today or tomorrow shows up on its own.
 */
class ChecklistController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $today = $user->localNow()->startOfDay();
        $weekday = $today->dayOfWeekIso;

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')->get(['id', 'name', 'color', 'avatar_path', 'updated_at']);
        $mine = $user->myFamilyMember();
        $selected = $members->firstWhere('id', (int) $request->query('member')) ?? $members->firstWhere('id', $mine?->id) ?? $members->first();

        $items = ChecklistItem::where('user_id', $ownerId)->orderBy('sort')->orderBy('id')
            ->with(['ticks' => fn ($q) => $q->whereCalendarDay('on', $today->toDateString())])->get();

        $rows = fn (FamilyMember $m) => $items->where('family_member_id', $m->id)
            ->filter(fn (ChecklistItem $i) => $i->appliesOn($weekday))
            ->map(fn (ChecklistItem $i) => ['id' => $i->id, 'title' => $i->title, 'done' => $i->ticks->isNotEmpty()])->values()->all();

        $school = ($selected && $user->can('school.view'))
            ? SchoolItem::where('user_id', $ownerId)->where('family_member_id', $selected->id)->whereNull('done_at')
                ->whereCalendarDay('due_on', '>=', $today->toDateString())
                ->whereCalendarDay('due_on', '<=', $today->copy()->addDay()->toDateString())
                ->orderBy('due_on')->get()
                ->map(fn (SchoolItem $s) => ['id' => $s->id, 'title' => $s->title, 'kind' => $s->kind, 'when' => $s->due_on->isSameDay($today) ? 'today' : 'tomorrow'])->values()->all()
            : [];

        return Inertia::render('checklist/Index', [
            'members' => $members->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'color' => $m->color, 'avatar_url' => $m->avatar_url,
                'left' => count(array_filter($rows($m), fn ($r) => ! $r['done'])),
            ])->values(),
            'selected' => $selected?->id,
            'items' => $selected ? $rows($selected) : [],
            'all_items' => $user->can('chores.edit') && $selected
                ? $items->where('family_member_id', $selected->id)->map(fn (ChecklistItem $i) => ['id' => $i->id, 'title' => $i->title, 'days' => $i->days])->values()->all()
                : [],
            'school' => $school,
            'today' => $today->toDateString(),
            'can' => ['edit' => $user->can('chores.edit')],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $data = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'title' => ['required', 'string', 'max:80'],
            'days' => ['nullable', 'array', 'max:7'],
            'days.*' => ['integer', 'between:1,7', 'distinct'],
        ]);
        abort_if(ChecklistItem::where('user_id', $ownerId)->where('family_member_id', $data['family_member_id'])->count() >= 40, 422, 'That list is full (40 items).');

        $item = new ChecklistItem(['family_member_id' => $data['family_member_id'], 'title' => trim($data['title']), 'days' => $data['days'] ?? null]);
        $item->user_id = $ownerId;
        $item->sort = (int) ChecklistItem::where('user_id', $ownerId)->where('family_member_id', $data['family_member_id'])->max('sort') + 1;
        $item->save();

        return response()->json(['id' => $item->id], 201);
    }

    public function destroy(Request $request, ChecklistItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId(), 403);
        $item->delete();

        return response()->json(['deleted' => true]);
    }

    /** Sets (never flips) today's tick, so a repeated or replayed tap can't undo itself. */
    public function tick(Request $request, ChecklistItem $item): JsonResponse
    {
        abort_unless($item->user_id === $request->user()->familyOwnerId(), 403);
        $done = $request->validate(['done' => ['required', 'boolean']])['done'];
        $today = $request->user()->localNow()->toDateString();

        $existing = $item->ticks()->whereCalendarDay('on', $today)->first();
        if ($done && ! $existing) {
            try {
                $item->ticks()->create(['on' => $today]);
            } catch (UniqueConstraintViolationException) {
                // Someone ticked it a moment ago: same outcome.
            }
        } elseif (! $done && $existing) {
            $existing->delete();
        }

        return response()->json(['done' => $done]);
    }
}
