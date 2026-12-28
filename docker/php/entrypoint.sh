#!/usr/bin/env sh
set -e

mkdir -p /var/www/html/storage/framework/cache \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Remove stale compiled Blade views that may have been created by root CLI runs
find /var/www/html/storage/framework/views -maxdepth 1 -type f ! -name '.gitignore' -delete 2>/dev/null || true

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
chmod 2775 /var/www/html/storage/framework/views /var/www/html/bootstrap/cache 2>/dev/null || true

if [ ! -f /var/www/html/vendor/autoload.php ] && [ -f /var/www/html/composer.json ]; then
    composer install --prefer-dist --no-interaction --optimize-autoloader
fi

if [ ! -L /var/www/html/public/storage ] && [ -f /var/www/html/artisan ]; then
    php /var/www/html/artisan storage:link --no-interaction 2>/dev/null || true
fi

exec "$@"
