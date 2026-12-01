<?php

use App\Support\RichText;

test('sanitize keeps formatting but drops scripts, handlers and unsafe links', function () {
    $dirty = '<p onclick="x()">Hi <strong style="color:red">there</strong><script>alert(1)</script></p>'
        .'<a href="javascript:alert(1)">bad</a> <a href=" JaVaScRiPt:alert(1)">bad2</a> <a href="https://ok.test/x?a=1&b=2" onclick="y()">good</a>'
        .'<img src=x onerror=alert(1)><iframe src="//evil"></iframe><ul><li><p>one</p></li></ul>';

    $clean = RichText::sanitize($dirty);

    expect($clean)->toContain('<strong>there</strong>')->toContain('<ul><li><p>one</p></li></ul>')
        ->toContain('<a href="https://ok.test/x?a=1&amp;b=2" target="_blank" rel="noopener noreferrer nofollow">good</a>')
        ->not->toContain('script')->not->toContain('onclick')->not->toContain('javascript')
        ->not->toContain('onerror')->not->toContain('iframe')->not->toContain('style=')->not->toContain('<img');
    expect($clean)->toContain('bad')->toContain('bad2'); // link text survives, link does not
});

test('empty editor output becomes null and plain text is left alone', function () {
    expect(RichText::sanitize('<p></p>'))->toBeNull()
        ->and(RichText::sanitize('  '))->toBeNull()
        ->and(RichText::sanitize("Step one\n\nStep <two> & more"))->toBe("Step one\n\nStep <two> & more")
        ->and(RichText::sanitize('<p>Keep</p><hr>'))->toContain('<hr>');
});

test('headings and legacy tags are normalised', function () {
    expect(RichText::sanitize('<h1>Big</h1><b>b</b><i>i</i>'))->toBe('<h2>Big</h2><strong>b</strong><em>i</em>');
});

test('text flattens rich text to readable lines', function () {
    $html = '<p>Mix <strong>well</strong></p><ol><li><p>Chop</p></li><li>Stir &amp; serve</li></ol><ul><li>Salt</li></ul>';

    expect(RichText::text($html))->toBe("Mix well\n\n1. Chop\n2. Stir & serve\n\n• Salt");
    expect(RichText::text("plain\ntext"))->toBe("plain\ntext");
    expect(RichText::excerpt($html, 20))->toBe('Mix well 1. Chop 2.…');
});
