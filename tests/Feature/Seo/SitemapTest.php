<?php

use App\Services\Seo\Sitemap;

test('the sitemap is served as XML', function () {
    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
});

test('the sitemap is well-formed XML with the sitemaps.org namespace', function () {
    $xml = $this->get('/sitemap.xml')->getContent();

    // The declaration must be the first byte: a Blade view with a stray leading
    // newline is the classic way to make a sitemap unparseable, which is why this is
    // rendered with XMLWriter.
    expect($xml)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>');

    $document = simplexml_load_string($xml);

    expect($document)->not->toBeFalse()
        ->and($document->getName())->toBe('urlset')
        // The literal, not Sitemap::NAMESPACE — render() writes that same constant, so
        // comparing the two passes even when the URI is wrong, and a wrong namespace
        // makes Google reject the entire sitemap.
        ->and((string) $document->getDocNamespaces()[''])
        ->toBe('http://www.sitemaps.org/schemas/sitemap/0.9');
});

test('every URL in the sitemap is one the site actually serves', function () {
    $urls = app(Sitemap::class)->urls();

    // Asserted before the loop: an empty sitemap would make every iteration below
    // vacuous and the test would pass while advertising nothing.
    expect($urls)->not->toBeEmpty();

    foreach ($urls as $url) {
        $path = parse_url($url['loc'], PHP_URL_PATH) ?? '/';

        // Named per URL rather than asserting a count, so a failure says which one.
        expect($this->get($path)->status())
            ->toBe(200, "sitemap advertises {$url['loc']} which does not return 200");
    }
});

test('the sitemap advertises no URL twice', function () {
    $locs = app(Sitemap::class)->urls()->pluck('loc');

    expect($locs->duplicates())->toBeEmpty();
});

test('the sitemap contains the public pages and nothing behind auth', function () {
    $locs = app(Sitemap::class)->urls()->pluck('loc')->all();

    expect($locs)->toContain(url('/'))
        ->and($locs)->toContain(url('privacy'))
        ->and($locs)->toContain(url('terms'))
        ->and($locs)->not->toContain(url('dashboard'))
        ->and($locs)->not->toContain(url('links'));
});

test('a noindex path is dropped even when the config lists it', function () {
    // The two lists are edited months apart, and a sitemap that advertises a page
    // carrying a noindex tag is reported as an error in Search Console. The sitemap
    // defers to the noindex list rather than trusting its own.
    config()->set('seo.sitemap.static', ['/' => 'weekly', 'dashboard' => 'daily', 'share/abc123' => 'daily']);

    $locs = app(Sitemap::class)->urls()->pluck('loc')->all();

    expect($locs)->toBe([url('/')]);
});

test('the rendered document carries a changefreq for every URL', function () {
    $document = simplexml_load_string($this->get('/sitemap.xml')->getContent());

    expect($document->url)->toHaveCount(app(Sitemap::class)->urls()->count());

    foreach ($document->url as $url) {
        expect((string) $url->loc)->not->toBeEmpty()
            ->and((string) $url->changefreq)->not->toBeEmpty();
    }
});

test('the sitemap is cached so a crawler cannot make it rebuild on every hit', function () {
    $this->get('/sitemap.xml')->assertOk();

    expect(cache()->has(Sitemap::CACHE_KEY.':'.parse_url(config('app.url'), PHP_URL_HOST)))
        ->toBeTrue();
});

test('the sitemap is cached per host, so one hostname cannot poison another', function () {
    // Every <loc> comes from url(), which follows the request host. A document cached
    // under one hostname and served under another advertises cross-host URLs, and Google
    // rejects the whole file rather than the offending line.
    $this->get('/sitemap.xml')->assertOk();

    $other = $this->withServerVariables(['HTTP_HOST' => 'other.test'])
        ->get('http://other.test/sitemap.xml');

    expect($other->getContent())->toContain('http://other.test')
        ->and($other->getContent())->not->toContain(parse_url(config('app.url'), PHP_URL_HOST));
});
