<?php

use App\Models\Vehicle;
use App\Models\VehicleRecord;
use App\Notifications\PushAlert;
use App\Services\HeadsUp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;

test('vehicles are parents only', function () {
    $owner = createAdminUser();
    $kid = createUserWithRole('child');
    $this->actingAs($kid)->get('/vehicles')->assertForbidden();
    $this->actingAs($kid)->postJson('/vehicles', ['name' => 'Van'])->assertForbidden();
    $this->actingAs($owner)->get('/vehicles')->assertOk();
});

test('a vehicle collects service records and keeps the newest odometer', function () {
    $owner = createAdminUser();
    $id = $this->actingAs($owner)->postJson('/vehicles', ['name' => "Mom's van", 'make' => 'Honda', 'year' => 2019, 'odometer' => 40000])->assertCreated()->json('id');

    $this->actingAs($owner)->postJson("/vehicles/{$id}/records", ['title' => 'Oil change', 'occurred_on' => now()->toDateString(), 'odometer' => 42000, 'cost' => '59.99', 'next_due_on' => now()->addMonths(6)->toDateString()])->assertCreated();
    $this->actingAs($owner)->postJson("/vehicles/{$id}/records", ['title' => 'Old one', 'occurred_on' => now()->subYear()->toDateString(), 'odometer' => 30000])->assertCreated();
    $this->actingAs($owner)->postJson("/vehicles/{$id}/records", ['title' => 'Bad', 'occurred_on' => now()->toDateString(), 'next_due_on' => now()->subDay()->toDateString()])->assertUnprocessable();

    expect(Vehicle::find($id)->odometer)->toBe(42000)
        ->and(VehicleRecord::where('title', 'Oil change')->first()->cost_cents)->toBe(5999);

    $this->actingAs($owner)->get('/vehicles')->assertInertia(fn ($p) => $p
        ->has('vehicles', 1)->has('vehicles.0.records', 2)->has('vehicles.0.due', 1)->where('vehicles.0.spent_year', 59.99));
});

test('doing a job again retires the old due date', function () {
    $owner = createAdminUser();
    $v = $owner->vehicles()->create(['name' => 'Truck']);
    $mk = function (string $on, ?string $due) use ($owner, $v) {
        $r = new VehicleRecord(['title' => 'Oil change', 'occurred_on' => $on, 'next_due_on' => $due]);
        $r->user_id = $owner->id;
        $r->vehicle_id = $v->id;
        $r->save();
    };
    $mk('2026-01-01', '2026-07-01');
    $this->actingAs($owner)->get('/vehicles')->assertInertia(fn ($p) => $p->has('vehicles.0.due', 1));
    $mk('2026-07-05', null);
    $this->actingAs($owner)->get('/vehicles')->assertInertia(fn ($p) => $p->has('vehicles.0.due', 0));
});

test('another family cannot see or change your vehicles', function () {
    $owner = createAdminUser();
    $other = createAdminUser();
    $v = $owner->vehicles()->create(['name' => 'Truck']);
    $this->actingAs($other)->get('/vehicles')->assertInertia(fn ($p) => $p->has('vehicles', 0));
    $this->actingAs($other)->putJson("/vehicles/{$v->id}", ['name' => 'Mine now'])->assertForbidden();
    $this->actingAs($other)->postJson("/vehicles/{$v->id}/records", ['title' => 'x', 'occurred_on' => now()->toDateString()])->assertForbidden();
    $this->actingAs($other)->deleteJson("/vehicles/{$v->id}")->assertForbidden();
    $this->actingAs($owner)->deleteJson("/vehicles/{$v->id}")->assertNoContent();
});

test('heads up and the 9 am reminder cover what is due', function () {
    Carbon::setTestNow('2027-03-03 09:00:00');
    Notification::fake();
    $owner = createAdminUser();
    $owner->forceFill(['timezone' => 'UTC', 'email_verified_at' => now()])->save();
    $v = $owner->vehicles()->create(['name' => 'Truck']);
    foreach ([['Registration', '2027-03-10'], ['Insurance', '2027-02-20'], ['Tires', '2027-09-01']] as [$title, $due]) {
        $r = new VehicleRecord(['title' => $title, 'occurred_on' => '2026-03-01', 'next_due_on' => $due]);
        $r->user_id = $owner->id;
        $r->vehicle_id = $v->id;
        $r->save();
    }

    $keys = collect(app(HeadsUp::class)->for($owner))->pluck('key');
    expect($keys)->toContain('vehicle-late')->toContain('vehicle-soon');

    $this->artisan('vehicles:remind')->expectsOutputToContain('Sent 1')->assertSuccessful(); // Registration, 7 days out
    Notification::assertSentTo($owner, PushAlert::class, fn ($n) => $n->title === 'Registration is due in 7 days' && $n->body === 'Truck');
    $this->artisan('vehicles:remind')->expectsOutputToContain('Sent 0')->assertSuccessful();
    Carbon::setTestNow();
});

test('vehicles show in search for parents only', function () {
    $owner = createAdminUser();
    $owner->vehicles()->create(['name' => 'Blue Subaru', 'make' => 'Subaru']);
    $res = $this->actingAs($owner)->getJson('/search?q=subaru')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'vehicles')['items'][0]['title'] ?? null)->toBe('Blue Subaru');
    $kid = createUserWithRole('child');
    $res = $this->actingAs($kid)->getJson('/search?q=subaru')->assertOk()->json();
    expect(collect($res['sections'] ?? $res)->firstWhere('key', 'vehicles'))->toBeNull();
});
