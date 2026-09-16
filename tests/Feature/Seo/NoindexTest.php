<?php

use App\Models\User;

test('the public pages are indexable', function () {
    // The inverse of the rest of this file, and the one that would catch a pattern
    // broad enough to de-index the site: `links*` would match nothing here, but a
    // pattern like `*` or a stray `/` would.
    foreach (['/', route('legal.privacy'), route('legal.terms')] as $url) {
        $response = $this->get($url);

        expect($response->headers->get('X-Robots-Tag'))->toBeNull("{$url} is marked noindex");
        $response->assertDontSee('name="robots"', false);
    }
});

test('the auth pages are noindex in both the tag and the header', function () {
    foreach (['/login', '/register', '/forgot-password'] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }
});

test('a shared collection is noindex although it is public', function () {
    // Unguessable is not the same as private: a collection shared with three
    // colleagues should not turn up in a search for its owner's name.
    $this->get(shareUrl())
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('a JSON endpoint carries the header it has no head for', function () {
    // The reason the header exists alongside the meta tag: this response is an array,
    // so there is nowhere to put a tag.
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/all-tags')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('the redirect an unauthenticated crawler gets still carries the header', function () {
    // This response never passes back through SeoMiddleware — the auth middleware
    // throws out of the pipeline and Laravel renders the redirect from the exception
    // handler. bootstrap/app.php is what marks it.
    $this->get('/dashboard')
        ->assertRedirect()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('an authenticated app page is noindex', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/links')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('a settings page is noindex', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/settings/profile')
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('every noindex pattern matches at least one registered route', function () {
    // A pattern that matches nothing is a page left quietly indexable — a typo in the
    // list is invisible otherwise. Each pattern is checked against the concrete paths
    // the router serves, with route parameters filled in: `{param}` becomes one
    // segment, and `{param?}` yields both the path with it and the path without.
    expect(config('seo.noindex'))->not->toBeEmpty();

    $paths = collect(Route::getRoutes()->getRoutes())
        ->flatMap(function ($route): array {
            $uri = $route->uri();

            if (! str_contains($uri, '{')) {
                return [$uri];
            }

            $filled = preg_replace('/\{[^}?]+\??\}/', 'x', $uri);
            $withoutOptional = trim(preg_replace('/\/?\{[^}]+\?\}/', '', $uri), '/');

            return [$filled, $withoutOptional];
        })
        ->filter()
        ->unique();

    foreach (config('seo.noindex') as $pattern) {
        expect($paths->contains(fn (string $path): bool => Str::is($pattern, $path)))
            ->toBeTrue("noindex pattern '{$pattern}' matches no registered route");
    }
});

test('every crawlable web page is either deliberately public or noindex', function () {
    // The mirror of the test above, and the one that catches a real gap rather than a
    // typo: `settings/*` does not match the bare `settings` redirect route under
    // Str::is, so /settings — the one settings URL a human would guess — was crawlable
    // and indexable until this test existed.
    $public = ['/', 'privacy', 'terms', 'sitemap.xml'];

    $unmarked = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true))
        ->filter(fn ($route): bool => in_array('web', $route->gatherMiddleware(), true))
        ->map(fn ($route): string => $route->uri())
        ->unique()
        ->reject(fn (string $uri): bool => in_array($uri, $public, true))
        ->reject(function (string $uri): bool {
            // Route parameters stand for one segment of anything, the same way `*` does
            // in a noindex pattern.
            $path = preg_replace('/\{[^}?]+\??\}/', 'x', $uri);

            return Str::is(config('seo.noindex'), $path);
        })
        ->values();

    expect($unmarked->all())->toBe([], 'these crawlable pages carry no noindex: '.$unmarked->implode(', '));
});

test('any route a guest can actually read outside the web group is disallowed', function () {
    // SeoMiddleware only runs in the `web` group, so /up and /storage/{path} can carry
    // no tag and no header however they are listed under seo.noindex — robots.txt is the
    // only lever that reaches them. Rather than reasoning about which routes those are,
    // this asks the application: anything outside the group that answers a guest with
    // 200 is indexable, and must be disallowed. The log-viewer and API routes answer
    // 401/403, which is its own protection.
    $disallowed = collect(config('seo.robots.disallow'))
        ->map(fn (string $path): string => trim($path, '/'));

    $readable = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => in_array('GET', $route->methods(), true))
        ->reject(fn ($route): bool => in_array('web', $route->gatherMiddleware(), true))
        ->map(fn ($route): string => $route->uri())
        ->unique()
        ->reject(fn (string $uri): bool => str_contains($uri, '{'))
        ->filter(fn (string $uri): bool => $this->get('/'.$uri)->status() === 200)
        ->reject(fn (string $uri): bool => $disallowed->contains(
            fn (string $prefix): bool => str_starts_with($uri, $prefix)
        ))
        ->values();

    expect($readable->all())->toBe([], 'a guest gets 200 and nothing keeps it out of the index: '.$readable->implode(', '));
});

test('the storage route is disallowed, because it serves files to anyone', function () {
    // Parameterised, so the test above cannot probe it: /storage/{path} is registered
    // outside the web group and serves real files with no authentication.
    expect(config('seo.robots.disallow'))->toContain('/storage/');
});
