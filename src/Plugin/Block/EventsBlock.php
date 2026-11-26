<?php

declare(strict_types=1);

namespace Drupal\juntavio_events\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\juntavio_events\ApiException;
use Drupal\juntavio_events\DetailBuilder;
use Drupal\juntavio_events\EventsCache;
use Drupal\juntavio_events\EventsRenderer;
use Drupal\juntavio_events\Settings;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The Juntavio Events block: a responsive grid of upcoming events.
 */
#[Block(
  id: 'juntavio_events_block',
  admin_label: new TranslatableMarkup('Juntavio Events'),
  category: new TranslatableMarkup('Juntavio'),
)]
class EventsBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    protected EventsRenderer $eventsRenderer,
    protected EventsCache $eventsCache,
    protected Settings $settings,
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
      $container->get('juntavio_events.cache'),
      $container->get('juntavio_events.settings'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return [
      'label_display' => FALSE,
      'limit' => 6,
      'filter_by_category' => FALSE,
      'categories' => [],
      'date' => '',
      'custom_date' => '',
      'free' => FALSE,
      'sort' => 'date',
      'locale' => '',
      'excerpt' => 0,
      'show_image' => TRUE,
      'columns' => 3,
      'enable_detail' => TRUE,
      'user_filters' => [],
      'variant' => '',
      'accent' => '',
      'classes' => '',
      'cache_ttl' => 0,
      'detail_url' => '',
      'list_url' => '',
      'detail_style' => 'page',
      'detail_heading' => 'h2',
      'detail_back' => 'breadcrumb',
      'detail_sections' => DetailBuilder::SECTIONS,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $config = $this->configuration;

    if (!$this->settings->isConfigured()) {
      $form['not_configured'] = [
        '#type' => 'item',
        '#markup' => $this->t('Add your API key under Configuration > Web services > Juntavio Events first.'),
      ];
    }

    // Query.
    $form['query'] = [
      '#type' => 'details',
      '#title' => $this->t('Events'),
      '#open' => TRUE,
    ];
    $form['query']['limit'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of events'),
      '#min' => 1,
      '#max' => 100,
      '#default_value' => $config['limit'],
    ];
    $form['query']['filter_by_category'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Only events in these categories'),
      '#default_value' => $config['filter_by_category'],
    ];
    $categories = $this->categoryOptions();
    $states = ['visible' => [':input[name="settings[query][filter_by_category]"]' => ['checked' => TRUE]]];
    if (!empty($categories)) {
      $form['query']['categories'] = [
        '#type' => 'checkboxes',
        '#title' => $this->t('Categories'),
        '#options' => $categories,
        '#default_value' => array_map('intval', (array) $config['categories']),
        '#states' => $states,
      ];
    }
    else {
      $form['query']['categories'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Category ids'),
        '#description' => $this->t('Comma-separated. The category list could not be loaded from the API.'),
        '#default_value' => implode(',', (array) $config['categories']),
        '#states' => $states,
      ];
    }
    $form['query']['date'] = [
      '#type' => 'select',
      '#title' => $this->t('Date range'),
      '#options' => $this->eventsRenderer->dateOptions() + ['custom_date' => $this->t('Specific date')],
      '#default_value' => $config['date'],
    ];
    $form['query']['custom_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Specific date'),
      '#default_value' => $config['custom_date'],
      '#states' => ['visible' => [':input[name="settings[query][date]"]' => ['value' => 'custom_date']]],
    ];
    $form['query']['free'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Free events only'),
      '#default_value' => $config['free'],
    ];
    $form['query']['sort'] = [
      '#type' => 'select',
      '#title' => $this->t('Sort order'),
      '#options' => [
        'date' => $this->t('Soonest first'),
        'newest' => $this->t('Newest first'),
      ],
      '#default_value' => $config['sort'],
    ];
    $form['query']['locale'] = [
      '#type' => 'select',
      '#title' => $this->t('Locale'),
      '#options' => ['' => $this->t('Site default')] + $this->settings->locales(),
      '#default_value' => $config['locale'],
    ];

    // Display.
    $form['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display'),
      '#open' => TRUE,
    ];
    $form['display']['columns'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum columns'),
      '#min' => 1,
      '#max' => 6,
      '#default_value' => $config['columns'],
      '#description' => $this->t('Fewer columns show on narrow screens.'),
    ];
    $form['display']['show_image'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show images'),
      '#default_value' => $config['show_image'],
    ];
    $form['display']['excerpt'] = [
      '#type' => 'number',
      '#title' => $this->t('Excerpt length'),
      '#min' => 0,
      '#max' => 500,
      '#default_value' => $config['excerpt'],
      '#description' => $this->t('Characters of the description to show. 0 shows none.'),
    ];
    $form['display']['variant'] = [
      '#type' => 'radios',
      '#title' => $this->t('Style'),
      '#options' => [
        '' => $this->t('Cards'),
        'plain' => $this->t('Plain (no card boxes)'),
      ],
      '#default_value' => $config['variant'],
    ];
    $form['display']['accent'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Accent colour'),
      '#size' => 10,
      '#maxlength' => 7,
      '#default_value' => $config['accent'],
      '#attributes' => ['placeholder' => '#e11d48'],
      '#description' => $this->t('Hex colour for badges, chips and buttons. Empty uses the theme colour.'),
    ];
    $form['display']['classes'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Extra CSS classes'),
      '#default_value' => $config['classes'],
    ];
    $form['display']['user_filters'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Visitor filters'),
      '#options' => [
        'categories' => $this->t('Categories'),
        'date' => $this->t('Date'),
        'free' => $this->t('Free only'),
      ],
      '#default_value' => (array) $config['user_filters'],
      '#description' => $this->t('Let visitors narrow the list above the grid.'),
    ];

    // Detail page.
    $form['detail'] = [
      '#type' => 'details',
      '#title' => $this->t('Detail page'),
    ];
    $form['detail']['enable_detail'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Link cards to the event detail view'),
      '#default_value' => $config['enable_detail'],
    ];
    $form['detail']['detail_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Open details on another page'),
      '#default_value' => $config['detail_url'],
      '#attributes' => ['placeholder' => '/event'],
      '#description' => $this->t('A page with its own events element, e.g. /event. Empty opens details in place.'),
    ];
    $form['detail']['list_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Back link target'),
      '#default_value' => $config['list_url'],
      '#attributes' => ['placeholder' => '/events'],
      '#description' => $this->t('Where the breadcrumb or back link points. Empty uses this page.'),
    ];
    $form['detail']['detail_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Detail style'),
      '#options' => [
        'page' => $this->t('Page (no box)'),
        'card' => $this->t('Card'),
      ],
      '#default_value' => $config['detail_style'],
    ];
    $form['detail']['detail_heading'] = [
      '#type' => 'select',
      '#title' => $this->t('Title heading level'),
      '#options' => [
        'h2' => $this->t('H2'),
        'h1' => $this->t('H1 (when the detail view is the main content)'),
      ],
      '#default_value' => $config['detail_heading'],
    ];
    $form['detail']['detail_back'] = [
      '#type' => 'select',
      '#title' => $this->t('Back navigation'),
      '#options' => [
        'breadcrumb' => $this->t('Breadcrumb'),
        'link' => $this->t('Back link'),
        'none' => $this->t('None'),
      ],
      '#default_value' => $config['detail_back'],
    ];
    $form['detail']['detail_sections'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Sections'),
      '#options' => [
        'description' => $this->t('Description'),
        'facts' => $this->t('Facts'),
        'location' => $this->t('Location'),
        'organizer' => $this->t('Organizer'),
        'actions' => $this->t('Buttons and sharing'),
      ],
      '#default_value' => (array) $config['detail_sections'],
    ];

    // Caching.
    $form['caching'] = [
      '#type' => 'details',
      '#title' => $this->t('Caching'),
    ];
    $form['caching']['cache_ttl'] = [
      '#type' => 'number',
      '#title' => $this->t('Cache duration (seconds)'),
      '#min' => 0,
      '#default_value' => $config['cache_ttl'],
      '#description' => $this->t('0 uses the site setting (@ttl seconds). Minimum 60.', ['@ttl' => $this->settings->cacheTtl()]),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $accent = trim((string) $form_state->getValue(['display', 'accent']));
    if ('' !== $accent && '' === EventsRenderer::sanitizeHexColor($accent)) {
      $form_state->setErrorByName('display][accent', $this->t('Enter the accent colour as a hex value, e.g. #e11d48.'));
    }
    foreach (['detail_url', 'list_url'] as $key) {
      $value = trim((string) $form_state->getValue(['detail', $key]));
      if ('' !== $value && '' === EventsRenderer::sanitizeUrl($value)) {
        $form_state->setErrorByName('detail][' . $key, $this->t('Enter a path starting with / or an http(s) URL.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $values = $form_state->getValues();

    $categories = $values['query']['categories'] ?? [];
    $categories = is_array($categories)
      ? array_keys(array_filter($categories))
      : EventsRenderer::csv((string) $categories);

    $this->configuration['limit'] = min(100, max(1, (int) $values['query']['limit']));
    $this->configuration['filter_by_category'] = (bool) $values['query']['filter_by_category'];
    $this->configuration['categories'] = array_values(array_filter(array_map('intval', $categories)));
    $this->configuration['date'] = (string) $values['query']['date'];
    $this->configuration['custom_date'] = (string) $values['query']['custom_date'];
    $this->configuration['free'] = (bool) $values['query']['free'];
    $this->configuration['sort'] = 'newest' === $values['query']['sort'] ? 'newest' : 'date';
    $this->configuration['locale'] = (string) $values['query']['locale'];

    $this->configuration['columns'] = max(1, (int) $values['display']['columns']);
    $this->configuration['show_image'] = (bool) $values['display']['show_image'];
    $this->configuration['excerpt'] = min(500, max(0, (int) $values['display']['excerpt']));
    $this->configuration['variant'] = 'plain' === $values['display']['variant'] ? 'plain' : '';
    $this->configuration['accent'] = EventsRenderer::sanitizeHexColor(trim((string) $values['display']['accent']));
    $this->configuration['classes'] = trim((string) $values['display']['classes']);
    $this->configuration['user_filters'] = array_values(array_keys(array_filter($values['display']['user_filters'])));

    $this->configuration['enable_detail'] = (bool) $values['detail']['enable_detail'];
    $this->configuration['detail_url'] = EventsRenderer::sanitizeUrl((string) $values['detail']['detail_url']);
    $this->configuration['list_url'] = EventsRenderer::sanitizeUrl((string) $values['detail']['list_url']);
    $this->configuration['detail_style'] = (string) $values['detail']['detail_style'];
    $this->configuration['detail_heading'] = (string) $values['detail']['detail_heading'];
    $this->configuration['detail_back'] = (string) $values['detail']['detail_back'];
    // Keep the default order.
    $this->configuration['detail_sections'] = array_values(array_intersect(DetailBuilder::SECTIONS, array_keys(array_filter($values['detail']['detail_sections']))));

    $cache_ttl = (int) $values['caching']['cache_ttl'];
    $this->configuration['cache_ttl'] = $cache_ttl > 0 ? max(60, $cache_ttl) : 0;
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $c = $this->configuration;

    return $this->eventsRenderer->build([
      'limit' => (int) $c['limit'],
      'categories' => !empty($c['filter_by_category']) ? implode(',', (array) $c['categories']) : '',
      'date' => (string) $c['date'],
      'customDate' => (string) $c['custom_date'],
      'free' => !empty($c['free']),
      'sort' => (string) $c['sort'],
      'locale' => (string) $c['locale'],
      'excerpt' => (int) $c['excerpt'],
      'show_image' => !empty($c['show_image']),
      'columns' => max(1, (int) $c['columns']),
      'enable_detail' => !empty($c['enable_detail']),
      'user_filters' => (array) $c['user_filters'],
      'variant' => (string) $c['variant'],
      'accent' => (string) $c['accent'],
      'classes' => (string) $c['classes'],
      'cache_ttl' => (int) $c['cache_ttl'],
      'detail_url' => (string) $c['detail_url'],
      'list_url' => (string) $c['list_url'],
      'detail_style' => (string) $c['detail_style'],
      'detail_heading' => (string) $c['detail_heading'],
      'detail_back' => (string) $c['detail_back'],
      'detail_sections' => (array) $c['detail_sections'],
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), EventsRenderer::baseCacheability()->getCacheContexts());
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), EventsRenderer::baseCacheability()->getCacheTags());
  }

  /**
   * Category options for the editor, as id => title.
   *
   * The API key never reaches the browser: the form is built on the server
   * from the cached category reference.
   *
   * @return array<int,string>
   *   Titles keyed by category id.
   */
  protected function categoryOptions(): array {
    if (!$this->settings->isConfigured()) {
      return [];
    }
    $locale = '' !== $this->configuration['locale'] ? $this->configuration['locale'] : (string) $this->settings->get('locale');
    try {
      $data = $this->eventsCache->getCategories($locale);
    }
    catch (ApiException) {
      return [];
    }
    $options = [];
    foreach ((isset($data['data']) && is_array($data['data'])) ? $data['data'] : [] as $category) {
      if (isset($category['id'])) {
        $options[(int) $category['id']] = (string) ($category['title'] ?? '#' . (int) $category['id']);
      }
    }
    return $options;
  }

}
