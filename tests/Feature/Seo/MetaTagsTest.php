<?php

use App\Services\Seo\SeoTags;

/**
 * These assertions read the raw HTML rather than the Inertia page props, and that is the
 * point of the file. Before this work the landing page declared a title and a
 * description in its React <Head> and neither reached the response: there is no SSR
 * process, so every tag a component declares appears only once JavaScript has run. An
 * assertInertia test would have passed on that output. A crawler saw nothing.
 */
test('the landing page carries the default metadata in the served HTML', function () {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('<title data-inertia>Linkerlee — your bookmarks, finally organized</title>', false)
        ->assertSee('<meta name="description" content="A focused, open-source bookmarking tool', false)
        ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
        ->assertSee('<meta property="og:title" content="Linkerlee — your bookmarks, finally organized">', false)
        ->assertSee('<meta property="og:type" content="website">', false)
        ->assertSee('<meta property="og:site_name" content="'.config('seo.organization.name').'">', false)
        ->assertSee('<meta property="og:locale" content="en_US">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
});

test('og:image and twitter:image are absolute URLs', function () {
    $response = $this->get('/');

    $response->assertSee('<meta property="og:image" content="'.url('/og-image.png').'">', false)
        ->assertSee('<meta name="twitter:image" content="'.url('/og-image.png').'">', false);
});

test('the og:image file exists at the path the metadata advertises', function () {
    expect(public_path('og-image.png'))->toBeFile();

    // Below 1200x630 every platform falls back to a small thumbnail or to no image.
    $size = getimagesize(public_path('og-image.png'));

    expect($size[0])->toBe(1200)
        ->and($size[1])->toBe(630);
});

test('each metadata tag appears exactly once', function () {
    // Inertia's head manager does not own Blade-rendered tags, so a description left
    // in a React <Head> as well as in config would end up in the DOM twice and hand
    // crawlers two competing values.
    $html = $this->get('/')->getContent();

    expect(substr_count($html, 'name="description"'))->toBe(1)
        ->and(substr_count($html, 'rel="canonical"'))->toBe(1)
        ->and(substr_count($html, 'property="og:title"'))->toBe(1)
        ->and(substr_count($html, '<title'))->toBe(1);
});

test('the legal pages carry their own title and description', function () {
    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('<title data-inertia>Privacy Policy · Linkerlee</title>', false)
        ->assertSee('What Linkerlee stores, what it never collects', false)
        ->assertSee('<link rel="canonical" href="'.route('legal.privacy').'">', false);

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('<title data-inertia>Terms of Service · Linkerlee</title>', false)
        ->assertSee('The agreement between you and Linkerlee', false)
        ->assertSee('<link rel="canonical" href="'.route('legal.terms').'">', false);
});

test('a share page is titled after its collection so pasted links unfurl', function () {
    $url = shareUrl();

    $this->get($url)
        ->assertOk()
        ->assertSee('<title data-inertia>Reading list · Linkerlee</title>', false)
        ->assertSee('<meta property="og:title" content="Reading list · Linkerlee">', false)
        ->assertSee('<link rel="canonical" href="'.$url.'">', false);
});

test('a search query on a share page does not become a second canonical', function () {
    // og:url is set from the canonical, so both have to shed the query: otherwise every
    // search a visitor runs is a distinct URL claiming to be its own page.
    $url = shareUrl();

    $this->get($url.'?search=laravel')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$url.'">', false)
        ->assertSee('<meta property="og:url" content="'.$url.'">', false);
});

test('a page that sets nothing still gets the default title and description', function () {
    // Fortify's own routes never touch SeoTags, so they exercise the fallback.
    $this->get('/login')
        ->assertOk()
        ->assertSee('<title data-inertia>Linkerlee — your bookmarks, finally organized</title>', false)
        ->assertSee('<meta name="description" content="A focused, open-source bookmarking tool', false);
});

test('a title set to an empty string does not beat the default', function () {
    $seo = app(SeoTags::class);

    $seo->title('')->description('   ');

    expect($seo->resolvedTitle())->toBe(config('seo.defaults.title'))
        ->and($seo->resolvedDescription())->toBe(config('seo.defaults.description'));
});

test('a canonical pointing at another host is refused', function () {
    $seo = app(SeoTags::class);

    // The value also becomes og:url, so a foreign host would tell every crawler the
    // page lives somewhere else.
    $seo->canonical('https://evil.example.com/linkerlee');

    expect($seo->resolvedCanonical())->not->toBe('https://evil.example.com/linkerlee');
});

test('a relative canonical is refused', function () {
    $seo = app(SeoTags::class);

    $seo->canonical('/somewhere-else');

    expect($seo->resolvedCanonical())->not->toBe('/somewhere-else');
});

test('the landing description still calls linkerlee open source', function () {
    // Moved here from tests/Unit/LandingOpenSourceTest when the copy left the React
    // <Head> for config, and worth keeping: "open source" is the landing page's
    // strongest differentiator and the description is what a search result shows.
    expect(config('seo.defaults.description'))->toContain('open-source bookmarking tool');

    $this->get('/')->assertSee('open-source bookmarking tool', false);
});

test('one request\'s metadata cannot leak into the next', function () {
    // SeoTags is a scoped binding, and scoped bindings are only released by
    // forgetScopedInstances(), which Octane and the queue worker call but the HTTP
    // kernel does not. Under PHP-FPM the container is new per request so this never
    // showed; the test client serves many requests from one container, and before
    // SeoMiddleware started forgetting the instance the second page below inherited the
    // first page's title.
    $this->get(route('legal.privacy'))->assertOk();

    $this->get('/login')
        ->assertOk()
        ->assertSee('<title data-inertia>'.config('seo.defaults.title').'</title>', false)
        ->assertDontSee('Privacy Policy', false);
});

test('a controller route served twice keeps its metadata the second time', function () {
    // The router caches a controller instance on its Route, so a controller that took
    // SeoTags in its constructor holds the instance from its first request. Any reset
    // that swaps the instance rather than clearing it leaves that controller writing
    // into an object the view no longer renders.
    $this->get(route('legal.privacy'))->assertOk();

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('<title data-inertia>Privacy Policy · Linkerlee</title>', false);

    $share = shareUrl('Reading list');
    $this->get($share)->assertOk();

    $this->get($share)
        ->assertOk()
        ->assertSee('<title data-inertia>Reading list · Linkerlee</title>', false);
});

test('the landing page graph does not leak onto a later page', function () {
    $this->get('/')->assertOk();

    $html = $this->get(route('legal.terms'))->getContent();

    expect($html)->not->toContain('SoftwareApplication')
        ->and($html)->not->toContain('FAQPage');
});
