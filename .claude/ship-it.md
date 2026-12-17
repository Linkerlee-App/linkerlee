# ship-it profile — LinkerLee

Personal bookmarking app (links, tags, groups, public share pages, save-by-email) plus a
Sanctum REST API whose main consumer is the published browser extension. **Owner scoping is
opt-in (`HasCurrentUserScope::scopeFilterByCurrentUser()`, not a global scope) — one record
reachable by another user's id is the failure that matters most here.**

**Stack:** Laravel 13 · PHP ^8.4 (Herd runs 8.5; Boost's "8.3.13" is stale) · Inertia v3 +
React 19 · Radix/shadcn · Tailwind v4 · Wayfinder · Pest 4 · Pint · MySQL 8 in production

**CI:** `linter` (lint.yml) and `tests` (tests.yml, PHP 8.4 + 8.5). In `gh pr checks` these
show by job name: `quality`, `ci (8.4)` and `ci (8.5)`, about 1 minute each. Both trigger **only on
PRs whose base is `main`** — a stacked PR (e.g. #41→#42→#43) gets no CI at all, so for those
the local gates below are the only gates. Say so in the PR body.

## Branch and PR policy

- Feature branch `<type>/<short-name>` (feat, fix, chore, docs, refactor, test). Never commit to `main`.
- PR base: `main`; `gh pr create --base main`. Remote `Linkerlee-App/linkerlee`.
- `origin/dev` exists but no PR has ever targeted it — ignore it for now (owner, 2026-12-16).
- Merging to `main` **deploys to production** (see Deploy). Merge only when the owner asks.
- Merge style: **merge commits** (`Merge pull request #N from Linkerlee-App/<branch>`), not squash.
- Dependabot opens PRs continuously; don't sweep its branches into a feature diff.
- Fill in `.github/pull_request_template.md` (What I checked / Quality gates / Docs /
  Deployment notes); add an "Adversarial review" section with the step-1 findings.

## Format

`vendor/bin/pint --dirty --format agent` (CI runs `composer test:lint` = `pint --parallel --test`).

## Static analysis and frontend gates

If `resources/js` changed: `npm run types`, `npm run lint`, `npm run format` — all clean
(CI runs `lint:check`/`format:check`). No PHPStan/Larastan. In a fresh worktree run
`php artisan wayfinder:generate --with-form` first, or tsc fails on `@/actions`/`@/routes`
(and without `--with-form` the auth pages' `.form()` helpers are missing).

## Tests

**Test database:** in-memory SQLite, forced in `phpunit.xml` (`DB_CONNECTION=sqlite`,
`DB_DATABASE=:memory:`). **Database safety:** `RefreshDatabase` is applied to all of
`tests/Feature` via `tests/Pest.php`. **Once PR #40 (`switch-postgres`) merges this changes:**
tests run on a real Postgres `linkerlee_test` — confirm phpunit.xml still forces that name
before every run, never the dev database.

- Runner: Pest 4 (not bare PHPUnit). `php artisan test --compact --filter=<Name>` / `tests/Feature/<Path>`.
- Full suite / project-wide green: `composer test` (config:clear + pint --test + full suite).
- Factories: `UserFactory` (password `password`, verified, has `inbox_token`; `unverified()`),
  `LinkFactory`, `GroupFactory` (`withTagRules()`). **No Tag or PublicLink factory** — copy
  `tests/Feature/TagOwnershipTest.php` / `DeleteUserDataTest.php`.
- SQLite cannot prove MySQL behaviour (column lengths, `links_content_fulltext`, collation).
  Verify against the Herd MySQL database and say so in the report.

## Visual review

- UI globs: `resources/js/**`, `resources/css/**`, `resources/views/**`, `routes/web.php`,
  `routes/settings.php`, controllers that `Inertia::render()`.
- Herd serves `https://linkerlee.test` from `~/Herd/linkerlee` (the main checkout, often on
  another branch) — **not this worktree**. From a worktree: `cp .env.example .env`, set
  `MAIL_MAILER=log`, `php artisan key:generate && touch database/database.sqlite &&
  php artisan migrate --seed && php artisan wayfinder:generate --with-form && npm run build &&
  php artisan serve --port=8123`. Without `database/database.sqlite`, `optimize:clear`
  fails at its cache step and leaves the route and event caches behind.
- Data: the worktree's own SQLite is disposable — mutate freely. The Herd checkout uses the
  MySQL dev DB: browse read-only.
- Side effects: `.env.example` ships `MAIL_MAILER=mailgun` (blank creds) — set `log`. The Herd
  `.env` sends to a Mailtrap sandbox. Saving a link makes real outbound HTTP to that URL when a
  queue worker runs (`composer dev` starts one; otherwise links stay untitled).
- One role (user). Sign in as seeded `test@example.com` / `password`. Share pages `/share/{id}` are public.
- Viewports: 1440×900 and 390×844 (the nav's section links are `lg:`-only; no mobile menu).
- Dark mode: yes — check both. UI language: English only.
- Screenshots: describe them in the PR body. The Playwright MCP may only write under the
  worktree (`.playwright-mcp/`), not the scratchpad — delete that directory afterwards.

## Records

- API change (`routes/api.php`, `ApiControllers/`, request/response shape) → update **both**
  `docs/API.md` and `docs/openapi.yaml`; they are the extension's contract.
- No `CHANGELOG.md` and no `public-changelog.md` — the PR body is the record; don't invent one.
- Deployment notes in the PR body: migrations, `npm run build`, new env vars, queue changes.

## Commit style

- Conventional Commits **with scope** (`feat(links): …`, `fix(tags): …`, `chore(deps): …`), via `git-commit`.
- Body: prose paragraphs explaining *why* and what was deliberately kept, wrapped ~72.
- Trailer: **yes**, `Co-Authored-By: Claude …`. No "Generated with" line in commits;
  PR bodies **do** end with `🤖 Generated with [Claude Code](…)`.

## After the PR

Watch `linter` and `tests` to a verdict (or state that a stacked PR gets none). No public changelog.

Write back: yes — step 8 adds observed failures and corrections here.

## Deploy

- Production: `main` → `https://linkerlee.com` via **Forge push-to-deploy** — every merge to
  `main` deploys. Forge org `andrei-firoiu`, server `neti-dev` (1189031), site 3199547.
- Other environments: none. `origin/dev` is not deployed anywhere we know of — ignore it.
- What's live: Forge deployments API `…/servers/1189031/sites/3199547/deployments?sort=-created_at`
  (statuses finished / failed / failed-build / cancelled).
- Deploy script runs: `composer install --no-dev`, `optimize`, `migrate --force`,
  `npm ci || npm install`, `npm run build`, `$RESTART_QUEUES`. Server: Node 22 / npm 10.
  Composer installs **from the lock file**, so a package missing from `composer.lock` is missing in production.
- The Forge site still clones `git@github.com:andreifiroiu/linkerlee` (the pre-transfer remote)
  and relies on GitHub's redirect.
- Trigger by hand: Forge's "Deploy now" — only with the owner's yes.
- **Nothing reaches `main` except through a PR.** A direct push (7b9dcbf, 2026-12-17)
  republished vendor config over the app's and added migrations for tables that already
  existed; `migrate --force` failed on deploy and 332 tests went red until it was reverted
  (ce544b1).
- Smoke test: `/` (200) and a real `/share/{id}` page. On 2026-12-15 `/share/*` returned 500 (brain #18).
  After a frontend-build change also fetch `/login` and the `build/assets/app-*.js|css` files
  the home page references (all 200 after the Vite 8 deploy, 2026-12-17).
- The README's Docker / conventional-deploy instructions are for self-hosters, not for linkerlee.com.

## What breaks in this codebase

- **Ownership** — `HasCurrentUserScope` is opt-in; a query that forgets
  `filterByCurrentUser()` reads across users. `fix(tags)` (6baa92f): tag edits/deletes reached
  other users. API routes must also check `tokenCan('create')`.
- **Undeclared dependencies** — `PublicLinkController` used `Sqids\Sqids` while `main` never
  declared `sqids/sqids`, so `/share` 500'd in production (brain #18; declared by the SEO PR).
  Same class: `axios` was undeclared (41dda62). For every new `use`, check
  `composer.json`/`package.json` declare the package.
- **Share ids** — `share_id` is a Sqid of the sequential id with the default alphabet: guessable,
  so every share is enumerable. Decoding it (`decode()[0]`) 500'd on malformed ids and resolved
  shorter aliases; look shares up by the stored `share_id` instead.
- **Referenced-but-missing classes** — `DeleteUserDataService` was referenced and never
  existed (c1e0883). Untested paths fail only at runtime.
- **Column limits** — `links.link` 2048 (`Link::MAX_URL_LENGTH`), `title` 255; long URLs were
  truncated until f1ac440. SQLite tests won't catch it.
- **Soft deletes** — trashed links leaking into listings/search/group counts; tags must survive
  a soft delete so restore brings them back (02ccacc).
- **Extension API contract** — `PUT /api/links/{id}` replaces the whole tag set; don't reshape
  `tags`/`newTags` or response fields — add, don't change.
- **Promises in copy** — the terms page promised a full export that didn't exist (6cb1bab).
  When legal/landing copy changes, check the feature is real; `privacy.tsx` must name any new
  third-party processor before it's enabled.
- **Silent failures** — `FetchLinkMetadataJob` fails unseen; frontend axios mutations
  (`link-card.tsx`, `bulk-bar.tsx`) have no error handling. Don't add more of either.
- **PII in logs** — Mailgun inbound debug logging is temporary (brain #3); add none.
- **Inertia** — page props ship to the browser (no whole models with tokens); Inertia
  overwrites the Blade `<title data-inertia>` on hydration via `app.tsx`'s `title` callback, even
  when a page sets none.
- **Per-request singletons** — the router caches each controller on its `Route`, so a
  constructor-injected `scoped()` service outlives a `forgetInstance()` swap. Reset such state
  in place (`SeoTags::reset()`); the bug only shows when a test hits the same route twice.
- **Paths the suite cannot reach** — CSRF is skipped under `runningUnitTests()`, and the
  array session/cache drivers never serialize. Prove session/cache changes on the database
  drivers and rebuild the session store between requests (`SerializationHardeningTest`);
  prove CSRF with curl against a served worktree.
- **Sanctum in tests caches the first user** — within one test, a second request with a
  different `Authorization` header still authenticates as the first request's token's user.
  Make one authenticated request per test, or call `auth()->forgetGuards()` between them.
- **Skeleton config is not inert** — Laravel 13's MySQL options filter (`!== null`) let a
  blank `MYSQL_ATTR_SSL_CA=` reach PDO and refuse the connection (9cda75e). Diff a merged
  skeleton block's behaviour on blank env values, not just its shape.
- **React Compiler turned off without an error** — `@vitejs/plugin-react` 6 (needed by Vite 8)
  dropped the `babel` option and ignores it without a warning, so
  `react({ babel: { plugins: ['babel-plugin-react-compiler'] } })` builds fine with the
  compiler off. It is wired through `@rolldown/plugin-babel` with `reactCompilerPreset()` in
  `vite.config.ts` (#31). After any vite / plugin-react / babel bump, `npm run build` and check
  page chunks still contain `memo_cache_sentinel` (38 chunks at fe06d1f; 0 means it is off).
- **Dependency PRs** — Dependabot ignored `@dependabot rebase` on #31 and #47 (Dec 2026). To
  clear a conflict on its branch: merge `origin/main`, rebuild `package.json` from main's copy
  plus only the PR's entries, `git checkout origin/main -- package-lock.json`, then
  `npx -y npm@10.9 install --package-lock-only` and check the lockfile diff names only the PR's
  packages. Use npm 10 like CI and production; local npm 12 fails with `EALLOWREMOTE` on
  `@tailwindcss/oxide-wasm32-wasi`. `npm i -D <pkg>` also moves an existing `dependencies`
  entry into `devDependencies`, so read the `package.json` diff. Vite, its plugins and Tailwind
  sit in `dependencies` and change the built assets, so a bump to any of them ships to production.

- **Scroll props duplicate on reload** — `links` (and the Inbox / SingleGroup lists) are
  `Inertia::scroll()`, and inertia-laravel 3's `ScrollProp` marks `links.data` as an *append*
  merge on every partial reload. `link-card.tsx` toggles favourite/read with axios and then
  `router.reload({ only: ['links'] })`, so the first page is appended again and every card
  shows twice, the stale copy first. Reproduced on `main` (React adapter 2.3.15) and on
  Inertia 3 alike (2026-12-17, brain #25). Feature tests cannot see it — check in a browser
  after toggling, not just after loading.
- **Inertia 3 head attribute** — v3 manages `[data-inertia]` head elements and deletes any
  `<title>` without it; the old bare `inertia` attribute is ignored. Server-rendered tags
  that Inertia should own (`SeoTags`' title) must carry `data-inertia`.
- **PR CI runs on the merge ref** — `pull_request` checks build the PR merged into `main`
  *as it was when they ran*. When `main` is briefly broken, every PR opened or pushed in that
  window goes red for reasons outside its diff, and "Re-run" reuses the same merge ref. Check
  `main`'s own runs first; push (merging `main` in) to get a fresh ref. Seen on #34 after
  `c8227ad`.

## Frozen surfaces

- `EXTENSION_STORES` null-href "Coming soon" path — the contract for the next store (Safari).
- `page_text` is deliberately omitted from the JSON export; a test pins it.
- Mailgun inbound non-match returns **406** on purpose (tells Mailgun not to retry).
