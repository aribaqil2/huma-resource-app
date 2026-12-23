# Setup

Panduan setup lengkap ada di [README.md](README.md); untuk server
produksi (Docker Compose/manual, HTTPS, checklist go-live) lihat
[DEPLOYMENT.md](DEPLOYMENT.md). Ringkasnya:

## Prasyarat

- PHP 8.2+
- Composer
- Node.js & npm
- MySQL 8 / MariaDB (atau SQLite untuk mencoba cepat)

## Langkah Cepat

```bash
git clone <url-repo> huma-resource-app
cd huma-resource-app
composer install
cp .env.example .env
php artisan key:generate
# buat database MySQL, lalu atur DB_* di .env (lihat README.md)
npm install
npm run build
php artisan migrate --seed
php artisan serve
```

Login awal: `hr@cereaktive.test` / `password` — **wajib diganti** setelah
login pertama.

Alternatif SQLite dan cara menjalankan test (`php artisan test`) dijelaskan
di [README.md](README.md).
