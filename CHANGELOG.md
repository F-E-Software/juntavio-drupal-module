# Changelog

## 1.0.0

First release.

- Juntavio Events block and `[juntavio_events]` text format filter, sharing
  one renderer: responsive event grid with dates, locations, category pills,
  a "Free" badge, optional images and excerpts.
- Options for number of events, date range or a specific date, categories,
  sort order, locale, free only, columns, style (cards or plain), accent
  colour and extra CSS classes.
- Optional visitor filters above the grid (categories, date, free only).
- Event detail page: breadcrumb, title, lead, facts table, location,
  organizer, calendar file (`.ics`) and share links. Page or card style,
  configurable sections, Twig template overrides and alter hooks.
- Detail pages get the event title in the browser tab, their own canonical
  URL and schema.org Event data.
- Map settings: links only (default), OpenStreetMap or a custom embed, loaded
  only after the visitor clicks "Show map".
- Settings page with Test connection and Flush cache. The API key is stored
  in State, never in exported configuration, and never reaches the browser.
- Cached API responses (12 minutes by default, per-element override) with a
  24 hour backup served when the API is down or rate-limited. Pages served by
  the Internal Page Cache expire with the cache duration.
- Admin-only notices for setup and API errors; visitors never see errors.
- German translation, including the module's date formats.
- Uninstalling removes the settings, API key, cached data and placed blocks.
