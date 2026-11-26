<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Cache\CacheTagsInvalidatorInterface;

/**
 * Caching layer in front of the Juntavio API client.
 *
 * Two copies are kept per query in the module's own cache bin: a short-lived
 * "fresh" copy governed by the configured duration, and a long-lived "backup"
 * used only when a live fetch fails. A rate-limit spike or a brief API outage
 * then degrades to slightly stale data instead of an error.
 *
 * Flushing empties the bin and invalidates the `juntavio_events` cache tag,
 * so rendered blocks and pages that show events are rebuilt too.
 */
class EventsCache {

  /**
   * Lifetime of the backup copy.
   */
  public const BACKUP_TTL = 86400;

  /**
   * Categories and the city rarely change, so they are held longer.
   */
  public const REFERENCE_TTL = 21600;

  public function __construct(
    protected CacheBackendInterface $cache,
    protected ApiClient $client,
    protected Settings $settings,
    protected TimeInterface $time,
    protected CacheTagsInvalidatorInterface $tagsInvalidator,
  ) {}

  /**
   * Returns an event listing, from cache when possible.
   *
   * @param array<string,mixed> $params
   *   Query parameters.
   * @param int|null $ttl
   *   Override duration in seconds; NULL uses the setting.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   *   When there is neither a fresh nor a backup copy.
   */
  public function getEvents(array $params = [], ?int $ttl = NULL): array {
    return $this->remember('events', $params, $ttl ?? $this->settings->cacheTtl(),
      fn (array $p) => $this->client->getEvents($p));
  }

  /**
   * Returns the category reference list, from cache when possible.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getCategories(string $locale = 'en'): array {
    return $this->remember('categories', ['locale' => $locale], self::REFERENCE_TTL,
      fn (array $p) => $this->client->getCategories($p['locale'] ?? 'en'));
  }

  /**
   * Returns a single event by id, from cache when possible.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getEvent(string $id, string $locale = 'en', ?int $ttl = NULL): array {
    return $this->remember('event', ['id' => $id, 'locale' => $locale], $ttl ?? $this->settings->cacheTtl(),
      fn (array $p) => $this->client->getEvent($p['id'], $p['locale'] ?? 'en'));
  }

  /**
   * Returns the city the API key is bound to, from cache when possible.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getCity(): array {
    return $this->remember('city', [], self::REFERENCE_TTL,
      fn () => $this->client->getCity());
  }

  /**
   * Drops every cached response and every rendered events element.
   */
  public function flush(): void {
    $this->cache->deleteAll();
    $this->tagsInvalidator->invalidateTags([Settings::CACHE_TAG]);
  }

  /**
   * Fetch-through cache with a stale-on-error backup.
   *
   * @param string $bucket
   *   Namespace for the entry (e.g. "events").
   * @param array<string,mixed> $params
   *   Query parameters.
   * @param int $ttl
   *   Fresh-copy lifetime in seconds.
   * @param callable $fetcher
   *   Receives the normalized params and returns the decoded body.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  protected function remember(string $bucket, array $params, int $ttl, callable $fetcher): array {
    $params = $this->normalize($params);
    $ttl = max(60, $ttl);

    // The fresh copy is keyed by its duration too, so an element with a short
    // cache duration never reuses an entry written by one with a longer one.
    // The backup copy is shared: any recent data beats an error.
    $fresh_key = $this->key($bucket, $params, 'fresh-' . $ttl);
    $backup_key = $this->key($bucket, $params, 'backup');

    $fresh = $this->cache->get($fresh_key);
    if ($fresh) {
      return $fresh->data;
    }

    try {
      $result = $fetcher($params);
    }
    catch (ApiException $e) {
      $backup = $this->cache->get($backup_key);
      if ($backup) {
        return $backup->data;
      }
      throw $e;
    }

    $now = $this->time->getRequestTime();
    $this->cache->set($fresh_key, $result, $now + $ttl);
    $this->cache->set($backup_key, $result, $now + self::BACKUP_TTL);

    return $result;
  }

  /**
   * Normalizes params so equivalent queries share a cache entry.
   *
   * @param array<string,mixed> $params
   *   Raw params.
   *
   * @return array<string,mixed>
   *   Params without empty values, sorted by key.
   */
  protected function normalize(array $params): array {
    $out = [];
    foreach ($params as $key => $value) {
      if (NULL === $value || '' === $value || [] === $value) {
        continue;
      }
      $out[(string) $key] = is_array($value) ? $value : (string) $value;
    }
    ksort($out);
    return $out;
  }

  /**
   * Builds a cache id for a bucket, its params and a copy kind.
   *
   * The base URL is folded in so switching environments never reuses an
   * entry from the other one.
   */
  protected function key(string $bucket, array $params, string $kind): string {
    $base = (string) $this->settings->get('base_url');
    return $bucket . ':' . md5($base . '|' . json_encode($params) . '|' . $kind);
  }

}
