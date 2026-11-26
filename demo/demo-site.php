<?php

/**
 * @file
 * Builds a small demo city site on the dev Drupal (npm run demo:seed).
 *
 * Dev only: not part of the module zip. Runs with `drush php:script`.
 *
 * - Enables the Juntavio Events filter in Basic HTML and Full HTML.
 * - Creates a "Welcome" front page with a teaser, an "Events" page with
 *   visitor filters and an "Event" detail page, all using the filter tag.
 * - Places the Juntavio Events block on a "Block demo" page (Olivero).
 * - Adds the pages to the main menu.
 *
 * Re-running replaces the pages, the block and the menu links. Set
 * JV_EVENTS_API_KEY in the container's environment to store a key as well.
 */

declare(strict_types=1);

use Drupal\block\Entity\Block;
use Drupal\filter\Entity\FilterFormat;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\node\Entity\Node;

$jv_key = (string) getenv('JV_EVENTS_API_KEY');
if ('' !== $jv_key) {
  \Drupal::service('juntavio_events.settings')->setApiKey($jv_key);
}

// The filter tag in the text formats editors use, after "Limit allowed HTML".
foreach (['basic_html', 'full_html'] as $jv_format_id) {
  $jv_format = FilterFormat::load($jv_format_id);
  if ($jv_format) {
    $jv_format->setFilterConfig('juntavio_events', ['status' => TRUE, 'weight' => 100]);
    $jv_format->save();
  }
}

/**
 * Creates a basic page with a path alias, replacing an older demo copy.
 */
function juntavio_events_demo_page(string $title, string $alias, string $body): Node {
  $storage = \Drupal::entityTypeManager()->getStorage('node');
  $path = \Drupal::service('path_alias.manager')->getPathByAlias($alias);
  if (preg_match('#^/node/(\d+)$#', $path, $m)) {
    $old = $storage->load($m[1]);
    $old?->delete();
  }

  $node = Node::create([
    'type' => 'page',
    'title' => $title,
    'body' => ['value' => $body, 'format' => 'basic_html'],
    'path' => ['alias' => $alias],
    'status' => 1,
    'uid' => 1,
  ]);
  $node->save();
  return $node;
}

$jv_home = juntavio_events_demo_page('Welcome to Anytown', '/home', implode("\n", [
  '<p>News, services and everything that is going on in our city.</p>',
  '<h2>Coming up</h2>',
  '<p>[juntavio_events limit="3" detailurl="/event" variant="plain"]</p>',
  '<p><a href="/events">All events</a></p>',
]));

$jv_events = juntavio_events_demo_page('Events', '/events', implode("\n", [
  '<p>Concerts, markets, sports and more. Filter by category or date.</p>',
  '<p>[juntavio_events limit="12" excerpt="120" filters="categories,date,free" detailurl="/event"]</p>',
]));

juntavio_events_demo_page('Event', '/event', '<p>[juntavio_events listurl="/events"]</p>');

$jv_block_page = juntavio_events_demo_page('Block demo', '/block-demo', '<p>The Juntavio Events block, placed in the content region below this text.</p>');

\Drupal::configFactory()->getEditable('system.site')
  ->set('page.front', '/node/' . $jv_home->id())
  ->save();

// The block, on the block demo page only.
$jv_theme = \Drupal::config('system.theme')->get('default');
Block::load($jv_theme . '_juntavio_events')?->delete();
Block::create([
  'id' => $jv_theme . '_juntavio_events',
  'theme' => $jv_theme,
  'region' => 'content',
  'weight' => 10,
  'plugin' => 'juntavio_events_block',
  'settings' => [
    'id' => 'juntavio_events_block',
    'label' => 'Juntavio Events',
    'label_display' => '0',
    'provider' => 'juntavio_events',
    'limit' => 6,
    'user_filters' => ['categories', 'date'],
    'accent' => '#e11d48',
  ],
  'visibility' => [
    'request_path' => [
      'id' => 'request_path',
      'pages' => '/block-demo',
      'negate' => FALSE,
    ],
  ],
])->save();

// Main menu.
$jv_links = \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => 'main']);
foreach ($jv_links as $jv_link) {
  if (str_starts_with((string) $jv_link->getDescription(), 'Juntavio demo')) {
    $jv_link->delete();
  }
}
foreach ([[$jv_events, 'Events', 0], [$jv_block_page, 'Block demo', 1]] as [$jv_node, $jv_title, $jv_weight]) {
  MenuLinkContent::create([
    'title' => $jv_title,
    'description' => 'Juntavio demo link',
    'link' => ['uri' => 'entity:node/' . $jv_node->id()],
    'menu_name' => 'main',
    'weight' => $jv_weight,
  ])->save();
}

drupal_flush_all_caches();

echo "Demo pages: /home (front page), /events, /event, /block-demo\n";
