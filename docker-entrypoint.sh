#!/bin/bash
set -e

if [ "$APP_ENV" = "prod" ]; then
    if [ -z "$APP_SECRET" ]; then
        echo "FATAL: APP_SECRET must be set when APP_ENV=prod" >&2
        exit 1
    fi
fi

if [ -n "$DATABASE_URL" ]; then
    echo "Waiting for database connection..."

    DB_HOST=$(echo "$DATABASE_URL" | sed -E 's/.*@([^:]+):([0-9]+).*/\1/')
    DB_PORT=$(echo "$DATABASE_URL" | sed -E 's/.*@([^:]+):([0-9]+).*/\2/')

    MAX_RETRIES=30
    RETRY_COUNT=0
    while ! nc -z "$DB_HOST" "$DB_PORT" 2>/dev/null; do
        RETRY_COUNT=$((RETRY_COUNT + 1))
        if [ $RETRY_COUNT -ge $MAX_RETRIES ]; then
            echo "Error: Database not available after $MAX_RETRIES attempts"
            exit 1
        fi
        echo "Waiting for database at $DB_HOST:$DB_PORT... ($RETRY_COUNT/$MAX_RETRIES)"
        sleep 2
    done
    echo "Database is available!"
fi

echo "Setting permissions on mounted volumes..."
mkdir -p /var/www/html/var/cache /var/www/html/var/log /var/www/html/var/tailwind
chown -R www-data:www-data /var/www/html/var
chmod -R 775 /var/www/html/var
chown -R www-data:www-data /var/www/html/public/uploads 2>/dev/null || true
chown -R www-data:www-data /var/www/html/public 2>/dev/null || true

if [ "$APP_ENV" = "prod" ]; then
    echo "Clearing cache..."
    php bin/console cache:clear --no-warmup --env=prod || true

    echo "Warming up cache..."
    php bin/console cache:warmup --env=prod || true
fi

case "$*" in
    *"messenger:consume"*)
        echo "Skipping migrations for worker..."
        ;;
    *)
        echo "Running database migrations..."
        php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration || true
        ;;
esac

echo "Ensuring messenger transport..."
php bin/console messenger:setup-transports --no-interaction || true

echo "Syncing public assets..."
cp -r /var/www/html/public.bak/* /var/www/html/public/ 2>/dev/null || true

chown -R www-data:www-data /var/www/html/public

echo "Fixing final permissions..."
chown -R www-data:www-data /var/www/html/var
chmod -R 775 /var/www/html/var
chown -R www-data:www-data /var/www/html/public 2>/dev/null || true

echo "Application ready!"

exec "$@"
