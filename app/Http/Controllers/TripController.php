<?php

namespace App\Http\Controllers;

use App\Models\FamilyList;
use App\Models\FamilyMember;
use App\Services\PackingList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "Plan a trip": a packing to-do list (per-person items, due the day before) and an optional calendar event. */
class TripController extends Controller
{
    public function store(Request $request, PackingList $packing): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $data = $request->validate([
            'destination' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(array_keys(PackingList::KINDS))],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'member_ids' => ['required', 'array', 'min:1', 'max:12'],
            'member_ids.*' => ['integer', 'distinct', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'add_to_calendar' => ['sometimes', 'boolean'],
        ]);

        $start = Carbon::parse($data['start']);
        $end = Carbon::parse($data['end']);
        abort_if($start->diffInDays($end) > 60, 422, 'Trips longer than 60 days are not supported.');
        $nights = (int) $start->diffInDays($end);

        $members = FamilyMember::where('user_id', $ownerId)->whereIn('id', $data['member_ids'])->orderBy('name')->get();
        $owner = $user->familyOwner();
        $packBy = $start->copy()->subDay()->toDateString();
        $range = $start->format('M j').($nights ? '–'.$end->format($start->month === $end->month ? 'j' : 'M j') : '');

        /** @var FamilyList $list */
        $list = DB::transaction(function () use ($owner, $data, $members, $packing, $nights, $packBy, $range, $user) {
            /** @var FamilyList $list */
            $list = $owner->familyLists()->create([
                'name' => "Trip: {$data['destination']} ({$range})",
                'type' => 'todo',
                'visibility' => 'everyone',
            ]);

            $position = 0;
            foreach ($packing->items($data['kind'], $nights, $members->map->display_name->all()) as $item) {
                $member = $item['person'] ? $members->first(fn ($m) => $m->display_name === $item['person']) : null;
                $list->items()->create([
                    'name' => $member ? "{$item['person']}: {$item['name']}" : $item['name'],
                    'quantity' => $item['quantity'],
                    'category' => 'Packing',
                    'position' => $position++,
                    'assigned_member_id' => $member?->id,
                    'due_on' => $packBy,
                ]);
            }

            if ($data['add_to_calendar'] ?? false) {
                $tz = $user->timezone ?: 'UTC';
                $owner->events()->create([
                    'title' => "Trip: {$data['destination']}",
                    'starts_at' => Carbon::parse($data['start'], $tz)->startOfDay()->utc(),
                    'ends_at' => Carbon::parse($data['end'], $tz)->endOfDay()->utc(),
                    'is_all_day' => true,
                ]);
            }

            return $list;
        });

        return response()->json(['id' => $list->id, 'items' => $list->items()->count()], 201);
    }
}
