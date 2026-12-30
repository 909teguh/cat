# Panduan Deployment & Operasional

Aplikasi **CAT Pindah Masuk ASN — BKPSDM Kota Padang**.

## 1. Kebutuhan server

- PHP 8.3 atau lebih baru (diuji pada PHP 8.4) dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`/`imagick` bila memakai gambar soal.
- MySQL 8.
- Web server + PHP-FPM (disarankan) atau server lain yang setara.
- Composer dan Node.js hanya diperlukan saat build/deploy.
- Cron/scheduler untuk `exams:auto-submit`.
- Tidak membutuhkan internet pada saat aplikasi berjalan.

## 2. Instalasi

```bash
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Buat database terpisah dari SIMPEG:

```sql
CREATE DATABASE cat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE cat_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Sesuaikan `.env`:

- `APP_URL` dengan alamat server di jaringan lokal.
- `APP_TIMEZONE=Asia/Jakarta`, `APP_LOCALE=id`.
- `DB_*` ke database `cat`.
- `SESSION_DRIVER=file` dan `CACHE_STORE=file` untuk satu server (disarankan untuk beban tinggi); gunakan Redis jika tersedia.
- Jangan pernah mengubah atau kehilangan `APP_KEY` setelah token/PIN tersimpan, karena keduanya terenkripsi dengan kunci tersebut.

Siapkan aplikasi:

```bash
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
npm ci
npm run build
php artisan filament:assets
php artisan optimize
```

`DatabaseSeeder` membuat akun contoh untuk pengembangan:

- Admin: `admin@cat.local` / `password`
- Pengawas: `pengawas@cat.local` / `password`

**Ganti kata sandi atau buat akun produksi melalui panel Admin, dan jangan menjalankan seeder contoh di produksi tanpa mengganti kredensial.**

Atur kepemilikan tulis untuk `storage/` dan `bootstrap/cache/`.

## 3. Aset offline

- Tailwind, Alpine, Livewire, dan aset peserta di-build oleh Vite ke `public/build`.
- Font Instrument Sans disimpan lokal di hasil build.
- Aset Filament disimpan lokal di `public/css/filament`, `public/js/filament`, dan `public/fonts/filament` melalui `php artisan filament:assets`.
- Jangan menambahkan CDN, font online, atau skrip eksternal.
- Setelah deploy, buka halaman peserta dan panel petugas dengan tab Network browser untuk memastikan tidak ada request ke domain internet. Jika server di balik reverse proxy, pastikan aset statis dilayani dari server lokal.

## 4. Scheduler

Autosubmit berjalan setiap menit:

```cron
* * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1
```

Uji manual:

```bash
php artisan exams:auto-submit
```

Di Windows, gunakan Task Scheduler dengan aksi yang menjalankan `php artisan schedule:run` setiap menit.

## 5. Konfigurasi yang dapat diubah

- `config/exam.php`:
  - panjang dan alfabet token (8 karakter, tanpa `0/O/1/I`),
  - panjang PIN (6 digit),
  - batas percobaan login,
  - batas tambahan waktu,
  - header dan blok tanda tangan berita acara (`berita_acara.signatures`).
- `exam_types.settings` di panel Admin: durasi/passing grade bawaan, kebijakan peserta terlambat, nilai salah/kosong, dan tampilan status lulus ke peserta.
- Setelah mengubah file konfigurasi di server, jalankan `php artisan config:clear` atau `php artisan optimize` kembali.

## 6. Backup dan restore

### Yang wajib dibackup

1. Database MySQL `cat`.
2. Folder `storage/app/public` (gambar soal dan salinan gambar snapshot ujian).
3. Folder `storage/app/private` bila ada.
4. File `.env` dan `APP_KEY` (simpan terpisah dan aman).
5. Opsional: `public/build`, aset Filament, dan kode aplikasi versi terpasang.

### Contoh backup (Linux)

```bash
mysqldump --single-transaction --routines --triggers -u root -p cat > backup/cat-$(date +%Y%m%d-%H%M).sql
tar -czf backup/storage-$(date +%Y%m%d-%H%M).tar.gz storage/app/public storage/app/private
cp .env backup/env-$(date +%Y%m%d-%H%M).backup
```

Jalankan backup secara berkala (misalnya harian atau sebelum sesi ujian) dan simpan di lokasi berbeda dari server aplikasi.

### Restore

1. Hentikan sementara akses peserta/panel atau aktifkan maintenance mode: `php artisan down`.
2. Restore database:

   ```bash
   mysql -u root -p cat < backup/cat-YYYYMMDD-HHMM.sql
   ```

3. Ekstrak kembali arsip `storage` ke direktori aplikasi.
4. Pastikan `.env` dan `APP_KEY` sama dengan saat backup dibuat.
5. Jalankan:

   ```bash
   php artisan migrate --force
   php artisan optimize:clear
   php artisan optimize
   php artisan storage:link
   ```

6. Aktifkan kembali: `php artisan up`.
7. Verifikasi login petugas, login peserta, kartu peserta (token dapat didekripsi), dan halaman hasil.

### Uji restore

Lakukan uji restore ke database terpisah secara berkala. Backup tidak dianggap sah sampai pernah berhasil direstore dan aplikasi dapat membaca token/PIN.

## 7. Pengujian

```bash
php artisan test --compact
node --test tests/js/exam-app.test.mjs
vendor/bin/pint --format agent
vendor/bin/phpstan analyse --memory-limit=1G
```

Test suite menggunakan database MySQL `cat_testing` (lihat `phpunit.xml`). Pastikan database tersebut ada dan dapat diakses.

## 8. Uji beban 100 peserta

Persiapan data uji (membuat 100 peserta, satu sesi aktif, paket 20 soal per peserta, dan manifest di `storage/app/load-test-manifest.json`):

```bash
php artisan db:seed --class=LoadTestSeeder
```

Jalankan k6 (contoh dengan beberapa worker server lokal pada port 8011–8026):

```bash
k6 run tests/Load/exam-load-test.js
```

Variabel lingkungan yang didukung:

- `BASE_URL` (default `http://cat.test`)
- `PORTS` (daftar port worker, dipisahkan koma; setiap VU diarahkan ke satu worker)
- `VUS` (default 100)
- `THINK_MIN` / `THINK_MAX` (jeda antarjawaban per VU, default 0,6–1,0 detik)
- `MANIFEST` (path manifest)

