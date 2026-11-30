<?php

test('the accent colour comes from the cookie and is rendered into <html> (no flash)', function () {
    $this->withUnencryptedCookie('accent', 'violet')->get('/login')->assertSee('data-accent="violet"', false);
});

test('an unknown or missing accent falls back to the default', function () {
    $this->get('/login')->assertSee('data-accent="blue"', false);
    $this->withUnencryptedCookie('accent', 'hotpink"><script>')->get('/login')->assertSee('data-accent="blue"', false)->assertDontSee('hotpink', false);
});

test('every accent the picker offers has a stylesheet block', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    foreach (\App\Http\Middleware\HandleAppearance::ACCENTS as $key) {
        if ($key === 'graphite') {
            continue; // the neutral defaults
        }
        expect($css)->toContain("html[data-accent='{$key}']")->toContain("html.dark[data-accent='{$key}']");
    }
});

test('text size and motion preferences are rendered from cookies and validated', function () {
    $this->withUnencryptedCookie('textsize', 'xlarge')->withUnencryptedCookie('motion', 'reduced')->get('/login')
        ->assertSee('data-text="xlarge"', false)->assertSee('data-motion="reduced"', false);
    $this->withUnencryptedCookie('textsize', 'huge"><x')->withUnencryptedCookie('motion', 'zzz')->get('/login')
        ->assertSee('data-text="default"', false)->assertSee('data-motion="system"', false);
});

test('a person\'s saved accent follows them to any device and beats the device cookie', function () {
    $user = createAdminUser();

    $this->actingAs($user)->putJson('/settings/accent', ['accent' => 'rose'])->assertNoContent();
    expect($user->fresh()->accent)->toBe('rose');

    // A fresh device (no cookie), and even a device with a different cookie, both show rose.
    $this->actingAs($user)->get('/dashboard')->assertSee('data-accent="rose"', false);
    $this->actingAs($user)->withUnencryptedCookie('accent', 'teal')->get('/dashboard')->assertSee('data-accent="rose"', false);
});

test('the accent endpoint validates and needs a login', function () {
    $this->actingAs(createAdminUser())->putJson('/settings/accent', ['accent' => 'hotpink'])->assertUnprocessable();
    auth()->logout();
    $this->putJson('/settings/accent', ['accent' => 'rose'])->assertUnauthorized();
});
