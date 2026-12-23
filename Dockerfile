# syntax=docker/dockerfile:1
#
# Image produksi Human Resource App (Laravel 12, PHP 8.3).
# Dua target akhir:
#   app  -> php-fpm (dipakai juga queue worker & scheduler)
#   web  -> nginx + aset publik hasil build
# Lihat DEPLOYMENT.md untuk cara menjalankannya dengan Docker Compose.

# ---------------------------------------------------------------------
# Stage 1: build aset frontend (Vite) -> public/build
# ---------------------------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY public ./public

RUN npm run build

# ---------------------------------------------------------------------
# Stage 2: dependensi PHP produksi (tanpa paket dev)
# ---------------------------------------------------------------------
FROM php:8.3-cli AS vendor

# Ekstensi yang dibutuhkan composer untuk memeriksa platform paket.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git unzip libzip-dev libicu-dev libonig-dev \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" zip intl mbstring gd bcmath \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-dev \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
        --no-autoloader

# Kode aplikasi dibutuhkan untuk autoload classmap + package discovery.
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY routes ./routes
COPY artisan ./artisan

RUN composer dump-autoload --optimize --no-dev

# ---------------------------------------------------------------------
# Stage 3: runtime php-fpm (target "app")
# ---------------------------------------------------------------------
FROM php:8.3-fpm AS app

# default-mysql-client menyediakan mysqldump untuk backup database
# terjadwal (menu Backup Database / perintah backup:database).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        default-mysql-client \
        libzip-dev libicu-dev libonig-dev \
        libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql mbstring bcmath intl zip gd opcache \
    && rm -rf /var/lib/apt/lists/*

# OPcache untuk produksi.
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.enable_cli=0'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.max_accelerated_files=10000'; \
        echo 'opcache.validate_timestamps=0'; \
    } > /usr/local/etc/php/conf.d/opcache.ini

WORKDIR /var/www/html

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
COPY --from=assets /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p \
        storage/app/private/backups \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data /var/www/html

# Berjalan sebagai pengguna non-root; php-fpm pool bawaan juga www-data.
USER www-data

EXPOSE 9000

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------
# Stage 4: nginx + berkas publik (target "web")
# ---------------------------------------------------------------------
FROM nginx:alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
COPY --from=assets /app/public/build /var/www/html/public/build

EXPOSE 80
