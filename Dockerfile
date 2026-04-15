# syntax=docker/dockerfile:1
FROM php:8.4-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    bash \
    git \
    curl \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libzip-dev \
    zip \
    unzip \
    icu-dev \
    oniguruma-dev \
    linux-headers \
    netcat-openbsd \
    gnu-libiconv \
    gcompat \
    libstdc++ \
    $PHPIZE_DEPS

# Fix iconv issue on Alpine
ENV LD_PRELOAD=/usr/lib/preloadable_libiconv.so

# Configure and install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_mysql \
        gd \
        zip \
        intl \
        opcache \
        mbstring \
    && pecl install apcu \
    && docker-php-ext-enable apcu

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy composer files first for better caching
COPY composer.json composer.lock ./

# Install prod dependencies (skip scripts until source is present)
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

# Copy application files
COPY . .

# Fix permissions - make all files readable by www-data
RUN chmod -R 755 /var/www/html \
    && find /var/www/html -type f -exec chmod 644 {} \;

# Generate authoritative classmap autoloader (no filesystem lookup at runtime) + APCu cache
RUN composer dump-autoload --classmap-authoritative --no-dev --apcu \
    && composer run-script post-install-cmd --no-interaction || true

# Create required directories and set proper ownership
RUN mkdir -p var/cache var/log var/share var/tailwind public/uploads/profile_pictures \
    && chown -R www-data:www-data var public/uploads \
    && chown -R www-data:www-data /var/www/html

# Build assets at image build time (no database needed for these commands)
# Set dummy DATABASE_URL to satisfy Symfony's environment requirements
ENV DATABASE_URL="mysql://dummy:dummy@localhost:3306/dummy?serverVersion=10.11.2-MariaDB&charset=utf8mb4"
ENV APP_ENV=prod

# Install importmap dependencies
RUN php bin/console importmap:install --env=prod || true

# Build Tailwind CSS
RUN php bin/console tailwind:build --env=prod || true \
    && find /var/www/html/var/tailwind -type f -name "tailwindcss-*" -exec chmod +x {} \; 2>/dev/null || true

# Compile assets (generates versioned files in public/assets/)
RUN php bin/console asset-map:compile --env=prod

# List compiled assets for verification
RUN echo "Compiled assets:" && ls -la public/assets/

# Backup public directory for volume sync (now includes compiled assets)
RUN cp -r public public.bak

# Unset the dummy DATABASE_URL (will be set properly at runtime)
ENV DATABASE_URL=""

# PHP configuration for production
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# OPcache configuration
RUN echo "opcache.enable=1" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.memory_consumption=256" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.interned_strings_buffer=32" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.max_accelerated_files=20000" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.validate_timestamps=0" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.enable_cli=1" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.jit_buffer_size=128M" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "opcache.jit=tracing" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "realpath_cache_size=4096K" >> "$PHP_INI_DIR/conf.d/opcache.ini" \
    && echo "realpath_cache_ttl=600" >> "$PHP_INI_DIR/conf.d/opcache.ini"

# APCu configuration (used by Doctrine/Symfony metadata cache + composer autoloader)
RUN echo "apc.enable=1" >> "$PHP_INI_DIR/conf.d/apcu.ini" \
    && echo "apc.enable_cli=1" >> "$PHP_INI_DIR/conf.d/apcu.ini" \
    && echo "apc.shm_size=64M" >> "$PHP_INI_DIR/conf.d/apcu.ini"

# Upload size configuration
RUN echo "upload_max_filesize=10M" >> "$PHP_INI_DIR/conf.d/uploads.ini" \
    && echo "post_max_size=12M" >> "$PHP_INI_DIR/conf.d/uploads.ini"

# Fix final permissions
RUN chown -R www-data:www-data /var/www/html

# Copy entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["php-fpm"]
