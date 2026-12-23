# Human Resource App

Aplikasi HR berbasis Laravel 12 untuk PT. CEREAKTIVE: karyawan, departemen,
role, tugas dengan submission & review, presensi check in/out, hari libur,
pengajuan cuti, payroll korporat Indonesia (BPJS Kesehatan,
JHT/JP/JKK/JKM, PPh 21 TER) dengan slip gaji berkop perusahaan, struktur
organisasi, approval berjenjang atasan -> HR, audit log, dokumen &
riwayat karyawan, dan impor karyawan CSV.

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

## Struktur, Izin, dan Approval (Fase 3)

- Setiap karyawan dapat memiliki atasan langsung (`supervisor_id`) dan
  cabang; departemen dapat memiliki kepala departemen. Atasan/kepala
  harus karyawan yang masih bekerja (aktif/masa percobaan), atasan tidak
  boleh diri sendiri atau membentuk lingkaran. Menu **Struktur
  Organisasi** menampilkan pohon pelaporan (nama/jabatan/departemen/
  cabang) untuk semua karyawan login.
- Izin per role diatur HR di menu **Roles** (matriks izin tersimpan di
  `roles.permissions`); nilai bawaan ada di `config/permissions.php`
  dan diisi seeder bila belum diatur. HR selalu semua izin. Manager
  secara bawaan melihat timnya (bawahan langsung + tidak langsung)
  untuk karyawan/presensi/cuti/lembur/tugas, tetapi tidak melihat
  payroll/gaji orang lain. Developer/Data Entry hanya data sendiri.
- Cuti & lembur disetujui berjenjang: atasan langsung dulu
  (`pending_supervisor`), lalu HR final (`pending_hr` -> `approved`).
  Tanpa atasan langsung, pengajuan langsung ke HR. Tidak ada
  self-approval di tahap mana pun. Menu **Persetujuan** adalah kotak
  masuk keputusan atasan/HR. Saldo cuti hanya berkurang dan lembur
  hanya masuk payroll pada persetujuan final.
- **Audit Log** (HR) mencatat CRUD karyawan/departemen/role, profil
  perusahaan, payroll generate/adjust/approve/paid, persetujuan
  cuti/lembur, review tugas, dokumen, impor, dan login/logout.
  Password/token dibuang dan nomor rekening/BPJS disamarkan di log.
- Detail karyawan (HR/pemilik) menampilkan riwayat perubahan
  jabatan/gaji/departemen/atasan dan dokumen pribadi privat
  (KTP/KK/ijazah/kontrak, PDF/JPG/PNG maks. 5 MB). Nomor identitas
  tidak disimpan sebagai kolom.
- HR dapat mengimpor karyawan dari CSV di menu Employees -> Impor CSV
  (template tersedia untuk diunduh); laporan berhasil/gagal tampil
  per baris dan email tidak digandakan.
- Dashboard HR memberi peringatan kontrak berakhir <= 30 hari dan
  masa percobaan berakhir <= 14 hari. Status karyawan:
  `active`, `probation`, `resigned`, `terminated` (status lama
  `inactive` dinormalisasi menjadi `resigned` saat migrasi).

Setelah merge Fase 3, jalankan di mesin lokal:

```bash
git pull
php artisan migrate
php artisan db:seed
```

`db:seed` bersifat idempotent dan hanya mengisi izin bawaan role yang
belum diatur HR.

## Catatan

- Akun pengguna harus terhubung ke data karyawan (`users.employee_id`)
  dengan role HR/Manager/Developer/Data Entry; akun tanpa karyawan/role
  ditolak dengan 403.
- Jam kerja, toleransi keterlambatan, dan hari kerja per minggu diatur di
  Company Profile; hari libur dicatat HR di menu Hari Libur.
- Lihat `SETUP.md` untuk ringkasan setup.
