<?php

declare(strict_types=1);

namespace Drupal\juntavio_events\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Render\HtmlResponse;
use Drupal\juntavio_events\DetailBuilder;
use Drupal\juntavio_events\Settings;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Page-level integrations of the events element.
 *
 * - On event detail pages: points the canonical link at the event and adds
 *   schema.org Event data, before the page head is rendered.
 * - On every page that shows events: gives the response an Expires header
 *   matching the element's cache duration. Drupal's Internal Page Cache
 *   ignores max-age, but honours Expires, so anonymous visitors see new
 *   events after the cache duration instead of only after a cache clear.
 */
class ResponseSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected DetailBuilder $detail,
    protected TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      // Before HtmlResponseSubscriber (priority 0) renders the head.
      KernelEvents::RESPONSE => [
        ['onDetailPage', 10],
        // After HtmlResponseSubscriber has rendered the placeholders (blocks),
        // so their cacheability is part of the response.
        ['onSetExpires', -10],
      ],
    ];
  }

  /**
   * Adjusts the canonical link and adds JSON-LD on event detail pages.
   */
  public function onDetailPage(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$event->isMainRequest() || !$response instanceof HtmlResponse) {
      return;
    }

    $current = $this->detail->currentEvent();
    if (!$current) {
      return;
    }

    $attachments = $response->getAttachments();
    $page_url = $this->detail->pageUrl($current);

    // Keep the event id in the canonical URL so each event is its own page
    // for search engines.
    $found = FALSE;
    foreach ($attachments['html_head_link'] ?? [] as $i => $link) {
      if (($link[0]['rel'] ?? '') === 'canonical') {
        $attachments['html_head_link'][$i][0]['href'] = $page_url;
        $found = TRUE;
      }
    }
    if (!$found) {
      $attachments['html_head_link'][] = [['rel' => 'canonical', 'href' => $page_url], FALSE];
    }

    $data = $this->detail->jsonLd($current);
    if (!empty($data)) {
      $attachments['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#attributes' => ['type' => 'application/ld+json'],
          '#value' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP),
        ],
        'juntavio_events_json_ld',
      ];
    }

    $response->setAttachments($attachments);
  }

  /**
   * Lets the Internal Page Cache expire pages that show events.
   */
  public function onSetExpires(ResponseEvent $event): void {
    $response = $event->getResponse();
    if (!$event->isMainRequest() || !$response instanceof HtmlResponse) {
      return;
    }

    $metadata = $response->getCacheableMetadata();
    if (!in_array(Settings::CACHE_TAG, $metadata->getCacheTags(), TRUE)) {
      return;
    }

    $max_age = $metadata->getCacheMaxAge();
    if (Cache::PERMANENT === $max_age || $max_age <= 0) {
      return;
    }

    $expires = $this->time->getRequestTime() + $max_age;
    $current = $response->getExpires();
    if (!$current || $current->getTimestamp() <= $this->time->getRequestTime() || $current->getTimestamp() > $expires) {
      $response->setExpires(new \DateTime('@' . $expires));
    }
  }

}
