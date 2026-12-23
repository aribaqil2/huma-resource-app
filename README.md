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

## Catatan

- Akun pengguna harus terhubung ke data karyawan (`users.employee_id`)
  dengan role HR/Manager/Developer/Data Entry; akun tanpa karyawan/role
  ditolak dengan 403.
- Jam kerja, toleransi keterlambatan, dan hari kerja per minggu diatur di
  Company Profile; hari libur dicatat HR di menu Hari Libur.
- Lihat `SETUP.md` untuk ringkasan setup.
