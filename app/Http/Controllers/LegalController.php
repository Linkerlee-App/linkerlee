<?php

namespace App\Http\Controllers;

use App\Services\Seo\SeoTags;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;

/**
 * The public legal pages. They carry no per-user data, so they stay outside the
 * auth middleware and render the same document for guests and signed-in users.
 * They share the landing chrome, which needs to know whether signup is open.
 */
class LegalController extends Controller
{
    public function __construct(private readonly SeoTags $seo) {}

    public function privacy(): Response
    {
        $this->seo
            ->title('Privacy Policy')
            ->description('What Linkerlee stores, what it never collects, and how to get your data out or delete it.');

        return Inertia::render('legal/privacy', [
            'canRegister' => Features::enabled(Features::registration()),
        ]);
    }

    public function terms(): Response
    {
        $this->seo
            ->title('Terms of Service')
            ->description('The agreement between you and Linkerlee: what you can expect from the service, and what it expects from you.');

        return Inertia::render('legal/terms', [
            'canRegister' => Features::enabled(Features::registration()),
        ]);
    }
}
