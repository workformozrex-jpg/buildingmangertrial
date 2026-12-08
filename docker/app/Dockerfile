# The Laravel API (PHP-FPM). Builds a fresh Laravel 11 project and lays this repo's backend files over it.
FROM php:8.3-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libicu-dev default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd intl bcmath opcache exif \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-corporate-canvas.ini

ENV COMPOSER_ALLOW_SUPERUSER=1
WORKDIR /var/www/api

# 1. Fresh Laravel 11 + API tokens (Sanctum) + PDF library
RUN composer create-project laravel/laravel . "^11.0" --prefer-dist --no-interaction --no-scripts \
    && composer require laravel/sanctum:^4.0 barryvdh/laravel-dompdf phpoffice/phpword --no-interaction --no-scripts \
    && php artisan vendor:publish --tag=sanctum-migrations --no-interaction \
    && rm -f .env database/database.sqlite

# 2. This project's backend (models, controllers, migrations, routes, views...)
COPY backend/ /var/www/api/

RUN composer dump-autoload --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && rm -rf public/storage && ln -s ../storage/app/public public/storage \
    && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/app/entrypoint.sh /usr/local/bin/cc-entrypoint
RUN chmod +x /usr/local/bin/cc-entrypoint

ENTRYPOINT ["cc-entrypoint"]
CMD ["php-fpm"]
