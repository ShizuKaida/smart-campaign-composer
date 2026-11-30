#!/bin/sh
# One-shot setup run by the `init` compose service before the app, worker and scheduler start.
set -e

cd /var/www/backend

composer install --no-interaction --prefer-dist --no-progress

if [ ! -f .env ]; then
    cp .env.example .env
fi

if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# php-fpm runs as www-data; the source tree is bind-mounted from the host.
chmod -R a+rwX storage bootstrap/cache

# The mock provider's database (D-83); a data volume created before M7 does not have it yet.
php artisan mock-provider:create-database
php artisan migrate --force
php artisan app:seed-if-empty
