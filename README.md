# Juntavio Events for Drupal

[![Build module](https://github.com/F-E-Software/juntavio-drupal-module/actions/workflows/release.yml/badge.svg)](https://github.com/F-E-Software/juntavio-drupal-module/actions/workflows/release.yml)
![Drupal 10.3+ / 11](https://img.shields.io/badge/Drupal-10.3%2B%20%7C%2011-0678be)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

Show the upcoming events of your [Juntavio](https://juntavio.com) city on any
Drupal page, as a block or with the `[juntavio_events]` tag in formatted text.
This is the Drupal counterpart of the
[WordPress plugin](https://github.com/F-E-Software/juntavio-wordpress-plugin),
with the same features and options.

- Responsive event grid with dates, locations, category pills and a "Free" badge
- Optional detail page per event, and optional visitor filters (category, date, free only)
- Blends into your theme: inherits fonts and colours, follows Olivero's primary colour
- All API requests run on your server; the API key never reaches the browser
- Responses are cached (12 minutes by default), with the last good copy shown if the API is briefly down

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Setup](#setup)
- [Usage](#usage)
- [Styling](#styling)
- [Event detail page](#event-detail-page)
- [Caching](#caching)
- [Development](#development)
- [License](#license)

## Requirements

- Drupal 10.3 or newer, or Drupal 11
- PHP 8.1 or newer
- A Juntavio API key (`jvk_...`) for your city, created in the city's Juntavio
  admin area. The `events:read` scope is enough for the listing; the event
  detail page also needs `events:detail`.

## Installation

### 1. Get the module zip

Download `juntavio_events.zip` from the
[latest release](https://github.com/F-E-Software/juntavio-drupal-module/releases/latest).

Need changes that are not released yet? Every build on `main` also produces
the zip: open the latest
successful run of the "Build module" workflow, download the `juntavio_events`
artifact and unzip it once. Inside is `juntavio_events.zip`.

### 2. Install it in Drupal

Unpack the zip into `web/modules/custom/` so that you get
`web/modules/custom/juntavio_events/juntavio_events.info.yml`, then enable the
module under **Extend** or with Drush:

```bash
drush pm:install juntavio_events
```

To update, replace the folder with the newer version and run `drush updb`.
Your settings are kept. Uninstalling the module removes its settings, the API
key, the cached data and its placed blocks. (Before uninstalling, remove the
"Juntavio Events" filter from any text format that uses it; Drupal asks you
to.)

## Setup

1. Go to **Configuration > Web services > Juntavio Events**
   (`/admin/config/services/juntavio-events`).
2. Paste your API key and click **Save configuration**. The key is stored in
   Drupal's State (not in exported configuration) and never shown again in full.
3. Click **Test connection**. You should see "Connection OK" and the number of
   events available for your key.

Optional settings on the same screen:

| Setting | Default | Notes |
| --- | --- | --- |
| Cache duration | 720 s (12 min) | Minimum 60 s. **Flush cache** shows new events right away. |
| Default locale | English | Also available: Deutsch, Nederlands |
| Default number of events | 20 | Used when a block or tag asks for 0 events |

Give editors who should see setup and error notices on pages the
**Administer Juntavio Events** permission. Visitors never see errors; the
element just stays empty.

To pin the API endpoint per environment, set it in `settings.php`; the field
on the settings page then becomes read-only:

```php
$settings['juntavio_events_api_base_url'] = 'https://juntavio.com/api/public/v1';
```

## Usage

### Block

Place the **Juntavio Events** block in a region (**Structure > Block layout**)
or in a Layout Builder section. In the block settings you can:

- choose the number of events, date range (or a specific date), categories,
  sort order, locale and "free only",
- set the maximum columns, images, excerpt length, style (**Cards** or
  **Plain**), an accent colour and extra CSS classes,
- turn on visitor filters (categories, date, free only),
- configure the detail page and a per-block cache duration.

The category list in the block form is loaded on the server from the cached
API, so the key never reaches the browser.

### Filter tag (body fields, custom blocks, any formatted text)

Enable the **Juntavio Events** filter in a text format under
**Configuration > Content authoring > Text formats and editors**, and order
it after "Limit allowed HTML". Then write the tag in any text that uses the
format:

```text
[juntavio_events limit="9" date="this_weekend" filters="categories,date"]
```

| Attribute | Default | Description |
| --- | --- | --- |
| `limit` | `6` | Number of events (max 100) |
| `categories` | | Comma-separated category ids |
| `date` | | `today`, `tomorrow`, `this_week`, `this_weekend`, `next_week`, `next_weekend`, `this_month`, `custom_date` |
| `customdate` | | `YYYY-MM-DD`, with `date="custom_date"` |
| `free` | `false` | Only free events |
| `sort` | `date` | `date` (soonest first) or `newest` |
| `locale` | site setting | `en`, `de` or `nl` |
| `columns` | `3` | Maximum columns; fewer on narrow screens |
| `image` | `true` | Show event images |
| `excerpt` | `0` | Description excerpt length, 1 to 500 characters |
| `detail` | `true` | Link cards to the event detail view |
| `cache` | site setting | Cache duration in seconds for this element (minimum 60) |
| `detailurl` | current page | Open details on another page, e.g. `/events` for a teaser on the front page |
| `filters` | | Visitor filters to show: `categories`, `date`, `free` |
| `listurl` | current page | Where the detail page's breadcrumb or back link points |
| `detailstyle` | `page` | `page` (no box) or `card` |
| `detailheading` | `h2` | `h1` when the detail view is the page's main content |
| `detailback` | `breadcrumb` | `breadcrumb`, `link` or `none` |
| `detailsections` | all | Comma-separated, in order: `description,facts,location,organizer,actions` |
| `variant` | | `plain` removes the card boxes |
| `accent` | theme accent | Hex colour for badges, chips and buttons, e.g. `#e11d48` |
| `class` | | Extra CSS classes on the wrapper |

## Styling

Out of the box the events inherit your theme's fonts and text colour, work on
light and dark sections, and pick up the accent colour from Olivero's primary
colour (or a `--color-primary` token in your theme).

For a closer match, set CSS custom properties in your theme's CSS:

```css
.jv-events {
  --jv-radius: 16px;          /* card corners */
  --jv-card-bg: #fff;         /* card background */
  --jv-button-radius: 999px;  /* pill buttons */
  --jv-image-ratio: 4 / 3;    /* image crop */
}
```

All tokens, classes and options are listed in
[`.claude/skills/adapt-juntavio-style/references/tokens.md`](.claude/skills/adapt-juntavio-style/references/tokens.md).
That folder is also a Claude Code skill: an AI agent working in this repo can
measure a site and adapt the styling for you.

Dates use two date formats the module installs, **Juntavio Events date**
(`j F Y`, German `j. F Y`) and **Juntavio Events time** (`H:i`). Change them
under **Configuration > Regional and language > Date and time formats**.

## Event detail page

Clicking an event opens its detail view: breadcrumb, title, lead paragraph,
image beside the description, a facts table (date, category, admission),
location, organizer, and buttons for the event website, **Add to calendar**
(an `.ics` file) and sharing (plain links, no tracking scripts). The browser
tab shows the event title, the canonical URL keeps the event id, and
schema.org Event data is added for search engines.

**Dedicated detail page (recommended).** Create a page (e.g. `/event`) with
`[juntavio_events detailheading="h1" listurl="/events"]` or an events block,
and point your listings to it with `detailurl="/event"` (block: Detail page >
"Open details on another page").

**Customizing, from light to deep:**

1. Block "Detail page" settings or tag options: style, heading level, back
   navigation and which sections show.
2. CSS tokens such as `--jv-facts-bg`, `--jv-facts-divider` and
   `--jv-detail-width`, plus an optional accent mark under the title
   (`--jv-detail-mark: block`, off by default).
3. Alter hooks (see [`juntavio_events.api.php`](juntavio_events.api.php)):
   `hook_juntavio_events_detail_sections_alter()`, `_detail_facts_alter()`,
   `_detail_view_alter()`, `_share_links_alter()`, `_json_ld_alter()`,
   `_map_html_alter()`, `_map_link_alter()` and `_page_has_element_alter()`.
4. Twig template overrides: copy a file from `templates/` (e.g.
   `juntavio-events-detail-section--facts.html.twig`) into your theme's
   `templates/` folder and clear caches. A theme adds its own section with a
   new `juntavio-events-detail-section--NAME.html.twig` plus the sections
   alter hook.

The page title, canonical link and schema.org data are set when the module
finds the element on the page: a Juntavio Events block placed in the active
theme, or the tag or block in the current node's fields (also inside
Paragraphs and Layout Builder overrides). For other placements, implement
`hook_juntavio_events_page_has_element_alter()`.

### Maps

The module does not pick a map provider. Under **Configuration > Web services
> Juntavio Events > Event detail page**:

| Map setting | What visitors get |
| --- | --- |
| Links only (default) | An "Open in maps" link; nothing is loaded from third parties |
| OpenStreetMap embed | OpenStreetMap's embed in an iframe |
| Custom embed | Your HTML with `{lat}`, `{lng}`, `{name}`, `{address}`, `{query}`, `{query_url}` placeholders (own tile server, Google Maps with your key, ...) |

Embedded maps are click-to-load by default: a placeholder explains that data
goes to the provider and the map loads only after **Show map**. Turn that off
if a consent tool already blocks the map. The "Open in maps" link can point
to OpenStreetMap, Google Maps, Apple Maps or a custom URL. For full control,
return your own markup from `hook_juntavio_events_map_html_alter()`.

The organizer section shows what the Juntavio API provides: name, website and
social profiles (no phone, email or address).

## Caching

- API responses are kept in the module's own cache bin (`cache_juntavio_events`):
  a fresh copy for the cache duration, and a backup for 24 hours that is
  served when the API fails or rate-limits.
- Rendered blocks and text carry the `juntavio_events` cache tag and a max-age
  equal to the cache duration. **Flush cache** and every settings save empty
  the bin and invalidate the tag.
- Drupal's Internal Page Cache ignores max-age; the module sets an `Expires`
  header on pages that show events, so anonymous visitors see new events
  after the cache duration too.

## Development

You need Node.js and Docker. PHP and Composer run inside the container.

```bash
npm install
npm run env:start   # Drupal 11 at http://localhost:8080 (admin / password)
npm run demo:seed   # demo pages: /home, /events, /event, /block-demo
```

| Command | What it does |
| --- | --- |
| `npm run env:start` / `env:stop` | Start (and on first run install) or stop the local Drupal |
| `npm run env:destroy` | Remove the containers and the site |
| `npm run drush -- <command>` | Run Drush in the container, e.g. `npm run drush -- cr` |
| `npm run composer -- install` | Install the PHP dev tools (Coder) into `vendor/` |
| `npm run lint:php` / `lint:php:fix` | PHPCS with the Drupal and DrupalPractice standards, and auto-fix |
| `npm run lint:js` / `npm run lint:css` | Lint JavaScript (ESLint) and CSS (Stylelint) |
| `npm run module-zip` | Create `juntavio_events.zip` from the last commit (dev files excluded via `.gitattributes`) |
| `npm run i18n:pot` | Regenerate `translations/juntavio_events.pot` |
| `npm run i18n:check` | Check the `.pot` is current and every `.po` translates every string |

The repository is mounted into the container as
`web/modules/custom/juntavio_events`, so changes show up right away (Twig
debug is on and the Twig cache is off). The dev site talks to a Juntavio
running on your machine at `http://localhost:3000` (set in
`docker-compose.yml` via `JV_EVENTS_API_BASE_URL`, which `.docker/install.sh`
maps to `$settings['juntavio_events_api_base_url']`). Add an API key from that
instance on the settings page, or set `JV_EVENTS_API_KEY` for the container
before running `npm run demo:seed`.

### Translations

German (`de`) is included in `translations/de.po`. Drupal imports it when the
module is enabled on a site with German, and when German is added later.

1. Run `npm run i18n:pot` after changing any user-facing string.
2. Translate the new strings in `translations/<langcode>.po` (for example with
   Poedit, starting from the `.pot`).
3. Run `npm run i18n:check`, then re-import on the dev site:
   `npm run drush -- locale:import de /opt/drupal/web/modules/custom/juntavio_events/translations/de.po`.

### Releases

The [Build module](.github/workflows/release.yml) workflow runs PHPCS,
ESLint, Stylelint and the translation check, installs the module on a fresh
Drupal 11 in Docker, and zips it on every push and pull request. To publish a
release:

1. Bump the version in `juntavio_events.info.yml` and `package.json`, and
   add the changes to [`CHANGELOG.md`](CHANGELOG.md).
2. Commit, then push a tag: `git tag v1.1.0 && git push origin v1.1.0`.
3. The workflow checks that both versions match the tag and creates a GitHub
   release with `juntavio_events.zip` attached.

## License

GPL-2.0-or-later. See [the license text](https://www.gnu.org/licenses/gpl-2.0.html).
