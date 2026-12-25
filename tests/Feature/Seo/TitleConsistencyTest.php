<?php

/**
 * Guards the seam between the title Blade prints and the title Inertia installs on
 * hydration.
 *
 * Inertia's head manager seeds a default title from `titleCallback('')` and commits it
 * as soon as it is created, replacing the `<title data-inertia>` element Blade rendered — it
 * matches on the `data-inertia` attribute (Inertia 3; v2 used a bare `inertia`) and drops
 * any `<title>` without it, not on whether a page declared a title. So the
 * client's title function and `config('seo.defaults')` are not merely "nice to keep in
 * step": if they disagree, every page silently changes title a frame after it loads
 * while crawlers keep reading the server's version, and no server-side assertion can see
 * it. That regression shipped once during this work and was only caught in a browser.
 */
function seoModule(): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/lib/seo.ts');
}

test('the client title constants match the server config', function () {
    expect(seoModule())
        ->toContain("export const APP_TITLE = '".config('seo.defaults.title')."';")
        ->toContain("export const TITLE_SUFFIX = '".config('seo.defaults.title_suffix')."';");
});

test('a page with no title of its own falls back to the same string on both sides', function () {
    // pageTitle('') must return APP_TITLE, which is what Inertia installs as its
    // default — and what the server prints for the landing page.
    expect(seoModule())->toContain('return title ? `${title}${TITLE_SUFFIX}` : APP_TITLE;');

    $this->get('/')->assertSee(
        '<title data-inertia>'.config('seo.defaults.title').'</title>',
        false,
    );
});

test('both Inertia entry points use the shared title function', function () {
    // A second copy of the format string in app.tsx or ssr.tsx is how the two drift.
    foreach (['app.tsx', 'ssr.tsx'] as $entry) {
        $source = (string) file_get_contents(dirname(__DIR__, 3).'/resources/js/'.$entry);

        expect($source)
            ->toContain('title: pageTitle')
            ->and($source)->not->toContain('${appName}');
    }
});

test('a page-specific title gets the same suffix the server uses', function () {
    // LegalController passes the short title; the server appends the suffix. The client
    // must reach the identical string from `<Head title="Privacy Policy">`.
    $suffix = config('seo.defaults.title_suffix');

    $this->get(route('legal.privacy'))
        ->assertSee('<title data-inertia>Privacy Policy'.$suffix.'</title>', false);

    expect((string) file_get_contents(dirname(__DIR__, 3).'/resources/js/components/legal/legal-layout.tsx'))
        ->toContain('<Head title={title}>');
});
