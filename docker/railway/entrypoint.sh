#!/bin/sh
set -e

cd /var/www/html

export PORT="${PORT:-8080}"

# Railway MySQL menyediakan MYSQLHOST/MYSQLPORT/...; petakan ke DB_* bila DB_* belum diatur.
if [ -z "$DB_URL" ] && [ -z "$DB_HOST" ] && [ -n "$MYSQLHOST" ]; then
    export DB_HOST="$MYSQLHOST"
    export DB_PORT="${MYSQLPORT:-3306}"
    export DB_DATABASE="$MYSQLDATABASE"
    export DB_USERNAME="$MYSQLUSER"
    export DB_PASSWORD="$MYSQLPASSWORD"
fi
export DB_CONNECTION="${DB_CONNECTION:-mysql}"

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY belum diatur. Buat dengan: php artisan key:generate --show" >&2
    exit 1
fi

# Nginx mendengarkan di $PORT yang ditentukan Railway.
sed "s/__PORT__/${PORT}/g" /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

as_app() {
    runuser -u www-data -- "$@"
}

as_app php artisan config:cache
as_app php artisan event:cache
as_app php artisan view:cache

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    as_app php artisan migrate --force
fi

exec "$@"
