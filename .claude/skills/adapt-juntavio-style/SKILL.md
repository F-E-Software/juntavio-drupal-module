---
name: adapt-juntavio-style
description: Adapt the look of the Juntavio Events Drupal module (the Juntavio Events block and the [juntavio_events] filter tag) to the design of a specific Drupal site or page, using its --jv-* CSS tokens, block settings, filter tag options and Twig template overrides instead of forking the module CSS. Use this whenever someone wants the events grid, cards, filter bar, buttons or detail view to "match", "fit", "blend in with" or "look like" their theme (Olivero, Claro-based, Bootstrap/Radix/Barrio, a custom theme, Layout Builder pages), brand colours or fonts, or says the events look off, too plain, wrong colour, wrong font or out of place on a page, even if they never mention tokens or CSS.
---

# Adapt Juntavio Events to a Drupal site's design

The module is built to inherit most of a site's look on its own: fonts and
text colour are inherited, borders and surfaces are tinted from
`currentcolor`, and the accent follows Olivero's primary colour or a theme
`--color-primary` token. So the job is usually small: measure the page, find
the few places where the element still looks generic, and close the gap with
the lightest tool that does it.

## Order of tools (lightest first)

Prefer the earliest option that achieves the look, because each later one is
more site-specific and easier to break:

1. **Nothing.** Check first. On many themes the defaults already fit.
2. **Per-element settings.** Block: Display > Style (Cards / Plain), Accent
   colour, Extra CSS classes, Maximum columns. Filter tag: `variant`,
   `accent`, `class`, `columns`, `image`, `excerpt`. Good for one-off
   placements.
3. **`--jv-*` tokens in the theme's CSS.** The main tool for a site-wide
   match (radius, card surface, button shape, image ratio, spacing). Tokens
   are custom properties, so they can be set on `.jv-events` or on any
   ancestor (a region, a Layout Builder section, `body`) and they inherit.
4. **Targeted overrides on `.jv-events__*` classes.** Only for things no token
   covers (for example an uppercase date line, a different pill shape). Keep
   selectors at `.jv-events .jv-events__x` (two classes) so they beat the
   module's rules without `!important`.
5. **Twig template overrides.** Only when the markup itself must change
   (copy one template from `templates/` into the theme).

Do not edit `css/events.css` to fit one site: module updates overwrite it,
and every other site would inherit the change. The exception is when the user
is deliberately changing the module's defaults.

All tokens, classes, block settings and filter tag options are listed in
`references/tokens.md`. Read it before writing CSS. The event detail page has
its own tokens, section settings, template overrides and hooks (section 7 of
that file); use them when the user wants the detail view to look like their
site's article or event pages.

## Workflow

### 1. Identify the stack

Find the active theme, its base theme and how the element is placed:

```bash
drush config:get system.theme default
drush pm:list --type=theme --status=enabled
```

