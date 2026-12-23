# Panduan Deployment & Operasi

Panduan menjalankan Human Resource App (Laravel 12) di server produksi
perusahaan. Ada dua cara yang didukung:

1. **Docker Compose** (disarankan): aplikasi, nginx, MySQL, queue
   worker, dan scheduler berjalan sebagai container.
2. **Manual di Ubuntu**: PHP-FPM + nginx + MySQL terpasang langsung di
   server, queue worker diawasi supervisor/systemd, scheduler lewat cron.

Jangan menjalankan aplikasi produksi dengan `php artisan serve`.

## Prasyarat

- Server Ubuntu 22.04/24.04 LTS (atau Debian setara), minimal 2 vCPU,
  RAM 4 GB, disk 20 GB untuk perusahaan kecil-menengah.
- Domain/subdomain, mis. `hr.perusahaan.com`, mengarah ke IP server.
- Akses SSH dengan sudo.
- Untuk cara Docker: Docker Engine + plugin Compose v2
  (`docker compose version`).
- Untuk cara manual: PHP 8.2 atau 8.3 (ekstensi mbstring, xml, curl,
  zip, gd, intl, bcmath, pdo_mysql), Composer 2, Node.js 20/22 + npm,
  MySQL 8 atau MariaDB 10.6+, nginx, certbot.

## Konfigurasi `.env` Produksi

Berkas `.env.example` adalah template produksi. Salin lalu isi:

```bash
cp .env.example .env
```

Nilai yang **wajib** diganti:

| Variabel | Keterangan |
| --- | --- |
| `APP_KEY` | Kunci enkripsi; hasil `php artisan key:generate` (lihat di bawah). Jangan diganti setelah data terenkripsi (secret 2FA) tersimpan. |
| `APP_URL` | URL publik, mis. `https://hr.perusahaan.com`. |
| `DB_PASSWORD` | Password pengguna database; pakai password kuat acak. |
| `MYSQL_ROOT_PASSWORD` | Khusus Docker Compose; password root MySQL. |
| `MAIL_*` | SMTP perusahaan untuk notifikasi & pemberitahuan slip. |

Nilai yang harus tetap untuk produksi:

- `APP_ENV=production` dan `APP_DEBUG=false`.
- `SESSION_SECURE_COOKIE=true` bila diakses lewat HTTPS (bila masih
  HTTP untuk uji lokal, ubah `false` agar login tidak berputar).
- `QUEUE_CONNECTION=database`, `CACHE_STORE=database`,
  `SESSION_DRIVER=database`.
- `FONNTE_TOKEN` dikosongkan bila tidak memakai WhatsApp gateway.
- `BACKUP_RETENTION=7` (jumlah backup database harian yang disimpan).

Jangan pernah commit `.env` asli ke Git.

## Cara 1: Docker Compose

Struktur service di `docker-compose.yml`:

| Service | Isi |
| --- | --- |
| `app` | php-fpm 8.3 (image target `app` dari `Dockerfile`), menjalankan migrasi saat mulai bila `RUN_MIGRATIONS=true`. |
| `web` | nginx (target `web`) + aset hasil build; satu-satunya port yang diterbitkan (`APP_PORT`, bawaan 8080). |
| `mysql` | MySQL 8, data di volume `mysql-data`, tidak diterbitkan ke host, ada healthcheck. |
| `queue` | `php artisan queue:work --tries=3 --timeout=90`. |
| `scheduler` | Loop `php artisan schedule:run` tiap 60 detik (pengingat harian 07.00, backup 02.00). |

Berkas unggahan & backup tersimpan di volume `app-storage` yang dipakai
bersama `app`, `queue`, `scheduler` (dan dibaca nginx untuk berkas publik).

Langkah pertama kali:

```bash
git clone <url-repo> huma-resource-app
cd huma-resource-app
cp .env.example .env
# Isi APP_URL, DB_PASSWORD, MYSQL_ROOT_PASSWORD, MAIL_* di .env.
# Buat APP_KEY tanpa PHP di host:
docker compose build
docker compose run --rm -e RUN_MIGRATIONS=false app php artisan key:generate --show
# Salin hasil base64:... ke APP_KEY= di .env, lalu:
docker compose up -d
docker compose ps
curl http://127.0.0.1:8080/health
```

`GET /health` menjawab `{"status":"ok","database":"ok"}` (HTTP 200)
bila aplikasi dan database sehat, atau HTTP 503 bila database tidak
terjangkau. Endpoint ini aman dipantau load balancer/monitoring karena
tidak memuat data sensitif.

Isi data awal (akun HR, role, profil perusahaan) sekali saja:

```bash
docker compose exec app php artisan db:seed --force
```

Seeder bersifat idempotent: aman dijalankan ulang dan tidak menimpa
password yang sudah diganti.

