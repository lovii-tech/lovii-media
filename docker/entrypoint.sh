#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

mkdir -p storage/app/media storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache || true

# Optional auto-migrate (disabled by default)
if [ "${AUTO_MIGRATE:-false}" = "true" ]; then
  php artisan migrate --force || true
fi

exec "$@"
