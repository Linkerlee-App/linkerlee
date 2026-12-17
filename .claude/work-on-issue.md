# work-on-issue profile — LinkerLee

- **Tracker of record:** llmbrain project `linkerlee` (issues `#1`–`#17`, labels such as
  `security`, `backend`, `browser-extension`, `seo`).
- **Issue key prefix:** none — brain issues are `#N`. Don't confuse them with GitHub PR
  numbers, which share the same range (brain #14 ≠ PR #14).
- **Other trackers present but NOT of record:** GitHub issues are empty. Linear (`COW-` keys,
  e.g. the old `cow-52-keep-tags-on-soft-delete` branch) is abandoned — don't pull from it.

## Picking

- `security`-labelled and `high` priority first (#14 SSRF in the legacy `WebpageData` fetch).
- Check the brain status doc before picking: the Postgres switch (PR #40) and the stacked
  content-ingestion PRs (#41 → #42 → #43, merge in that order) are in flight. Issues touching
  scraping, health or enrichment belong on those branches, not on `main`.
- Browser-extension issues (#8) are in the other repo, `linkerlee-browser-extension`.

## Grounding notes

- Brain `architecture` says "PostgreSQL only" and "no queued jobs" — both untrue on `main`
  today. `main` is MySQL/SQLite with `FetchLinkMetadataJob`; Postgres exists only on
  `switch-postgres`. Check which branch the issue assumes.
- Issues from the 2026-09 audit (#11–#16) were written against the ingestion branches; the
  code they name (`ContentExtractor`, health jobs) may not exist on `main`.
- Validation is partly still in static `Link::rules()` / `Group::rules()` — a legacy pattern
  being replaced by Form Requests.

## Plan the full stack

A link/tag/group change usually spans: model + migration + factory, the opt-in
`filterByCurrentUser()` scope on every query, Form Request, Inertia page/component, **the
REST API** (`ApiControllers/` + `docs/API.md` + `docs/openapi.yaml`), the inbound-email path
(`LinkCreationService` — the one place untrusted links are created), import/export
(`ExportService`/`ImportService` — a new field must round-trip), and `DeleteUserDataService`.
The API is never more permissive than the web app.

## Closing the loop

- Set the brain issue `in_progress` on pickup and `done` when the PR opens; comment with the
  PR URL. Stopping mid-issue → `add_comment` with where to resume.
- Record any "chose X over Y" as `add_decision`; update the brain `status` doc at session end.
