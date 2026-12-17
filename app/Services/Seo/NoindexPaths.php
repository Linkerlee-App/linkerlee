<?php

namespace App\Services\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The one answer to "must this path stay out of the index".
 *
 * Three callers need it and must never disagree: SeoMiddleware, which sets the meta tag
 * and the header; the exception handler, which is the only thing that sees the redirect
 * an unauthenticated request to an app route produces; and Sitemap, which refuses to
 * advertise anything this says no to.
 */
final class NoindexPaths
{
    public static function matches(Request $request): bool
    {
        return $request->is(...config('seo.noindex'));
    }

    /**
     * The same question for a URL rather than a live request, for the sitemap.
     */
    public static function matchesUrl(string $url): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path !== '' && Str::is(config('seo.noindex'), $path);
    }

    public static function header(): string
    {
        return 'noindex, nofollow';
    }

    /**
     * @return array<int, string>
     */
    public static function directives(): array
    {
        return ['noindex', 'nofollow'];
    }
}
