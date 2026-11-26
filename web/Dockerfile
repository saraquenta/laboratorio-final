# =============================================================================
#  Web Laravel 12 para Render (Docker + PostgreSQL + HTTPS en el proxy de Render)
#  Etapas: 1) assets con Vite (Node)  2) dependencias Composer  3) PHP 8.4 + Apache
# =============================================================================

# ---------- 1. Assets (Vite) ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---------- 2. Dependencias PHP ----------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# ---------- 3. Imagen final ----------
FROM php:8.4-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libsqlite3-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
        libzip-dev libicu-dev libonig-dev unzip curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql pdo_sqlite gd mbstring zip bcmath intl opcache \
    && a2enmod rewrite headers remoteip \
    && rm -rf /var/lib/apt/lists/*

# PHP: límites para subir fotos y frames de la cámara
RUN { \
      echo 'upload_max_filesize=16M'; echo 'post_max_size=20M'; echo 'memory_limit=256M'; \
      echo 'max_execution_time=120'; echo 'expose_php=Off'; \
      echo 'opcache.enable=1'; echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/peaje.ini

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build
RUN rm -f .env public/hot \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/exports bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/start.sh

# Render inyecta $PORT (10000 por defecto); start.sh configura Apache para escucharlo
ENV PORT=10000
EXPOSE 10000
CMD ["bash", "docker/start.sh"]
