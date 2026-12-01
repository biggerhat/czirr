<?php

namespace App\Http\Controllers;

use App\Http\Requests\Contacts\ContactRequest;
use App\Models\Contact;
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
        $owner = $user->familyOwnerId();
        $canContacts = $user->can('contacts.view');

        $entries = FamilyInfoEntry::where('user_id', $owner)->with('contact')
            ->orderBy('label')->get()
            ->map(fn (FamilyInfoEntry $e) => [
                ...$e->only(['id', 'section', 'label', 'value', 'is_secret', 'contact_id']),
                // Live details only for people who may open the address book anyway.
                'contact' => $canContacts && $e->contact ? $this->present($e->contact) : null,
            ]);

        return Inertia::render('info/Index', [
            'sections' => FamilyInfoEntry::SECTIONS,
            'entries' => $entries,
            'contacts' => $canContacts
                ? Contact::where('user_id', $owner)->orderBy('first_name')->orderBy('last_name')->limit(500)->get()
                    ->map(fn (Contact $c) => $this->present($c))->values()
                : [],
            'can' => [
                'create' => $user->can('family.create'),
                'edit' => $user->can('family.edit'),
                'delete' => $user->can('family.delete'),
                'contacts' => $canContacts,
                'saveContact' => $user->can('family.edit') && $user->can('contacts.create'),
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

    /** Turn a typed-in line into a real Contact (the person checks the pre-filled fields first) and link the two. */
    public function saveAsContact(ContactRequest $request, FamilyInfoEntry $entry): JsonResponse
    {
        abort_unless($entry->user_id === $request->user()->familyOwnerId(), 403);

        /** @var Contact $contact */
        $contact = $request->user()->familyOwner()->contacts()->create($request->validated());
        $entry->update(['contact_id' => $contact->id, 'value' => FamilyInfoEntry::snapshot($contact)]);

        return response()->json(['contact_id' => $contact->id], 201);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $user = $request->user();
        $ownerId = $user->familyOwnerId();

        $data = $request->validate([
            'section' => ['required', Rule::in(array_keys(FamilyInfoEntry::SECTIONS))],
            'label' => ['required', 'string', 'max:120'],
            'value' => ['required_without:contact_id', 'nullable', 'string', 'max:20000', fn ($a, $v, $fail) => RichText::text((string) $v) === '' ? $fail('The details field is required.') : null],
            'is_secret' => ['boolean'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('user_id', $ownerId)],
        ]);

        if (! empty($data['contact_id'])) {
            abort_unless($user->can('contacts.view'), 403);
            $data['value'] = FamilyInfoEntry::snapshot(Contact::findOrFail($data['contact_id']));
        } else {
            $data['contact_id'] = null;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function present(Contact $c): array
    {
        return [
            'id' => $c->id,
            'name' => trim($c->first_name.' '.$c->last_name),
            'phone' => $c->phone,
            'email' => $c->email,
            'address' => collect([$c->address_line_1, $c->address_line_2, $c->city, $c->state, $c->zip])->filter()->implode(', ') ?: null,
        ];
    }
}