Ambang kelulusan skrip: p95 simpan jawaban < 1 detik, p95 submit < 2 detik, error HTTP < 1%, dan result tersedia setelah submit.

Catatan hasil pengujian di lingkungan pengembangan Windows (16 worker PHP, session/cache file, 100 VU, 20 jawaban per peserta):

- 100/100 peserta login, mengerjakan, dan submit.
- 2.000/2.000 jawaban tersimpan pada database.
- p95 simpan jawaban sekitar 0,62 detik; 99,75% jawaban selesai di bawah 1 detik.
- p95 submit sekitar 0,81 detik.
- Dashboard live score dihitung server setiap 5 detik; skor bergerak dari 0 → 39 → 155 → 267 → 388 seiring jawaban masuk dan seluruh 100 peserta tercatat selesai.
- Semua peserta melihat skor pada halaman hasil segera setelah submit.

Angka aktual dapat berbeda tergantung CPU, disk, konfigurasi PHP-FPM, dan MySQL. Untuk produksi, gunakan PHP-FPM secukupnya (misalnya 16–32 worker) dan pastikan MySQL tidak menjadi bottleneck fsync.

## 9. Catatan operasional

- Ujian berjalan penuh di jaringan lokal; tidak ada panggilan ke layanan luar.
- Token dan PIN sesi dienkripsi di database. Kartu peserta memuat token; jangan mencetak/membagikan kartu secara terbuka.
- Perangkat peserta terkunci sejak login pertama sampai pengawas melakukan reset perangkat.
- Jawaban peserta dikirim ulang dari antrean browser bila koneksi sempat putus; server menolak revisi lama dan jawaban setelah batas waktu.
- Autosubmit tetap berjalan melalui scheduler meskipun browser peserta ditutup.
- Log aktivitas peserta dan petugas tersedia di panel.
