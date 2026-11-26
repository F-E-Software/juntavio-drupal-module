<?php

declare(strict_types=1);

namespace Drupal\juntavio_events\Plugin\Filter;

use Drupal\Component\Utility\Html;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;
use Drupal\juntavio_events\EventsRenderer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Replaces `[juntavio_events ...]` in formatted text with the events element.
 *
 * The Drupal counterpart of the WordPress shortcode, with the same
 * attributes. Use it in a text format, after "Limit allowed HTML", in any
 * body field, custom block or page builder text.
 */
#[Filter(
  id: 'juntavio_events',
  title: new TranslatableMarkup('Juntavio Events'),
  description: new TranslatableMarkup('Replaces [juntavio_events] tags with a list of Juntavio events. Place it after "Limit allowed HTML".'),
  type: FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
  weight: 100,
)]
class EventsFilter extends FilterBase implements ContainerFactoryPluginInterface {

  /**
   * Matches a tag, optionally alone in its own paragraph.
   */
  protected const PATTERN = '#(?:<p>\s*)?\[juntavio_events(\s[^\]]*)?\](?:\s*</p>)?#i';

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EventsRenderer $eventsRenderer,
    protected RendererInterface $renderer,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('juntavio_events.renderer'),
      $container->get('renderer'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode): FilterProcessResult {
    $result = new FilterProcessResult($text);
    if (!str_contains($text, '[juntavio_events')) {
      return $result;
    }

    $text = preg_replace_callback(self::PATTERN, function (array $match) use ($result): string {
      $match_open = str_starts_with($match[0], '<p>');
      $match_close = str_ends_with($match[0], '</p>');

      $build = $this->eventsRenderer->build($this->eventsRenderer->argsFromShortcode(self::parseAttributes($match[1] ?? '')));
      $html = (string) $this->renderer->renderInIsolation($build);

      $result->addCacheableDependency(CacheableMetadata::createFromRenderArray($build));
      $result->addAttachments($build['#attached'] ?? []);

      // Keep a paragraph that held more than the tag intact.
      if ($match_open && !$match_close) {
        return '<p>' . $html;
      }
      if ($match_close && !$match_open) {
        return $html . '</p>';
      }
      return $html;
    }, $text);

    $result->setProcessedText((string) $text);
    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function tips($long = FALSE): string {
    if (!$long) {
      return (string) $this->t('Show Juntavio events with <code>[juntavio_events]</code>, e.g. <code>[juntavio_events limit="9" filters="categories,date"]</code>.');
    }
    return (string) $this->t('<p>Show Juntavio events with <code>[juntavio_events]</code>. Attributes: limit, categories, date, customdate, free, sort, locale, columns, image, excerpt, detail, cache, detailurl, filters, listurl, detailstyle, detailheading, detailback, detailsections, variant, accent and class. Example: <code>[juntavio_events limit="9" date="this_weekend" filters="categories,date"]</code></p>');
  }

  /**
   * Parses `name="value"` pairs (also single quotes or bare values).
   *
   * @return array<string,string>
   *   Values keyed by lower-case attribute name.
   */
  public static function parseAttributes(string $text): array {
    $text = Html::decodeEntities($text);
    // Editors may turn straight quotes into typographic ones.
    $text = str_replace(['“', '”', '„', '‘', '’'], ['"', '"', '"', "'", "'"], $text);

    $atts = [];
    preg_match_all('/([\w-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/', $text, $matches, PREG_SET_ORDER);
    foreach ($matches as $m) {
      $value = $m[2] ?? '';
      if ('' === $value && isset($m[3]) && '' !== $m[3]) {
        $value = $m[3];
      }
      if ('' === $value && isset($m[4]) && '' !== $m[4]) {
        $value = $m[4];
      }
      $atts[strtolower($m[1])] = $value;
    }
    return $atts;
  }

}
