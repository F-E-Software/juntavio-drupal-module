<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * HTTP client for the Juntavio public events API (`/api/public/v1`).
 *
 * Every failure mode (network, auth, rate limit, malformed body) becomes an
 * ApiException, so callers only ever catch one exception type.
 */
class ApiClient {

  use StringTranslationTrait;

  public function __construct(
    protected ClientInterface $httpClient,
    protected Settings $settings,
    protected ModuleExtensionList $moduleList,
    protected RequestStack $requestStack,
  ) {}

  /**
   * Fetches an event listing.
   *
   * @param array<string,mixed> $params
   *   Query parameters (see the API docs).
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getEvents(array $params = []): array {
    return $this->request('/events', $params)['body'];
  }

  /**
   * Fetches a single event by id (needs the `events:detail` scope).
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getEvent(string $id, string $locale = 'en'): array {
    return $this->request('/events/' . rawurlencode($id), ['locale' => $locale])['body'];
  }

  /**
   * Fetches the category reference list.
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getCategories(string $locale = 'en'): array {
    return $this->request('/categories', ['locale' => $locale])['body'];
  }

  /**
   * Fetches the city the key is bound to (name, slug, logo, time zone).
   *
   * @return array<string,mixed>
   *   Decoded body.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function getCity(): array {
    return $this->request('/city')['body'];
  }

  /**
   * Runs a cheap request to verify the key works.
   *
   * @return array{total:int,rate_remaining:?int}
   *   Number of events and the remaining requests this hour.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  public function testConnection(): array {
    if ('' === $this->settings->get('api_key')) {
      throw new ApiException((string) $this->t('No API key is configured yet.'), 'jv_no_key');
    }

    $response = $this->request('/events', ['limit' => 1]);
    $total = (int) ($response['body']['pagination']['total'] ?? 0);
    $remaining = $response['headers']['x-ratelimit-remaining'] ?? NULL;

    return [
      'total' => $total,
      'rate_remaining' => NULL !== $remaining ? (int) $remaining : NULL,
    ];
  }

  /**
   * Performs a GET request and normalizes the outcome.
   *
   * @param string $path
   *   Path under the base URL, starting with "/".
   * @param array<string,mixed> $params
   *   Query parameters.
   *
   * @return array{code:int,body:array<string,mixed>,headers:array<string,string>}
   *   Status, decoded body and lower-cased headers.
   *
   * @throws \Drupal\juntavio_events\ApiException
   */
  protected function request(string $path, array $params = []): array {
    $base_url = (string) $this->settings->get('base_url');
    $api_key = (string) $this->settings->get('api_key');

    if ('' === $base_url) {
      throw new ApiException((string) $this->t('No API base URL is configured.'), 'jv_no_base_url');
    }
    if ('' === $api_key) {
      throw new ApiException((string) $this->t('No API key is configured.'), 'jv_no_key');
    }

    $url = rtrim($base_url, '/') . $path;
    if (!empty($params)) {
      $url .= '?' . http_build_query(array_map('strval', $params), '', '&', PHP_QUERY_RFC3986);
    }

    try {
      $response = $this->httpClient->request('GET', $url, [
        'timeout' => 10,
        'http_errors' => FALSE,
        'headers' => [
          'Authorization' => 'Bearer ' . $api_key,
          'Accept' => 'application/json',
          'User-Agent' => $this->userAgent(),
        ],
      ]);
    }
    catch (GuzzleException $e) {
      throw new ApiException(
        (string) $this->t('Could not reach the Juntavio API: @message', ['@message' => $e->getMessage()]),
        'jv_network',
      );
    }

    $code = $response->getStatusCode();
    $headers = [];
    foreach ($response->getHeaders() as $name => $values) {
      $headers[strtolower($name)] = implode(', ', $values);
    }
    $decoded = json_decode((string) $response->getBody(), TRUE);

    if ($code >= 200 && $code < 300) {
      if (!is_array($decoded)) {
        throw new ApiException((string) $this->t('The API returned a response that could not be read.'), 'jv_bad_json', $code);
      }
      return [
        'code' => $code,
        'body' => $decoded,
        'headers' => $headers,
      ];
    }

    $api_code = is_array($decoded) && isset($decoded['error']) ? (string) $decoded['error'] : '';
    $message = is_array($decoded) && isset($decoded['message']) ? (string) $decoded['message'] : '';
    if ('' === $message) {
      $message = (string) $this->t('The API responded with status @code.', ['@code' => $code]);
    }

    throw new ApiException(
      $message,
      '' !== $api_code ? 'jv_' . $api_code : 'jv_http_' . $code,
      $code,
      429 === $code ? (int) ($headers['retry-after'] ?? 0) : 0,
    );
  }

  /**
   * The User-Agent sent with every request.
   */
  protected function userAgent(): string {
    $info = $this->moduleList->getExtensionInfo('juntavio_events');
    $version = $info['version'] ?? 'dev';
    $request = $this->requestStack->getCurrentRequest();
    $site = $request ? $request->getSchemeAndHttpHost() . '/' : '';
    return 'JuntavioEventsDrupal/' . $version . '; ' . $site;
  }

}