### HTTPS untuk Docker

Service `web` hanya melayani HTTP. Untuk HTTPS, pasang reverse proxy
di host (nginx/Caddy/Traefik) yang meneruskan ke `127.0.0.1:8080`,
dan ikat port web ke localhost saja di `docker-compose.yml`:

```yaml
ports:
  - "127.0.0.1:${APP_PORT:-8080}:80"
```

Contoh nginx host + certbot:

```nginx
server {
    listen 80;
    server_name hr.perusahaan.com;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

```bash
sudo certbot --nginx -d hr.perusahaan.com
```

Setelah HTTPS aktif, pastikan `APP_URL=https://...` dan
`SESSION_SECURE_COOKIE=true`, lalu `docker compose up -d` ulang agar
container membaca `.env` baru.

## Cara 2: Manual di Ubuntu

### 1. Pasang paket

```bash
sudo apt update
sudo apt install -y nginx mysql-server certbot python3-certbot-nginx \
    php8.3-fpm php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
    php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath \
    mysql-client unzip git
# Composer dan Node.js 22 mengikuti panduan resmi masing-masing.
```

`mysql-client` menyediakan `mysqldump` untuk backup database otomatis.

### 2. Database

```sql
CREATE DATABASE huma_resource_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'huma'@'localhost' IDENTIFIED BY 'password-kuat-acak';
GRANT ALL PRIVILEGES ON huma_resource_app.* TO 'huma'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Kode aplikasi

```bash
sudo mkdir -p /var/www/huma-resource-app
sudo chown "$USER" /var/www/huma-resource-app
git clone <url-repo> /var/www/huma-resource-app
cd /var/www/huma-resource-app
composer install --no-dev --optimize-autoloader
cp .env.example .env
# Sesuaikan .env: APP_URL, DB_HOST=127.0.0.1, DB_DATABASE,
# DB_USERNAME=huma, DB_PASSWORD, MAIL_*.
php artisan key:generate
npm ci
npm run build
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
php artisan config:cache
php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

Catatan: jangan menjalankan `php artisan route:cache`; ada route
closure (`GET /`) yang tidak mendukung cache route.

### 4. nginx + HTTPS

`/etc/nginx/sites-available/huma-resource-app`:

```nginx
server {
    listen 80;
    server_name hr.perusahaan.com;

    root /var/www/huma-resource-app/public;
    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/huma-resource-app /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d hr.perusahaan.com
```

Certbot memasang sertifikat Let's Encrypt dan perpanjangan otomatisnya
(`systemctl status certbot.timer`). Setelah HTTPS aktif pastikan
`APP_URL=https://hr.perusahaan.com` dan `SESSION_SECURE_COOKIE=true`,
lalu `php artisan config:cache` ulang.

### 5. Queue worker (supervisor atau systemd)

Pilih salah satu. Contoh supervisor
(`/etc/supervisor/conf.d/huma-queue.conf`):

```ini
[program:huma-queue]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/huma-resource-app/artisan queue:work --tries=3 --timeout=90 --sleep=3
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/huma-resource-app/storage/logs/queue.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start huma-queue:*
```

Atau systemd (`/etc/systemd/system/huma-queue.service`):

```ini
[Unit]
Description=Human Resource App queue worker
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/huma-resource-app
ExecStart=/usr/bin/php artisan queue:work --tries=3 --timeout=90 --sleep=3
Restart=always
RestartSec=5
TimeoutStopSec=3600

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now huma-queue
```

### 6. Scheduler (cron)

Pengingat harian (07.00) dan backup database (02.00) berjalan lewat
scheduler Laravel; cukup satu cron sebagai `www-data`:

```bash
sudo crontab -u www-data -e
```

```cron
* * * * * cd /var/www/huma-resource-app && php artisan schedule:run >> /dev/null 2>&1
```

## Setelah Instalasi: Akun HR Awal

Seeder membuat akun HR awal:

- Email: `hr@cereaktive.test`
- Password: `password`

**Wajib** segera setelah login pertama:

1. Ganti password (menu Profile) dengan password kuat minimal
   10 karakter berisi huruf dan angka.
2. Aktifkan 2FA di menu **Keamanan** dan simpan recovery codes.
3. Lengkapi **Company Profile** (nama, alamat, NPWP, logo, jam kerja,
   toleransi keterlambatan, hari kerja) dan pertimbangkan mengaktifkan
   "wajib 2FA untuk HR".
4. Ganti email HR ke email perusahaan bila perlu (data karyawan HR).

## Backup & Pemulihan

- Backup otomatis harian pukul 02.00 ke `storage/app/private/backups`
  (di Docker: di dalam volume `app-storage`), dirotasi menyisakan
  `BACKUP_RETENTION` berkas terbaru. HR juga bisa membuat/mengunduh
  backup manual di menu **Backup Database**.
