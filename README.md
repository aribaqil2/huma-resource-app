# Human Resource App

[![Tests](https://github.com/aribaqil2/huma-resource-app/actions/workflows/tests.yml/badge.svg)](https://github.com/aribaqil2/huma-resource-app/actions/workflows/tests.yml)

Aplikasi HR berbasis Laravel 12 untuk PT. CEREAKTIVE: karyawan, departemen,
role, tugas dengan submission & review, presensi check in/out, hari libur,
pengajuan cuti, payroll korporat Indonesia (BPJS Kesehatan,
JHT/JP/JKK/JKM, PPh 21 TER) dengan slip gaji berkop perusahaan, struktur
organisasi, approval berjenjang atasan -> HR, audit log, dokumen &
riwayat karyawan, dan impor karyawan CSV.

Untuk menjalankan di server perusahaan (Docker Compose atau manual di
Ubuntu, HTTPS, queue worker, scheduler, backup, checklist go-live),
lihat [DEPLOYMENT.md](DEPLOYMENT.md).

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

`.env.example` adalah template produksi (lihat DEPLOYMENT.md); untuk
lokal ubah `APP_ENV=local`, `APP_DEBUG=true`,
`APP_URL=http://127.0.0.1:8000`, `SESSION_SECURE_COOKIE=false`, lalu
atur koneksi database di `.env`:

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

Tanpa MySQL, pakai SQLite:

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Pastikan `.env` berisi `DB_CONNECTION=sqlite` (beserta nilai lokal di
atas: `APP_ENV=local`, `APP_DEBUG=true`, `SESSION_SECURE_COOKIE=false`).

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

## Payroll Tuntas (Fase 4)

- **THR** (menu THR, HR): buat pembayaran THR (nama/tanggal hari raya,
  tanggal bayar), generate snapshot per karyawan aktif/probation, lalu
  disetujui HR lain (maker-checker). Rumus Permenaker 6/2016: masa
  kerja bulan penuh dari `hire_date` sampai tanggal hari raya;
  >= 12 bulan = 1 bulan upah (gaji pokok + tunjangan tetap), 1-11 bulan
  prorata masa kerja/12, di bawah 1 bulan tidak berhak. UI memperingatkan
  bila tanggal bayar melewati H-7 sebelum hari raya. THR dibayar lewat
  payroll bulan pembayaran sebagai komponen kena pajak (tidak masuk
  dasar BPJS) sehingga PPh 21 dipotong satu jalur bersama gaji bulan
  itu; status THR menjadi Dibayar saat periode payroll itu dibayar.
  Setiap karyawan memiliki slip THR siap cetak (HR/pemilik).
- **Bonus** (menu Bonus): HR membuat bonus kinerja/tahunan/proyek/
  lainnya dengan bulan target; HR lain menyetujui (tanpa self-approval).
  Bonus approved masuk payroll periode target sekali saja sebagai
  komponen "Bonus ..." kena pajak dan tampil di slip. Karyawan melihat
  bonusnya sendiri.
- **Kasbon** (menu Kasbon): karyawan mengajukan (jumlah, tenor, alasan)
  dengan approval atasan langsung lalu HR seperti cuti/lembur; HR dapat
  membuat langsung untuk karyawan lain. Cicilan = jumlah/tenor (sisa
  pembulatan di cicilan terakhir), mulai bulan berikutnya setelah
  approved, dan tidak boleh melebihi 50% gaji pokok + tunjangan tetap
  (`config/payroll.php` -> `loan.max_installment_ratio`). Cicilan
  otomatis menjadi potongan payroll "Cicilan Kasbon" sekali per periode;
  saldo berkurang saat periode payroll ditandai dibayar. HR dapat
  melunasi dipercepat; kasbon dapat dibatalkan sebelum cicilan masuk
  payroll. Karyawan melihat sisa pinjamannya.
- **PPh 21 Desember**: periode Desember tidak memakai TER. PPh dihitung
  ulang setahun (PMK 168/2023): bruto Januari-Desember dari
  `taxable_gross` payroll (termasuk THR/bonus/lembur/premi pemberi
  kerja), dikurangi biaya jabatan 5% maks. Rp500.000 x bulan bekerja,
  iuran JHT+JP karyawan setahun, dan PTKP, PKP dibulatkan ke bawah
  ribuan, tarif Pasal 17, dikurangi PPh Januari-November yang sudah
  dipotong. Kelebihan potong dikembalikan sebagai komponen penghasilan
  "Pengembalian Kelebihan PPh 21". Bila data Januari-November tidak
  lengkap, HR mengisi bruto & PPh sebelum memakai aplikasi per karyawan
  per tahun di menu Bukti Potong, lalu generate ulang Desember.
- **Bukti Potong** (menu Bukti Potong): halaman cetak gaya 1721-A1/BPA1
  per karyawan per tahun (HR/pemilik saja; NPWP karyawan opsional di data
  karyawan). Ini ringkasan internal, bukan pengganti e-Bupot Coretax.
- **Laporan Payroll** (HR): ringkasan per periode (bruto, BPJS per
  program karyawan/perusahaan, PPh 21, lembur, THR, bonus, cicilan,
  neto, biaya perusahaan) + CSV, rekap BPJS per karyawan, dan rekap
  PPh 21 per karyawan per masa. **Ekspor transfer bank** CSV generik
  untuk periode approved/paid dengan kolom `nama_penerima,bank,
  nomor_rekening,nominal,keterangan` (nominal = gaji bersih); petakan
  ke format mass-transfer bank masing-masing. Nomor rekening hanya
  muncul di ekspor ini, dan setiap unduhan tercatat audit log.
- **Maker-checker payroll**: periode mencatat pembuat/peng-generate;
  approve dan mark paid hanya HR berbeda. Bila perusahaan hanya punya
  satu HR, aktifkan "izinkan maker-checker dilewati bila satu HR" di
  Company Profile (default mati); perubahan pengaturan dan setiap
  pemakaian bypass tercatat audit log. Aturan yang sama berlaku untuk
  persetujuan THR dan bonus.
- **Kirim slip**: tombol Email/WhatsApp per karyawan/per periode di
  halaman periode payroll, status terkirim/gagal tercatat. Pesan hanya
  pemberitahuan ringkas + tautan slip yang membutuhkan login; nominal
  gaji tidak dikirim ke email/gateway pihak ketiga. WhatsApp memakai
  gateway Fonnte dan hanya aktif bila `FONNTE_TOKEN` terisi di `.env`
  (tanpa token tombol nonaktif). Nomor WhatsApp karyawan diisi di data
  karyawan (opsional; bila kosong memakai nomor telepon).

Setelah merge Fase 4, jalankan di mesin lokal:

```bash
git pull
php artisan migrate
```

Tidak ada seeder baru yang wajib dijalankan untuk Fase 4. Isi
`FONNTE_TOKEN` di `.env` hanya bila ingin mengaktifkan kirim slip via
WhatsApp.

## Kinerja dan Operasional (Fase 5)

- **Penilaian Kinerja/KPI**: HR membuat periode penilaian dan
  men-generate review untuk karyawan aktif; reviewer adalah atasan
  langsung (HR dapat mengganti). Skor task (selesai, tepat waktu,
  revisi) dan presensi (kehadiran, keterlambatan) dihitung otomatis
  dari data aplikasi dan ditampilkan transparan; lembur dan cuti
  tanpa bayar hanya informasi pendukung. Karyawan mengisi
  self-assessment, atasan menilai 4 aspek skala 1-5, skor akhir
  gabungan berbobot diatur di `config/performance.php` (bawaan task
  40%, presensi 20%, penilaian atasan 40%), lalu karyawan
  acknowledge hasil akhir. Rekap per departemen + ekspor CSV untuk HR.
- **Pengumuman**: HR membuat pengumuman untuk semua karyawan atau
  departemen tertentu, dapat dipin dan berjadwal tayang/kedaluwarsa,
  lampiran privat, tanda sudah dibaca per karyawan; pengumuman
  penting (pin/darurat) yang belum dibaca tampil di dashboard.
- **Dokumen SOP**: dokumen perusahaan berversi di disk privat; semua
  karyawan mengunduh versi aktif, unggah versi baru mengarsipkan
  versi lama (tetap dapat diunduh HR).
- **Inventaris Aset**: kode aset unik, peminjaman/pengembalian dengan
  kondisi barang, karyawan melihat aset pinjamannya, peringatan aset
  lewat tanggal kembali di dashboard HR, mutasi tercatat audit log.
- **Reimbursement**: klaim dengan bukti wajib, approval atasan lalu
  HR; HR memilih bayar via payroll sebagai komponen
  "Penggantian Biaya" di luar bruto kena pajak dan dasar BPJS
  (penggantian biaya perusahaan berbukti, bukan penghasilan), atau
  transfer terpisah. Batas nominal per klaim di
  `config/operations.php` (`REIMBURSEMENT_MAX_AMOUNT`).
- **Notifikasi**: lonceng di header dengan jumlah belum dibaca;
  pemicu tugas baru/review, keputusan persetujuan, pengumuman,
  slip tersedia, dan pengingat harian. Email hanya untuk notifikasi
  penting bila mailer terkonfigurasi (bukan log/array).
- **Pengingat harian**: perintah `php artisan reminders:daily`
  terjadwal pukul 07.00 (deadline task, kontrak/masa percobaan,
  aset lewat tanggal, persetujuan menunggu; dedupe per hari).
  Server produksi perlu satu cron Laravel:

  ```cron
  * * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1
  ```

- **Dashboard per peran**: HR melihat karyawan aktif, presensi hari
  ini, persetujuan menunggu, peringatan kontrak, aset bermasalah,
  total payroll periode terakhir; Manager ringkasan tim; karyawan
  task sendiri, saldo cuti, slip terakhir, pengumuman penting, dan
  aset pinjamannya. Gaji orang lain tidak tampil ke non-HR.

Setelah merge Fase 5, jalankan di mesin lokal:

```bash
git pull
php artisan migrate
```

Tidak ada seeder baru yang wajib; izin Fase 5 mengikuti bawaan
`config/permissions.php` dan dapat diubah HR di halaman Roles.

## Keamanan & Backup (Fase 6C)

- **2FA TOTP** (RFC 6238, tanpa package tambahan): setiap pengguna dapat
  mengaktifkannya dari menu **Keamanan** — masukkan secret manual atau URL
  `otpauth://` ke aplikasi authenticator, konfirmasi dengan kode 6 digit +
  password, lalu simpan 8 recovery codes sekali pakai yang hanya ditampilkan
  sekali. Login berikutnya meminta kode TOTP atau satu recovery code
  (tantangan dibatasi rate limit, sesi sementara maks. 10 menit). Secret dan
  hash recovery codes tersimpan terenkripsi. HR dapat mereset 2FA karyawan
  dari halaman detail karyawan (tercatat di audit log).
- **Wajib 2FA untuk HR**: aktifkan di Company Profile
  (`require_two_factor_for_hr`, bawaan mati). HR tanpa 2FA diarahkan ke
  halaman Keamanan untuk aktivasi; logout tetap bisa.
- **Riwayat login**: sukses/gagal/logout (termasuk email tak dikenal dan
  gagal 2FA) tercatat dengan IP dan user agent. Pengguna melihat riwayatnya
  di menu Keamanan, HR melihat semua di menu Keamanan → "Lihat Semua
  Pengguna". Lima kegagalan dalam 1 jam memunculkan banner peringatan.
- **Password baru/diubah** (register, reset, profil) minimal 10 karakter
  berisi huruf dan angka; password lama tidak dipaksa ganti. Mengganti atau
  mereset password memutus sesi perangkat lain.
- **Header keamanan** (nosniff, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: same-origin`, `Permissions-Policy`) terpasang di semua
  respons web. Di produksi belakang HTTPS atur `SESSION_SECURE_COOKIE=true`
  di `.env` (`SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` sudah bawaan).
- **Backup database**: `php artisan backup:database` berjalan otomatis
  harian pukul 02.00 lewat scheduler (pastikan cron `schedule:run` aktif),
  atau manual dari menu **Backup Database** (HR). Hasil gzip tersimpan di
  `storage/app/private/backups` (tidak bisa diakses publik) dan dirotasi
  menyisakan `BACKUP_RETENTION` berkas terbaru (bawaan 7). SQLite disalin
  berkasnya; MySQL/MariaDB memakai `mysqldump` (password lewat `MYSQL_PWD`,
  bukan argumen). Unduh/hapus backup tercatat di audit log.

### Pemulihan (Restore) Backup

Uji restore secara berkala di mesin terpisah; backup yang belum pernah
diuji restore belum tentu bisa dipakai. Simpan juga salinan backup di luar
server (mis. diunduh HR) agar tidak hilang bersama server.

SQLite (berkas `backup-*.sqlite.gz`):

```bash
php artisan down
gunzip -c storage/app/private/backups/backup-YYYYMMDD-HHMMSS-xxxxxx.sqlite.gz \
  > database/database.sqlite
php artisan up
```

MySQL/MariaDB (berkas `backup-*.sql.gz`; password diminta interaktif):

```bash
php artisan down
gunzip -c storage/app/private/backups/backup-YYYYMMDD-HHMMSS-xxxxxx.sql.gz \
  | mysql -h 127.0.0.1 -u nama_user -p nama_database
php artisan up
```

Setelah restore, periksa login dan data terakhir, lalu jalankan
`php artisan migrate` bila backup berasal dari versi aplikasi yang lebih lama.

Setelah merge Fase 6C, jalankan di mesin lokal:

```bash
git pull
php artisan migrate
```

## Deployment & Operasi (Fase 6D)

- **Docker**: `Dockerfile` multi-stage (build aset Node, vendor
  Composer tanpa paket dev, runtime php:8.3-fpm non-root dengan
  ekstensi pdo_mysql/mbstring/bcmath/intl/zip/gd/opcache dan
  `mysqldump` untuk backup) plus target `web` (nginx). Entrypoint
  menyiapkan storage, symlink, migrasi opsional via `RUN_MIGRATIONS`,
  dan cache konfigurasi/view. `docker-compose.yml` menjalankan
  `app`, `web` (nginx:alpine), `mysql:8` (volume + healthcheck, port
  tidak diterbitkan), `queue` worker, dan `scheduler`.
- **CI**: GitHub Actions `.github/workflows/tests.yml` menjalankan
  test pada push/PR dengan matriks PHP 8.2 & 8.3 (composer install,
  npm ci + build, SQLite).
- **Panduan produksi**: [DEPLOYMENT.md](DEPLOYMENT.md) — prasyarat
  Ubuntu, cara Docker Compose dan manual (nginx + HTTPS certbot),
  `.env` produksi, ganti password HR, queue worker
  supervisor/systemd, cron scheduler, backup + pemulihan, update
  aplikasi, dan checklist go-live perusahaan.
- **Health check**: `GET /health` publik menjawab JSON
  `{"status":"ok","database":"ok"}` (200) atau 503 bila database
  tidak terjangkau, tanpa data sensitif. Menu **Status Sistem** (HR)
  menampilkan versi PHP/Laravel, koneksi database, antrean menunggu/
  gagal, ruang disk storage, backup terakhir, dan jadwal otomatis
  berikutnya.
- **Ekspor CSV tambahan** (HR, tercatat audit log): data karyawan
  (tanpa gaji, tunjangan, nomor rekening, BPJS, NPWP), presensi per
  bulan, cuti per tahun, dan lembur per bulan — dari menu Status
  Sistem dan tombol Ekspor CSV di Employees; periode lain lewat
  parameter `?year=&month=`. Melengkapi ekspor payroll/BPJS/PPh 21/
  transfer bank (Fase 4) dan rekap kinerja (Fase 5).
- **PDF**: dokumen cetak (slip gaji, slip THR, bukti potong,
  paklaring) disimpan sebagai PDF lewat Ctrl+P → "Save as PDF" di
  browser; tidak ada generator PDF di server.

Setelah merge Fase 6D, jalankan di mesin lokal:

```bash
git pull
php artisan migrate
```

Tidak ada migrasi/seeder baru yang wajib; `.env.example` kini template
produksi, jadi `.env` lokal lama tidak perlu diubah.

## Data Uji Coba

Untuk mencoba semua menu dengan data fiktif (12 karyawan lintas
departemen beserta presensi, tugas, cuti, lembur, aset, pengumuman,
reimbursement, dan lowongan contoh), jalankan seeder demo secara manual:

```bash
php artisan db:seed --class=DemoDataSeeder
```

Seeder ini idempotent (aman dijalankan berulang, tidak menggandakan
data) dan sengaja tidak dipanggil `DatabaseSeeder`, jadi data demo
tidak masuk hanya karena `migrate --seed` biasa. **Jangan jalankan di
produksi.**

Akun contoh (password semua `password`, ganti bila dipakai bersama):

| Peran | Email |
|---|---|
| HR | `hr@cereaktive.test` |
| Manager IT | `andi.pratama@cereaktive.test` |
| Karyawan | `budi.santoso@cereaktive.test` |

Data demo berpenanda email `@cereaktive.test` dan nomor karyawan
`DEMO-*`. Menghapusnya:

```bash
php artisan demo:clear
```

Perintah itu meminta konfirmasi dan hanya menghapus data berpenanda
demo; bila data demo sudah masuk payroll, penghapusan ditolak agar
riwayat gaji tidak rusak.

## Catatan

- Akun pengguna harus terhubung ke data karyawan (`users.employee_id`)
  dengan role HR/Manager/Developer/Data Entry; akun tanpa karyawan/role
  ditolak dengan 403.
- Jam kerja, toleransi keterlambatan, dan hari kerja per minggu diatur di
  Company Profile; hari libur dicatat HR di menu Hari Libur.
- Lihat `SETUP.md` untuk ringkasan setup.
