# Drupal 11 with Drush, for the local dev site (see docker-compose.yml).
FROM drupal:11-apache

ENV PATH="/opt/drupal/vendor/bin:${PATH}"

# The MariaDB client lets Drush run sql:* commands against the db service.
RUN apt-get update \
  && apt-get install -y --no-install-recommends mariadb-client \
  && rm -rf /var/lib/apt/lists/*

# Pick up PHP changes right away (the image checks file times every 60 s).
RUN echo 'opcache.revalidate_freq=0' > /usr/local/etc/php/conf.d/zz-juntavio-dev.ini

RUN composer require drush/drush --no-interaction --no-progress \
  && composer clear-cache
