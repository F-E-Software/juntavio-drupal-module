<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Component\Utility\Unicode;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Builds the single-event detail view and its page integrations.
 *
 * The view is a sequence of sections (description, facts, location,
 * organizer, actions), each rendered by its own Twig template so a theme can
 * override one part without copying the rest. Element options decide which
 * sections show and in which order; alter hooks let modules add, remove or
 * reorder them and add rows to the facts table.
 *
 * It also improves the page around the view: the document title and the
 * canonical URL name the event, a schema.org Event block is added for search
 * engines, and an .ics calendar file is served for every event.
 */
class DetailBuilder extends ElementBuilderBase {

  /**
   * Sections in their default order. The back link and title always render.
   */
  public const SECTIONS = ['description', 'facts', 'location', 'organizer', 'actions'];

  /**
   * Tags the API documents `descriptionHtml` can contain.
   */
  public const DESCRIPTION_TAGS = [
    'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'em', 's', 'u', 'sub',
    'sup', 'code', 'pre', 'blockquote', 'ul', 'ol', 'li', 'hr', 'br', 'a',
  ];

  /**
   * Event of the current page (for title, canonical and JSON-LD).
   *
   * @var array<string,mixed>|false|null
   *   NULL when not looked up yet, FALSE when there is none.
   */
  protected array|false|null $current = NULL;

  public function __construct(
    Settings $settings,
    EventsCache $cache,
    DateFormatterInterface $date_formatter,
    AccountInterface $current_user,
    RequestStack $request_stack,
    protected MapHelper $map,
    protected ModuleHandlerInterface $moduleHandler,
    protected TitleResolverInterface $titleResolver,
    protected RouteMatchInterface $routeMatch,
    protected PathValidatorInterface $pathValidator,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected ThemeManagerInterface $themeManager,
  ) {
    parent::__construct($settings, $cache, $date_formatter, $current_user, $request_stack);
  }

  /**
   * Renders the detail view for a requested event id.
   *
   * @param string $id
   *   Event id from the `jv_event` query argument.
   * @param array<string,mixed> $args
   *   Display arguments of the element.
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheability
   *   Cacheability of the element; lowered on errors.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  public function build(string $id, array $args, CacheableMetadata $cacheability): array {
    $args = $this->normalizeArgs($args);
    $back = $this->back($args);

    try {
      $event = $this->fetch($id, $args);
    }
    catch (ApiException $e) {
      if (404 === $e->getStatus()) {
        return $this->notFound($back, $args);
      }
      $cacheability->setCacheMaxAge(60);
      return [
        'back' => $this->section('back', ['back' => $back, 'title' => ''], $args),
        'notice' => $this->adminNotice($this->t('Juntavio Events could not load this event: @message', ['@message' => $e->getMessage()])),
      ];
    }

    if (empty($event)) {
      return $this->notFound($back, $args);
    }

    $jv = $this->view($event, $args);
    $jv['back'] = $back;

    $sections = [
      'back' => $this->section('back', $jv, $args),
      'header' => $this->section('header', $jv, $args),
    ];
    foreach ($this->sections($jv, $args) as $name) {
      $sections[$name] = $this->section($name, $jv, $args);
    }

    return [
      '#theme' => 'juntavio_events_detail',
      '#jv' => $jv,
      '#args' => $args,
      '#sections' => $sections,
      '#attached' => ['library' => ['juntavio_events/detail']],
    ];
  }

  /**
   * Loads an event (cached) and returns its `data` object.
   *
   * @param string $id
   *   Event id.
   * @param array<string,mixed> $args
   *   Display arguments (locale, cache_ttl).
   *
   * @return array<string,mixed>
   *   The event, or an empty array when the id is unusable.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function fetch(string $id, array $args = []): array {
    $id = self::sanitizeId($id);
    if ('' === $id) {
      return [];
    }
    $data = $this->cache->getEvent($id, $this->resolveLocale($args), $this->cacheTtl($args));
    return isset($data['data']) && is_array($data['data']) ? $data['data'] : [];
  }

  /**
   * Cleans an event id from a URL (Juntavio ids are short alphanumeric).
   */
  public static function sanitizeId(string $id): string {
    return substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', $id), 0, 64);
  }

