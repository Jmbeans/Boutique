#!/bin/sh
set -e

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwx storage bootstrap/cache

php artisan storage:link --force >/dev/null 2>&1 || true
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache

sed -i "s/Listen 80/Listen 10000/" /etc/apache2/ports.conf

exec apache2-foreground
