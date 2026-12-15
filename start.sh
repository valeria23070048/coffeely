#!/usr/bin/env bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link --force
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache
mkdir -p /var/www/html/public/images/productos
chown -R www-data:www-data /var/www/html/public/images/productos /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/public/images/productos /var/www/html/storage /var/www/html/bootstrap/cache
apache2-foreground
