#!/bin/sh
set -eu

if [ -n "${APP_KEY:-}" ] && [ "${APP_KEY#base64:}" = "$APP_KEY" ]; then
    export APP_KEY="base64:$APP_KEY"
fi

port="${PORT:-10000}"
sed -ri "s/Listen 80/Listen ${port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${port}>/" /etc/apache2/sites-available/000-default.conf

php artisan migrate --force
php artisan db:seed --force

if [ "${COPY_PG_TO_AIVEN:-}" = "1" ]; then
    if php artisan db:copy-pg-to-aiven; then
        echo "One-time Aiven data copy succeeded."
    else
        echo "Aiven data copy failed; PostgreSQL remains active." >&2
    fi
fi

exec apache2-foreground
