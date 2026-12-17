<?php

use App\Services\Seo\RobotsTxt;

test('the committed robots.txt matches what the config says', function () {
    // The file is committed and served by nginx directly, so this is the only thing
    // standing between an edited policy and a production host still publishing the old
    // one. Run `php artisan seo:publish-robots` when this fails.
    expect(file_get_contents(public_path('robots.txt')))
        ->toBe(RobotsTxt::fromConfig()->build()."\n");
});

test('the general policy does not disallow anything that carries noindex', function () {
    // Disallowing a page you want deindexed is self-defeating: a crawler that may not
    // fetch the URL never sees the noindex, and an externally linked URL then gets
    // indexed URL-only with no way to remove it. noindex deindexes; robots.txt only
    // saves a request.
    $disallowed = collect(config('seo.robots.disallow'))
        ->map(fn (string $path): string => trim($path, '/'));

    foreach ($disallowed as $path) {
        expect(Str::is(config('seo.noindex'), $path))
            ->toBeFalse("robots.txt disallows '{$path}', which also carries noindex — the noindex can never be read");
    }
});

test('answer engines are kept out of other people\'s shared collections', function () {
    // Google may crawl /share/ and honour the noindex it finds. The answer engines get
    // the one directive they all demonstrably obey instead.
    $body = RobotsTxt::fromConfig()->build();

    $answerEngines = Str::between(
        $body,
        'User-agent: '.config('seo.robots.ai_crawlers.allow')[0],
        'User-agent: '.config('seo.robots.ai_crawlers.block')[0],
    );

    expect($answerEngines)->toContain('Disallow: /share/')
        ->and(Str::before($body, 'User-agent: '.config('seo.robots.ai_crawlers.allow')[0]))
        ->not->toContain('Disallow: /share/');
});

test('every disallowed path in config reaches the file', function () {
    $body = RobotsTxt::fromConfig()->build();

    expect(config('seo.robots.disallow'))->not->toBeEmpty();

    foreach (config('seo.robots.disallow') as $path) {
        expect($body)->toContain('Disallow: '.$path);
    }
});

test('the sitemap is advertised on the canonical public host', function () {
    $host = config('seo.robots.public_hosts')[0];

    expect(RobotsTxt::fromConfig()->build())
        ->toContain('Sitemap: https://'.$host.'/sitemap.xml');
});

test('training-only crawlers are shut out entirely', function () {
    $body = RobotsTxt::fromConfig()->build();

    expect(config('seo.robots.ai_crawlers.block'))->not->toBeEmpty();

    foreach (config('seo.robots.ai_crawlers.block') as $agent) {
        expect($body)->toContain('User-agent: '.$agent);
    }

    // The blocked group is the only one whose stanza ends in a bare `Disallow: /`,
    // and it is the last group in the file before the Sitemap line.
    expect($body)->toContain("User-agent: GPTBot\n");

    $blocked = Str::after($body, 'User-agent: '.config('seo.robots.ai_crawlers.block')[0]);

    expect($blocked)->toContain('Disallow: /'."\n");
});

test('answer engines get the public rules rather than a blanket block', function () {
    $body = RobotsTxt::fromConfig()->build();

    expect(config('seo.robots.ai_crawlers.allow'))->not->toBeEmpty();

    foreach (config('seo.robots.ai_crawlers.allow') as $agent) {
        expect($body)->toContain('User-agent: '.$agent);
    }

    // Being cited in an answer is the point, so these agents must see the same
    // Disallow list as everyone else and never a bare `Disallow: /`.
    $allowed = Str::between(
        $body,
        'User-agent: '.config('seo.robots.ai_crawlers.allow')[0],
        'User-agent: '.config('seo.robots.ai_crawlers.block')[0],
    );

    expect($allowed)->toContain('Disallow: /api/')
        ->and($allowed)->not->toContain("Disallow: /\n");
});
