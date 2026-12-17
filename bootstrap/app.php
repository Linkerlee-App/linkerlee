<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SeoMiddleware;
use App\Services\Seo\NoindexPaths;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            SeoMiddleware::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->preventRequestForgery(except: [
            'webhooks/mailgun/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /**
         * The API answers in JSON whatever the client's Accept header says. Without
         * this, a request that forgets `Accept: application/json` gets a 302 to the
         * HTML login page for a missing or expired token, which a client following
         * redirects reads as a successful 200.
         */
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api', 'api/*') || $request->expectsJson(),
        );

        /**
         * SeoMiddleware cannot mark these: the middleware priority list runs
         * Authenticate before it, so an unauthenticated request to an app route is
         * redirected to /login before SeoMiddleware runs. A 302 has no <head> either, which
         * leaves the header as the only way to say "do not index this".
         */
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if (NoindexPaths::matches($request)) {
                $response->headers->set('X-Robots-Tag', NoindexPaths::header());
            }

            return $response;
        });
    })->create();
