# Juntavio Events for Drupal: Plan

A Drupal module with the same features as the WordPress plugin in
`../juntavio-wordpress-plugin`: events from the Juntavio city API as a CMS
element (block + text format filter tag), cached API requests (default
**12 minutes**), visitor filters and an event detail page.

The API contract (endpoints, auth, errors, rate limits) is documented in the
WordPress plugin's `PLAN.md` and is the same here.

## WordPress to Drupal mapping

| WordPress plugin | Drupal module |
| --- | --- |
| `juntavio-events.php` bootstrap | `juntavio_events.info.yml`, `.module` (theme, help, preprocess_html, locale), `.services.yml` |
| Option `juntavio_events_settings` | Config `juntavio_events.settings` (schema in `config/schema`) |
| API key in the option | State `juntavio_events.api_key`, so it never lands in config exports |
| `JV_EVENTS_API_BASE_URL` constant | `$settings['juntavio_events_api_base_url']` in settings.php |
| Settings > Juntavio Events (Settings API) | `/admin/config/services/juntavio-events`, `Form\SettingsForm` with Test connection / Flush cache buttons |
| `manage_options` / `unfiltered_html` | Permission `administer juntavio events` (restricted) |
| `JV_Events_Client` (`wp_remote_get`, `WP_Error`) | `ApiClient` (Guzzle), `ApiException` |
| `JV_Events_Cache` (transients, version salt) | `EventsCache` (own cache bin `cache.juntavio_events`, fresh + 24 h backup, flush = `deleteAll()` + tag invalidation) |
| `JV_Events_Render` | `EventsRenderer` (listing) + `ElementBuilderBase` (shared helpers) |
| `JV_Events_Detail` | `DetailBuilder` (view model, facts, JSON-LD, ICS, page detection) |
| `JV_Events_Map` | `MapHelper` |
| PHP templates + theme overrides | Twig templates in `templates/`, overridden by themes the Drupal way |
| `apply_filters()` / `do_action()` hooks | `hook_juntavio_events_*_alter()` (documented in `juntavio_events.api.php`) |
| Gutenberg block (`block.json`, React editor) | Block plugin `EventsBlock` with a Form API config form |
| `[juntavio_events]` shortcode | Filter plugin `EventsFilter` with the same attributes |
| Editor REST proxy for categories | Not needed: the block form is built on the server |
| `?jv_ics=<id>` on the page | Route `/juntavio-events/event/{id}/calendar.ics` |
| `document_title_parts`, `get_canonical_url`, `wp_head` | `hook_preprocess_html()` (title), `EventSubscriber\ResponseSubscriber` (canonical, JSON-LD) |
| `wp_date()` with site formats | Date format config entities `juntavio_events_date` / `_time` |
| `.po`/`.mo`/`.json` in `languages/` | `translations/de.po`, imported by locale via `hook_locale_translation_projects_alter()` |
| `uninstall.php` | Drupal removes config, cache bin and blocks; `hook_uninstall()` deletes the State key |
| wp-env (Docker) | `docker-compose.yml` (Drupal 11 + MariaDB), `.docker/install.sh` |
| `@wordpress/scripts` lint/build | ESLint + Stylelint (no build step: no React editor) |
| WPCS via Composer | drupal/coder (Drupal, DrupalPractice) via Composer in the container |
| `wp-scripts plugin-zip` | `git archive` with `export-ignore` in `.gitattributes` |
| `demo/city-template.php` (Elementor) | `demo/demo-site.php` (Olivero pages, filter tag and block) |
| GitHub Actions release | Same workflow, plus an install smoke test on Drupal 11 |

## Drupal-specific decisions

- **Render caching.** Every element carries the `juntavio_events` tag,
  `config:juntavio_events.settings`, the contexts `url.path`,
  `url.query_args` and `user.permissions`, and a max-age equal to the cache
  duration (60 s on API errors, so a failing API is not hit on every request).
- **Internal Page Cache.** It ignores max-age. `ResponseSubscriber` sets an
  `Expires` header from the bubbled max-age (after placeholders are rendered),
  which the page cache honours.
- **Detail page detection.** WordPress checks the current post for the
  block/shortcode. Here: an enabled events block in the active theme whose
  visibility allows the page, or the tag / block in the route entity's text
  fields, Layout Builder overrides or Paragraphs (one level), plus an alter
  hook for other placements.
- **Not ported:** the block editor's live "preview detail page" toggle
  (Layout Builder already renders the real block), the Elementor font
  integration (no Drupal equivalent), and the WordPress docs screenshot sites
  (`demo/docs-*.php`), which are tied to the Juntavio monorepo's WordPress
  screenshot pipeline.

## Status

- ✅ Client, cache, settings, block, filter tag, detail page, map, ICS,
  JSON-LD, canonical, title, page cache expiry.
- ✅ German translation, date formats (with German pattern).
- ✅ Dev environment, demo seed, lint (PHPCS, ESLint, Stylelint), i18n check,
  CI with install smoke test and tagged releases.
- ✅ Style skill (`.claude/skills/adapt-juntavio-style`) adapted to Drupal.
- Next: automated PHPUnit kernel tests with a mocked HTTP client.
