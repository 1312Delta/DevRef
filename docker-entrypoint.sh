#!/bin/bash
set -e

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

# Set proper permissions
chown -R www-data:www-data /var/www/html/var 2>/dev/null || true
chown -R www-data:www-data /var/www/html/public/uploads 2>/dev/null || true

# Clear and warm up cache for production
if [ "$APP_ENV" = "prod" ]; then
    echo "Clearing cache..."
    php bin/console cache:clear --no-warmup --env=prod || true

    echo "Warming up cache..."
    php bin/console cache:warmup --env=prod || true
fi

# Run database migrations
echo "Running database migrations..."
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration || true

# Install assets
echo "Installing assets..."
php bin/console assets:install public --env=${APP_ENV:-prod} || true

# Import asset map
echo "Installing importmap..."
php bin/console importmap:install --env=${APP_ENV:-prod} || true

# Build Tailwind CSS
echo "Building Tailwind CSS..."
php bin/console tailwind:build --env=${APP_ENV:-prod} || true

echo "Application ready!"

# Execute the main command
exec "$@"
