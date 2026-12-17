<?php

namespace App\Services\Seo;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * The metadata for the current request, rendered into the <head> by app.blade.php.
 *
 * Registered as a scoped singleton and handed to the root view as an object rather than
 * as values, so a controller can still mutate it after the view composer has run. That
 * ordering is the whole reason this is an object: the composer fires when Blade renders,
 * which is after the controller has returned, but Inertia resolves the view lazily and
 * there is no point at which a snapshot of the values would be correct for every page.
 *
 * Why this exists at all rather than Inertia's <Head>: LinkerLee has no SSR process
 * running, so every tag a React component declares appears only after JavaScript
 * executes. Googlebot renders JS; GPTBot, ClaudeBot, Slack's unfurler and Twitter's card
 * fetcher do not. Metadata that matters is therefore built here, server-side, and the
 * React <Head> is left to own nothing but the title on client-side navigation.
 */
class SeoTags implements Htmlable
{
    private ?string $title = null;

    private ?string $description = null;

    private ?string $canonical = null;

    private ?string $image = null;

    private string $type = 'website';

    /** @var array<int, string> */
    private array $robots = [];

    /** @var array<string, array<string, mixed>> */
    private array $jsonLd = [];

    /**
     * @param  array{title: string, title_suffix: string, description: string, image: string, locale: string, twitter_card: string}  $defaults
     */
    public function __construct(private readonly array $defaults) {}

    /**
     * Returns this instance to the config defaults, in place.
     *
     * In place rather than by rebinding a new instance: the router caches each controller
     * on its Route, so a controller that took SeoTags in its constructor keeps the object
     * it was built with. Replacing the binding would leave that controller writing into an
     * object the view no longer renders.
     */
    public function reset(): self
    {
        $this->title = null;
        $this->description = null;
        $this->canonical = null;
        $this->image = null;
        $this->type = 'website';
        $this->robots = [];
        $this->jsonLd = [];

        return $this;
    }

    /**
     * A page-specific title, which gets the suffix; the sitewide default already reads
     * as a full title and is used verbatim. A blank value is ignored rather than
     * stored — an empty string would otherwise beat the default and ship a page with no
     * title at all.
     */
    public function title(?string $title): self
    {
        if (filled($title)) {
            $this->title = Str::squish($title);
        }

        return $this;
    }

    public function description(?string $description): self
    {
        if (filled($description)) {
            $this->description = Str::squish(strip_tags($description));
        }

        return $this;
    }

    /**
     * Only an absolute URL on this site's own host is honoured. The value also becomes
     * og:url, so a relative or foreign one would tell every crawler the page lives
     * somewhere else.
     */
    public function canonical(?string $url): self
    {
        if (! filled($url)) {
            return $this;
        }

        $ownHost = Str::lower((string) parse_url(url('/'), PHP_URL_HOST));
        $host = Str::lower((string) parse_url($url, PHP_URL_HOST));

        if ($host === $ownHost && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $this->canonical = $url;
        }

        return $this;
    }

    public function image(?string $image): self
    {
        if (filled($image)) {
            $this->image = $image;
        }

        return $this;
    }

    public function type(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function robots(string ...$directives): self
    {
        $this->robots = $directives;

        return $this;
    }

    public function isNoindex(): bool
    {
        return in_array('noindex', $this->robots, true);
    }

    /**
     * Adds or replaces a node in the JSON-LD graph.
     *
     * Keyed rather than appended so a later call for the same concept overwrites the
     * earlier one: the middleware sets the organisation on every request and a
     * controller that wants a richer version of the same node should replace it, not
     * ship two entities describing one thing.
     *
     * @param  array<string, mixed>  $node
     */
    public function jsonLd(string $key, array $node): self
    {
        $this->jsonLd[$key] = $node;

        return $this;
    }

    public function resolvedTitle(): string
    {
        if ($this->title === null) {
            return $this->defaults['title'];
        }

        return $this->title.$this->defaults['title_suffix'];
    }

    public function resolvedDescription(): string
    {
        return $this->description ?? $this->defaults['description'];
    }

    /**
     * Falls back to the current path — not to `Request::url()`, which carries the query
     * string and would hand every filtered variant of a page its own canonical.
     */
    public function resolvedCanonical(): string
    {
        return $this->canonical ?? url(Request::path());
    }

    public function resolvedImage(): string
    {
        return url($this->image ?? $this->defaults['image']);
    }

    public function toHtml(): string
    {
        $tags = [
            '<title data-inertia>'.e($this->resolvedTitle()).'</title>',
            $this->meta('description', $this->resolvedDescription()),
            '<link rel="canonical" href="'.e($this->resolvedCanonical()).'">',
        ];

        if ($this->robots !== []) {
            $tags[] = $this->meta('robots', implode(', ', $this->robots));
        }

        $tags = [
            ...$tags,
            $this->property('og:type', $this->type),
            $this->property('og:site_name', config('seo.organization.name')),
            $this->property('og:title', $this->resolvedTitle()),
            $this->property('og:description', $this->resolvedDescription()),
            $this->property('og:url', $this->resolvedCanonical()),
            $this->property('og:image', $this->resolvedImage()),
            $this->property('og:locale', $this->defaults['locale']),
            $this->meta('twitter:card', $this->defaults['twitter_card']),
            $this->meta('twitter:title', $this->resolvedTitle()),
            $this->meta('twitter:description', $this->resolvedDescription()),
            $this->meta('twitter:image', $this->resolvedImage()),
        ];

        if ($this->jsonLd !== []) {
            $tags[] = $this->jsonLdScript();
        }

        return implode("\n        ", $tags);
    }

    /**
     * One script element holding an @graph, rather than one per node: the nodes
     * cross-reference each other by @id, and a single graph is what lets the
     * SoftwareApplication point at the Organization that publishes it.
     */
    private function jsonLdScript(): string
    {
        $graph = [
            '@context' => 'https://schema.org',
            '@graph' => array_values($this->jsonLd),
        ];

        $json = json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Both sequences that let a value escape a <script> body. `</` is the obvious
        // one. `<!--` is not: it moves the tokeniser into script-data-escaped, where a
        // following `<script` reaches script-data-double-escaped and `</script>` no
        // longer closes the element — so a name of `Linkerlee<!--<script>` would eat the
        // rest of the document, Vite tags included, and render a blank page.
        //
        // JSON_HEX_TAG would do it, but it escapes every angle bracket in every
        // description too, which makes the block unreadable when debugging.
        $json = str_replace(['</', '<!--'], ['<\/', '<\u0021--'], $json);

        return '<script type="application/ld+json">'.$json.'</script>';
    }

    private function meta(string $name, string $content): string
    {
        return '<meta name="'.e($name).'" content="'.e($content).'">';
    }

    private function property(string $property, string $content): string
    {
        return '<meta property="'.e($property).'" content="'.e($content).'">';
    }

    public function __toString(): string
    {
        return (new HtmlString($this->toHtml()))->toHtml();
    }
}
