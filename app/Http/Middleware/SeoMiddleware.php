<?php

namespace App\Http\Middleware;

use App\Services\Seo\NoindexPaths;
use App\Services\Seo\SeoTags;
use App\Services\Seo\StructuredData;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the metadata every web response gets regardless of controller: the
 * Organization node, and noindex on the paths listed under `seo.noindex` — the auth
 * pages, the settings pages, every app route, and the /share/ collections.
 *
 * Pattern matching rather than a route group because the paths span routes/web.php,
 * routes/settings.php and Fortify's own routes, which this application does not declare
 * and so cannot wrap in a group.
 *
 * The header is set as well as the meta tag: a JSON endpoint such as /all-tags and a
 * redirect have no <head> to carry one, and those are exactly the responses an app route
 * gives a crawler.
 *
 * This does not see every response. The middleware priority list runs Authenticate
 * before this middleware, so an unauthenticated request to an app route is turned away
 * before it gets here — bootstrap/app.php sets the header on that redirect, using the
 * same NoindexPaths predicate.
 */
class SeoMiddleware
{
    public function __construct(private readonly StructuredData $structuredData) {}

    public function handle(Request $request, Closure $next): Response
    {
        $seo = $this->freshSeoTags();

        $this->structuredData->applySitewide($seo);

        if (NoindexPaths::matches($request)) {
            $seo->robots(...NoindexPaths::directives());
        }

        $response = $next($request);

        if ($seo->isNoindex()) {
            $response->headers->set('X-Robots-Tag', NoindexPaths::header());
        }

        return $response;
    }

    /**
     * Starts every request from the config defaults.
     *
     * `scoped()` bindings are only released by `forgetScopedInstances()`, which Octane
     * and the queue worker call but the HTTP kernel does not. Under PHP-FPM the whole
     * container is new per request so it never mattered, but the test client serves many
     * requests from one container — and there, the second page inherited the first
     * page's title and JSON-LD graph. Resetting the instance here is what makes one
     * request's metadata unable to reach the next, in tests today and under Octane if it
     * ever arrives.
     *
     * The instance is reset in place, never forgotten and rebuilt: a controller cached
     * on its Route still holds the instance it was constructed with, and must keep
     * writing into the one the view renders.
     */
    private function freshSeoTags(): SeoTags
    {
        return app(SeoTags::class)->reset();
    }
}
