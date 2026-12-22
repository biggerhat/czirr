<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Cache::flush());

test('a barcode becomes a product name, and only the digits are sent', function () {
    Http::fake(['world.openfoodfacts.org/*' => Http::response(['status' => 1, 'product' => ['product_name' => 'Creamy Peanut Butter', 'generic_name' => 'Peanut butter', 'brands' => 'Jif,Smucker', 'quantity' => '16 oz']])]);

    $this->actingAs(createAdminUser())->getJson('/products/barcode/0051500240809')->assertOk()
        ->assertJson(['name' => 'Creamy Peanut Butter', 'generic' => 'Peanut butter', 'brand' => 'Jif', 'quantity' => '16 oz']);

    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://world.openfoodfacts.org/api/v2/product/0051500240809.json')
        && $r->hasHeader('User-Agent', 'FamilyApp/1.0'));

    // Second ask is served from the cache.
    $this->getJson('/products/barcode/0051500240809')->assertOk();
    Http::assertSentCount(1);
});

test('unknown products are a friendly 404 (and remembered briefly); bad codes never reach the network', function () {
    Http::fake(['*' => Http::response(['status' => 0])]);
    $this->actingAs(createAdminUser());

    $this->getJson('/products/barcode/12345678')->assertNotFound();
    $this->getJson('/products/barcode/12345678')->assertNotFound();
    Http::assertSentCount(1);

    foreach (['abc', '123', '1234567890123456', '1234567x'] as $bad) {
        $this->getJson("/products/barcode/{$bad}")->assertStatus(422);
    }
    Http::assertSentCount(1);
});

test('an outage is a 503 (not "unknown product") and is not cached', function () {
    Http::fake(['*' => Http::sequence()->push('', 503)->push(['status' => 1, 'product' => ['product_name' => 'Oat milk']])]);
    $this->actingAs(createAdminUser())->getJson('/products/barcode/12345670')->assertStatus(503);

    $this->getJson('/products/barcode/12345670')->assertOk()->assertJson(['name' => 'Oat milk']);
});

test('people without list access cannot look products up', function () {
    Http::fake();
    createAdminUser(); // seeds the permissions
    Spatie\Permission\Models\Role::create(['name' => 'lookonly'])->givePermissionTo('pets.view');
    $viewer = createUserWithRole('lookonly');

    $this->actingAs($viewer)->getJson('/products/barcode/12345670')->assertForbidden();
    Http::assertNothingSent();
});
