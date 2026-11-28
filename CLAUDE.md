# CLAUDE.md

Guidance for Claude Code (and other contributors) working in this repository.
User documentation lives in `README.md`; this file covers how the code is
built and the rules to keep when changing it.

## What this is

**Juntavio Events** (`juntavio_events`) is a Drupal module that shows the
upcoming events of a [Juntavio](https://juntavio.com) city on any page, as a
block (`juntavio_events_block`) and as the `[juntavio_events]` tag in
formatted text (filter plugin `juntavio_events`). Both surfaces share one
renderer. It also renders an optional event detail view (`?jv_event=<id>`)
with a map, calendar file, share links and schema.org data.

It is the Drupal counterpart of the
[WordPress plugin](https://github.com/F-E-Software/juntavio-wordpress-plugin),
with the same options, markup, CSS classes and `--jv-*` tokens. When a
feature, option, string or CSS rule changes here, the WordPress plugin usually
needs the same change (and vice versa). `css/events.css` is a port of the
plugin's `assets/events.css`.

Requirements: Drupal 10.3+ or 11, PHP 8.1+.

## Layout

```
juntavio_events.info.yml / .module     hooks: theme, help, preprocess_html (title), locale projects
juntavio_events.install                requirements (status report), uninstall (State key)
juntavio_events.services.yml           services and the cache.juntavio_events bin
juntavio_events.routing.yml            settings form, .ics route
juntavio_events.api.php                documented alter hooks
config/install, config/schema          settings, date formats (plus German config translations)
src/
  Settings.php                         config + State API key + settings.php base URL override
  ApiClient.php, ApiException.php      Guzzle client; every failure becomes an ApiException
  EventsCache.php                      fresh copy + 24 h backup in the module's cache bin
  ElementBuilderBase.php               helpers shared by listing and detail
  EventsRenderer.php                   listing: args, API params, filter bar, cards, cacheability
  DetailBuilder.php                    detail view model, facts, JSON-LD, .ics, page detection
  MapHelper.php                        "Open in maps" link and embeds (click-to-load consent)
  Form/SettingsForm.php                /admin/config/services/juntavio-events
  Plugin/Block/EventsBlock.php         block and its configuration form
  Plugin/Filter/EventsFilter.php       [juntavio_events] tag and attribute parsing
  Controller/IcsController.php         /juntavio-events/event/{id}/calendar.ics
  EventSubscriber/ResponseSubscriber.php  canonical link, JSON-LD, Expires for the page cache
templates/                             Twig: wrapper, grid, card, filters, detail sections
css/events.css, js/detail.js           front-end styles and the detail page behavior
translations/                          .pot and de.po (imported by locale)
demo/demo-site.php                     dev-only demo pages (npm run demo:seed)
demo/docs-site.php                     dev-only setup for the Juntavio docs screenshots (npm run docs:setup)
scripts/make-pot.mjs                   string extraction and translation check
.docker/, docker-compose.yml           local Drupal 11 + MariaDB
.claude/skills/adapt-juntavio-style/   skill for matching the element to a site's design
```

## Commands

You need Node.js and Docker; PHP and Composer run inside the container.

| Command | What it does |
| --- | --- |
| `npm install` | Install the JS dev tools |
| `npm run env:start` / `env:stop` / `env:destroy` | Local Drupal 11 at http://localhost:8080 (admin / password); first start installs the site |
| `npm run drush -- <command>` | Drush in the container, e.g. `npm run drush -- cr` |
| `npm run composer -- install` | Install PHP dev tools (drupal/coder) into `vendor/` |
| `npm run lint:php` / `lint:php:fix` | PHPCS with Drupal and DrupalPractice, and auto-fix |
| `npm run lint:js` / `npm run lint:css` | ESLint and Stylelint |
| `npm run i18n:pot` / `npm run i18n:check` | Regenerate the `.pot`; check it is current and `.po` files are complete |
| `npm run demo:seed` | Demo pages `/home`, `/events`, `/event`, `/block-demo` |
| `npm run docs:setup` | Prepares the site for the Juntavio docs screenshots (`pnpm docs:screenshots drupal/...` in the monorepo); replaces the key, settings and themes |
| `npm run module-zip` | `juntavio_events.zip` from the last commit (dev files are `export-ignore`) |

Run `npm run lint:php`, `npm run lint:js`, `npm run lint:css` and
`npm run i18n:check` before finishing a change; CI runs all of them and
installs the module on a fresh Drupal 11.

The repository is mounted into the container as
`web/modules/custom/juntavio_events`. PHP changes apply at once (opcache
revalidates on every request) and Twig debug is on. CSS and JS are
aggregated, so run `npm run drush -- cr` after changing them.

## Juntavio API

- Base URL `https://juntavio.com/api/public/v1`. Sites can pin it with
  `$settings['juntavio_events_api_base_url']`; the dev environment sets it
  from `JV_EVENTS_API_BASE_URL` in `docker-compose.yml`.
- Auth: `Authorization: Bearer jvk_<12>_<43>`. A key is bound to one city;
  never send a city id. `Settings::isValidKey()` checks the shape.
- `GET /events` (scope `events:read`): `page`, `limit` (max 100), `categories`
  (comma-separated ids), `isFree=true`, `date`
  (`today|tomorrow|this_week|this_weekend|next_week|next_weekend|this_month|custom_date`),
  `customDate=YYYY-MM-DD`, `locale`, `sort` (`date|newest`), `excerpt`
  (`1`-`500`, adds `descriptionText`). Returns `{ data, pagination }`.
- `GET /events/{id}` (scope `events:detail`) adds `descriptionHtml`,
  `descriptionText`, `lat`, `lng`, `externalLink` and `user.profile`
  (organizer name, website, social links).
- Also used: `/categories` (the listing only carries `categoryId`) and `/city`.
- Errors are `{ error, message }`; responses are rate-limited per key
  (`X-RateLimit-*`, `Retry-After` on 429).

## Rules to keep

- **The API key never reaches the browser** and never lands in exported
  config: it is stored in State (`juntavio_events.api_key`). All API calls run
  on the server; the block form loads categories server-side. The key field
  is write-only: an empty submit keeps the saved key.
- **Visitors never see errors.** Misconfiguration and API failures render a
  notice only for users with `administer juntavio events`, and nothing for
  everyone else.
- **One renderer.** Block and filter tag both build display arguments and call
  `EventsRenderer::build()`. Add new options to both (block form + schema in
  `config/schema`, tag defaults in `EventsRenderer::argsFromShortcode()`), plus
  the README tables and the style skill's `references/tokens.md`.
- **Cacheability.** Every element carries the `juntavio_events` cache tag,
  `config:juntavio_events.settings`, the contexts `url.path`,
  `url.query_args` and `user.permissions`, and a max-age equal to the cache
  duration (60 s on API errors). `EventsCache::flush()` empties the bin and
  invalidates the tag; settings saves call it. The Internal Page Cache ignores
  max-age, so `ResponseSubscriber` sets `Expires`; keep that working when
  changing cacheability.
- **Escaping.** Let Twig autoescape. API HTML (`descriptionHtml`) goes through
  `Xss::filter()` with `DetailBuilder::DESCRIPTION_TAGS` and is passed on as
  `Markup`. Only wrap values in `Markup` when they are already safe.
- **Styling.** The element inherits the theme's fonts and colours. Every
  visual choice reads a public `--jv-*` custom property; keep selectors at two
  classes (`.jv-events .jv-events__x`) and put theme-overridable cosmetics
  inside `:where()`. Document new tokens in the CSS header and in
  `.claude/skills/adapt-juntavio-style/references/tokens.md`.
- **Extensibility.** Detail sections are the theme hooks
  `juntavio_events_detail_section__NAME`; themes override their templates.
  Keep the alter hooks in `juntavio_events.api.php` stable and documented.
- **Strings.** Run `npm run i18n:pot` after changing user-facing strings and
  translate new ones in `translations/de.po` (date formats are translated
  there too, with `msgctxt "PHP date format"`).
- **Coding standards.** Drupal coding standards (2-space indent), strict types,
  constructor property promotion and PHP attributes for plugins. Composer's
  platform is pinned to PHP 8.1 so `composer.lock` installs on every
  supported PHP version; keep it that way when updating dev dependencies.

## Releasing

Bump the version in `juntavio_events.info.yml` and `package.json`, add the
changes to `CHANGELOG.md`, then push a `v*` tag. The workflow in
`.github/workflows/release.yml` checks both match the tag and publishes
`juntavio_events.zip` as a GitHub release.

## Writing style

Use plain, direct English in code comments, docs and UI strings. Do not use
em dashes; use commas, periods or parentheses instead.
