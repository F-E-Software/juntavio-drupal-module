<?php

declare(strict_types=1);

namespace Drupal\juntavio_events\Controller;

use Drupal\Component\Transliteration\TransliterationInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Url;
use Drupal\juntavio_events\ApiException;
use Drupal\juntavio_events\DetailBuilder;
use Drupal\juntavio_events\Settings;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Serves an event as an .ics calendar file ("Add to calendar").
 */
class IcsController implements ContainerInjectionInterface {

  public function __construct(
    protected DetailBuilder $detail,
    protected Settings $settings,
    protected TransliterationInterface $transliteration,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('juntavio_events.detail'),
      $container->get('juntavio_events.settings'),
      $container->get('transliteration'),
    );
  }

  /**
   * Returns the calendar file for one event.
   *
   * The optional `from` query argument is the detail page the visitor came
   * from (a path on this site); it becomes the event URL in the file.
   */
  public function download(string $id, Request $request): Response {
    if (!$this->settings->isConfigured()) {
      throw new NotFoundHttpException();
    }

    try {
      $event = $this->detail->fetch($id);
    }
    catch (ApiException) {
      $event = [];
    }
    if (empty($event['startDateTime'])) {
      throw new NotFoundHttpException();
    }

    // Only a plain path on this site: no other host, no whitespace or control
    // characters that could add lines to the calendar file.
    $from = (string) $request->query->get('from', '');
    $url = preg_match('#^/(?!/)[^\x00-\x20\x7F\\\\]*$#', $from)
      ? $request->getSchemeAndHttpHost() . $from
      : Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(TRUE)->getGeneratedUrl();

    $filename = $this->transliteration->transliterate((string) ($event['title'] ?? 'event'), 'en', '');
    $filename = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($filename)), '-');
    $filename = ('' !== $filename ? $filename : 'event') . '.ics';

    return new Response($this->detail->ics($event, $url, $request->getHost()), 200, [
      'Content-Type' => 'text/calendar; charset=utf-8',
      'Content-Disposition' => 'attachment; filename="' . $filename . '"',
      'Cache-Control' => 'no-cache, must-revalidate, max-age=0',
      'X-Robots-Tag' => 'noindex',
    ]);
  }

}
