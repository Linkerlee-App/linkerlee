<?php

namespace App\Services\Seo;

/**
 * The only place schema.org markup is built.
 *
 * Nodes are plain arrays rather than a schema builder package. Four node types do not
 * justify a dependency, and the arrays are what the test reads back out of the rendered
 * page anyway — a builder would add a translation layer between what is written here
 * and what is asserted.
 *
 * Every node carries an `@id` off the site root so they can reference each other: the
 * WebSite and the SoftwareApplication both point at one Organization rather than each
 * describing the publisher again. Nodes go into the graph under a named key
 * (see SeoTags::jsonLd) so a second call for the same concept replaces the first
 * instead of shipping two entities that describe one thing.
 *
 * Views never write JSON-LD by hand.
 */
final class StructuredData
{
    public function organizationId(): string
    {
        return $this->nodeId('organization');
    }

    /**
     * `https://host/#thing` rather than `https://host#thing`: url('/') returns the root
     * without a trailing slash, and the fragment has to hang off the path.
     */
    private function nodeId(string $fragment): string
    {
        return rtrim(url('/'), '/').'/#'.$fragment;
    }

    /**
     * The brand is spelt "Linkerlee" in the product copy and "LinkerLee" in APP_NAME.
     * Structured data uses one spelling — the one the landing page shows a reader —
     * so the graph does not name the same organisation two ways.
     */
    private function brandName(): string
    {
        return config('seo.organization.name');
    }

    /**
     * @return array<string, mixed>
     */
    public function organization(): array
    {
        $config = config('seo.organization');

        return [
            '@type' => 'Organization',
            '@id' => $this->organizationId(),
            'name' => $config['name'],
            'url' => url('/'),
            'logo' => url($config['logo']),
            'sameAs' => [$config['github']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => $this->nodeId('website'),
            'name' => $this->brandName(),
            'url' => url('/'),
            'inLanguage' => 'en',
            'publisher' => ['@id' => $this->organizationId()],
        ];
    }

    /**
     * The product itself. `offers` describes the free tier only — Pro and Team are
     * marked "coming soon" on the pricing section and are not purchasable, so quoting
     * their prices here would advertise a product nobody can buy.
     *
     * @return array<string, mixed>
     */
    public function application(): array
    {
        $application = config('seo.application');
        $organization = config('seo.organization');

        return [
            '@type' => 'SoftwareApplication',
            '@id' => $this->nodeId('application'),
            'name' => $this->brandName(),
            'url' => url('/'),
            'applicationCategory' => $application['category'],
            'operatingSystem' => $application['operating_system'],
            'description' => config('seo.defaults.description'),
            'publisher' => ['@id' => $this->organizationId()],
            'license' => $organization['license'],
            'codeRepository' => $organization['repository'],
            'offers' => [
                '@type' => 'Offer',
                'price' => $application['free_tier_price'],
                'priceCurrency' => $application['currency'],
            ],
        ];
    }

    /**
     * @param  array<int, array{question: string, answer_text: string}>  $items
     * @return array<string, mixed>
     */
    public function faqPage(array $items): array
    {
        return [
            '@type' => 'FAQPage',
            '@id' => $this->nodeId('faq'),
            'mainEntity' => array_map(static fn (array $item): array => [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['answer_text'],
                ],
            ], $items),
        ];
    }

    /**
     * The nodes every page carries.
     */
    public function applySitewide(SeoTags $seo): void
    {
        $seo->jsonLd('organization', $this->organization());
    }

    /**
     * The landing page: the site, the product, and the questions it answers.
     */
    public function applyHome(SeoTags $seo): void
    {
        $seo->jsonLd('website', $this->website());
        $seo->jsonLd('application', $this->application());

        $faq = config('seo.faq');

        // An empty list would emit a FAQPage with no questions, which Search Console
        // reports as an invalid item rather than ignoring.
        if ($faq !== []) {
            $seo->jsonLd('faq', $this->faqPage($faq));
        }
    }
}
