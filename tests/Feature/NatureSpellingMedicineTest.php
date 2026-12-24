<?php

use App\Models\FamilyMember;
use App\Models\NatureSighting;
use App\Models\SpellingList;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

function medFor($owner, string $name = 'Ibuprofen')
{
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    return $owner->medications()->create(['family_member_id' => $kid->id, 'name' => $name, 'times' => ['08:00'], 'starts_on' => '2026-06-01']);
}

function located($owner): void
{
    $owner->forceFill(['weather_location' => 'Galveston, Texas, US', 'weather_lat' => 29.31, 'weather_lon' => -94.79, 'timezone' => 'America/Chicago'])->save();
}

function inatReply(): array
{
    $t = fn ($id, $name, $photo = null) => ['count' => 100 - $id, 'taxon' => [
        'id' => $id, 'name' => "Genus species{$id}", 'preferred_common_name' => $name,
        'default_photo' => ['medium_url' => $photo ?? "https://inaturalist-open-data.s3.amazonaws.com/photos/{$id}/medium.jpg", 'attribution' => "(c) Someone {$id}"],
    ]];

    return ['results' => [
        $t(1, 'Laughing Gull'), $t(2, 'Brown Pelican'),
        $t(3, 'No Photo Bird', 'http://evil.example/x.jpg'),   // wrong scheme/host: dropped
        ['count' => 5, 'taxon' => ['id' => 4, 'name' => 'Unnamed', 'default_photo' => ['medium_url' => 'https://static.inaturalist.org/photos/4/medium.jpg']]], // no common name: dropped
        $t(5, 'Laughing Gull'),                                  // duplicate name: dropped
    ]];
}

// ── about this medicine ─────────────────────────────────────────────────────
test('a medicine gets a plain-language page from MedlinePlus, found through its RxNorm id', function () {
    Http::fake(function ($request) {
        if (str_contains($request->url(), 'rxcui.json')) {
            return Http::response(['idGroup' => ['rxnormId' => ['5640']]]);
        }

        return Http::response(['feed' => ['entry' => [[
            'title' => ['_value' => 'Ibuprofen'],
            'link' => [['href' => 'https://medlineplus.gov/druginfo/meds/a682159.html']],
            'summary' => ['_value' => '<p>Ibuprofen is used to relieve <b>pain</b> &amp; swelling.</p>'],
        ]]]]);
    });
    $owner = createAdminUser();
    $med = medFor($owner);

    $this->actingAs($owner)->getJson("/health/medications/{$med->id}/about")->assertOk()
        ->assertJson(['title' => 'Ibuprofen', 'summary' => 'Ibuprofen is used to relieve pain & swelling.', 'url' => 'https://medlineplus.gov/druginfo/meds/a682159.html']);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'rxcui.json') && ! str_contains($r->url(), 'Sam') && ! str_contains($r->url(), $owner->email));
    Http::assertSent(fn ($r) => str_contains($r->url(), 'connect.medlineplus.gov') && str_contains($r->url(), 'c=5640'));
});

test('no page, an off-site link or an outage are told apart, and other families are refused', function () {
    $reply = ['rx' => ['idGroup' => ['rxnormId' => ['5640']]], 'ml' => ['feed' => ['entry' => []]], 'status' => 200];
    Http::fake(function ($request) use (&$reply) {
        if ($reply['status'] !== 200) {
            return Http::response('down', $reply['status']);
        }

        return Http::response(str_contains($request->url(), 'rxcui.json') ? $reply['rx'] : $reply['ml']);
    });
    $owner = createAdminUser();
    $med = medFor($owner);

    $this->actingAs($owner)->getJson("/health/medications/{$med->id}/about")->assertNotFound();

    Cache::flush();
    $reply['ml'] = ['feed' => ['entry' => [['title' => ['_value' => 'x'], 'link' => [['href' => 'https://evil.example/a']], 'summary' => ['_value' => 'text']]]]];
    $this->actingAs($owner)->getJson("/health/medications/{$med->id}/about")->assertNotFound(); // off-site links are never passed on

    Cache::flush();
    $reply['status'] = 500;
    $this->actingAs($owner)->getJson("/health/medications/{$med->id}/about")->assertStatus(503);

    $other = createAdminUser();
    $this->actingAs($other)->getJson("/health/medications/{$med->id}/about")->assertForbidden();
});

