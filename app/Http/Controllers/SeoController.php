<?php

namespace App\Http\Controllers;

use App\Services\Seo\Sitemap;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    /**
     * Cached for an hour even though the document is built from config and costs almost
     * nothing to render: it is a public, unauthenticated URL, and a crawler that decides
     * to fetch it repeatedly should not reach the framework each time.
     *
     * Keyed by host because every <loc> is built with url(), which resolves against the
     * request. A document cached under one hostname and served under another advertises
     * cross-host URLs, which Google rejects as "URL not allowed" — the whole sitemap,
     * not the offending line.
     */
    public function sitemap(Request $request, Sitemap $sitemap): Response
    {
        $xml = Cache::remember(
            Sitemap::CACHE_KEY.':'.$request->getHost(),
            now()->addHour(),
            fn (): string => $sitemap->render(),
        );

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
