# ChunkNorris — PHP-FPM 8.4 (Laravel API + queue worker ; lock Symfony ≥ 8.4)
FROM php:8.4-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        curl \
        unzip \
        libzip-dev \
        libpng-dev \
        libicu-dev \
        libonig-dev \
        libxml2-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-configure intl \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

COPY docker/php/entrypoint.sh /usr/local/bin/chunknorris-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/chunknorris-entrypoint \
    && chmod +x /usr/local/bin/chunknorris-entrypoint

# Invalide le cache BuildKit quand le commit change (sinon COPY backend/ peut rester stale)
ARG BUILD_REV=dev
RUN echo "$BUILD_REV" > /tmp/chunknorris-build-rev

# Code app (prod image) ; en local le bind-mount écrase /var/www
COPY backend/composer.json backend/composer.lock ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --prefer-dist \
        --no-interaction \
    && rm -rf /root/.composer/cache

COPY backend/ ./
COPY .env.example /var/www/.env.example

RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && chown -R www-data:www-data /var/www/backend/storage /var/www/backend/bootstrap/cache \
    && chmod -R ug+rwx /var/www/backend/storage /var/www/backend/bootstrap/cache

ENV APP_ENV=production \
    COMPOSER_ALLOW_SUPERUSER=1

ENTRYPOINT ["chunknorris-entrypoint"]
CMD ["php-fpm", "-F"]
