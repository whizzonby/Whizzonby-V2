# syntax=docker/dockerfile:1.7
#
# Laravel backend image. Multi-stage:
#   base   - PHP 8.3 runtime with the required extensions
#   dev    - local development (artisan serve, source bind-mounted)
#   vendor - production Composer install
#   prod   - PHP-FPM production image, non-root, no dev dependencies
#
# Build context: repository root.

ARG PHP_VERSION=8.3

FROM php:${PHP_VERSION}-cli-bookworm AS base-cli
FROM php:${PHP_VERSION}-fpm-bookworm AS base-fpm

# Shared extension installer.
FROM base-cli AS base
ARG DEBIAN_FRONTEND=noninteractive
COPY --from=mlocati/php-extension-installer:2.7 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql redis intl bcmath zip gd exif opcache pcntl sodium \
 && apt-get update && apt-get install -y --no-install-recommends unzip git \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/backend

# ---------- development ----------
FROM base AS dev
RUN groupadd -g 1000 app && useradd -u 1000 -g app -m app
USER app
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

# ---------- production dependencies ----------
FROM base AS vendor
COPY apps/backend/composer.json apps/backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY apps/backend/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
 && APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" php artisan filament:assets --no-interaction

# ---------- production ----------
FROM base-fpm AS prod
COPY --from=mlocati/php-extension-installer:2.7 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql redis intl bcmath zip gd exif opcache sodium \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY infrastructure/docker/backend/php-prod.ini $PHP_INI_DIR/conf.d/zz-whizzonby.ini
WORKDIR /var/www/backend
COPY --from=vendor --chown=www-data:www-data /var/www/backend ./
RUN rm -f .env && chmod -R ug+rwX storage bootstrap/cache
USER www-data
EXPOSE 9000
CMD ["php-fpm"]
