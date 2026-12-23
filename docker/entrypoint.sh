#!/bin/sh
# Entrypoint container aplikasi (php-fpm / queue / scheduler).
#
# - Menyiapkan direktori storage (volume bisa saja masih kosong).
# - Membuat symlink public/storage bila belum ada.
# - Migrasi database hanya bila RUN_MIGRATIONS=true (atur di satu
#   service saja, bawaan docker-compose.yml: service app).
# - Cache konfigurasi & view untuk produksi. Route tidak di-cache
#   karena ada route closure (GET /) yang tidak mendukung route:cache.
set -e

cd /var/www/html

# APP_KEY wajib ada di produksi; pengecualian hanya untuk perintah
# pembuat kunci itu sendiri (docker compose run ... key:generate).
case "$*" in
    *key:generate*) ;;
    *)
        if [ -z "${APP_KEY:-}" ]; then
            echo "APP_KEY kosong. Buat dengan: docker compose run --rm -e RUN_MIGRATIONS=false app php artisan key:generate --show" >&2
            echo "Lalu salin hasilnya ke APP_KEY= di berkas .env." >&2
            exit 1
        fi
        ;;
esac

mkdir -p \
    storage/app/private/backups \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

if [ ! -e public/storage ]; then
    php artisan storage:link || true
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "Menjalankan migrasi database..."
    php artisan migrate --force
fi

if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan config:cache
    php artisan view:cache
fi

exec "$@"
