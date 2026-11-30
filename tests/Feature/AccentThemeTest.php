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
