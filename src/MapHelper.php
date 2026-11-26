<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provider-neutral map links and embeds for the detail page.
 *
 * The module does not pick a map provider. Sites choose:
 *
 * - Links only (default): no embed, nothing is loaded from a third party.
 * - OpenStreetMap: OSM's own embed page in an iframe.
 * - Custom: an HTML template with placeholders (own tile server, Leaflet,
 *   Google Maps with the site's key, ...), or
 *   hook_juntavio_events_map_html_alter() for full control.
 *
 * Embeds are click-to-load by default: a placeholder explains that data is
 * sent to the provider and the map only loads after the visitor agrees.
 */
class MapHelper {

  use StringTranslationTrait;

  /**
   * Link templates per provider. Placeholders: {lat}, {lng}, {query}.
   */
  public const LINKS = [
    'osm' => 'https://www.openstreetmap.org/?mlat={lat}&mlon={lng}#map=17/{lat}/{lng}',
    'google' => 'https://www.google.com/maps/search/?api=1&query={lat},{lng}',
    'apple' => 'https://maps.apple.com/?ll={lat},{lng}&q={query}',
  ];

  /**
   * The same providers when an event has an address but no coordinates.
   */
  public const SEARCH_LINKS = [
    'osm' => 'https://www.openstreetmap.org/search?query={query}',
    'google' => 'https://www.google.com/maps/search/?api=1&query={query}',
    'apple' => 'https://maps.apple.com/?q={query}',
  ];

  public function __construct(
    protected Settings $settings,
    protected ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Map modes offered in the settings, as value => label.
   *
   * @return array<string,\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by mode.
   */
  public static function modes(): array {
    return [
      'links' => new TranslatableMarkup('Links only (no embedded map)'),
      'osm' => new TranslatableMarkup('OpenStreetMap embed'),
      'custom' => new TranslatableMarkup('Custom embed (HTML template)'),
    ];
  }

  /**
   * Link providers offered in the settings, as value => label.
   *
   * @return array<string,string|\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by provider.
   */
  public static function linkProviders(): array {
    return [
      'osm' => 'OpenStreetMap',
      'google' => 'Google Maps',
      'apple' => 'Apple Maps',
      'custom' => new TranslatableMarkup('Custom URL'),
    ];
  }

  /**
   * The "Open in maps" URL for a location.
   *
   * @param array<string,mixed> $location
   *   Location from DetailBuilder.
   */
  public function linkUrl(array $location): string {
    $provider = (string) $this->settings->get('map_link');
    $has_geo = NULL !== $location['lat'] && NULL !== $location['lng'];
    $query = $location['line'];

    if ('custom' === $provider) {
      $template = (string) $this->settings->get('map_link_custom');
    }
    elseif ($has_geo) {
      $template = self::LINKS[$provider] ?? self::LINKS['osm'];
    }
    elseif ('' !== $query) {
      $template = self::SEARCH_LINKS[$provider] ?? self::SEARCH_LINKS['osm'];
    }
    else {
      return '';
    }

    $url = $this->fill($template, $location, 'url');
    $url = UrlHelper::isValid($url, TRUE) ? $url : '';

    $this->moduleHandler->alter('juntavio_events_map_link', $url, $location);
    return (string) $url;
  }

  /**
   * The map embed, wrapped in a click-to-load placeholder when enabled.
   *
   * @param array<string,mixed> $location
   *   Location from DetailBuilder.
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   Safe markup, or ''.
   */
  public function embedHtml(array $location) {
    $mode = (string) $this->settings->get('map_mode');
    $has_geo = NULL !== $location['lat'] && NULL !== $location['lng'];
    $embed = '';
    $provider = '';

    if ('osm' === $mode && $has_geo) {
      $embed = $this->osmIframe($location);
      $provider = 'OpenStreetMap';
    }
    elseif ('custom' === $mode) {
      // The template comes from an administrator with the restricted
      // "administer juntavio events" permission, like a block of full HTML.
      $template = (string) $this->settings->get('map_embed_custom');
      if ('' !== trim($template) && ($has_geo || !str_contains($template, '{lat}'))) {
        $embed = $this->fill($template, $location, 'html');
      }
      $provider = (string) $this->settings->get('map_provider_name');
    }

    $this->moduleHandler->alter('juntavio_events_map_html', $embed, $location, $mode);
    $embed = (string) $embed;
    if ('' === trim($embed)) {
      return '';
    }

    if (!$this->settings->get('map_consent')) {
      return Markup::create('<div class="jv-events__map">' . $embed . '</div>');
    }

    $provider = '' !== trim($provider) ? $provider : (string) $this->t('the map provider');
    $notice = $this->t('The map is loaded from @provider. This sends your IP address to the provider.', ['@provider' => $provider]);

    return Markup::create('<div class="jv-events__map" data-jv-map>'
      . '<template>' . $embed . '</template>'
      . '<div class="jv-events__map-consent">'
      . '<p>' . $notice . '</p>'
      . '<button type="button" class="jv-events__button jv-events__button--secondary" data-jv-map-load>'
      . Html::escape((string) $this->t('Show map')) . '</button>'
      . '</div></div>');
  }

  /**
   * OpenStreetMap's embeddable map page around the event's coordinates.
   *
   * @param array<string,mixed> $location
   *   Location.
   */
  protected function osmIframe(array $location): string {
    $lat = (float) $location['lat'];
    $lng = (float) $location['lng'];
    $src = 'https://www.openstreetmap.org/export/embed.html?' . http_build_query([
      'bbox' => implode(',', [$lng - 0.006, $lat - 0.003, $lng + 0.006, $lat + 0.003]),
      'layer' => 'mapnik',
      'marker' => $lat . ',' . $lng,
    ]);
    $title = $this->t('Map: @place', ['@place' => '' !== $location['line'] ? $location['line'] : 'OpenStreetMap']);

    return sprintf(
      '<iframe class="jv-events__map-frame" src="%s" title="%s" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>',
      Html::escape($src),
      Html::escape((string) $title),
    );
  }

  /**
   * Replaces placeholders in a link or embed template.
   *
   * Placeholders: {lat}, {lng}, {name}, {address}, {query} (venue and
   * address). In URLs every value is URL-encoded; in HTML {name},
   * {address} and {query} are HTML-escaped and {query_url} is URL-encoded.
   *
   * @param string $template
   *   Template.
   * @param array<string,mixed> $location
   *   Location.
   * @param string $context
   *   Either 'url' or 'html'.
   */
  protected function fill(string $template, array $location, string $context): string {
    $lat = NULL === $location['lat'] ? '' : (string) (float) $location['lat'];
    $lng = NULL === $location['lng'] ? '' : (string) (float) $location['lng'];
    $query = (string) $location['line'];

    if ('url' === $context) {
      $values = [
        '{lat}' => $lat,
        '{lng}' => $lng,
        '{name}' => rawurlencode((string) $location['name']),
        '{address}' => rawurlencode((string) $location['address']),
        '{query}' => rawurlencode($query),
        '{query_url}' => rawurlencode($query),
      ];
    }
    else {
      $values = [
        '{lat}' => Html::escape($lat),
        '{lng}' => Html::escape($lng),
        '{name}' => Html::escape((string) $location['name']),
        '{address}' => Html::escape((string) $location['address']),
        '{query}' => Html::escape($query),
        '{query_url}' => rawurlencode($query),
      ];
    }

    return strtr($template, $values);
  }

}
