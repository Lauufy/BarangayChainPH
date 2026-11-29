# syntax=docker/dockerfile:1

# ---------- Stage 1: frontend assets ----------
FROM node:24-alpine AS frontend
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY vite.config.js tailwind.config.* postcss.config.* ./
COPY public ./public
RUN npm run build


# ---------- Stage 2: blockchain artifacts and production deps ----------
FROM node:22-slim AS blockchain
WORKDIR /blockchain

COPY blockchain/package.json blockchain/package-lock.json ./
COPY blockchain/hardhat.config.js ./
COPY blockchain/contracts ./contracts
RUN npm ci && npx hardhat compile && npm prune --omit=dev


# ---------- Stage 3: Laravel on Apache ----------
FROM php:8.4-apache

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public \
    COMPOSER_ALLOW_SUPERUSER=1 \
    TESSERACT_PATH=/usr/bin/tesseract

# System packages, OCR engine, PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        curl \
        ca-certificates \
        tesseract-ocr \
        tesseract-ocr-eng \
        poppler-utils \
        libpq-dev \
        libzip-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        mbstring \
        bcmath \
        gd \
        zip \
        opcache \
    && a2enmod rewrite headers \
    && tesseract --version \
    && tesseract --list-langs \
    && test -x /usr/bin/tesseract \
    && test -x /usr/bin/pdftotext \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# PHP and OPcache production settings
RUN printf '%s\n' \
        'session.upload_progress.enabled = Off' \
        'expose_php = Off' \
        'display_errors = Off' \
        'log_errors = On' \
        'upload_max_filesize = 10M' \
        'post_max_size = 12M' \
        'session.cookie_httponly = On' \
        'session.cookie_secure = On' \
        'session.cookie_samesite = Lax' \
        > /usr/local/etc/php/conf.d/zz-production.ini \
    && printf '%s\n' \
        'opcache.enable = 1' \
        'opcache.memory_consumption = 128' \
        'opcache.max_accelerated_files = 10000' \
        'opcache.validate_timestamps = 0' \
        > /usr/local/etc/php/conf.d/zz-opcache.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Application code
COPY . .

# Blockchain runtime and dependencies
COPY --from=blockchain /usr/local/bin/node /usr/local/bin/node
COPY --from=blockchain /blockchain/artifacts/contracts/PermitRegistry.sol/PermitRegistry.json ./blockchain/artifacts/contracts/PermitRegistry.sol/PermitRegistry.json
COPY --from=blockchain /blockchain/node_modules ./blockchain/node_modules

# Compiled frontend assets
COPY --from=frontend /app/public/build ./public/build

# PHP dependencies and writable Laravel directories
RUN composer install \
        --no-dev \
        --prefer-dist \
        --optimize-autoloader \
        --no-interaction \
        --no-progress \
    && mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

# Apache: document root and hardening
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
        /etc/apache2/sites-available/*.conf \
        /etc/apache2/apache2.conf \
        /etc/apache2/conf-available/*.conf \
    && printf '%s\n' \
        '<Directory ${APACHE_DOCUMENT_ROOT}>' \
        '    AllowOverride All' \
        '    Require all granted' \
        '    Options -Indexes' \
        '</Directory>' \
        > /etc/apache2/conf-available/laravel.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        > /etc/apache2/conf-available/server-basics.conf \
    && a2enconf laravel server-basics

# Startup script
RUN printf '%s\n' \
        '#!/bin/sh' \
        'set -eu' \
        'PORT="${PORT:-10000}"' \
        'sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf' \
        'sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
        'chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache' \
        'php artisan config:clear' \
        'php artisan storage:link || true' \
        'case "${RUN_MIGRATIONS:-true}" in' \
        '  true) php artisan migrate --force ;;' \
        '  false) ;;' \
        '  *) echo "RUN_MIGRATIONS must be true or false" >&2; exit 1 ;;' \
        'esac' \
        'if [ -n "${BLOCKCHAIN_DEPLOY_TX:-}${BLOCKCHAIN_DEPLOY_VERSION:-}${BLOCKCHAIN_DEPLOY_OWNER:-}" ]; then' \
        '  runuser -u www-data -- php artisan blockchain:sync-deployment "${BLOCKCHAIN_DEPLOY_TX:?Missing creation transaction hash}" "${BLOCKCHAIN_DEPLOY_VERSION:?Missing release version}" "${BLOCKCHAIN_DEPLOY_OWNER:?Missing expected owner address}"' \
        'fi' \
        '(while true; do su -s /bin/sh www-data -c "php artisan queue:work --sleep=3 --tries=2 --max-time=3600"; sleep 2; done) &' \
        'su -s /bin/sh www-data -c "php artisan schedule:work" &' \
        'exec apache2-foreground' \
        > /usr/local/bin/start-app.sh \
    && chmod +x /usr/local/bin/start-app.sh

EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-10000}/up" >/dev/null || exit 1

CMD ["/usr/local/bin/start-app.sh"]