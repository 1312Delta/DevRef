#!/bin/bash
set -e

# Production safety checks
if [ "$APP_ENV" = "prod" ]; then
    if [ -z "$APP_SECRET" ]; then
        echo "FATAL: APP_SECRET must be set when APP_ENV=prod" >&2
        exit 1
    fi
fi

# Wait for database to be ready (if DATABASE_URL is set)
if [ -n "$DATABASE_URL" ]; then
    echo "Waiting for database connection..."

    # Extract host and port from DATABASE_URL
    DB_HOST=$(echo "$DATABASE_URL" | sed -E 's/.*@([^:]+):([0-9]+).*/\1/')
    DB_PORT=$(echo "$DATABASE_URL" | sed -E 's/.*@([^:]+):([0-9]+).*/\2/')

    # Wait for database to be available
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

# Set proper permissions on volume-mounted directories BEFORE any operations
echo "Setting permissions on mounted volumes..."
mkdir -p /var/www/html/var/cache /var/www/html/var/log /var/www/html/var/tailwind
chown -R www-data:www-data /var/www/html/var
chmod -R 775 /var/www/html/var
chown -R www-data:www-data /var/www/html/public/uploads 2>/dev/null || true
chown -R www-data:www-data /var/www/html/public 2>/dev/null || true

# Clear and warm up cache for production
if [ "$APP_ENV" = "prod" ]; then
    echo "Clearing cache..."
    php bin/console cache:clear --no-warmup --env=prod || true

    echo "Warming up cache..."
    php bin/console cache:warmup --env=prod || true
fi

# Run database migrations (only if not running as worker)
# Workers should NOT run migrations - only the main app container should
case "$*" in
    *"messenger:consume"*)
        echo "Skipping migrations for worker..."
        ;;
    *)
        echo "Running database migrations..."
        php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration || true
        ;;
esac

# Ensure messenger transport tables exist (doctrine transport auto_setup=0 → we create once)
echo "Ensuring messenger transport..."
php bin/console messenger:setup-transports --no-interaction || true

# Copy public files to volume (for nginx to serve)
# This includes pre-compiled assets from the Docker image build
echo "Syncing public assets (including pre-compiled JS/CSS)..."
cp -r /var/www/html/public.bak/* /var/www/html/public/ 2>/dev/null || true

# Ensure proper permissions on public directory
chown -R www-data:www-data /var/www/html/public

# Debug: List compiled assets to verify they were copied
echo "Compiled assets in public/assets/:"
ls -la /var/www/html/public/assets/ 2>/dev/null || echo "No assets directory found!"
echo "Styles directory:"
ls -la /var/www/html/public/assets/styles/ 2>/dev/null || echo "No styles directory!"

# CRITICAL: Fix all permissions AFTER cache warmup and all other operations
# This ensures www-data can write to cache directories at runtime
echo "Fixing final permissions..."
chown -R www-data:www-data /var/www/html/var
chmod -R 775 /var/www/html/var
chown -R www-data:www-data /var/www/html/public 2>/dev/null || true

echo "Application ready!"

# Execute the main command
exec "$@"
