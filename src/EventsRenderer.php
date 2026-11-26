<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Turns display arguments into the events render array.
 *
 * Both the block and the `[juntavio_events]` text filter funnel through
 * build(), so the two surfaces stay identical and the caching and error
 * handling live in exactly one place.
 *
 * Display arguments (all optional): limit, categories (comma-separated ids),
 * date, customDate, free, sort, locale, excerpt, show_image, columns,
 * enable_detail, user_filters, detail_url, list_url, cache_ttl,
 * detail_style, detail_heading, detail_back, detail_sections, variant,
 * accent and classes.
 */
class EventsRenderer extends ElementBuilderBase {

  /**
   * Date presets the API understands.
   */
  public const DATE_PRESETS = [
    'today',
    'tomorrow',
    'this_week',
    'this_weekend',
    'next_week',
    'next_weekend',
    'this_month',
    'custom_date',
  ];

  /**
   * Visitor filters an element can offer.
   */
  public const USER_FILTERS = ['categories', 'date', 'free'];

  /**
   * Query arguments the element reads.
   */
  public const QUERY_ARGS = ['jv_event', 'jv_filtered', 'jv_cat', 'jv_date', 'jv_free'];

  public function __construct(
    Settings $settings,
    EventsCache $cache,
    DateFormatterInterface $date_formatter,
    AccountInterface $current_user,
    RequestStack $request_stack,
    protected DetailBuilder $detail,
  ) {
    parent::__construct($settings, $cache, $date_formatter, $current_user, $request_stack);
  }

  /**
   * Builds the complete element: wrapper, then listing or detail view.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  public function build(array $args): array {
    $columns = max(1, (int) ($args['columns'] ?? 3));

    $classes = ['jv-events'];
    if (($args['variant'] ?? '') === 'plain') {
      $classes[] = 'jv-events--plain';
    }
    foreach (preg_split('/\s+/', (string) ($args['classes'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $extra) {
      $extra = Html::getClass($extra);
      if ('' !== $extra) {
        $classes[] = $extra;
      }
    }

    $style = '--jv-columns:' . $columns . ';';
    $accent = self::sanitizeHexColor((string) ($args['accent'] ?? ''));
    if ('' !== $accent) {
      $style .= '--jv-accent:' . $accent . ';';
    }

    $cacheability = self::baseCacheability();

    $build = [
      '#theme' => 'juntavio_events',
      '#attributes' => [
        'class' => $classes,
        'style' => $style,
      ],
      '#args' => $args,
      '#content' => $this->content($args, $cacheability),
      '#attached' => ['library' => ['juntavio_events/events']],
    ];
    $cacheability->applyTo($build);

    return $build;
  }

  /**
   * The inner content: cards, the detail view, an empty state or a notice.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Collects the cache max-age.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  protected function content(array $args, CacheableMetadata $cacheability): array {
    $ttl = $this->cacheTtl($args) ?? $this->settings->cacheTtl();
    $cacheability->setCacheMaxAge($ttl);

    if (!$this->settings->isConfigured()) {
      return $this->adminNotice($this->t('Juntavio Events: add your API key under Configuration > Web services > Juntavio Events.'));
    }

    $request = $this->requestStack->getCurrentRequest();

    // When detail links are enabled and one was clicked, this same element
    // renders the single event instead of the listing.
    if ($this->detailEnabled($args)) {
      $requested = DetailBuilder::sanitizeId((string) $request?->query->get('jv_event', ''));
      if ('' !== $requested) {
        return $this->detail->build($requested, $args, $cacheability);
      }
    }

    // Visitor-facing filters: the reader's selection overrides the element's
    // configured query before it is turned into API parameters.
    $user_filters = array_values(array_intersect((array) ($args['user_filters'] ?? []), self::USER_FILTERS));
    $selected = $this->applyUserFilters($user_filters, $args);

    $params = $this->buildParams($args);
    $locale = $params['locale'];
    $content = [];
    if (!empty($user_filters)) {
      $content['filters'] = $this->filterBar($user_filters, $selected, $locale);
    }

    try {
      $data = $this->cache->getEvents($params, $this->cacheTtl($args));
    }
    catch (ApiException $e) {
      // Do not hammer a failing API: retry after a minute.
      $cacheability->setCacheMaxAge(60);
      $content['notice'] = $this->adminNotice($this->t('Juntavio Events could not load: @message', ['@message' => $e->getMessage()]));
      return $content;
    }

    $events = isset($data['data']) && is_array($data['data']) ? $data['data'] : [];
    if (empty($events)) {
      $content['empty'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('No matching events.'),
        '#attributes' => ['class' => ['jv-events__empty']],
      ];
      return $content;
    }

    $category_map = $this->categoryMap($locale);
    $cards = [];
    foreach ($events as $event) {
      if (is_array($event)) {
        $cards[] = $this->card($event, $args, $category_map);
      }
    }

    $content['grid'] = [
      '#theme' => 'juntavio_events_grid',
      '#cards' => $cards,
    ];
    return $content;
  }

  /**
   * Turns `[juntavio_events]` attributes into display arguments.
   *
   * @param array<string,string> $atts
   *   Attribute values keyed by lower-case name.
   *
   * @return array<string,mixed>
   *   Display arguments.
   */
  public function argsFromShortcode(array $atts): array {
    $atts += [
      'limit' => '6',
      'categories' => '',
      'date' => '',
      'customdate' => '',
      'free' => 'false',
      'sort' => 'date',
      'locale' => '',
      'excerpt' => '0',
      'image' => 'true',
      'columns' => '3',
      'detail' => 'true',
      'filters' => '',
      'variant' => '',
      'class' => '',
      'accent' => '',
      'detailurl' => '',
      'cache' => '0',
      'listurl' => '',
      'detailstyle' => 'page',
      'detailheading' => 'h2',
      'detailback' => 'breadcrumb',
    ];

    $bool = static fn ($value): bool => (bool) filter_var($value, FILTER_VALIDATE_BOOLEAN);

    $args = [
      'limit' => (int) $atts['limit'],
      'categories' => (string) $atts['categories'],
      'date' => (string) $atts['date'],
      'customDate' => (string) $atts['customdate'],
      'free' => $bool($atts['free']),
      'sort' => (string) $atts['sort'],
      'locale' => (string) $atts['locale'],
      'excerpt' => (int) $atts['excerpt'],
      'show_image' => $bool($atts['image']),
      'columns' => max(1, (int) $atts['columns']),
      'enable_detail' => $bool($atts['detail']),
      'user_filters' => self::csv((string) $atts['filters']),
      'variant' => (string) $atts['variant'],
      'classes' => (string) $atts['class'],
      'accent' => (string) $atts['accent'],
      'detail_url' => self::sanitizeUrl((string) $atts['detailurl']),
      'cache_ttl' => max(0, (int) $atts['cache']),
      'list_url' => self::sanitizeUrl((string) $atts['listurl']),
      'detail_style' => (string) $atts['detailstyle'],
      'detail_heading' => (string) $atts['detailheading'],
      'detail_back' => (string) $atts['detailback'],
    ];

    if (isset($atts['detailsections'])) {
      $args['detail_sections'] = self::csv((string) $atts['detailsections']);
    }

    return $args;
  }