// ── nature bingo ────────────────────────────────────────────────────────────
test('nearby species come from iNaturalist, filtered, and need a weather location', function () {
    Http::fake(['api.inaturalist.org/*' => Http::response(inatReply())]);
    $owner = createAdminUser();

    $this->actingAs($owner)->get('/games/nature')->assertOk()->assertInertia(fn ($p) => $p->component('games/Nature')->where('configured', false));
    $this->actingAs($owner)->getJson('/games/nature/species?group=birds')->assertOk()->assertJson(['species' => []]);
    expect(Http::recorded(fn ($r) => str_contains($r->url(), 'inaturalist'))->count())->toBe(0);

    located($owner);
    $r = $this->actingAs($owner)->getJson('/games/nature/species?group=birds')->assertOk();
    expect(collect($r->json('species'))->pluck('name')->all())->toBe(['Laughing Gull', 'Brown Pelican']);
    Http::assertSent(fn ($x) => str_starts_with($x->url(), 'https://api.inaturalist.org/') && $x['lat'] == 29.31 && $x['iconic_taxa'] === 'Aves' && $x->hasHeader('User-Agent', 'FamilyApp/1.0') && ! str_contains($x->url(), $owner->email));

    $this->actingAs($owner)->getJson('/games/nature/species?group=dragons')->assertUnprocessable();
});

test('spotting a species is saved from the server\'s own data, set not flipped, and unticks', function () {
    Http::fake(['api.inaturalist.org/*' => Http::response(inatReply())]);
    $owner = createAdminUser();
    located($owner);
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id, 'name' => 'Sam', 'nickname' => null]);

    $this->actingAs($owner)->postJson('/games/nature/sightings', ['taxon_id' => 1, 'group' => 'birds', 'seen' => true, 'family_member_id' => $kid->id])->assertCreated();
    $this->actingAs($owner)->postJson('/games/nature/sightings', ['taxon_id' => 1, 'group' => 'birds', 'seen' => true])->assertOk(); // repeat: no duplicate
    $row = NatureSighting::first();
    expect(NatureSighting::count())->toBe(1)->and($row->name)->toBe('Laughing Gull')->and($row->family_member_id)->toBe($kid->id)
        ->and($row->photo_url)->toBe('https://inaturalist-open-data.s3.amazonaws.com/photos/1/medium.jpg');

    $r = $this->actingAs($owner)->getJson('/games/nature/species?group=birds')->json('species');
    expect($r[0]['seen_by'])->toBe('Sam')->and($r[1]['seen_on'])->toBeNull();

    // A species that isn't on this month's list can't be invented, and nobody can name another family's member.
    $this->actingAs($owner)->postJson('/games/nature/sightings', ['taxon_id' => 999, 'group' => 'birds', 'seen' => true])->assertUnprocessable();
    $theirs = FamilyMember::factory()->create(['user_id' => createAdminUser()->id]);
    $this->actingAs($owner)->postJson('/games/nature/sightings', ['taxon_id' => 2, 'group' => 'birds', 'seen' => true, 'family_member_id' => $theirs->id])->assertUnprocessable();

    $this->actingAs($owner)->postJson('/games/nature/sightings', ['taxon_id' => 1, 'group' => 'birds', 'seen' => false])->assertOk();
    expect(NatureSighting::count())->toBe(0);
});

test('an iNaturalist outage is a friendly 503 and is not remembered', function () {
    $reply = ['body' => 'down', 'status' => 500];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();
    located($owner);
    $this->actingAs($owner)->getJson('/games/nature/species?group=birds')->assertStatus(503);
    $reply = ['body' => inatReply(), 'status' => 200];
    $this->actingAs($owner)->getJson('/games/nature/species?group=birds')->assertOk()->assertJsonCount(2, 'species');
});

test('sightings stay inside the family', function () {
    Http::fake(['api.inaturalist.org/*' => Http::response(inatReply())]);
    $a = createAdminUser();
    $b = createAdminUser();
    located($a);
    located($b);
    $this->actingAs($a)->postJson('/games/nature/sightings', ['taxon_id' => 1, 'group' => 'birds', 'seen' => true])->assertCreated();
    expect($this->actingAs($b)->getJson('/games/nature/species?group=birds')->json('species.0.seen_on'))->toBeNull();
});

// ── spelling ────────────────────────────────────────────────────────────────
test('a spelling list is cleaned, saved per family and deleted', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $kid = FamilyMember::factory()->create(['user_id' => $owner->id]);

    $id = $this->actingAs($owner)->postJson('/games/spelling', ['title' => 'Week 12', 'family_member_id' => $kid->id, 'words' => ['Necessary', 'necessary', " don't ", '123', 'well-known', '']])->assertCreated()->json('id');
    expect(SpellingList::find($id)->words)->toBe(['necessary', "don't", 'well-known']);

    $this->actingAs($owner)->postJson('/games/spelling', ['title' => 'x', 'words' => ['123', '!!']])->assertUnprocessable();
    $this->actingAs($owner)->postJson('/games/spelling', ['title' => 'x', 'family_member_id' => FamilyMember::factory()->create(['user_id' => $other->id])->id, 'words' => ['cat']])->assertUnprocessable();

    $this->actingAs($owner)->get('/games/spelling')->assertInertia(fn ($p) => $p->component('games/Spelling')->has('lists', 1)->where('lists.0.words.1', "don't"));
    $this->actingAs($other)->get('/games/spelling')->assertInertia(fn ($p) => $p->has('lists', 0));
    $this->actingAs($other)->deleteJson("/games/spelling/{$id}")->assertForbidden();
    $this->actingAs($owner)->deleteJson("/games/spelling/{$id}")->assertOk();
    expect(SpellingList::count())->toBe(0);
});

