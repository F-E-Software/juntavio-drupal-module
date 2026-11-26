<?php

declare(strict_types=1);

namespace Drupal\juntavio_events\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\juntavio_events\ApiClient;
use Drupal\juntavio_events\ApiException;
use Drupal\juntavio_events\EventsCache;
use Drupal\juntavio_events\MapHelper;
use Drupal\juntavio_events\Settings;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The settings screen at Configuration > Web services > Juntavio Events.
 *
 * The API key is write-only: an empty submission keeps the stored key, so the
 * secret never has to be echoed back into the form to survive a save.
 */
class SettingsForm extends ConfigFormBase {

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typed_config_manager,
    protected Settings $settings,
    protected ApiClient $client,
    protected EventsCache $eventsCache,
  ) {
    parent::__construct($config_factory, $typed_config_manager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('juntavio_events.settings'),
      $container->get('juntavio_events.client'),
      $container->get('juntavio_events.cache'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'juntavio_events_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return [Settings::CONFIG];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(Settings::CONFIG);
    $api_key = (string) $this->settings->get('api_key');
    $override = $this->settings->baseUrlOverride();

    $form['base_url'] = [
      '#type' => 'url',
      '#title' => $this->t('API base URL'),
      '#default_value' => $override ?? $config->get('base_url'),
      '#disabled' => NULL !== $override,
      '#description' => NULL !== $override
        ? $this->t('Set by <code>@setting</code> in settings.php.', ['@setting' => "\$settings['" . Settings::SETTINGS_BASE_URL . "']"])
        : $this->t('Default: <code>@url</code>', ['@url' => Settings::DEFAULT_BASE_URL]),
    ];

    $form['api_key'] = [
      '#type' => 'password',
      '#title' => $this->t('API key'),
      '#attributes' => [
        'autocomplete' => 'off',
        'placeholder' => '' !== $api_key ? substr($api_key, 0, 16) . '…' : 'jvk_…',
      ],
      '#description' => '' !== $api_key
        ? $this->t('A key is saved. Leave blank to keep it, or paste a new one to replace it.')
        : $this->t('Paste your Juntavio API key (jvk_…). Stored server-side; never sent to the browser.'),
    ];

    $form['cache_ttl'] = [
      '#type' => 'number',
      '#title' => $this->t('Cache duration (seconds)'),
      '#min' => 60,
      '#step' => 1,
      '#default_value' => $config->get('cache_ttl'),
      '#description' => $this->t('How long to reuse a fetched response. Default 720 (12 minutes). Minimum 60.'),
    ];

    $locales = [];
    foreach ($this->settings->locales() as $code => $label) {
      $locales[$code] = $label . ' (' . $code . ')';
    }
    $form['locale'] = [
      '#type' => 'select',
      '#title' => $this->t('Default locale'),
      '#options' => $locales,
      '#default_value' => $config->get('locale'),
      '#description' => $this->t('Language used to resolve event and category translations.'),
    ];

    $form['limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Default number of events'),
      '#min' => 1,
      '#max' => 100,
      '#step' => 1,
      '#default_value' => $config->get('limit'),
    ];

    $form['detail'] = [
      '#type' => 'details',
      '#title' => $this->t('Event detail page'),
      '#open' => TRUE,
      '#description' => $this->t('Choose how the location of an event is shown. Embedding a map loads it from a third-party provider, which usually needs consent from your visitors.'),
    ];
    $form['detail']['map_mode'] = [
      '#type' => 'select',
      '#title' => $this->t('Map'),
      '#options' => MapHelper::modes(),
      '#default_value' => $config->get('map_mode'),
    ];
    $form['detail']['map_consent'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Load embedded maps only after the visitor clicks "Show map"'),
      '#default_value' => $config->get('map_consent'),
      '#description' => $this->t('Turn off only if a consent tool already blocks the map until visitors agree.'),
    ];
    $form['detail']['map_embed_custom'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Custom embed'),
      '#rows' => 4,
      '#default_value' => $config->get('map_embed_custom'),
      '#description' => $this->t('Used with "Custom embed". HTML for the map, with the placeholders {lat}, {lng}, {name}, {address}, {query} (venue and address) and {query_url} (URL-encoded).'),
      '#states' => ['visible' => [':input[name="map_mode"]' => ['value' => 'custom']]],
    ];
    $form['detail']['map_provider_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Provider name shown to visitors'),
      '#default_value' => $config->get('map_provider_name'),
      '#states' => ['visible' => [':input[name="map_mode"]' => ['value' => 'custom']]],
    ];
    $form['detail']['map_link'] = [
      '#type' => 'select',
      '#title' => $this->t('"Open in maps" link'),
      '#options' => MapHelper::linkProviders(),
      '#default_value' => $config->get('map_link'),
    ];
    $form['detail']['map_link_custom'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom link URL'),
      '#maxlength' => 2048,
      '#default_value' => $config->get('map_link_custom'),
      '#attributes' => ['placeholder' => 'https://maps.example.org/?lat={lat}&lon={lng}'],
      '#description' => $this->t('Placeholders: {lat}, {lng}, {name}, {address}, {query}. Values are URL-encoded.'),
      '#states' => ['visible' => [':input[name="map_link"]' => ['value' => 'custom']]],
    ];

    $form = parent::buildForm($form, $form_state);

    $form['maintenance'] = [
      '#type' => 'details',
      '#title' => $this->t('Maintenance'),
      '#open' => TRUE,
      '#weight' => 100,
    ];
    $form['maintenance']['test'] = [
      '#type' => 'submit',
      '#value' => $this->t('Test connection'),
      '#submit' => ['::testConnection'],
      '#limit_validation_errors' => [],
    ];
    $form['maintenance']['flush'] = [
      '#type' => 'submit',
      '#value' => $this->t('Flush cache'),
      '#submit' => ['::flushCache'],
      '#limit_validation_errors' => [],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $key = trim((string) $form_state->getValue('api_key'));
    if ('' !== $key && !Settings::isValidKey($key)) {
      $form_state->setErrorByName('api_key', $this->t('That API key does not look like a Juntavio key (jvk_…). It was not saved.'));
    }

    $link = trim((string) $form_state->getValue('map_link_custom'));
    if ('' !== $link && !preg_match('#^https?://#i', $link)) {
      $form_state->setErrorByName('map_link_custom', $this->t('The custom link URL must start with http:// or https://.'));
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $config = $this->config(Settings::CONFIG);

    if (NULL === $this->settings->baseUrlOverride()) {
      $base_url = rtrim(trim((string) $form_state->getValue('base_url')), '/');
      $config->set('base_url', '' !== $base_url ? $base_url : Settings::DEFAULT_BASE_URL);
    }

    $locale = (string) $form_state->getValue('locale');
    $mode = (string) $form_state->getValue('map_mode');
    $link = (string) $form_state->getValue('map_link');

    $config
      ->set('cache_ttl', max(60, (int) $form_state->getValue('cache_ttl')))
      ->set('locale', array_key_exists($locale, $this->settings->locales()) ? $locale : 'en')
      ->set('limit', min(100, max(1, (int) $form_state->getValue('limit'))))
      ->set('map_mode', array_key_exists($mode, MapHelper::modes()) ? $mode : 'links')
      ->set('map_link', array_key_exists($link, MapHelper::linkProviders()) ? $link : 'osm')
      ->set('map_link_custom', trim((string) $form_state->getValue('map_link_custom')))
      ->set('map_embed_custom', trim((string) $form_state->getValue('map_embed_custom')))
      ->set('map_provider_name', trim((string) $form_state->getValue('map_provider_name')))
      ->set('map_consent', (bool) $form_state->getValue('map_consent'))
      ->save();

    $key = trim((string) $form_state->getValue('api_key'));
    if ('' !== $key) {
      $this->settings->setApiKey($key);
    }

    // Any settings change should not serve pre-change payloads.
    $this->eventsCache->flush();

    parent::submitForm($form, $form_state);
  }

  /**
   * Submit handler of the "Test connection" button.
   */
  public function testConnection(array &$form, FormStateInterface $form_state): void {
    try {
      $result = $this->client->testConnection();
    }
    catch (ApiException $e) {
      $this->messenger()->addError($e->getMessage());
      return;
    }

    $text = $this->formatPlural(
      $result['total'],
      'Connection OK. The API reports 1 event for this key.',
      'Connection OK. The API reports @count events for this key.',
    );
    if (NULL !== $result['rate_remaining']) {
      $text = $this->t('@status Requests remaining this hour: @remaining.', [
        '@status' => $text,
        '@remaining' => $result['rate_remaining'],
      ]);
    }
    $this->messenger()->addStatus($text);
  }

  /**
   * Submit handler of the "Flush cache" button.
   */
  public function flushCache(array &$form, FormStateInterface $form_state): void {
    $this->eventsCache->flush();
    $this->messenger()->addStatus($this->t('Cache flushed.'));
  }

}