  /**
   * The date presets offered to visitors and editors, as value => label.
   *
   * @return array<string,\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by preset.
   */
  public function dateOptions(): array {
    return [
      '' => $this->t('Any date'),
      'today' => $this->t('Today'),
      'tomorrow' => $this->t('Tomorrow'),
      'this_week' => $this->t('This week'),
      'this_weekend' => $this->t('This weekend'),
      'next_week' => $this->t('Next week'),
      'next_weekend' => $this->t('Next weekend'),
      'this_month' => $this->t('This month'),
    ];
  }

  /**
   * Reads the visitor's filter selection from the query string.
   *
   * A hidden `jv_filtered` marker distinguishes "submitted with nothing
   * checked" (which clears a filter) from "not submitted yet" (which leaves
   * the element's own configuration untouched).
   *
   * @param array<int,string> $user_filters
   *   Enabled filter keys.
   * @param array<string,mixed> $args
   *   Display arguments (modified in place).
   *
   * @return array{categories:array<int,int>,date:string,free:bool}
   *   The current selection.
   */
  protected function applyUserFilters(array $user_filters, array &$args): array {
    $selected = ['categories' => [], 'date' => '', 'free' => FALSE];
    $query = $this->requestStack->getCurrentRequest()?->query;

    if (empty($user_filters) || !$query || !$query->has('jv_filtered')) {
      return $selected;
    }

    if (in_array('categories', $user_filters, TRUE)) {
      $raw = $query->all()['jv_cat'] ?? [];
      $ids = array_values(array_filter(array_map('intval', (array) $raw), static fn ($id) => $id > 0));
      $selected['categories'] = $ids;
      $args['categories'] = implode(',', $ids);
    }

    if (in_array('date', $user_filters, TRUE)) {
      $date = (string) $query->get('jv_date', '');
      $selected['date'] = in_array($date, self::DATE_PRESETS, TRUE) ? $date : '';
      $args['date'] = $selected['date'];
    }

    if (in_array('free', $user_filters, TRUE)) {
      $selected['free'] = $query->has('jv_free');
      $args['free'] = $selected['free'];
    }

    return $selected;
  }

