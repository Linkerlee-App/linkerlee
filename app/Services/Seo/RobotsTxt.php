<?php

namespace App\Services\Seo;

/**
 * Builds the body of public/robots.txt from config/seo.php.
 *
 * Pure, and deliberately not environment-aware: it always renders the policy for the
 * canonical public host. The file is committed, so its content has to be the same
 * whoever regenerates it — a build that depended on the running host's .env would give
 * a developer on Herd a `Disallow: /` file to commit by accident.
 *
 * A fork that runs on another domain edits `seo.robots.public_hosts` and re-runs
 * `php artisan seo:publish-robots`; the Sitemap line follows the first host in that
 * list. RobotsTxtTest fails when the committed file no longer matches the config, so
 * neither an edited policy nor a changed host can drift away from what is served.
 */
final class RobotsTxt
{
    /**
     * @param  array{public_hosts: array<int, string>, disallow: array<int, string>, disallow_for_answer_engines: array<int, string>, ai_crawlers: array{allow: array<int, string>, block: array<int, string>}}  $config
     */
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self(config('seo.robots'));
    }

    /**
     * The host the published file speaks for — the first entry in the allow-list. The
     * remaining entries are aliases (www) that serve the same file.
     */
    public function host(): string
    {
        return $this->config['public_hosts'][0];
    }

    public function build(): string
    {
        $disallow = array_map(
            static fn (string $path): string => 'Disallow: '.$path,
            $this->config['disallow'],
        );

        $userAgents = static fn (array $agents): array => array_map(
            static fn (string $agent): string => 'User-agent: '.$agent,
            $agents,
        );

        $answerEngineDisallow = array_map(
            static fn (string $path): string => 'Disallow: '.$path,
            [...$this->config['disallow'], ...$this->config['disallow_for_answer_engines']],
        );

        return implode("\n", [
            'User-agent: *',
            ...$disallow,
            '',
            // Answer engines are welcome — being cited is the point — but not in other
            // people's collections; see the config for why they get an extra rule.
            ...$userAgents($this->config['ai_crawlers']['allow']),
            ...$answerEngineDisallow,
            '',
            // Training-only crawlers take the text and cite nothing back.
            ...$userAgents($this->config['ai_crawlers']['block']),
            'Disallow: /',
            '',
            'Sitemap: https://'.$this->host().'/sitemap.xml',
        ]);
    }
}
