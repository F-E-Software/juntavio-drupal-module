# Juntavio Events styling reference (Drupal)

Source of truth: `css/events.css`, `templates/*.html.twig`,
`src/EventsRenderer.php`, `src/Plugin/Block/EventsBlock.php` and
`src/Plugin/Filter/EventsFilter.php`. If this file and the code disagree, the
code wins; update this file.

## Contents

1. CSS tokens
2. What the module picks up automatically
3. Block settings
4. Filter tag options
5. Markup and classes (for targeted overrides)
6. Specificity rules
7. Detail page: tokens, sections, templates, hooks, map

## 1. CSS tokens

All optional. Set them on `.jv-events` or any ancestor. Defaults shown are
what applies when the token is unset.

| Token | Affects | Default |
| --- | --- | --- |
| `--jv-accent` | Free badge tint, active chip, focus rings, and the button background unless `--jv-button-bg` is set | Olivero `--color--primary-50`, then `--color-primary`, then text colour |
| `--jv-button-bg` | Filter button, "Visit event page" button | `--jv-accent` chain, then `#1e1e1e` |
| `--jv-button-text` | Button label colour | `#fff` |
| `--jv-button-radius` | Button corners | `0.4em` |
| `--jv-radius` | Card, filter bar, detail view and notice corners; image corners in Plain style | `0.5em` |
| `--jv-card-bg` | Card and detail background | 3% tint of the text colour |
| `--jv-border-color` | Card, detail and filter bar border | 14% tint of the text colour |
| `--jv-card-padding` | Card body padding (detail uses 1.5x) | `1em` |
| `--jv-gap` | Space between cards; space under the filter bar | `1.5em` |
| `--jv-card-min-width` | Narrowest a card gets before the grid drops a column | `15em` |
| `--jv-image-ratio` | Card image aspect ratio, e.g. `1`, `4 / 3`, `3 / 2` | `16 / 9` |
| `--jv-title-size` | Card title size | `1.125em` |
| `--jv-detail-title-size` | Detail view title size | `clamp(1.75em, 1.2em + 2.4vw, 2.75em)` |
| `--jv-detail-width` | Max width of the detail view | `56rem` |
| `--jv-detail-lead-size` | Lead paragraph size | `1.2em` |
| `--jv-detail-mark` | Shows an accent mark under the detail title when set to `block` | `none` (off) |
| `--jv-detail-mark-color` | Mark colour | `--jv-accent` chain |
| `--jv-detail-mark-width` / `-height` | Mark size | `3.5em` / `0.3em` |
| `--jv-detail-mark-mask` | Mark shape as a CSS mask image (e.g. an SVG wave) | `none` (rounded bar) |
| `--jv-section-title-size` | "Location" / "Organizer" headings | `1.5em` |
| `--jv-facts-bg` | Facts row background | 5% tint of the text colour |
| `--jv-facts-divider` | Line under each facts row | 55% of the text colour |
| `--jv-facts-label-width` | Label column width (rows stack below ~34em) | `14em` |
| `--jv-map-height` | Max height of the embedded map | `24rem` |
| `--jv-control-height` | Height of the filter bar's date select, "Free only" toggle and Filter button (the theme keeps the select's border and arrow) | `2.5em` |
| `--jv-columns` | Max columns | Set inline per element from the block or tag `columns` option; change it there, not in CSS |

Sizes are in `em`, so the whole element scales with the font size of the
surrounding region or Layout Builder section.

Titles keep the theme's own `h3`/`h2` font, weight and colour. To force a
font, use a targeted override: `.jv-events .jv-events__title { font-family: …; }`.

## 2. What the module picks up automatically

- Font family, text colour and font size from the surrounding element.
- Light and dark sections: all tints come from `currentcolor`.
- Accent colour from Olivero's primary colour (`--color--primary-50`) or a
  theme `--color-primary` token.
- Theme heading styles on titles (only size and margins are pinned).
- Theme input styles on the date dropdown.
- Container width: the grid drops columns in narrow columns or sidebars.

Not picked up: theme button styles (buttons are pinned so link colours cannot
make them unreadable), theme card shadows and radius.

## 3. Block settings

Block layout or Layout Builder > Juntavio Events > Configure:

- Events: number, category filter, date range (or a specific date), free
  only, sort order, locale.
- Display: maximum columns (1-6), images, excerpt length, Style ("Cards" or
  "Plain", adds `jv-events--plain`), Accent colour (`#rrggbb`, sets
  `--jv-accent` inline), Extra CSS classes, Visitor filters.
- Detail page: link to detail, detail URL, back link target, style, heading
  level, back navigation, sections.
- Caching: per-block cache duration.

Drupal also adds its own block wrapper (`<div class="block block-juntavio-events …">`);
themes style it like any block.

## 4. Filter tag options

Styling-related `[juntavio_events]` attributes (the text format needs the
"Juntavio Events" filter enabled):

| Attribute | Effect |
| --- | --- |
| `variant="plain"` | Plain style (no card box) |
| `accent="#rrggbb"` | Sets `--jv-accent` on this element (hex only) |
| `class="a b"` | Extra wrapper classes, for scoped CSS |
| `columns="3"` | Max columns |
| `image="false"` | Hide images |
| `excerpt="120"` | Description excerpt length (0 = off) |
| `filters="categories,date,free"` | Visitor filter bar |
| `detail="false"` | Cards are not links |
| `detailurl="/events"` | Card links open the detail view on another page |

## 5. Markup and classes

