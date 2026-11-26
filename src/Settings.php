<?php

declare(strict_types=1);

namespace Drupal\juntavio_events;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings as SiteSettings;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Reads the module configuration in one place.
 *
 * Regular options live in the `juntavio_events.settings` config object. The
 * API key is a secret, so it is kept in State: it never ends up in a config
 * export or in version control. The base URL can be pinned in settings.php
 * with `$settings['juntavio_events_api_base_url']`, e.g. to reach a Juntavio
 * running on the Docker host in the local dev setup.
 */
class Settings {

  use StringTranslationTrait;

  /**
   * Config object name.
   */
  public const CONFIG = 'juntavio_events.settings';

  /**
   * State key of the API key.
   */
  public const STATE_API_KEY = 'juntavio_events.api_key';

  /**
   * The settings.php key that pins the API base URL.
   */
  public const SETTINGS_BASE_URL = 'juntavio_events_api_base_url';

  /**
   * Default API base URL.
   */
  public const DEFAULT_BASE_URL = 'https://juntavio.com/api/public/v1';

  /**
   * Cache tag on every rendered events element.
   */
  public const CACHE_TAG = 'juntavio_events';

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected StateInterface $state,
    protected SiteSettings $siteSettings,
  ) {}

  /**
   * Reads a single setting, with the base URL override and the State key.
   */
  public function get(string $key): mixed {
    if ('api_key' === $key) {
      return (string) $this->state->get(self::STATE_API_KEY, '');
    }
    if ('base_url' === $key) {
      $override = $this->baseUrlOverride();
      if (NULL !== $override) {
        return $override;
      }
      $value = (string) $this->configFactory->get(self::CONFIG)->get('base_url');
      return '' !== $value ? rtrim($value, '/') : self::DEFAULT_BASE_URL;
    }
    return $this->configFactory->get(self::CONFIG)->get($key);
  }

  /**
   * The base URL pinned in settings.php, if any.
   */
  public function baseUrlOverride(): ?string {
    $value = (string) $this->siteSettings->get(self::SETTINGS_BASE_URL, '');
    return '' !== $value ? rtrim($value, '/') : NULL;
  }

  /**
   * Whether a usable API key and base URL are configured.
   */
  public function isConfigured(): bool {
    return '' !== $this->get('api_key') && '' !== $this->get('base_url');
  }

  /**
   * The site-wide cache duration in seconds (at least 60).
   */
  public function cacheTtl(): int {
    return max(60, (int) $this->get('cache_ttl'));
  }

  /**
   * Stores a new API key.
   */
  public function setApiKey(string $key): void {
    $this->state->set(self::STATE_API_KEY, $key);
  }

  /**
   * Validates the shape of a Juntavio API key (`jvk_<12>_<43>`).
   */
  public static function isValidKey(string $key): bool {
    return 1 === preg_match('/^jvk_[A-Za-z0-9_-]{12}_[A-Za-z0-9_-]{43}$/', $key);
  }

  /**
   * Locales the Juntavio platform is documented in, as code => label.
   *
   * @return array<string,string>
   *   Labels keyed by locale code.
   */
  public function locales(): array {
    return [
      'en' => (string) $this->t('English'),
      'de' => (string) $this->t('Deutsch'),
      'nl' => (string) $this->t('Nederlands'),
    ];
  }

}
