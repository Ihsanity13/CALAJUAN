#!/bin/sh
# Runs each time Render starts the app.
set -e

# Render tells the app which port to listen on
PORT="${PORT:-10000}"
sed -ri "s/Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Settings come from Render's environment variables (there's no .env file here)
php artisan config:cache
php artisan route:cache
php artisan view:cache

# The same migrations as on this computer; only new ones run
php artisan migrate --force

# STAGING ONLY (SEED_IF_EMPTY=true): a brand-new database gets the sample places and
# the demo accounts (password: SEED_PASSWORD). Production never seeds itself.
if [ "$SEED_IF_EMPTY" = "true" ]; then
    USERS=$(php artisan tinker --execute 'echo App\Models\User::count();' 2>/dev/null | tail -n 1)
    if [ "$USERS" = "0" ]; then
        php artisan db:seed --force
    fi
fi

# The caches above were written by root; Apache runs as www-data
chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