```
.jv-events(.jv-events--plain)      wrapper (juntavio-events.html.twig)
  form.jv-events__filters          visitor filter bar (juntavio-events-filters.html.twig)
    fieldset.jv-events__filter-group > legend + .jv-events__chips > label.jv-events__chip
    .jv-events__filter > label + select
    label.jv-events__chip.jv-events__chip--standalone   ("Free only")
    .jv-events__filter-actions > button.jv-events__filter-submit.jv-events__button + a.jv-events__filter-reset
  .jv-events__grid                 (juntavio-events-grid.html.twig)
    a.jv-events__card.jv-events__card--link   (or article.jv-events__card when detail is off;
                                                juntavio-events-card.html.twig)
      .jv-events__media > img
      .jv-events__body
        span.jv-events__category
        p.jv-events__date
        h3.jv-events__title
        p.jv-events__meta > span.jv-events__location + span.jv-events__badge ("Free")
        p.jv-events__excerpt
  p.jv-events__empty               no matching events
  p.jv-events__notice              administrator-only error / setup notice

Detail view (?jv_event=<id>), one template per part (see section 7):
  article.jv-events__detail.jv-events__detail--page|--card
    nav.jv-events__breadcrumb > ol > li > a   (or p.jv-events__back > a)
    header.jv-events__header > h1|h2.jv-events__title + span.jv-events__mark (hidden by default)
    section.jv-events__section--description
      p.jv-events__lead
      .jv-events__content(.has-media) > figure.jv-events__detail-media > img
                                      + .jv-events__description
    section.jv-events__section--facts > dl.jv-events__facts
      > .jv-events__fact.jv-events__fact--date|category|admission > dt + dd
    section.jv-events__section--location > h2|h3.jv-events__section-title
      .jv-events__map[data-jv-map] > template + .jv-events__map-consent
      dl.jv-events__facts (venue, directions > a.jv-events__map-link)
    section.jv-events__section--organizer > dl.jv-events__facts (name, website, social)
    section.jv-events__section--actions
      .jv-events__actions > a.jv-events__button (website), a.jv-events__button--secondary
        (calendar), button[data-jv-share]
      p.jv-events__share > a.jv-events__share-link…, button.jv-events__copy
```

## 6. Specificity rules

- Module layout and pinned rules use two classes, e.g.
  `.jv-events .jv-events__card` (0,2,0). Match that level to override; add
  an element or a third class only if a theme's own rules still win.
- The date dropdown's cosmetics are inside `:where()` (zero specificity), so
  any theme input rule already wins.
- Card links reset colour and underline at `.jv-events a.jv-events__card`
  (0,2,1), which beats typical theme link rules such as Olivero's
  `.text-content a`.
- Avoid `!important`; if it seems necessary, a token is usually the better
  route.

## 7. Detail page

Settings per element (block "Detail page" group / filter tag):

| Block | Filter tag | Values |
| --- | --- | --- |
| Detail style | `detailstyle` | `page` (default, no box) or `card` |
| Title heading level | `detailheading` | `h2` (default, below a page title) or `h1` (the main content) |
| Back navigation | `detailback` | `breadcrumb` (default), `link`, `none` |
| Sections | `detailsections` | Comma list, in order: `description,facts,location,organizer,actions` |
| Open details on another page | `detailurl` | Path of a page that also holds an events element |
| Back link target | `listurl` | Path the breadcrumb/back link points to |

Site settings (Configuration > Web services > Juntavio Events > Event detail
page): map mode (links only, OpenStreetMap embed, custom embed template),
click-to-load consent, provider name, and the "Open in maps" link provider
(OpenStreetMap, Google, Apple, custom URL). Placeholders: `{lat}`, `{lng}`,
`{name}`, `{address}`, `{query}`, `{query_url}`.

Dates use the date formats "Juntavio Events date" and "Juntavio Events time"
(Configuration > Regional and language > Date and time formats).

Template overrides: copy any file from the module's `templates/` folder into
the theme's `templates/` folder and clear caches:
`juntavio-events-detail.html.twig` and
`juntavio-events-detail-section--{back,header,description,facts,location,organizer,actions}.html.twig`.
Templates receive `jv` (view model) and `args`.

Hooks (`juntavio_events.api.php`):

| Hook | Use |
| --- | --- |
| `hook_juntavio_events_detail_sections_alter()` | Add, remove or reorder sections; a new name renders `juntavio-events-detail-section--<name>.html.twig` from the theme |
| `hook_juntavio_events_detail_facts_alter()` | Add rows: `['key' => …, 'label' => …, 'value' => …]` |
| `hook_juntavio_events_detail_view_alter()` | Change the view model |
| `hook_juntavio_events_map_html_alter()` | Return your own map markup (Leaflet, Google, …) |
| `hook_juntavio_events_map_link_alter()` | Change the "Open in maps" URL |
| `hook_juntavio_events_share_links_alter()` | Change the share links |
| `hook_juntavio_events_json_ld_alter()` | Change or disable (`[]`) the schema.org Event data |
| `hook_juntavio_events_page_has_element_alter()` | Mark other placements (e.g. a View) as event pages |

Example: a wave under the title (off by default) and tinted rows.

```css
.jv-events {
  --jv-detail-mark: block;
  --jv-detail-mark-width: 4.5em;
  --jv-detail-mark-height: 0.75em;
  --jv-detail-mark-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 60 12'%3E%3Cpath d='M3 6c4-5 8-5 12 0s8 5 12 0 8-5 12 0 8 5 12 0' fill='none' stroke='%23000' stroke-width='4' stroke-linecap='round'/%3E%3C/svg%3E");
  --jv-facts-bg: #eef3f2;
  --jv-facts-divider: #12343b;
}
```
