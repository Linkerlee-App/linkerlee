<?php

/**
 * Every SEO policy decision in one file: what the default metadata says, who the
 * organisation is, which hosts may be crawled, which paths must never be indexed, and
 * which URLs the sitemap advertises.
 *
 * Kept as config rather than spread across controllers because three separate things
 * read the same lists — the rendered <head>, robots.txt, and the sitemap — and a path
 * that is noindex in one and advertised in another is the failure mode this file exists
 * to prevent.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Metadata defaults
    |--------------------------------------------------------------------------
    |
    | The starting point for every request. A controller overrides what it knows;
    | anything it leaves alone falls back to these, so a page that sets nothing still
    | carries a title, a description and a social card.
    |
    */

    'defaults' => [
        'title' => 'Linkerlee — your bookmarks, finally organized',

        /**
         * Appended to a page-specific title, so LegalController only has to say
         * "Privacy Policy". The sitewide default above already reads as a full title and
         * is used verbatim.
         */
        'title_suffix' => ' · Linkerlee',

        'description' => 'A focused, open-source bookmarking tool: save any link, tag it, drop it in a smart group, share it. Linkerlee turns the chaos of saved tabs into a library you\'ll actually come back to.',

        /** Relative to the public root; rendered as an absolute URL. */
        'image' => '/og-image.png',

        'locale' => 'en_US',

        'twitter_card' => 'summary_large_image',
    ],

    /*
    |--------------------------------------------------------------------------
    | The organisation behind the site
    |--------------------------------------------------------------------------
    |
    | Feeds the sitewide Organization node and the SoftwareApplication node on the
    | landing page.
    |
    */

    'organization' => [
        'name' => 'Linkerlee',
        'logo' => '/linkerlee-logo.svg',
        'github' => 'https://github.com/linkerlee-app',
        'repository' => 'https://github.com/linkerlee-app/linkerlee',
        'license' => 'https://github.com/linkerlee-app/linkerlee/blob/main/LICENSE',
    ],

    /*
    |--------------------------------------------------------------------------
    | The product, as a SoftwareApplication
    |--------------------------------------------------------------------------
    */

    'application' => [
        'category' => 'ProductivityApplication',
        'operating_system' => 'Any',
        'free_tier_price' => '0',
        'currency' => 'USD',
    ],

    /*
    |--------------------------------------------------------------------------
    | robots.txt
    |--------------------------------------------------------------------------
    |
    | The first entry in `public_hosts` is the host the published file speaks for: the
    | `Sitemap:` line points at it. A fork running on its own domain changes this and
    | re-runs `php artisan seo:publish-robots`.
    |
    | There is no per-environment policy here, because there is no second public host to
    | have one — see App\Services\Seo\RobotsTxt for why the file is committed rather
    | than written per host at deploy time.
    |
    | `disallow` is deliberately short, and does NOT list the paths under `noindex`
    | below. Disallowing a page you want out of the index is self-defeating: a crawler
    | that may not fetch a URL never sees the noindex on it, so if the URL is linked
    | anywhere public Google indexes it URL-only — "Indexed, though blocked by
    | robots.txt", titled with the anchor text, and with no way to remove it. noindex is
    | the mechanism that deindexes; robots.txt only saves a request. So the app paths are
    | left crawlable and carry noindex, and only what will never be indexable at all is
    | disallowed.
    |
    | AI crawlers are split on purpose. Answer and search engines get the same rules as
    | Googlebot, because being cited in an answer is the point. Training-only crawlers,
    | which take the text and send nobody back, get `Disallow: /`.
    |
    */

    'robots' => [
        'public_hosts' => [
            'linkerlee.com',
        ],

        /**
         * Closed to every crawler. None is under the `web` middleware group, so none can
         * carry a noindex tag or header — robots.txt is the only lever that reaches them,
         * and each would otherwise be perfectly indexable (/up renders a health page).
         */
        'disallow' => [
            '/api/',
            '/storage/',
            '/up',
        ],

        /**
         * Additionally closed to the answer engines below.
         *
         * /share/ is other people's bookmarks. Google is trusted to honour noindex —
         * that behaviour is documented and stable — so it may crawl a share page and
         * drop it. The answer engines are newer and their noindex handling is not
         * something to bet a user's saved links on, so they are kept out by the one
         * directive they all demonstrably obey.
         */
        'disallow_for_answer_engines' => [
            '/share/',
        ],

        'ai_crawlers' => [
            /** Answer engines and AI search: cited, and they send traffic back. */
            'allow' => [
                'OAI-SearchBot',
                'ChatGPT-User',
                'PerplexityBot',
                'Claude-User',
                'Claude-SearchBot',
            ],

            /** Training-only crawlers: they take the text and cite nothing. */
            'block' => [
                'GPTBot',
                'ClaudeBot',
                // Not Applebot, which is Apple's search crawler: the -Extended token
                // controls training use only, so blocking it keeps Siri results while
                // opting out of Apple Intelligence.
                'Applebot-Extended',
                'anthropic-ai',
                'Google-Extended',
                'CCBot',
                'Bytespider',
                'Meta-ExternalAgent',
                // Not facebookexternalhit, which fetches link previews.
                'FacebookBot',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | noindex
    |--------------------------------------------------------------------------
    |
    | Request path patterns (Str::is syntax, no leading slash) that get
    | `noindex, nofollow` as both a meta tag and an X-Robots-Tag header.
    |
    | A pattern list rather than a route group because the paths span three route files
    | and Fortify's own routes, which this application does not declare. The header
    | matters as much as the tag: a redirect to /login or a JSON response has no <head>
    | to carry one.
    |
    */

    'noindex' => [
        'login',
        'register',
        'forgot-password',
        'reset-password/*',
        'two-factor-challenge',
        'email/verify',
        'email/verify/*',
        'user/*',
        // Both: routes/settings.php registers a bare `settings` redirect, and
        // `settings/*` does not match it under Str::is.
        'settings',
        'settings/*',
        'dashboard',
        'links',
        'links/*',
        'links-trashed',
        'links-trashed/*',
        'tags',
        'tags/*',
        'groups',
        'groups/*',
        'inbox',
        'publicLinks',
        'publicLinks/*',
        'share/*',
        'all-tags',
        'all-groups',
        'csrf-token',
        'log-viewer',
        'log-viewer/*',
        'sanctum/csrf-cookie',
    ],
    //
    // Deliberately absent: `up` and `storage/*`. Both are registered outside the `web`
    // middleware group, so SeoMiddleware never runs for them and a pattern here could
    // never fire — it would read as protection that does nothing. They are disallowed in
    // robots.txt instead, which is the only lever that reaches them.

    /*
    |--------------------------------------------------------------------------
    | Sitemap
    |--------------------------------------------------------------------------
    |
    | Path => changefreq. Static only: every other public URL is a /share/ collection,
    | which is noindex by policy, so there is no dynamic source to pull from. The
    | sitemap rejects anything matching `noindex` above regardless of what is listed
    | here, so the two lists cannot contradict each other.
    |
    */

    'sitemap' => [
        'static' => [
            '/' => 'weekly',
            'privacy' => 'yearly',
            'terms' => 'yearly',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Landing page FAQ
    |--------------------------------------------------------------------------
    |
    | The single source for both the rendered accordion and the FAQPage JSON-LD. It
    | lives here rather than in landing-faq.tsx because the server cannot read TSX, and
    | a hand-copied second version in PHP would drift the moment anyone edited one of
    | them. The landing receives it as an Inertia prop.
    |
    | Answers carry inline links, so the rendered HTML and the plain-text the structured
    | data needs are stored separately: Google wants answerText without markup, and
    | strip_tags() on the rendered answer would run the sentence into the link text.
    |
    */

    'faq' => [
        [
            'question' => 'Is Linkerlee open source?',
            'answer_html' => 'Yes — Linkerlee is MIT licensed and developed in the open. The web app lives at <a href="https://github.com/linkerlee-app/linkerlee" target="_blank" rel="noreferrer">linkerlee-app/linkerlee</a> and the browser extension at <a href="https://github.com/linkerlee-app/linkerlee-browser-extension" target="_blank" rel="noreferrer">linkerlee-app/linkerlee-browser-extension</a>. Read the code, file an issue, or send a pull request — the licence lets you fork it too.',
            'answer_text' => 'Yes. Linkerlee is MIT licensed and developed in the open. The web app and the browser extension are both on GitHub under the linkerlee-app organisation, and the licence lets you fork either of them.',
        ],
        [
            'question' => 'Is Linkerlee free?',
            'answer_html' => 'Yes. The Free plan gives you unlimited bookmarks, tags, and groups, plus one public collection. Pro and Team add power-user features for a few dollars a month.',
            'answer_text' => 'Yes. The Free plan gives you unlimited bookmarks, tags, and groups, plus one public collection. Pro and Team add power-user features for a few dollars a month.',
        ],
        [
            'question' => 'Can I import bookmarks from my browser?',
            'answer_html' => 'Yes. Export your bookmarks from Chrome, Firefox, Safari, or Arc as an HTML file and drop it into Linkerlee. We&rsquo;ll parse the structure, keep your folders as groups, and pull in titles and URLs.',
            'answer_text' => 'Yes. Export your bookmarks from Chrome, Firefox, Safari, or Arc as an HTML file and drop it into Linkerlee. It parses the structure, keeps your folders as groups, and pulls in titles and URLs.',
        ],
        [
            'question' => 'How does public sharing work?',
            'answer_html' => 'Any group can be turned into a public, read-only page with one click. You get a clean URL you can share anywhere — no signup required for visitors.',
            'answer_text' => 'Any group can be turned into a public, read-only page with one click. You get a clean URL you can share anywhere, and visitors do not need an account. Shared collections are not indexed by search engines.',
        ],
        [
            'question' => 'Is there an API?',
            'answer_html' => 'Yes. Generate a personal API token from your settings and read or write to your library from any tool that speaks HTTP. Full API reference lives in the docs.',
            'answer_text' => 'Yes. Generate a personal API token from your settings and read or write to your library from any tool that speaks HTTP.',
        ],
        [
            'question' => 'Where is my data stored?',
            'answer_html' => 'On our own infrastructure, encrypted at rest. You own your data — export the full set as JSON or HTML any time, no questions asked.',
            'answer_text' => 'On Linkerlee\'s own infrastructure, encrypted at rest. You can export your full data set as JSON or HTML at any time.',
        ],
        [
            'question' => 'Can I self-host?',
            'answer_html' => 'Linkerlee is built on Laravel and ships with sensible defaults, and the full source is on <a href="https://github.com/linkerlee-app/linkerlee" target="_blank" rel="noreferrer">GitHub</a> under the MIT licence. Polished self-hosting docs are on the roadmap; for now the README will get you a local instance running.',
            'answer_text' => 'Linkerlee is built on Laravel and the full source is on GitHub under the MIT licence. Polished self-hosting docs are on the roadmap; for now the README will get you a local instance running.',
        ],
    ],
];
