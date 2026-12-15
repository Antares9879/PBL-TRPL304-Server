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
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf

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

# Stage TERAKHIR = target default `docker build` dan yang dibangun Railway (tidak mendukung docker-compose).
# Satu container: nginx + PHP-FPM + queue worker + scheduler, dijalankan supervisord.
FROM runtime AS production

RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx supervisor \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default /etc/nginx/conf.d/default.conf

COPY docker/railway/php-fpm-listen.conf /usr/local/etc/php-fpm.d/zz-railway.conf
COPY docker/railway/nginx.conf.template /etc/nginx/nginx.conf.template
COPY docker/railway/supervisord.conf /etc/supervisor/supervisord.conf
COPY docker/railway/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    DB_QUEUE_RETRY_AFTER=600

EXPOSE 8080
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/supervisord.conf"]
