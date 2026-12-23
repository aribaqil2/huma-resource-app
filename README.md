# Human Resource App

Aplikasi HR berbasis Laravel 12 untuk PT. CEREAKTIVE: karyawan, departemen,
role, tugas dengan submission & review, presensi check in/out, hari libur,
pengajuan cuti, dan payroll korporat Indonesia (BPJS Kesehatan,
JHT/JP/JKK/JKM, PPh 21 TER) dengan slip gaji berkop perusahaan.

## Syarat

- PHP 8.2 atau lebih baru (ekstensi bawaan Laravel: mbstring, xml, curl,
  zip, gd, intl, pdo_mysql atau pdo_sqlite)
- Composer
- Node.js & npm
- MySQL 8 / MariaDB (atau SQLite untuk mencoba cepat)

## Menjalankan dari Awal (MySQL)

```bash
git clone <url-repo> huma-resource-app
cd huma-resource-app
composer install
cp .env.example .env
php artisan key:generate
```

Buat database MySQL, misalnya:

```sql
CREATE DATABASE huma_resource_app;
```

Atur koneksi database di `.env`:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=huma_resource_app
DB_USERNAME=root
DB_PASSWORD=
```

Lalu install aset frontend, migrasi + seed data awal, dan jalankan server:

```bash
npm install
npm run build
php artisan migrate --seed
php artisan serve
```

Buka http://127.0.0.1:8000 dan login dengan akun HR awal:

- Email: `hr@cereaktive.test`
- Password: `password`

**Wajib ganti password tersebut setelah login pertama** (menu Profile),
dan lengkapi profil perusahaan di menu Company Profile (alamat, NPWP, logo,
jam kerja) sebelum dipakai sungguhan. Seed bersifat idempotent: menjalankan
`php artisan db:seed` berulang tidak menggandakan data dan tidak menimpa
password yang sudah diganti.

## Alternatif SQLite

Tanpa MySQL, pakai SQLite (nilai bawaan `.env.example`):

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Pastikan `.env` berisi `DB_CONNECTION=sqlite`.

## Test

```bash
php artisan test
```

## Catatan

- Akun pengguna harus terhubung ke data karyawan (`users.employee_id`)
  dengan role HR/Manager/Developer/Data Entry; akun tanpa karyawan/role
  ditolak dengan 403.
- Jam kerja, toleransi keterlambatan, dan hari kerja per minggu diatur di
  Company Profile; hari libur dicatat HR di menu Hari Libur.
- Lihat `SETUP.md` untuk ringkasan setup.
