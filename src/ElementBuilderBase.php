<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Helpers shared by the listing (EventsRenderer) and the detail view.
 */
abstract class ElementBuilderBase {

  use StringTranslationTrait;

  public function __construct(
    protected Settings $settings,
    protected EventsCache $cache,
    protected DateFormatterInterface $dateFormatter,
    protected AccountInterface $currentUser,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Builds a category id => title lookup for the given locale.
   *
   * The event listing carries only `categoryId`, so the human name comes from
   * the (separately cached) category reference. A failure here just means no
   * pills, never a broken listing.
   *
   * @return array<int,string>
   *   Titles keyed by category id.
   */
  public function categoryMap(string $locale): array {
    try {
      $data = $this->cache->getCategories($locale);
    }
    catch (ApiException) {
      return [];
    }

    $map = [];
    foreach ((isset($data['data']) && is_array($data['data'])) ? $data['data'] : [] as $category) {
      if (isset($category['id'], $category['title'])) {
        $map[(int) $category['id']] = (string) $category['title'];
      }
    }
    return $map;
  }

  /**
   * The element's own cache duration, or NULL for the site setting.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   */
  public function cacheTtl(array $args): ?int {
    $ttl = (int) ($args['cache_ttl'] ?? 0);
    return $ttl > 0 ? max(60, $ttl) : NULL;
  }

  /**
   * The effective locale: the element's override, else the setting.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   */
  public function resolveLocale(array $args): string {
    $locale = !empty($args['locale']) ? (string) $args['locale'] : (string) $this->settings->get('locale');
    $locale = (string) preg_replace('/[^a-zA-Z_-]/', '', $locale);
    return '' !== $locale ? $locale : 'en';
  }

  /**
   * Formats a timestamp with the module's date and time formats.
   */
  public function formatDateTime(int $timestamp): string {
    return (string) $this->t('@date, @time', [
      '@date' => $this->dateFormatter->format($timestamp, 'juntavio_events_date'),
      '@time' => $this->dateFormatter->format($timestamp, 'juntavio_events_time'),
    ]);
  }

  /**
   * A notice for administrators, and nothing for visitors.
   *
   * A misconfiguration or API outage should never surface an error to the
   * public; the element just renders nothing.
   *
   * @return array<string,mixed>
   *   Render array.
   */
  public function adminNotice(string|\Stringable $message): array {
    if (!$this->currentUser->hasPermission('administer juntavio events')) {
      return [];
    }
    return [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => Html::escape((string) $message),
      '#attributes' => ['class' => ['jv-events__notice']],
    ];
  }

  /**
   * Adds query arguments to a URL given as a path, an absolute URL or ''.
   *
   * An empty URL means the current page, keeping its query string.
   *
   * @param string $url
   *   Base URL.
   * @param array<string,string> $query
   *   Arguments to add.
   * @param bool $absolute
   *   Whether to return an absolute URL.
   */
  public function addQueryArgs(string $url, array $query, bool $absolute = FALSE): string {
    if ('' === $url) {
      $request = $this->requestStack->getCurrentRequest();
      $current = $request ? $request->query->all() : [];
      return Url::fromRoute('<current>', [], ['query' => $query + $current, 'absolute' => $absolute])
        ->toString(TRUE)->getGeneratedUrl();
    }

    $parts = UrlHelper::parse($url);
    $options = [
      'query' => $query + $parts['query'],
      'fragment' => $parts['fragment'],
      'absolute' => $absolute,
    ];
    try {
      if (UrlHelper::isExternal($url)) {
        return Url::fromUri($parts['path'], $options)->toString(TRUE)->getGeneratedUrl();
      }
      return Url::fromUserInput('/' . ltrim($parts['path'], '/'), $options)->toString(TRUE)->getGeneratedUrl();
    }
    catch (\InvalidArgumentException) {
      return $url;
    }
  }

  /**
   * Whether the element links its cards to the detail view.
   *
   * @param array<string,mixed> $args
   *   Display arguments.
   */
  public function detailEnabled(array $args): bool {
    return !isset($args['enable_detail']) || !empty($args['enable_detail']);
  }

  /**
   * Cache tags and contexts every events element varies by.
   */
  public static function baseCacheability(): CacheableMetadata {
    return (new CacheableMetadata())
      ->addCacheTags([Settings::CACHE_TAG, 'config:' . Settings::CONFIG])
      ->addCacheContexts(['url.path', 'url.query_args', 'user.permissions']);
  }

  /**
   * Splits a comma-separated list into trimmed, non-empty values.
   *
   * @return array<int,string>
   *   Values.
   */
  public static function csv(string $value): array {
    return array_values(array_filter(array_map('trim', explode(',', $value)), static fn ($v) => '' !== $v));
  }

  /**
   * Returns a 3 or 6 digit hex colour, or ''.
   */
  public static function sanitizeHexColor(string $color): string {
    return preg_match('/^#([A-Fa-f0-9]{3}){1,2}$/', $color) ? $color : '';
  }

  /**
   * Keeps relative paths and http(s) URLs, drops anything else.
   */
  public static function sanitizeUrl(string $url): string {
    $url = trim($url);
    if ('' === $url) {
      return '';
    }
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
      return $url;
    }
    return preg_match('#^https?://#i', $url) && UrlHelper::isValid($url, TRUE) ? $url : '';
  }

}
