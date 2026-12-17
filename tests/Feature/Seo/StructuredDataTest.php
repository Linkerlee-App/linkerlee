<?php

/**
 * Reads the JSON-LD back out of the rendered page, the way Google's parser does, rather
 * than asserting on the builder's return value — the graph only helps if it survives
 * being embedded in the document.
 */
function graphFrom(string $html): array
{
    expect($html)->toContain('application/ld+json');

    // Not Str::between(), which runs to the LAST </script> in the document and
    // swallows every Vite tag after it.
    $json = Str::before(Str::after($html, '<script type="application/ld+json">'), '</script>');
    $decoded = json_decode($json, true);

    expect(json_last_error())->toBe(JSON_ERROR_NONE, 'the JSON-LD block did not parse: '.$json);

    return $decoded;
}

function nodesByType(array $graph): array
{
    return collect($graph['@graph'])->keyBy('@type')->all();
}

test('every page carries the organisation node', function () {
    $graph = graphFrom($this->get('/')->getContent());

    expect($graph['@context'])->toBe('https://schema.org');

    $organization = nodesByType($graph)['Organization'];

    expect($organization['@id'])->toBe(rtrim(url('/'), '/').'/#organization')
        ->and($organization['name'])->toBe(config('seo.organization.name'))
        ->and($organization['url'])->toBe(url('/'))
        ->and($organization['logo'])->toBe(url(config('seo.organization.logo')));
});

test('the organisation node is present on a page that sets no graph of its own', function () {
    $graph = graphFrom($this->get(route('legal.privacy'))->getContent());

    expect(nodesByType($graph))->toHaveKey('Organization')
        ->and(nodesByType($graph))->not->toHaveKey('SoftwareApplication');
});

test('the landing page describes the site, the product and the questions', function () {
    $nodes = nodesByType(graphFrom($this->get('/')->getContent()));

    expect($nodes)->toHaveKeys(['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage']);
});

test('the website and the application both point at the one organisation', function () {
    // A graph where each node restates the publisher is a graph where they disagree.
    $nodes = nodesByType(graphFrom($this->get('/')->getContent()));

    expect($nodes['WebSite']['publisher']['@id'])->toBe(rtrim(url('/'), '/').'/#organization')
        ->and($nodes['SoftwareApplication']['publisher']['@id'])->toBe(rtrim(url('/'), '/').'/#organization');
});

test('the application node quotes the free tier and the licence', function () {
    $application = nodesByType(graphFrom($this->get('/')->getContent()))['SoftwareApplication'];

    expect($application['offers']['price'])->toBe('0')
        ->and($application['offers']['priceCurrency'])->toBe('USD')
        ->and($application['applicationCategory'])->toBe('ProductivityApplication')
        ->and($application['license'])->toBe(config('seo.organization.license'))
        ->and($application['codeRepository'])->toBe(config('seo.organization.repository'));
});

test('the FAQ graph matches the FAQ the page renders', function () {
    // Both read config('seo.faq'). This is what keeps them from drifting: a rewritten
    // answer in the accordion that is not in the structured data is a mismatch Google
    // reports, and one in the structured data that is not on the page is a violation
    // of its guidelines.
    $faqPage = nodesByType(graphFrom($this->get('/')->getContent()))['FAQPage'];
    $configured = config('seo.faq');

    expect($configured)->not->toBeEmpty()
        ->and($faqPage['mainEntity'])->toHaveCount(count($configured));

    foreach ($configured as $index => $item) {
        expect($faqPage['mainEntity'][$index]['@type'])->toBe('Question')
            ->and($faqPage['mainEntity'][$index]['name'])->toBe($item['question'])
            ->and($faqPage['mainEntity'][$index]['acceptedAnswer']['text'])->toBe($item['answer_text']);
    }
});

test('the FAQ answers in the graph carry no markup', function () {
    // Google wants answerText as plain text; a stray anchor is an invalid item.
    $faqPage = nodesByType(graphFrom($this->get('/')->getContent()))['FAQPage'];

    expect($faqPage['mainEntity'])->not->toBeEmpty();

    foreach ($faqPage['mainEntity'] as $question) {
        expect($question['acceptedAnswer']['text'])->not->toContain('<');
    }
});

test('the page sends the FAQ to React so the rendered accordion has the same source', function () {
    $this->get('/')->assertInertia(fn ($page) => $page
        ->component('welcome')
        ->has('faqs', count(config('seo.faq')))
    );
});

test('an empty FAQ emits no FAQPage rather than an empty one', function () {
    config()->set('seo.faq', []);

    $nodes = nodesByType(graphFrom($this->get('/')->getContent()));

    expect($nodes)->not->toHaveKey('FAQPage')
        ->and($nodes)->toHaveKey('SoftwareApplication');
});

test('a closing script tag inside a value cannot break out of the block', function () {
    config()->set('seo.organization.name', 'Linkerlee</script><script>alert(1)</script>');

    $html = $this->get('/')->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>');

    // Still valid JSON, with the value intact rather than mangled.
    $graph = graphFrom($html);

    expect(nodesByType($graph)['Organization']['name'])
        ->toBe('Linkerlee</script><script>alert(1)</script>');
});

test('the FAQ answers whether linkerlee is open source, with both repositories', function () {
    // Moved here from tests/Unit/LandingOpenSourceTest when the questions left the TSX
    // for config. Both the accordion and the FAQPage node read this array.
    $answer = collect(config('seo.faq'))->firstWhere('question', 'Is Linkerlee open source?');

    expect($answer)->not->toBeNull('the FAQ no longer answers whether Linkerlee is open source')
        ->and($answer['answer_html'])
        ->toContain('https://github.com/linkerlee-app/linkerlee')
        ->toContain('https://github.com/linkerlee-app/linkerlee-browser-extension')
        ->and($answer['answer_text'])->toContain('MIT');

    // And it reaches the page a reader sees, not just the graph.
    $this->get('/')->assertSee('Is Linkerlee open source?', false);
});

test('an HTML comment opener inside a value cannot break out of the block', function () {
    // `<!--` is the non-obvious half of the escaping problem: it moves the tokeniser
    // into script-data-escaped, where a following `<script` reaches
    // script-data-double-escaped and `</script>` stops closing the element — so the rest
    // of the document, Vite tags included, would be swallowed as script text.
    config()->set('seo.organization.name', 'Linkerlee<!--<script>');

    $html = $this->get('/')->getContent();

    expect($html)->not->toContain('<!--<script>');

    // The document still ends normally rather than being eaten from the graph onwards.
    expect($html)->toContain('</html>');

    $graph = graphFrom($html);

    expect(nodesByType($graph)['Organization']['name'])->toBe('Linkerlee<!--<script>');
});
