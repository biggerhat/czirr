<?php

namespace App\Http\Controllers;

use App\Models\Allowance;
use App\Models\FamilyMember;
use App\Models\SavingsEntry;
use App\Models\SavingsGoal;
use App\Services\SavingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SavingsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();
        $canManage = $user->can('family.edit');

        $members = FamilyMember::where('user_id', $ownerId)->orderBy('name')
            // Without family.edit you only ever see your own account.
            ->when(! $canManage, fn ($q) => $q->where('linked_user_id', $user->id))
            ->get(['id', 'name', 'nickname', 'color', 'avatar_path', 'updated_at']);

        $entries = SavingsEntry::where('user_id', $ownerId)
            ->whereIn('family_member_id', $members->pluck('id'))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->get(['id', 'family_member_id', 'amount', 'note', 'entry_date'])
            ->groupBy('family_member_id');

        $allowances = Allowance::where('user_id', $ownerId)->whereIn('family_member_id', $members->pluck('id'))->get()->keyBy('family_member_id');
        $goals = SavingsGoal::where('user_id', $ownerId)->whereIn('family_member_id', $members->pluck('id'))->orderBy('target')->get()->groupBy('family_member_id');

        return Inertia::render('savings/Index', [
            'accounts' => $members->map(fn (FamilyMember $m) => [
                'id' => $m->id,
                'name' => $m->display_name,
                'color' => $m->color,
                'avatar_url' => $m->avatar_url,
                'balance' => $balance = round((float) ($entries[$m->id] ?? collect())->sum('amount'), 2),
                'allowance' => ($al = $allowances->get($m->id)) ? [
                    'weekly_amount' => (float) $al->weekly_amount, 'per_point' => (float) $al->per_point,
                    'pay_day' => $al->pay_day, 'is_active' => $al->is_active,
                ] : null,
                'goals' => ($goals[$m->id] ?? collect())->map(fn (SavingsGoal $g) => [
                    'id' => $g->id, 'name' => $g->name, 'target' => (float) $g->target,
                    'pct' => (float) $g->target > 0 ? min(100, (int) floor($balance / (float) $g->target * 100)) : 100,
                    'reached' => $balance >= (float) $g->target,
                ])->values(),
                'entries' => ($entries[$m->id] ?? collect())->take(25)->map(fn ($e) => [
                    'id' => $e->id,
                    'amount' => (float) $e->amount,
                    'note' => $e->note,
                    'date' => $e->entry_date->toDateString(),
                ])->values(),
            ])->values(),
            'can' => ['manage' => $canManage],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $data = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-100000,100000'],
            'note' => ['nullable', 'string', 'max:255'],
            'entry_date' => ['nullable', 'date'],
        ]);

        /** @var SavingsEntry $entry */
        $entry = $user->familyOwner()->savingsEntries()->create([
            'family_member_id' => $data['family_member_id'],
            'amount' => round((float) $data['amount'], 2),
            'note' => $data['note'] ?? null,
            'entry_date' => $data['entry_date'] ?? $user->localNow()->toDateString(),
            'created_by' => $user->id,
        ]);

        app(SavingsService::class)->checkGoals(FamilyMember::findOrFail($data['family_member_id']));

        return response()->json(['id' => $entry->id], 201);
    }

    /** Parents set (or change) a person's weekly allowance. The first payment is a week away, never retroactive. */
    public function allowance(Request $request, FamilyMember $familyMember): JsonResponse
    {
        abort_unless($familyMember->user_id === $request->user()->familyOwnerId(), 403);

        $data = $request->validate([
            'weekly_amount' => ['required', 'numeric', 'between:0,1000'],
            'per_point' => ['required', 'numeric', 'between:0,10'],
            'pay_day' => ['required', 'integer', 'between:0,6'],
            'is_active' => ['required', 'boolean'],
        ]);

        $allowance = Allowance::firstOrNew(['family_member_id' => $familyMember->id]);
        $allowance->user_id = $familyMember->user_id;
        $allowance->fill($data);
        if (! $allowance->exists) {
            $allowance->last_paid_on = $request->user()->localNow()->startOfDay();
        }
        $allowance->save();

        return response()->json(['ok' => true]);
    }

    /** Anyone can save towards something for themselves; parents can for anyone. */
    public function storeGoal(Request $request): JsonResponse
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $data = $request->validate([
            'family_member_id' => ['required', 'integer', Rule::exists('family_members', 'id')->where('user_id', $ownerId)],
            'name' => ['required', 'string', 'max:120'],
            'target' => ['required', 'numeric', 'between:0.01,100000'],
        ]);
        $member = FamilyMember::findOrFail($data['family_member_id']);
        abort_unless($user->can('family.edit') || $member->linked_user_id === $user->id, 403);

        $goal = $user->familyOwner()->savingsGoals()->create($data);
        app(SavingsService::class)->checkGoals($member);

        return response()->json(['id' => $goal->id], 201);
    }

    public function destroyGoal(Request $request, SavingsGoal $goal): JsonResponse
    {
        $user = $request->user();
        abort_unless($goal->user_id === $user->familyOwnerId(), 403);
        $member = FamilyMember::findOrFail($goal->family_member_id);
        abort_unless($user->can('family.edit') || $member->linked_user_id === $user->id, 403);

        $goal->delete();

        return response()->json(null, 204);
    }

    public function destroy(Request $request, int $entry): JsonResponse
    {
        $record = SavingsEntry::findOrFail($entry);
        abort_unless($record->user_id === $request->user()->familyOwnerId(), 403);

        $record->delete();

        return response()->json(null, 204);
    }
}