- Simpan salinan backup di luar server (unduh berkala atau sinkronkan
  volume/direktori ke penyimpanan lain). Backup yang hanya ada di
  server yang sama ikut hilang bila server rusak.
- Status backup terakhir dan pekerjaan antrean yang gagal terlihat di
  menu **Status Sistem** (HR).

Pemulihan MySQL (berkas `backup-*.sql.gz`):

```bash
# Docker Compose:
docker compose exec app php artisan down
gunzip -c backup-YYYYMMDD-HHMMSS-xxxxxx.sql.gz \
  | docker compose exec -T mysql mysql -u huma -p huma_resource_app
docker compose exec app php artisan up

# Manual:
php artisan down
gunzip -c storage/app/private/backups/backup-YYYYMMDD-HHMMSS-xxxxxx.sql.gz \
  | mysql -h 127.0.0.1 -u huma -p huma_resource_app
php artisan up
```

Setelah restore: periksa login dan data terakhir, lalu jalankan
`php artisan migrate --force` bila backup berasal dari versi aplikasi
yang lebih lama. Uji restore secara berkala di mesin terpisah; backup
yang belum pernah diuji restore belum tentu bisa dipakai.

## Update Aplikasi

Selalu backup dulu (menu Backup Database atau
`php artisan backup:database`), lalu:

Docker Compose:

```bash
cd huma-resource-app
git pull
docker compose build
docker compose up -d
# Migrasi berjalan otomatis dari service app (RUN_MIGRATIONS=true).
curl http://127.0.0.1:8080/health
```

Manual:

```bash
cd /var/www/huma-resource-app
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan view:cache
php artisan queue:restart
sudo chown -R www-data:www-data storage bootstrap/cache
php artisan up
curl https://hr.perusahaan.com/health
```

`queue:restart` membuat worker memuat kode baru setelah pekerjaan yang
sedang berjalan selesai. Di Docker, container queue/scheduler ikut
dibuat ulang oleh `docker compose up -d` karena image berubah.

## Ekspor CSV & PDF

Ekspor CSV (HR saja, unduhan tercatat audit log):

- Menu **Status Sistem**: data karyawan (tanpa gaji/nomor rekening),
  presensi bulan berjalan, cuti tahun berjalan, lembur bulan berjalan.
  Periode lain lewat parameter, mis. `/exports/presences?year=2026&month=11`.
- Menu **Employees**: tombol Ekspor CSV.
- Laporan payroll, rekap BPJS/PPh 21, ekspor transfer bank, dan rekap
  kinerja ada di menu masing-masing (Laporan Payroll, Penilaian Kinerja).

Dokumen PDF dibuat lewat cetak browser: buka halaman slip gaji, slip
THR, bukti potong, atau paklaring, lalu Ctrl+P (Cmd+P di macOS) dan
pilih "Save as PDF". Tidak ada generator PDF di server.

## Checklist Go-Live Perusahaan

- [ ] Domain + HTTPS aktif, `APP_URL` https, `APP_DEBUG=false`,
      `SESSION_SECURE_COOKIE=true`.
- [ ] `APP_KEY` terisi dan `.env` tidak ter-commit; password database
      kuat dan bukan nilai bawaan.
- [ ] Password HR awal sudah diganti dan 2FA HR aktif; opsi "wajib 2FA
      untuk HR" dipertimbangkan/diaktifkan di Company Profile.
- [ ] Data perusahaan lengkap (alamat, NPWP, logo, jam kerja, hari
      kerja per minggu) dan hari libur tahun berjalan dimasukkan.
- [ ] Data karyawan terimpor/dimasukkan, atasan langsung setiap
      karyawan terisi (approval berjenjang bergantung padanya), saldo
      cuti awal benar.
- [ ] Uji payroll satu periode penuh dengan data contoh: generate,
      periksa BPJS/PPh 21/slip, approve oleh HR kedua (maker-checker),
      ekspor transfer bank, kirim pemberitahuan slip.
- [ ] Email SMTP teruji (kirim slip/notifikasi percobaan); token
      Fonnte terisi bila memakai WhatsApp.
- [ ] Queue worker dan scheduler berjalan (menu Status Sistem:
      antrean gagal 0, jadwal berikutnya tampil).
- [ ] Backup pertama dibuat, diunduh ke luar server, dan **uji restore**
      berhasil di mesin terpisah.
- [ ] `GET /health` dipantau monitoring; ruang disk terpantau di menu
      Status Sistem.
- [ ] Pengguna non-HR dicoba: tidak bisa membuka Status Sistem,
      ekspor CSV, dan data gaji orang lain.
