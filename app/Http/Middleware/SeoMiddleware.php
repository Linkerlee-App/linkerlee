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
 * This does not see every response. An unauthenticated request to an app route throws
 * out of $next(), so the redirect Laravel renders for it never comes back through here —
 * bootstrap/app.php sets the header on that path, using the same NoindexPaths predicate.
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
     * page's title and JSON-LD graph. Forgetting the instance here is what makes one
     * request's metadata unable to reach the next, in tests today and under Octane if it
     * ever arrives.
     *
     * This is resolved inside handle() rather than injected into the constructor,
     * because constructor injection happens before this runs and would hand the
     * middleware the very instance it is trying to discard. Controllers may keep
     * injecting SeoTags: they are built during route dispatch, after this.
     */
    private function freshSeoTags(): SeoTags
    {
        app()->forgetInstance(SeoTags::class);

        return app(SeoTags::class);
    }
}
