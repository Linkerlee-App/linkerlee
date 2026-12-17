<?php

namespace App\Services\Seo;

use Illuminate\Support\Collection;
use XMLWriter;

/**
 * Every URL the site wants indexed.
 *
 * Static routes only, from config/seo.php. That is not a placeholder for a dynamic
 * source: the only other public URLs LinkerLee serves are /share/ collections, which
 * are other people's bookmarks and noindex by policy, and everything else is behind
 * auth. A future public surface — self-hosting docs, a changelog — is a line in the
 * config array.
 *
 * Whatever the config lists, anything matching `seo.noindex` is rejected. The two lists
 * are edited by hand months apart, and a sitemap that advertises a page carrying a
 * noindex tag is a contradiction Search Console reports as an error.
 *
 * Rendered with XMLWriter rather than a Blade view so the document cannot begin with a
 * stray newline before the XML declaration.
 */
final class Sitemap
{
    public const string CACHE_KEY = 'seo.sitemap.xml';

    public const string NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    /**
     * @return Collection<int, array{loc: string, changefreq: string}>
     */
    public function urls(): Collection
    {
        return collect(config('seo.sitemap.static'))
            ->map(static fn (string $changefreq, string $path): array => [
                'loc' => url($path),
                'changefreq' => $changefreq,
            ])
            ->reject(fn (array $url): bool => NoindexPaths::matchesUrl($url['loc']))
            ->keyBy('loc')
            ->values();
    }

    public function render(): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElementNs(null, 'urlset', self::NAMESPACE);

        foreach ($this->urls() as $url) {
            $writer->startElement('url');
            $writer->writeElement('loc', $url['loc']);
            $writer->writeElement('changefreq', $url['changefreq']);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
