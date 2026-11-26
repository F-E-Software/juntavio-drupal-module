<?php

/**
 * @file
 * Hooks provided by the Juntavio Events module.
 *
 * Templates: copy any file from the module's templates/ folder into your
 * theme's templates/ folder to override it. The detail sections are
 * juntavio-events-detail-section--NAME.html.twig; a theme adds its own
 * section by creating a template with a new NAME and adding NAME with
 * hook_juntavio_events_detail_sections_alter().
 */

declare(strict_types=1);

/**
 * @addtogroup hooks
 * @{
 */

/**
 * Alters which detail sections render, and in which order.
 *
 * The back navigation and the title always render first.
 *
 * @param string[] $sections
 *   Section names: description, facts, location, organizer, actions, or a
 *   name of your own with a matching template.
 * @param array $jv
 *   The detail view model.
 * @param array $args
 *   Display arguments of the block or filter tag.
 */
function hook_juntavio_events_detail_sections_alter(array &$sections, array $jv, array $args): void {
  // Show the location before the facts.
  $sections = ['description', 'location', 'facts', 'organizer', 'actions'];
}

/**
 * Alters the rows of the detail facts table.
 *
 * @param array $rows
 *   Rows with 'key', 'label' and 'value'. The value is a string (escaped on
 *   output), a markup object or a render array.
 * @param array $jv
 *   The detail view model.
 * @param array $args
 *   Display arguments.
 */
function hook_juntavio_events_detail_facts_alter(array &$rows, array $jv, array $args): void {
  $rows[] = [
    'key' => 'price',
    'label' => t('Price'),
    'value' => '5 €',
  ];
}

/**
 * Alters the detail view model before it is rendered.
 *
 * @param array $jv
 *   The view model the templates read (title, when, location, organizer,
 *   share, facts, ...).
 * @param array $event
 *   The raw event from the API.
 * @param array $args
 *   Display arguments.
 */
function hook_juntavio_events_detail_view_alter(array &$jv, array $event, array $args): void {
  $jv['external'] = '';
}

/**
 * Alters the share links on the detail page.
 *
 * @param array $links
 *   Links with 'key', 'label' and 'url'.
 * @param string $title
 *   Event title.
 * @param string $page_url
 *   Absolute URL of the detail page.
 */
function hook_juntavio_events_share_links_alter(array &$links, string $title, string $page_url): void {
  $links[] = [
    'key' => 'mastodon',
    'label' => 'Mastodon',
    'url' => 'https://mastodon.social/share?text=' . rawurlencode($title . ' ' . $page_url),
  ];
}

/**
 * Alters the schema.org Event data added to detail pages.
 *
 * @param array $data
 *   JSON-LD data. Set it to an empty array to print nothing (e.g. when an SEO
 *   module handles it).
 * @param array $event
 *   The event from the API.
 */
function hook_juntavio_events_json_ld_alter(array &$data, array $event): void {
  $data['offers'] = ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'EUR'];
}

/**
 * Alters the map embed markup (before the click-to-load wrapper).
 *
 * @param string|\Drupal\Component\Render\MarkupInterface $embed
 *   Embed HTML. Return any HTML, for example a Leaflet map with the city's
 *   own tiles. Set it to '' for no map.
 * @param array $location
 *   Location data: name, address, line, lat, lng.
 * @param string $mode
 *   Map mode setting: links, osm or custom.
 */
function hook_juntavio_events_map_html_alter(&$embed, array $location, string $mode): void {
  if (NULL !== $location['lat']) {
    $embed = '<div class="my-map" data-lat="' . $location['lat'] . '" data-lng="' . $location['lng'] . '"></div>';
  }
}

/**
 * Alters the "Open in maps" link on the detail page.
 *
 * @param string $url
 *   Link URL; '' hides the link.
 * @param array $location
 *   Location data: name, address, line, lat, lng.
 */
function hook_juntavio_events_map_link_alter(string &$url, array $location): void {
  $url = 'https://maps.example.org/?q=' . rawurlencode($location['line']);
}

/**
 * Alters whether the current page shows an events element.
 *
 * The module detects events blocks placed in the active theme and the
 * [juntavio_events] tag or an events block in the current entity's fields.
 * Return TRUE here for other placements (e.g. a View) so the document title,
 * canonical link and schema.org data name the event on detail pages.
 *
 * @param bool $has
 *   Whether the page shows an events element.
 * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
 *   The current route match.
 */
function hook_juntavio_events_page_has_element_alter(bool &$has, \Drupal\Core\Routing\RouteMatchInterface $route_match): void {
  if ('view.events.page_1' === $route_match->getRouteName()) {
    $has = TRUE;
  }
}

/**
 * @} End of "addtogroup hooks".
 */
