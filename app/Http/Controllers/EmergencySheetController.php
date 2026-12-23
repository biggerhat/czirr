<?php

namespace App\Http\Controllers;

use App\Models\FamilyDocument;
use App\Models\FamilyInfoEntry;
use App\Models\FamilyMember;
use App\Models\Medication;
use App\Models\Pet;
use App\Support\RichText;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One printable page for a babysitter, grandparent or paramedic: the family cheat sheet, each person's medicines,
 * pets, and where the important papers are kept (titles only, never the files). Built from existing data and
 * gated by the same permissions as each part, so nobody sees more here than on its own page.
 */
class EmergencySheetController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $owner = $user->familyOwnerId();
        $secrets = $request->boolean('secrets') && $user->can('family.edit');

        $info = FamilyInfoEntry::where('user_id', $owner)
            ->when(! $secrets, fn ($q) => $q->where('is_secret', false))
            ->orderBy('label')->get();

        $sections = [];
        foreach (FamilyInfoEntry::SECTIONS as $key => $label) {
            $rows = $info->where('section', $key)->map(fn (FamilyInfoEntry $e) => [
                'label' => $e->label,
                'value' => RichText::text($e->value),
                'secret' => $e->is_secret,
            ])->values();
            if ($rows->isNotEmpty()) {
                $sections[] = ['key' => $key, 'label' => $label, 'rows' => $rows];
            }
        }

        $people = [];
        if ($user->can('growth.view')) {
            $meds = Medication::where('user_id', $owner)->where('is_active', true)->get()->groupBy('family_member_id');
            $people = FamilyMember::where('user_id', $owner)->orderBy('name')->get()
                ->map(fn (FamilyMember $m) => [
                    'name' => $m->display_name,
                    'age' => $m->birthdate?->age,
                    'medications' => ($meds[$m->id] ?? collect())->map(fn (Medication $x) => trim($x->name.' '.($x->dose ?? '').' '.($x->times ? '('.implode(', ', $x->times).')' : '')))->values(),
                ])
                ->filter(fn ($p) => $p['age'] !== null || $p['medications']->isNotEmpty())
                ->values();
        }

        $pets = $user->can('pets.view')
            ? Pet::where('user_id', $owner)->where('is_active', true)->orderBy('name')->get()->map(fn (Pet $p) => [
                'name' => $p->name,
                'species' => $p->species,
                'vet' => trim(($p->vet_name ?? '').' '.($p->vet_phone ?? '')),
                'allergies' => $p->allergies,
                'food' => $p->food,
            ])->values()
            : [];

        $papers = $user->can('documents.view')
            ? FamilyDocument::where('user_id', $owner)->orderBy('category')->orderBy('title')->get()
                ->map(fn (FamilyDocument $d) => ['title' => $d->title, 'category' => $d->category])->values()
            : [];

        return Inertia::render('emergency/Show', [
            'sections' => $sections,
            'people' => $people,
            'pets' => $pets,
            'papers' => $papers,
            'secrets' => $secrets,
            'canSecrets' => $user->can('family.edit'),
            'printedAt' => $user->localNow()->format('F j, Y'),
        ]);
    }
}