(In this repo's dev setup run `npm run drush -- <command>`.) Also note
whether the page uses the block (Block layout or Layout Builder) or the
`[juntavio_events]` tag in a text field.

### 2. Measure the page's design

Open a representative page of the site in a browser (ideally one with cards,
buttons and headings, not only the events page) and evaluate
`scripts/inspect-style.js` in it: paste the file's contents into a
JavaScript evaluation tool or the devtools console. (Drupal's `.htaccess`
blocks dot-folders such as `.claude`, so the file cannot be fetched from the
site.)

Run it at desktop width for the design measurements; the card detection also
works on phones. It returns JSON with:

- `stack`: front-end theme (from its stylesheet paths), whether Layout
  Builder markup is present, body classes.
- `page`: body text, headings, a body-copy link, a representative button,
  the most common card looks (`cards`, grouped by background, radius, shadow
  and border) and the large section background colours.
- `tokens`: design-system custom properties the page defines (Olivero
  `--color--*`, Bootstrap `--bs-*`, Gin, generic `--color-*`/`--font-*`,
  existing `--jv-*`), resolved on `body`.
- `events`: if a `.jv-events` element is on the page, what it currently
  renders (title font, card radius/background/border, accent, button colours,
  their contrast ratio) plus `warnings` for low contrast or overflow.

Any value can be `null` when the page has no such element: `events.button`
only exists where the visitor filter bar or a detail view is shown, so run
the script on a page with `filters` enabled or on `?jv_event=<id>` before
judging buttons.

Measuring beats guessing: themes often set radius, shadows and button shapes
in ways that are not visible in their settings. It also catches problems that
are not the module's fault: if the site's own accent fails contrast with
white text, the warning shows up on the module's buttons first. Point that
out to the user rather than quietly picking a different colour.

### 3. Map the design to tokens

Compare `page` with `events` and write down only the differences that matter
visually. Typical mapping:

| Site trait (from `page`) | Token or setting |
| --- | --- |
| Card / box corner radius | `--jv-radius` |
| Card background (white boxes on tinted sections) | `--jv-card-bg` |
| Card border colour, or none | `--jv-border-color` (`transparent` for none) |
| Card shadow | override `.jv-events .jv-events__card { box-shadow: … }` |
| Button background / text | `--jv-button-bg`, `--jv-button-text` |
| Button shape (pill, square) | `--jv-button-radius` |
| Brand / accent colour | `--jv-accent` (or the block's Accent colour / tag `accent`) |
| Heading font (if titles do not already match) | override `.jv-events .jv-events__title { font-family: … }` |
| Heading size scale | `--jv-title-size`, `--jv-detail-title-size` |
| Image crop (square, 4:3, 3:2) | `--jv-image-ratio` |
| Spacing rhythm | `--jv-gap`, `--jv-card-padding` |
| Boxes already provided by the layout | Plain style (block Style "Plain", tag `variant="plain"`) |
| Detail page title decoration (underline, wave) | `--jv-detail-mark: block` plus `--jv-detail-mark-*` (mask for shapes); off by default |
| Info tables / definition lists on the site | `--jv-facts-bg`, `--jv-facts-divider`, `--jv-facts-label-width` |
| Detail page structure differs (order, extra rows) | `detailsections`, `hook_juntavio_events_detail_facts_alter()`, or a template override |

Use the site's own values rather than inventing new ones. When the theme
exposes a variable (for example Olivero's `--color--primary-40` or
Bootstrap's `--bs-primary`), reference it (`--jv-button-bg:
var(--bs-primary)`) so later palette changes carry over.

Keep contrast in mind when changing button or accent colours:
`events.buttonContrast` should stay at 4.5 or above.

### 4. Put the CSS where this site keeps CSS

| Situation | Where site-wide CSS goes |
| --- | --- |
| Custom theme or sub-theme | A stylesheet in its library (e.g. `css/juntavio-events.css` added to the global library in `THEME.libraries.yml`) |
| Contrib theme used as is (Olivero, Bootstrap, …) | Create a small sub-theme, or use a CSS injector module (e.g. Asset Injector) if the site already has one |
| One placement only | The block's Extra CSS classes or the tag's `class`, plus a scoped rule |

Wrap the tokens in a short comment saying they are for Juntavio Events, so
the next person knows why they are there. Append to existing files rather
than replacing them. Clear caches after adding a stylesheet to a library
(`drush cr`).

### 5. Verify

Reload the page and run `scripts/inspect-style.js` again. Then check, ideally
with screenshots:

- the listing, the visitor filter bar (if enabled) and a detail view
  (`?jv_event=<id>` from any card link),
- a dark section if the site has one (colours should still read),
- a narrow column or a phone-width viewport (the grid drops columns on its
  own; nothing should overflow horizontally),
- `events.warnings` is empty.

API responses are cached, but CSS changes need no cache flush. With CSS
aggregation on, run `drush cr` so the new stylesheet is picked up.

### 6. Report

Tell the user what you changed and where it lives (for example "4 tokens in
the sub-theme's css/juntavio-events.css"), which differences you left alone
and why, and show before and after screenshots when you have them.

## Example

Site: an Olivero sub-theme with white cards, 12px radius and a soft shadow
on a light grey section, pill buttons in the brand blue `#1E5BD8`.

The inspector shows the events already use Olivero's blue accent, but cards
have 8px corners and a border, and buttons are square-ish. Result, in the
sub-theme's `css/juntavio-events.css`:

```css
/* Juntavio Events: match the site's cards and pill buttons. */
.jv-events {
  --jv-radius: 12px;
  --jv-card-bg: #fff;
  --jv-border-color: transparent;
  --jv-button-radius: 999px;
}

.jv-events .jv-events__card {
  box-shadow: 0 4px 16px rgb(15 23 42 / 8%);
}
```

No accent token was needed because the module already followed the theme.
