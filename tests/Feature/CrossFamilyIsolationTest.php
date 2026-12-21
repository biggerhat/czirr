<?php

use App\Models\Event;
use App\Models\Pet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;

/**
 * Every route that binds a family-owned model from the URL must run behind `owns.models`,
 * so forgetting an ownership check in a new controller can't expose another family's data.
 */
test('every route binding a family-owned model is behind the ownership middleware', function () {
    // Public, signed/tokened routes with no logged-in viewer; their controllers check the share itself.
    // Personal API tokens belong to one user, not a family: the controller 404s anyone but the owner (ApiTokenTest).
    $publicByDesign = ['s/file/{share}/{mediaItem}/{kind}', 'settings/api-tokens/{apiToken}'];
    $unprotected = [];

    foreach (Route::getRoutes() as $route) {
        /** @var LaravelRoute $route */
        $bound = collect($route->signatureParameters(['subClass' => Model::class]))
            ->filter(fn (ReflectionParameter $p) => in_array($p->getName(), $route->parameterNames(), true))
            ->map(fn (ReflectionParameter $p) => ltrim((string) $p->getType(), '?'))
            ->filter(fn (string $class) => class_exists($class) && Schema::hasColumn((new $class)->getTable(), 'user_id'));

        if ($bound->isNotEmpty() && ! in_array($route->uri(), $publicByDesign, true) && ! in_array('owns.models', $route->gatherMiddleware(), true)) {
            $unprotected[] = $route->methods()[0].' /'.$route->uri().' ('.$bound->implode(', ').')';
        }
    }

    expect($unprotected)->toBe([]);
});

test('another family gets turned away from your records on every kind of route', function () {
    $owner = createAdminUser();
    $intruder = createAdminUser();
    $pet = $owner->pets()->create(['name' => 'Biscuit', 'species' => 'dog']);
    $event = Event::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($intruder)->get("/pets/{$pet->id}")->assertForbidden();
    $this->actingAs($intruder)->putJson("/pets/{$pet->id}", ['name' => 'x', 'species' => 'dog'])->assertForbidden();
    $this->actingAs($intruder)->deleteJson("/pets/{$pet->id}")->assertForbidden();
    $this->actingAs($intruder)->putJson("/events/{$event->id}", ['title' => 'x'])->assertForbidden();
    expect(Pet::count())->toBe(1);

    // The owner still gets through.
    $this->actingAs($owner)->get("/pets/{$pet->id}")->assertOk();
});
