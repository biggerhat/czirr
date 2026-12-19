<?php

namespace App\Http\Controllers;

use App\Models\FamilyInfoEntry;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The family cheat sheet (babysitter / grandparent page). Reuses family.view / create / edit / delete. */
class FamilyInfoController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('info/Index', [
            'sections' => FamilyInfoEntry::SECTIONS,
            'entries' => FamilyInfoEntry::where('user_id', $user->familyOwnerId())
                ->orderBy('label')->get(['id', 'section', 'label', 'value', 'is_secret']),
            'can' => [
                'create' => $user->can('family.create'),
                'edit' => $user->can('family.edit'),
                'delete' => $user->can('family.delete'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $entry = $request->user()->familyOwner()->familyInfoEntries()->create($this->validated($request));

        return response()->json(['id' => $entry->id], 201);
    }

    public function update(Request $request, FamilyInfoEntry $entry): JsonResponse
    {
        abort_unless($entry->user_id === $request->user()->familyOwnerId(), 403);
        $entry->update($this->validated($request));

        return response()->json(['id' => $entry->id]);
    }

    public function destroy(Request $request, FamilyInfoEntry $entry): JsonResponse
    {
        abort_unless($entry->user_id === $request->user()->familyOwnerId(), 403);
        $entry->delete();

        return response()->json(null, 204);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'section' => ['required', Rule::in(array_keys(FamilyInfoEntry::SECTIONS))],
            'label' => ['required', 'string', 'max:120'],
            'value' => ['required', 'string', 'max:20000', fn ($a, $v, $fail) => RichText::text($v) === '' ? $fail('The details field is required.') : null],
            'is_secret' => ['boolean'],
        ]);
    }
}