  /**
   * Fills in defaults for the detail options.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<string,mixed>
   *   Display arguments with valid detail options.
   */
  public function normalizeArgs(array $args): array {
    $args['detail_style'] = (($args['detail_style'] ?? '') === 'card') ? 'card' : 'page';
    $args['detail_heading'] = (($args['detail_heading'] ?? '') === 'h1') ? 'h1' : 'h2';
    $args['detail_back'] = in_array($args['detail_back'] ?? '', ['link', 'none'], TRUE) ? $args['detail_back'] : 'breadcrumb';

    if (isset($args['detail_sections']) && is_array($args['detail_sections'])) {
      $args['detail_sections'] = array_values(array_intersect(array_map('strval', $args['detail_sections']), self::SECTIONS));
    }
    else {
      $args['detail_sections'] = self::SECTIONS;
    }

    return $args;
  }

  /**
   * The sections to render, in order, after alter hooks.
   *
   * @param array<string,mixed> $jv
   *   View model.
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<int,string>
   *   Section names.
   */
  public function sections(array $jv, array $args): array {
    $sections = $args['detail_sections'];
    $this->moduleHandler->alter('juntavio_events_detail_sections', $sections, $jv, $args);

    $clean = [];
    foreach ((array) $sections as $name) {
      $name = (string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) $name));
      if ('' !== $name && !in_array($name, ['back', 'header'], TRUE)) {
        $clean[] = $name;
      }
    }
    return array_values(array_unique($clean));
  }

  /**
   * Builds the view model the templates read.
   *
   * @param array<string,mixed> $event
   *   Event from the detail endpoint.
   * @param array<string,mixed> $args
   *   Display arguments (normalized).
   *
   * @return array<string,mixed>
   *   View model.
   */
  public function view(array $event, array $args): array {
    $category_map = $this->categoryMap($this->resolveLocale($args));
    $category_id = (int) ($event['categoryId'] ?? 0);
    $title = (string) ($event['title'] ?? '');
    $page_url = $this->pageUrl($event);

    [$lead_html, $body_html] = $this->splitDescription((string) ($event['descriptionHtml'] ?? ''));
    $show_image = !isset($args['show_image']) || !empty($args['show_image']);

    $ics_url = '';
    if (!empty($event['startDateTime']) && !empty($event['id'])) {
      $ics_url = Url::fromRoute('juntavio_events.ics', ['id' => self::sanitizeId((string) $event['id'])], [
        'query' => ['from' => $this->pageUrl($event, FALSE)],
      ])->toString(TRUE)->getGeneratedUrl();
    }

    $jv = [
      'event' => $event,
      'id' => (string) ($event['id'] ?? ''),
      'title' => $title,
      'style' => $args['detail_style'],
      'heading_tag' => $args['detail_heading'],
      'section_tag' => 'h1' === $args['detail_heading'] ? 'h2' : 'h3',
      'lead_html' => $lead_html,
      'body_html' => $body_html,
      'image' => ($show_image && !empty($event['image'])) ? UrlHelper::stripDangerousProtocols((string) $event['image']) : '',
      'when' => $this->formatRange($event),
      'category' => $category_map[$category_id] ?? '',
      'is_free' => !empty($event['isFree']),
      'page_url' => $page_url,
      'location' => $this->location($event),
      'organizer' => $this->organizer($event),
      'external' => (!empty($event['externalLink']) && UrlHelper::isValid((string) $event['externalLink'], TRUE)) ? (string) $event['externalLink'] : '',
      'ics_url' => $ics_url,
      'share' => $this->shareLinks($title, $page_url),
    ];

    $jv['sections'] = $args['detail_sections'];
    $jv['facts'] = $this->facts($jv, $args);

    $this->moduleHandler->alter('juntavio_events_detail_view', $jv, $event, $args);
    return $jv;
  }

  /**
   * Formats the start, or the start-to-end range, in the user's time zone.
   *
   * Same day: "21 November 2026, 11:45 – 14:00". Several days:
   * "21 November 2026, 11:45 – 23 November 2026, 18:00".
   *
   * @param array<string,mixed> $event
   *   Event.
   */
  public function formatRange(array $event): string {
    $start = !empty($event['startDateTime']) ? strtotime((string) $event['startDateTime']) : FALSE;
    if (!$start) {
      return '';
    }
    $end = !empty($event['endDateTime']) ? strtotime((string) $event['endDateTime']) : FALSE;

    $start_str = $this->formatDateTime($start);
    if (!$end || $end <= $start) {
      return $start_str;
    }

    $same_day = $this->dateFormatter->format($start, 'custom', 'Y-m-d') === $this->dateFormatter->format($end, 'custom', 'Y-m-d');
    $end_str = $same_day ? $this->dateFormatter->format($end, 'juntavio_events_time') : $this->formatDateTime($end);

    return (string) $this->t('@start – @end', ['@start' => $start_str, '@end' => $end_str]);
  }

  /**
   * The detail page's own URL: the current page with only `jv_event` set.
   *
   * @param array<string,mixed> $event
   *   Event.
   * @param bool $absolute
   *   Whether to return an absolute URL.
   */
  public function pageUrl(array $event, bool $absolute = TRUE): string {
    return Url::fromRoute('<current>', [], [
      'query' => ['jv_event' => (string) ($event['id'] ?? '')],
      'absolute' => $absolute,
    ])->toString(TRUE)->getGeneratedUrl();
  }

  /**
   * The event of the current page, when it shows an events element.
   *
   * Used for the document title, the canonical URL and the schema.org data.
   *
   * @return array<string,mixed>|null
   *   The event, or NULL.
   */
  public function currentEvent(): ?array {
    if (NULL !== $this->current) {
      return $this->current ?: NULL;
    }
    $this->current = FALSE;

    $request = $this->requestStack->getMainRequest();
    $id = self::sanitizeId((string) $request?->query->get('jv_event', ''));
    if ('' === $id || !$this->settings->isConfigured() || !$this->pageHasElement()) {
      return NULL;
    }

    try {
      $event = $this->fetch($id);
    }
    catch (ApiException) {
      return NULL;
    }
    if (!empty($event['id'])) {
      $this->current = $event;
    }
    return $this->current ?: NULL;
  }

  /**
   * Whether the current page shows an events block or filter.
   */
  public function pageHasElement(): bool {
    $has = FALSE;

    // An events block placed in the active theme and visible on this page.
    $blocks = $this->entityTypeManager->getStorage('block')->loadByProperties([
      'plugin' => 'juntavio_events_block',
      'theme' => $this->themeManager->getActiveTheme()->getName(),
      'status' => TRUE,
    ]);
    foreach ($blocks as $block) {
      if ($block->access('view')) {
        $has = TRUE;
        break;
      }
    }

    // A content entity of this route holding the [juntavio_events] text or
    // an events block in its Layout Builder layout.
    if (!$has) {
      foreach ($this->routeMatch->getParameters() as $parameter) {
        if ($parameter instanceof FieldableEntityInterface && $this->entityHasElement($parameter)) {
          $has = TRUE;
          break;
        }
      }
    }

    $this->moduleHandler->alter('juntavio_events_page_has_element', $has, $this->routeMatch);
    return (bool) $has;
  }

  /**
   * Builds the schema.org Event data for an event.
   *
   * @param array<string,mixed> $event
   *   Event from the API.
   *
   * @return array<string,mixed>
   *   JSON-LD data; empty when an alter hook removed it.
   */
  public function jsonLd(array $event): array {
    $data = [
      '@context' => 'https://schema.org',
      '@type' => 'Event',
      'name' => (string) ($event['title'] ?? ''),
      'startDate' => (string) ($event['startDateTime'] ?? ''),
      'eventStatus' => 'https://schema.org/EventScheduled',
      'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'isAccessibleForFree' => !empty($event['isFree']),
      'url' => $this->pageUrl($event),
    ];
    if (!empty($event['endDateTime'])) {
      $data['endDate'] = (string) $event['endDateTime'];
    }
    if (!empty($event['descriptionText'])) {
      $data['description'] = Unicode::truncate((string) $event['descriptionText'], 500, TRUE, TRUE);
    }
    if (!empty($event['image'])) {
      $data['image'] = [(string) $event['image']];
    }
    if (!empty($event['location']) || !empty($event['address'])) {
      $place = [
        '@type' => 'Place',
        'name' => !empty($event['location']) ? (string) $event['location'] : (string) $event['address'],
        'address' => !empty($event['address']) ? (string) $event['address'] : (string) $event['location'],
      ];
      if (isset($event['lat'], $event['lng']) && is_numeric($event['lat']) && is_numeric($event['lng'])) {
        $place['geo'] = [
          '@type' => 'GeoCoordinates',
          'latitude' => (float) $event['lat'],
          'longitude' => (float) $event['lng'],
        ];
      }
      $data['location'] = $place;
    }
    if (!empty($event['user']['profile']['name'])) {
      $organizer = [
        '@type' => 'Organization',
        'name' => (string) $event['user']['profile']['name'],
      ];
      if (!empty($event['user']['profile']['website'])) {
        $organizer['url'] = (string) $event['user']['profile']['website'];
      }
      $data['organizer'] = $organizer;
    }

    $this->moduleHandler->alter('juntavio_events_json_ld', $data, $event);
    return (array) $data;
  }

  /**
   * Builds an RFC 5545 calendar file for one event.
   *
   * @param array<string,mixed> $event
   *   Event.
   * @param string $url
   *   Detail page URL.
   * @param string $host
   *   Host name for the UID.
   */
  public function ics(array $event, string $url, string $host): string {
    $utc = static function ($value): string {
      $ts = strtotime((string) $value);
      return $ts ? gmdate('Ymd\THis\Z', $ts) : '';
    };
    $text = static fn ($value): string => str_replace(
      ['\\', ';', ',', "\r\n", "\n", "\r"],
      ['\\\\', '\;', '\,', '\n', '\n', '\n'],
      (string) $value,
    );

    $name = (string) ($event['location'] ?? '');
    $address = (string) ($event['address'] ?? '');
    $location = trim($name . ('' !== $name && '' !== $address ? ', ' : '') . $address);

    $lines = [
      'BEGIN:VCALENDAR',
      'VERSION:2.0',
      'PRODID:-//Juntavio Events//Drupal//EN',
      'CALSCALE:GREGORIAN',
      'METHOD:PUBLISH',
      'BEGIN:VEVENT',
      'UID:' . $text((string) $event['id']) . '@' . $host,
      'DTSTAMP:' . gmdate('Ymd\THis\Z'),
      'DTSTART:' . $utc($event['startDateTime']),
    ];
    if (!empty($event['endDateTime'])) {
      $lines[] = 'DTEND:' . $utc($event['endDateTime']);
    }
    $lines[] = 'SUMMARY:' . $text($event['title'] ?? '');
    if ('' !== $location) {
      $lines[] = 'LOCATION:' . $text($location);
    }
    if (isset($event['lat'], $event['lng']) && is_numeric($event['lat']) && is_numeric($event['lng'])) {
      $lines[] = 'GEO:' . (float) $event['lat'] . ';' . (float) $event['lng'];
    }
    if (!empty($event['descriptionText'])) {
      $lines[] = 'DESCRIPTION:' . $text(Unicode::truncate((string) $event['descriptionText'], 1000, TRUE, TRUE) . "\n\n" . $url);
    }
    $lines[] = 'URL:' . $url;
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    // Fold lines longer than 75 octets (RFC 5545, 3.1).
    $folded = [];
    foreach ($lines as $line) {
      while (strlen($line) > 75) {
        $cut = 75;
        // Do not split a multi-byte UTF-8 character.
        while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
          --$cut;
        }
        $folded[] = substr($line, 0, $cut);
        $line = ' ' . substr($line, $cut);
      }
      $folded[] = $line;
    }

    return implode("\r\n", $folded) . "\r\n";
  }

  /**
   * One section render array.
   *
   * Section templates are `juntavio-events-detail-section--<name>.html.twig`;
   * a theme overrides one by copying it, and adds a new section by creating
   * a template with the new name.
   *
   * @param string $name
   *   Section name.
   * @param array<string,mixed> $jv
   *   View model.
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  protected function section(string $name, array $jv, array $args): array {
    return [
      '#theme' => 'juntavio_events_detail_section__' . $name,
      '#section' => $name,
      '#jv' => $jv,
      '#args' => $args,
    ];
  }

  /**
   * The "not found" state.
   *
   * @param array<string,string> $back
   *   Back link data.
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  protected function notFound(array $back, array $args): array {
    return [
      'back' => $this->section('back', ['back' => $back, 'title' => ''], $args),
      'empty' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('This event could not be found.'),
        '#attributes' => ['class' => ['jv-events__empty']],
      ],
    ];
  }

  /**
   * Splits the description into a lead (first paragraph) and the rest.
   *
   * @return array{0:\Drupal\Component\Render\MarkupInterface|string,1:\Drupal\Component\Render\MarkupInterface|string}
   *   Lead HTML and body HTML, both XSS-filtered.
   */
  protected function splitDescription(string $html): array {
    // The API already sanitizes; this is defense in depth for third-party
    // HTML, as the API docs recommend.
    $html = trim(Xss::filter($html, self::DESCRIPTION_TAGS));
    if ('' === $html) {
      return ['', ''];
    }

    // Only lift the first paragraph out as a lead when more text follows; a
    // one-paragraph description stays regular body text.
    if (preg_match('#^<p>(.*?)</p>#s', $html, $m) && '' !== trim(strip_tags($m[1]))) {
      $rest = trim(substr($html, strlen($m[0])));
      if ('' !== trim(strip_tags($rest))) {
        return [Markup::create($m[1]), Markup::create($rest)];
      }
    }

    return ['', Markup::create($html)];
  }

  /**
   * The facts table rows: date, category, admission.
   *
   * @param array<string,mixed> $jv
   *   View model.
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array<int,array<string,mixed>>
   *   Rows with key, label and value (a string, markup or render array).
   */
  protected function facts(array $jv, array $args): array {
    $rows = [];

    if ('' !== $jv['when']) {
      $rows[] = ['key' => 'date', 'label' => $this->t('Date'), 'value' => $jv['when']];
    }
    if ('' !== $jv['category']) {
      $rows[] = ['key' => 'category', 'label' => $this->t('Category'), 'value' => $jv['category']];
    }
    if ($jv['is_free']) {
      $rows[] = ['key' => 'admission', 'label' => $this->t('Admission'), 'value' => $this->t('Free')];
    }
    // Without a location section, name the venue here instead.
    if (!in_array('location', $jv['sections'], TRUE) && '' !== $jv['location']['line']) {
      $rows[] = ['key' => 'location', 'label' => $this->t('Location'), 'value' => $jv['location']['line']];
    }

    $this->moduleHandler->alter('juntavio_events_detail_facts', $rows, $jv, $args);
    return (array) $rows;
  }

  /**
   * Location data, map link and map embed.
   *
   * @param array<string,mixed> $event
   *   Event.
   *
   * @return array<string,mixed>
   *   Location data.
   */
  protected function location(array $event): array {
    $name = trim((string) ($event['location'] ?? ''));
    $address = trim((string) ($event['address'] ?? ''));
    $lat = (isset($event['lat']) && is_numeric($event['lat'])) ? (float) $event['lat'] : NULL;
    $lng = (isset($event['lng']) && is_numeric($event['lng'])) ? (float) $event['lng'] : NULL;

    $location = [
      'name' => $name,
      'address' => $address,
      'line' => trim($name . ('' !== $name && '' !== $address ? ', ' : '') . $address),
      'lat' => $lat,
      'lng' => $lng,
      'map_url' => '',
      'map_html' => '',
    ];

    if ('' === $location['line'] && NULL === $lat) {
      return $location;
    }

    $location['map_url'] = $this->map->linkUrl($location);
    $location['map_html'] = $this->map->embedHtml($location);

    return $location;
  }

  /**
   * Organizer data from the event's `user.profile`.
   *
   * @param array<string,mixed> $event
   *   Event.
   *
   * @return array<string,mixed>
   *   Name, image, website and social links.
   */
  protected function organizer(array $event): array {
    $profile = (isset($event['user']['profile']) && is_array($event['user']['profile'])) ? $event['user']['profile'] : [];
    $valid = static fn ($url): bool => is_string($url) && '' !== $url && UrlHelper::isValid($url, TRUE) && preg_match('#^https?://#i', $url);

    $socials = [];
    foreach (['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'] as $key => $label) {
      if ($valid($profile[$key] ?? NULL)) {
        $socials[] = ['label' => $label, 'url' => (string) $profile[$key]];
      }
    }

    $website = $valid($profile['website'] ?? NULL) ? (string) $profile['website'] : '';

    return [
      'name' => (string) ($profile['name'] ?? ''),
      'image' => (string) ($profile['image'] ?? ''),
      'website' => $website,
      'website_label' => (string) preg_replace('#^https?://(www\.)?#', '', rtrim($website, '/')),
      'socials' => $socials,
    ];
  }

  /**
   * Plain share links (no third-party scripts).
   *
   * The template adds a "Copy link" button and, where supported, the
   * device's native share sheet.
   *
   * @return array<int,array{key:string,label:string,url:string}>
   *   Links.
   */
  protected function shareLinks(string $title, string $page_url): array {
    $links = [
      [
        'key' => 'email',
        'label' => (string) $this->t('Email'),
        'url' => 'mailto:?subject=' . rawurlencode($title) . '&body=' . rawurlencode($page_url),
      ],
      [
        'key' => 'whatsapp',
        'label' => 'WhatsApp',
        'url' => 'https://wa.me/?text=' . rawurlencode($title . ' ' . $page_url),
      ],
      [
        'key' => 'facebook',
        'label' => 'Facebook',
        'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($page_url),
      ],
    ];

    $this->moduleHandler->alter('juntavio_events_share_links', $links, $title, $page_url);
    return (array) $links;
  }

  /**
   * The back link or breadcrumb target.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   *
   * @return array{type:string,url:string,label:string}
   *   Back link data.
   */
  protected function back(array $args): array {
    $label = (string) $this->t('Events');
    $request = $this->requestStack->getCurrentRequest();

    if (!empty($args['list_url'])) {
      $list_url = (string) $args['list_url'];
      $url = $this->addQueryArgs($list_url, []);
      if (!UrlHelper::isExternal($list_url)) {
        $routed = $this->pathValidator->getUrlIfValidWithoutAccessCheck($list_url);
        if ($routed && $routed->isRouted() && 'entity.node.canonical' === $routed->getRouteName()) {
          $node = $this->entityTypeManager->getStorage('node')->load($routed->getRouteParameters()['node'] ?? 0);
          if ($node) {
            $label = (string) $node->label();
          }
        }
      }
    }
    else {
      $query = $request ? array_diff_key($request->query->all(), array_flip(EventsRenderer::QUERY_ARGS)) : [];
      $url = Url::fromRoute('<current>', [], ['query' => $query])->toString(TRUE)->getGeneratedUrl();
      $route = $this->routeMatch->getRouteObject();
      if ($request && $route) {
        $title = $this->titleResolver->getTitle($request, $route);
        if (is_string($title) || $title instanceof \Stringable) {
          $title = trim(strip_tags((string) $title));
          $label = '' !== $title ? $title : $label;
        }
      }
    }

    return [
      'type' => $args['detail_back'],
      'url' => $url,
      'label' => $label,
    ];
  }

  /**
   * Whether an entity's fields hold the filter tag or an events block.
   *
   * Follows entity_reference_revisions fields (Paragraphs) one level deep.
   */
  protected function entityHasElement(FieldableEntityInterface $entity, int $depth = 0): bool {
    foreach ($entity->getFields(FALSE) as $field) {
      $type = $field->getFieldDefinition()->getType();
      if (in_array($type, ['text', 'text_long', 'text_with_summary', 'string_long'], TRUE)) {
        foreach ($field as $item) {
          if (str_contains((string) $item->value, '[juntavio_events')) {
            return TRUE;
          }
        }
      }
      elseif ('layout_section' === $type) {
        foreach ($field as $item) {
          foreach ($item->section->getComponents() as $component) {
            if ('juntavio_events_block' === $component->getPluginId()) {
              return TRUE;
            }
          }
        }
      }
      elseif ('entity_reference_revisions' === $type && $depth < 1) {
        foreach ($field->referencedEntities() as $child) {
          if ($child instanceof FieldableEntityInterface && $this->entityHasElement($child, $depth + 1)) {
            return TRUE;
          }
        }
      }
    }
    return FALSE;
  }

}
