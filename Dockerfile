FROM php:8.4-fpm AS runtime

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev libzip-dev libonig5 libzip5 \
    && docker-php-ext-install -j"$(nproc)" bcmath mbstring pdo_mysql zip opcache \
    && apt-mark manual libonig5 libzip5 \
    && apt-get purge -y --auto-remove libonig-dev libzip-dev \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html

# Copy dependency manifests first to keep Composer installs cacheable.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts

COPY . .

# Exclude stale package discovery caches copied from a developer workstation.
RUN rm -f bootstrap/cache/packages.php bootstrap/cache/services.php \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000
CMD ["php-fpm"]

FROM nginx:alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY public/ /var/www/html/public/
