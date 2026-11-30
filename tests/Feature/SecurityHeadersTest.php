<?php

test('responses carry baseline security headers', function () {
    $res = $this->get('/');

    $res->assertHeader('X-Content-Type-Options', 'nosniff');
    $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($res->headers->has('Strict-Transport-Security'))->toBeFalse(); // plain http in tests
});

test('hsts is only sent over https', function () {
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});

test('the authenticated app is rate limited per user', function () {
    $user = createAdminUser();

    foreach (range(1, 300) as $i) {
        $this->actingAs($user)->get('/calendar')->assertSuccessful();
    }
    $this->actingAs($user)->get('/calendar')->assertStatus(429);
});

test('pages carry a nonce-based content security policy (report-only by default)', function () {
    $res = $this->get('/login');

    $csp = $res->headers->get('Content-Security-Policy-Report-Only');
    expect($csp)->toContain("object-src 'none'")->toContain("frame-ancestors 'self'");
    expect($res->headers->has('Content-Security-Policy'))->toBeFalse();

    preg_match("/'nonce-([^']+)'/", $csp, $m);
    expect($m[1] ?? null)->not->toBeEmpty();
    // The inline theme script carries the same nonce, so it runs under script-src.
    expect($res->getContent())->toContain('nonce="'.$m[1].'"');
});

test('enforce mode sends the blocking header, off mode sends none', function () {
    config(['security.csp' => 'enforce']);
    $this->get('/login')->assertHeader('Content-Security-Policy');

    config(['security.csp' => 'off']);
    $res = $this->get('/login');
    expect($res->headers->has('Content-Security-Policy'))->toBeFalse();
    expect($res->headers->has('Content-Security-Policy-Report-Only'))->toBeFalse();
});

test('csp violation reports are accepted without a session or csrf token', function () {
    $this->postJson('/csp-report', ['csp-report' => ['blocked-uri' => 'https://evil.test/x.js', 'effective-directive' => 'script-src']])
        ->assertNoContent();
});
