<?php

namespace App\Http\Controllers;

use App\Models\Chore;
use App\Models\Contact;
use App\Models\Event;
use App\Models\FamilyDocument;
use App\Models\FamilyList;
use App\Models\FamilyMember;
use App\Models\MediaItem;
use App\Models\Memory;
use App\Models\Pet;
use App\Models\Place;
use App\Models\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One search box (Ctrl+K) across the app. Each section only appears if the user may view it. */
class SearchController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['sections' => []]);
        }

        $user = $request->user();
        $owner = $user->familyOwnerId();
        $like = '%'.addcslashes(mb_substr($q, 0, 60), '%_\\').'%';
        $sections = [];

        if ($user->can('recipes.view')) {
            $rows = Recipe::where('user_id', $owner)->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT)->get(['id', 'name']);
            $sections[] = ['key' => 'recipes', 'label' => 'Recipes', 'items' => $rows->map(fn ($r) => [
                'title' => $r->name, 'href' => "/recipes/{$r->id}",
            ])->all()];
        }

        if ($user->can('lists.view')) {
            $rows = FamilyList::visibleTo($user)->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT)->get(['id', 'name']);
            $sections[] = ['key' => 'lists', 'label' => 'Lists', 'items' => $rows->map(fn ($l) => [
                'title' => $l->name, 'href' => "/lists/{$l->id}",
            ])->all()];
        }

        if ($user->can('events.view')) {
            $rows = Event::where('user_id', $owner)->whereNull('recurring_event_id')->where('title', 'like', $like)
                ->orderByDesc('starts_at')->limit(self::LIMIT)->get(['id', 'title', 'starts_at', 'is_all_day']);
            $sections[] = ['key' => 'events', 'label' => 'Events', 'items' => $rows->map(fn ($e) => [
                'title' => $e->title,
                'hint' => $e->starts_at->setTimezone($user->timezone ?: 'UTC')->format('M j, Y'),
                'href' => '/calendar?date='.$e->starts_at->setTimezone($user->timezone ?: 'UTC')->toDateString(),
            ])->all()];
        }

        if ($user->can('chores.view')) {
            $rows = Chore::where('user_id', $owner)->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT)->get(['id', 'name']);
            $sections[] = ['key' => 'chores', 'label' => 'Chores', 'items' => $rows->map(fn ($c) => [
                'title' => $c->name, 'href' => '/chores',
            ])->all()];
        }

        if ($user->can('contacts.view')) {
            // Every word must match the first or last name ("jo smi" finds Jo Smith) — portable across MySQL/SQLite.
            $words = array_filter(preg_split('/\s+/', mb_substr($q, 0, 60)) ?: []);
            $query = Contact::where('user_id', $owner);
            foreach ($words as $w) {
                $wl = '%'.addcslashes($w, '%_\\').'%';
                $query->where(fn ($x) => $x->where('first_name', 'like', $wl)->orWhere('last_name', 'like', $wl));
            }
            $rows = $query->orderBy('first_name')->limit(self::LIMIT)->get(['id', 'first_name', 'last_name']);
            $sections[] = ['key' => 'contacts', 'label' => 'Contacts', 'items' => $rows->map(fn ($c) => [
                'title' => trim($c->first_name.' '.$c->last_name), 'href' => '/contacts',
            ])->all()];
        }

        if ($user->can('pets.view')) {
            $rows = Pet::where('user_id', $owner)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('breed', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get(['id', 'name', 'species', 'breed']);
            $sections[] = ['key' => 'pets', 'label' => 'Pets', 'items' => $rows->map(fn ($p) => [
                'title' => $p->name, 'hint' => $p->breed ?: ucfirst($p->species), 'href' => "/pets/{$p->id}",
            ])->all()];
        }

        if ($user->can('places.view')) {
            $rows = Place::where('user_id', $owner)->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('address', 'like', $like)->orWhere('best_for', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get(['id', 'name', 'address']);
            $sections[] = ['key' => 'places', 'label' => 'Places', 'items' => $rows->map(fn ($p) => [
                'title' => $p->name, 'hint' => $p->address, 'href' => "/places/{$p->id}",
            ])->all()];
        }

        if ($user->can('documents.view')) {
            $rows = FamilyDocument::where('user_id', $owner)->where('title', 'like', $like) // notes are encrypted, so only titles are searchable
                ->orderBy('title')->limit(self::LIMIT)->get(['id', 'title', 'category']);
            $sections[] = ['key' => 'documents', 'label' => 'Documents', 'items' => $rows->map(fn ($d) => [
                'title' => $d->title, 'hint' => ucfirst($d->category), 'href' => '/documents',
            ])->all()];
        }

        if ($user->can('memories.view')) {
            $count = Memory::where('user_id', $owner)->where(fn ($w) => $w->where('body', 'like', $like)->orWhere('title', 'like', $like))->count();
            $sections[] = ['key' => 'memories', 'label' => 'Memories', 'items' => $count ? [[
                'title' => "$count matching ".($count === 1 ? 'entry' : 'entries'),
                'href' => '/memories?q='.rawurlencode($q),
            ]] : []];
        }

        if ($user->can('school.view')) {
            $rows = \App\Models\SchoolItem::where('user_id', $owner)->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('subject', 'like', $like))
                ->orderByRaw('done_at IS NOT NULL')->orderBy('due_on')->limit(self::LIMIT)->get(['id', 'title', 'subject', 'kind']);
            $sections[] = ['key' => 'school', 'label' => 'School', 'items' => $rows->map(fn ($i) => [
                'title' => $i->title, 'hint' => $i->kind === 'form' ? 'Form' : ($i->subject ?: 'Homework'), 'href' => '/school',
            ])->all()];
        }

        if ($user->can('school.view')) {
            $rows = \App\Models\Book::where('user_id', $owner)->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('author', 'like', $like))
                ->orderBy('title')->limit(self::LIMIT)->get(['id', 'title', 'author']);
            $sections[] = ['key' => 'books', 'label' => 'Bookshelf', 'items' => $rows->map(fn ($b) => [
                'title' => $b->title, 'hint' => $b->author, 'href' => '/books?book='.$b->id,
            ])->all()];
        }

        if ($user->can('gifts.view')) {
            $rows = \App\Models\GiftIdea::where('user_id', $owner)->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('recipient_name', 'like', $like))
                ->orderBy('title')->limit(self::LIMIT)->get(['id', 'title', 'status']);
            $sections[] = ['key' => 'gifts', 'label' => 'Gifts', 'items' => $rows->map(fn ($g) => [
                'title' => $g->title, 'hint' => ucfirst($g->status), 'href' => '/gifts',
            ])->all()];
        }

        if ($user->can('vehicles.view')) {
            $rows = \App\Models\Vehicle::where('user_id', $owner)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('make', 'like', $like)->orWhere('model', 'like', $like)->orWhere('plate', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get(['id', 'name', 'make', 'model']);
            $sections[] = ['key' => 'vehicles', 'label' => 'Vehicles', 'items' => $rows->map(fn ($v) => [
                'title' => $v->name, 'hint' => trim("{$v->make} {$v->model}") ?: null, 'href' => '/vehicles',
            ])->all()];
        }

        if ($user->can('events.view')) {
            $rows = \App\Models\Gathering::where('user_id', $owner)->where('title', 'like', $like)
                ->orderByDesc('starts_at')->limit(self::LIMIT)->get(['id', 'title', 'location']);
            $sections[] = ['key' => 'gatherings', 'label' => 'Gatherings', 'items' => $rows->map(fn ($g) => [
                'title' => $g->title, 'hint' => $g->location, 'href' => "/gatherings/{$g->id}",
            ])->all()];
        }

        if ($user->can('family.view')) {
            $rows = FamilyMember::where('user_id', $owner)->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('nickname', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get();
            $sections[] = ['key' => 'family', 'label' => 'Family', 'items' => $rows->map(fn ($m) => [
                'title' => $m->display_name, 'href' => '/family',
            ])->all()];
        }

        if ($user->can('gallery.view')) {
            $base = MediaItem::where('user_id', $owner)->ready()->where(fn ($w) => $w->where('caption', 'like', $like)
                ->orWhere('original_name', 'like', $like)
                ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $like))
                ->orWhereHas('people', fn ($p) => $p->where('name', 'like', $like)));
            $count = (clone $base)->count();
            $sections[] = ['key' => 'gallery', 'label' => 'Photos & videos', 'items' => $count ? [[
                'title' => "$count matching ".($count === 1 ? 'item' : 'items'),
                'href' => '/gallery?q='.rawurlencode($q),
            ]] : []];
        }

        return response()->json(['sections' => array_values(array_filter($sections, fn (array $s) => count($s['items']) > 0))]);
    }
}