  /**
   * The visitor filter bar, a GET form above the grid.
   *
   * @param array<int,string> $user_filters
   *   Enabled filter keys.
   * @param array{categories:array<int,int>,date:string,free:bool} $selected
   *   Current selection.
   * @param string $locale
   *   Locale for category titles.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  protected function filterBar(array $user_filters, array $selected, string $locale): array {
    $categories = [];
    if (in_array('categories', $user_filters, TRUE)) {
      foreach ($this->categoryMap($locale) as $id => $title) {
        $categories[] = [
          'id' => $id,
          'title' => $title,
          'checked' => in_array($id, $selected['categories'], TRUE),
        ];
      }
    }

    $dates = [];
    if (in_array('date', $user_filters, TRUE)) {
      foreach ($this->dateOptions() as $value => $label) {
        $dates[] = [
          'value' => $value,
          'label' => $label,
          'selected' => $selected['date'] === $value,
        ];
      }
    }

    return [
      '#theme' => 'juntavio_events_filters',
      '#action' => Url::fromRoute('<current>')->toString(TRUE)->getGeneratedUrl(),
      '#categories' => $categories,
      '#dates' => $dates,
      '#show_free' => in_array('free', $user_filters, TRUE),
      '#free' => $selected['free'],
    ];
  }

  /**
   * Maps display arguments to Juntavio API query parameters.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<string,mixed>
   *   API parameters.
   */
  public function buildParams(array $args): array {
    $params = [];

    $limit = (int) ($args['limit'] ?? 0);
    if ($limit <= 0) {
      $limit = (int) $this->settings->get('limit');
    }
    if ($limit > 0) {
      $params['limit'] = min(100, $limit);
    }

    $ids = array_filter(array_map('intval', explode(',', (string) ($args['categories'] ?? ''))), static fn ($id) => $id > 0);
    if (!empty($ids)) {
      $params['categories'] = implode(',', $ids);
    }

    $date = (string) ($args['date'] ?? '');
    if (in_array($date, self::DATE_PRESETS, TRUE)) {
      if ('custom_date' === $date) {
        // Only send a custom date the API can use; without one, show all.
        $day = (string) ($args['customDate'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
          $params['date'] = 'custom_date';
          $params['customDate'] = $day;
        }
      }
      else {
        $params['date'] = $date;
      }
    }

    if (!empty($args['free'])) {
      $params['isFree'] = 'true';
    }

    $params['sort'] = (($args['sort'] ?? '') === 'newest') ? 'newest' : 'date';
    $params['locale'] = $this->resolveLocale($args);

    $excerpt = (int) ($args['excerpt'] ?? 0);
    if ($excerpt > 0) {
      $params['excerpt'] = min(500, $excerpt);
    }

    return $params;
  }

  /**
   * A single event card.
   *
   * @param array<string,mixed> $event
   *   An event from the API.
   * @param array<string,mixed> $args
   *   Display arguments.
   * @param array<int,string> $category_map
   *   Category id => title lookup.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  protected function card(array $event, array $args, array $category_map): array {
    $event_id = (string) ($event['id'] ?? '');
    $category_id = (int) ($event['categoryId'] ?? 0);
    $start = !empty($event['startDateTime']) ? strtotime((string) $event['startDateTime']) : FALSE;
    $show_image = !isset($args['show_image']) || !empty($args['show_image']);

    $url = '';
    if ($this->detailEnabled($args) && '' !== $event_id) {
      // Detail links open on this page, or on another page that holds an
      // events element (e.g. a front page teaser linking to /events).
      $url = $this->addQueryArgs((string) ($args['detail_url'] ?? ''), ['jv_event' => $event_id]);
    }

    return [
      '#theme' => 'juntavio_events_card',
      '#event' => $event,
      '#url' => $url,
      '#title' => (string) ($event['title'] ?? ''),
      '#image' => ($show_image && !empty($event['image'])) ? UrlHelper::stripDangerousProtocols((string) $event['image']) : '',
      '#category' => $category_map[$category_id] ?? '',
      '#when' => $start ? $this->formatDateTime($start) : '',
      '#location' => (string) ($event['location'] ?? ''),
      '#is_free' => !empty($event['isFree']),
      '#excerpt' => (string) ($event['descriptionText'] ?? ''),
    ];
  }

}
