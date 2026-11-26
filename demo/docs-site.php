<?php

/**
 * @file
 * Prepares the dev Drupal for the Juntavio documentation screenshots.
 *
 * Dev only: not part of the module zip. Run it with `npm run docs:setup`.
 * The screenshots themselves are taken from the Juntavio monorepo
 * (`pnpm docs:screenshots drupal/...`), which signs in here as admin and
 * photographs the Extend page, the settings, the text format, the block form
 * and the front end, once in English and once in German.
 *
 * - Connects the module to the docs city "Anytown" with its fixed demo key,
 *   created by `pnpm db:demo-data:docs` in the monorepo (a local demo
 *   credential, not a secret). This replaces the dev site's key.
 * - Resets the module settings to their defaults.
 * - Makes Olivero the default and Claro the admin theme, so the shots show
 *   stock Drupal and the module's own look (the demo sub-theme is the
 *   adapted look, not the default).
 * - Adds German if it is missing. `npm run docs:setup` then imports its
 *   interface translations (`drush locale:update`).
 * - Creates the page /docs-events with the filter tag and the block
 *   "{theme}_juntavio_events_docs" whose form is photographed.
 *
 * The page has no language (`und`), so it answers under /en and /de alike:
 * the screenshot run picks the language with the URL prefix and the module's
 * "Default locale". Idempotent: a second run resets the same state.
 */

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\Core\Language\LanguageInterface;
use Drupal\filter\Entity\FilterFormat;
use Drupal\language\Entity\ConfigurableLanguage;
use Drupal\node\Entity\Node;

$jv_docs_api_key = 'jvk_docsAnytown1_localDemoKeyForTheDocsScreenshots-notSecret';

\Drupal::service('juntavio_events.settings')->setApiKey($jv_docs_api_key);
\Drupal::configFactory()->getEditable('juntavio_events.settings')
  ->set('cache_ttl', 720)
  ->set('locale', 'en')
  ->set('limit', 20)
  ->set('map_mode', 'links')
  ->set('map_link', 'osm')
  ->set('map_link_custom', '')
  ->set('map_embed_custom', '')
  ->set('map_provider_name', '')
  ->set('map_consent', TRUE)
  ->save();
\Drupal::service('juntavio_events.cache')->flush();

\Drupal::service('theme_installer')->install(['olivero', 'claro']);
\Drupal::configFactory()->getEditable('system.theme')
  ->set('default', 'olivero')
  ->set('admin', 'claro')
  ->save();

if (!ConfigurableLanguage::load('de')) {
  ConfigurableLanguage::createFromLangcode('de')->save();
}

// The filter tag in Basic HTML, after "Limit allowed HTML".
$jv_format = FilterFormat::load('basic_html');
$jv_format->setFilterConfig('juntavio_events', ['status' => TRUE, 'weight' => 100]);
$jv_format->save();

// The events page, replacing an older copy.
$jv_storage = \Drupal::entityTypeManager()->getStorage('node');
foreach (['/docs-events'] as $jv_alias) {
  $jv_path = \Drupal::service('path_alias.manager')->getPathByAlias($jv_alias, LanguageInterface::LANGCODE_NOT_SPECIFIED);
  if (preg_match('#^/node/(\d+)$#', $jv_path, $jv_match)) {
    $jv_storage->load($jv_match[1])?->delete();
  }
}
Node::create([
  'type' => 'page',
  'title' => 'Events',
  'langcode' => LanguageInterface::LANGCODE_NOT_SPECIFIED,
  'body' => [
    'value' => '<p>[juntavio_events limit="6" filters="categories,date,free"]</p>',
    'format' => 'basic_html',
  ],
  'path' => ['alias' => '/docs-events', 'langcode' => LanguageInterface::LANGCODE_NOT_SPECIFIED],
  'status' => 1,
  'uid' => 1,
])->save();

// A block for the block form shot. It shows on no real page.
$jv_theme = \Drupal::config('system.theme')->get('default');
Block::load($jv_theme . '_juntavio_events_docs')?->delete();
Block::create([
  'id' => $jv_theme . '_juntavio_events_docs',
  'theme' => $jv_theme,
  'region' => 'content',
  'weight' => 20,
  'plugin' => 'juntavio_events_block',
  'settings' => [
    'id' => 'juntavio_events_block',
    'label' => 'Juntavio Events',
    'label_display' => '0',
    'provider' => 'juntavio_events',
    'limit' => 6,
    'user_filters' => ['categories', 'date', 'free'],
  ],
  'visibility' => [
    'request_path' => [
      'id' => 'request_path',
      'pages' => '/docs-block',
      'negate' => FALSE,
    ],
  ],
])->save();

drupal_flush_all_caches();

echo "Docs site ready: /docs-events, block {$jv_theme}_juntavio_events_docs, key of Anytown.\n";