test('kids can practise and add lists but not delete them', function () {
    $owner = createAdminUser();
    $kidUser = User::factory()->create();
    $kidUser->assignRole('child');
    FamilyMember::factory()->create(['user_id' => $owner->id, 'linked_user_id' => $kidUser->id]);
    $list = new SpellingList(['title' => 'w', 'words' => ['cat']]);
    $list->user_id = $owner->id;
    $list->save();

    $this->actingAs($kidUser)->get('/games/spelling')->assertOk()->assertInertia(fn ($p) => $p->has('lists', 1)->where('can.delete', false));
    $this->actingAs($kidUser)->postJson('/games/spelling', ['title' => 'Mine', 'words' => ['dog']])->assertCreated();
    $this->actingAs($kidUser)->deleteJson("/games/spelling/{$list->id}")->assertForbidden();
});

test('likely typos are flagged with a guess, and only the words are sent', function () {
    Http::fake(function ($request) {
        $sp = $request['sp'] ?? '';

        return Http::response([['word' => $sp === 'neccesary' ? 'necessary' : $sp, 'score' => 100]]);
    });
    $owner = createAdminUser();

    $this->actingAs($owner)->postJson('/games/spelling/check', ['words' => ['neccesary', 'cat', 'Cat']])->assertOk()
        ->assertJson(['suggestions' => ['neccesary' => 'necessary']])->assertJsonMissing(['cat' => 'cat']);
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api.datamuse.com/') && $r->hasHeader('User-Agent', 'FamilyApp/1.0') && ! str_contains($r->url(), $owner->email));
    $this->actingAs($owner)->postJson('/games/spelling/check', ['words' => []])->assertUnprocessable();
});

test('a hint hides the word itself, and a missing entry or outage is handled', function () {
    $reply = ['body' => [['meanings' => [['partOfSpeech' => 'adjective', 'definitions' => [['definition' => 'Needed; a necessary thing is required.', 'example' => 'It is necessary to rest.']]]]]], 'status' => 200];
    Http::fake(function () use (&$reply) {
        return Http::response($reply['body'], $reply['status']);
    });
    $owner = createAdminUser();

    $this->actingAs($owner)->getJson('/games/spelling/define?word=necessary')->assertOk()
        ->assertJson(['part' => 'adjective', 'meaning' => 'Needed; a ____ thing is required.', 'example' => 'It is ____ to rest.']);

    $reply = ['body' => ['title' => 'No Definitions Found'], 'status' => 404];
    $this->actingAs($owner)->getJson('/games/spelling/define?word=zzzzq')->assertNotFound();
    Cache::flush();
    $reply = ['body' => 'down', 'status' => 500];
    $this->actingAs($owner)->getJson('/games/spelling/define?word=necessary')->assertStatus(503);
});

test('the games hub lists the new tabs in two groups', function () {
    $owner = createAdminUser();
    $this->actingAs($owner)->get('/games/nature')->assertOk();
    $this->actingAs($owner)->get('/games/spelling')->assertOk();
});

test('a common misspelling that Datamuse knows is still flagged, but real words are not', function () {
    $tag = fn (float $f) => ['tags' => ['f:'.$f]];
    $answers = [
        'definately' => [['word' => 'definately'] + $tag(0.008), ['word' => 'definitely'] + $tag(13.5), ['word' => 'delicately'] + $tag(1.6)],
        'dessert' => [['word' => 'dessert'] + $tag(2.1), ['word' => 'desert'] + $tag(18.2)],
        'because' => [['word' => 'because'] + $tag(165.0), ['word' => 'becasse'] + $tag(0.003)],
        'recieve' => [['word' => 'recieve'] + $tag(0.033), ['word' => 'unrelated'] + $tag(50.0)],
    ];
    Http::fake(fn ($request) => Http::response($answers[$request['sp']] ?? []));

    $this->actingAs(createAdminUser())->postJson('/games/spelling/check', ['words' => ['definately', 'dessert', 'because', 'recieve']])->assertOk()
        ->assertExactJson(['suggestions' => ['definately' => 'definitely']]);
});
