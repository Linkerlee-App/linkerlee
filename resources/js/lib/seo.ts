/**
 * The title strings the client half of the app needs, kept in step with
 * `config/seo.php` by `tests/Feature/Seo/TitleConsistencyTest`.
 *
 * They have to be duplicated here because Inertia's title callback is configured in
 * `createInertiaApp()`, before any page props exist, so it cannot read a shared prop.
 * The test is what stops the two drifting.
 *
 * Getting this wrong is not cosmetic. Inertia's head manager seeds a default title from
 * `titleCallback('')` and commits it on hydration, replacing whatever Blade printed — so
 * if these do not match `seo.defaults`, every page visibly changes title a frame after
 * it loads while crawlers keep reading the server's version.
 */

/** Matches `seo.defaults.title` — what a page with no title of its own is called. */
export const APP_TITLE = 'Linkerlee — your bookmarks, finally organized';

/** Matches `seo.defaults.title_suffix` — appended to a page-specific title. */
export const TITLE_SUFFIX = ' · Linkerlee';

/**
 * The Inertia title callback, shared by the browser and SSR entry points.
 */
export function pageTitle(title: string): string {
    return title ? `${title}${TITLE_SUFFIX}` : APP_TITLE;
}
