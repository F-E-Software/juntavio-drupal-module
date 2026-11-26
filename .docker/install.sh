#!/bin/sh
# Installs the dev site on first start and enables the module.
# Runs inside the drupal container (npm run env:start). Safe to re-run.
set -e
cd /opt/drupal

SETTINGS=web/sites/default/settings.php

if ! drush status --field=bootstrap 2>/dev/null | grep -q Successful; then
  echo "Installing Drupal..."
  drush site:install standard -y \
    --db-url=mysql://drupal:drupal@db:3306/drupal \
    --account-name=admin --account-pass=password \
    --site-name="Juntavio Events Dev"
fi

# Since Drupal 11.4 the Standard profile no longer creates content types;
# the demo pages need "Basic page".
HAS_PAGE=$(drush php:eval "echo \Drupal\node\Entity\NodeType::load('page') ? 'yes' : 'no';" 2>/dev/null || true)
if [ "$HAS_PAGE" != "yes" ]; then
  drush recipe /opt/drupal/web/core/recipes/page_content_type
fi

if ! grep -q juntavio_events_api_base_url "$SETTINGS"; then
  chmod u+w web/sites/default "$SETTINGS"
  cat >> "$SETTINGS" <<'PHP'

// Juntavio Events dev setup (see docker-compose.yml). Production sites leave
// this unset and enter the base URL on the module's settings page.
if (getenv('JV_EVENTS_API_BASE_URL')) {
  $settings['juntavio_events_api_base_url'] = getenv('JV_EVENTS_API_BASE_URL');
}
$config['system.logging']['error_level'] = 'verbose';
PHP
fi

drush pm:install -y juntavio_events

# Twig debug comments and no Twig cache, like WP_DEBUG on the WordPress side.
drush php:eval "\Drupal::keyValue('development_settings')->setMultiple(['twig_debug' => TRUE, 'twig_cache_disable' => TRUE]);"
drush cache:rebuild

# Drush ran as root; let Apache write generated files.
chown -R www-data:www-data web/sites/default/files

echo "Drupal is ready at http://localhost:8080 (admin / password)."
