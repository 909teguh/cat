# Catatan Progress — CAT Pindah Masuk ASN

Terakhir diperbarui: 28 Desember 2026

Dokumen ini adalah titik lanjut (handoff) agar pekerjaan bisa diteruskan esok hari tanpa mengulang analisis. Acuan utama tetap `storage/CAT_guideline.md`; rencana dan default yang disetujui pengguna tercatat di riwayat sesi.

---

## 1. Ringkasan status

Seluruh 7 tahap dalam guideline sudah diimplementasikan dan diuji otomatis:

1. Fondasi: dua guard, peran, Filament 5, migrasi, factory, seeder.
2. Bank soal: kategori, soal, opsi, sanitasi HTML, impor Excel + pratinjau, template.
3. Peserta, ujian, komposisi, sesi, kartu peserta, impor peserta, peserta sesi.
4. Mesin ujian: login peserta, onboarding, paket acak + snapshot, timer, jawaban offline + revision, autosubmit scheduler, penilaian, halaman hasil.
5. Dashboard pengawas: `wire:poll.5s`, live score server, reset perangkat, tambah waktu ber-alasan, log aktivitas.
6. Hasil: peringkat, skor per kategori, ekspor Excel, berita acara PDF.
7. Uji beban 100 peserta, uji JS antrean offline, dokumentasi deployment + backup/restore.

Pemeriksaan akhir yang sudah lulus:

- `php artisan test --compact`: **98 test, 76 lulus, 22 dilewati (test bawaan starter kit untuk fitur yang memang dinonaktifkan), 430 assertion**.
- `node --test tests/js/exam-app.test.mjs`: **6/6 lulus**.
- `vendor/bin/phpstan analyse --memory-limit=1G`: **0 error**.
- `vendor/bin/pint --format agent`: sudah dijalankan.
- `npm run build`: sukses (aset lokal, tanpa CDN).
- Uji beban k6 100 VU: **100/100 peserta login, mengerjakan, dan submit; 2.000/2.000 jawaban tersimpan di database**.

---

## 2. Kondisi lingkungan lokal saat ini

- Proyek: `C:\Users\HP\Herd\cat` (belum berupa repo git).
- Database MySQL lokal:
  - `cat` — data pengembangan.
  - `cat_testing` — dipakai test suite (`phpunit.xml` sudah diarahkan ke MySQL, bukan SQLite).
- `.env` lokal saat ini memakai `SESSION_DRIVER=file` dan `CACHE_STORE=file` (hasil optimasi uji beban; boleh dipertahankan untuk single server).
- Config/route/view cache sudah dibersihkan (`php artisan optimize:clear`), jadi perubahan kode langsung berlaku.
- Database `cat` saat ini berisi data contoh dari `DatabaseSeeder` **plus** data uji beban (`Sesi Uji Beban 100`, 100 peserta). Untuk kembali ke data contoh bersih:

  ```bash
  php artisan migrate:fresh --seed
  ```

- Artefak uji beban ada di `storage/app/load-test-manifest.json`, `storage/app/load-test-summary.json`, dan `storage/app/load-test-dashboard-log.jsonl`.
- Tidak ada server uji (`artisan serve`/k6) yang masih berjalan.
- Akun contoh dari seeder (hanya untuk lokal, wajib diganti di produksi):
  - Admin: `admin@cat.local` / `password`
  - Pengawas: `pengawas@cat.local` / `password`
  - Peserta contoh: lihat token di menu **Peserta Sesi & Kartu** atau file manifest.

---

## 3. Keputusan yang sudah diterapkan

- Dua guard: `web` untuk `users` (Admin/Pengawas) dan `participant` untuk `participants`.
- Satu panel Filament `/admin` untuk Admin dan Pengawas; menu dibatasi lewat policy dan `canAccess()`.
- Registrasi publik, passkey, 2FA, dan reset password bawaan starter kit dinonaktifkan. Route `/dashboard` dan `/settings` bawaan tetap dipertahankan hanya agar test starter kit tetap lulus dan tidak ditautkan dari panel.
- Halaman `/` adalah landing sederhana dengan tombol **Masuk Peserta** dan **Panel Petugas**.
- Login peserta: NIP + token + PIN sesi, dibatasi 5 percobaan/60 detik per NIP+IP, dan mengikat perangkat sejak login pertama. Tersedia route POST `/peserta/login` sebagai fallback non-Livewire (dipakai juga oleh skrip uji beban) dengan alur yang sama.
- Token 8 karakter tanpa `0/O/1/I`; PIN 6 digit; keduanya terenkripsi; lookup token memakai `token_hash` HMAC. Kolom pendukung tambahan: `enrollments.deadline_at`, `exam_snapshot`, `category_scores`, `passed`.
- Default [ASUMSI] yang disetujui:
  - MySQL 8.
  - Gambar soal berupa unggahan terpisah, opsional; snapshot menyalin gambar agar koreksi bank soal tidak mengubah paket lama.
  - Tingkat: mudah, sedang, sulit.
  - Peserta terlambat tetap mendapat durasi penuh; jadwal tutup sesi hanya menutup login dan mulai.
  - Salah/kosong bernilai 0; skor = jumlah bobot mentah; lulus jika skor >= passing grade.
  - Status lulus tidak ditampilkan ke peserta secara default (dapat diubah lewat `exam_types.settings`).
- Peringkat per sesi + rekap gabungan per ujian; tie-break: skor tertinggi, waktu submit paling awal, lalu NIP terkecil.
- Penguncian perangkat sejak login pertama; dashboard membedakan “Belum login”, “Sudah login, belum mulai”, “Sedang mengerjakan”, “Selesai”.
- Simulasi singkat: satu soal contoh tidak dinilai, wajib diselesaikan sebelum mulai.
- Impor soal: kategori tidak dikenal ditolak; duplikat (kategori + teks ternormalisasi) ditandai dan dilewati.
- Berita acara memakai konfigurasi di `config/exam.php` (`berita_acara`); nama penandatangan masih kosong dan perlu diisi sebelum produksi.

---

## 4. Lokasi kode penting

### Backend mesin ujian (`app/Services/Exam/`)

- `ParticipantLoginFlow.php`, `ParticipantLoginService.php`, `DeviceIdentity.php`, `CurrentEnrollment.php`
- `QuestionPool.php`, `QuestionAllocator.php` (alokasi soal tanpa duplikat, termasuk komposisi tumpang tindih)
- `SessionActivator.php`, `ExamStarter.php` (paket acak + snapshot), `DeadlineCalculator.php`
- `AnswerRecorder.php` (jawaban + revision + flag), `ExamSubmitter.php`, `ScoreCalculator.php`
- `TimeExtender.php`, `DeviceResetter.php`, `ActivityLogger.php`
- `SessionDashboard.php`, `ExamResultService.php`, `ResultExportService.php`
- `app/Console/Commands/AutoSubmitExpiredEnrollments.php` + jadwal di `routes/console.php`

### Impor/ekspor

- `app/Services/Import/ParticipantImportService.php`
- `app/Services/Import/QuestionImportService.php`
- `app/Services/Import/XlsxReader.php`
- `app/Http/Controllers/DownloadController.php` (template, hasil Excel, berita acara PDF, kartu PDF)
- Template PDF: `resources/views/pdf/berita-acara.blade.php`, `resources/views/pdf/participant-cards.blade.php`

### Peserta (Livewire 4 + Alpine)

- `routes/web.php` — semua route `/peserta/*`
- `app/Http/Middleware/EnsureParticipantEnrollment.php`
- `app/Livewire/Participant/Login.php`, `Onboarding.php`, `ExamRoom.php`, `Result.php`
- `resources/views/livewire/participant/*.blade.php`
- `resources/views/layouts/participant.blade.php`
- `resources/js/exam-app.js` — timer, antrean offline `localStorage`, revision, indikator simpan, grid, modal tinjau/submit, log pindah tab, perbesar teks
- `resources/js/app.js` — registrasi `examApp` ke Alpine
- `resources/css/app.css` — gaya halaman ujian
- `app/Http/Controllers/Participant/ExamAnswerController.php`, `ExamAttemptController.php`, `ParticipantAuthController.php`
- `app/Services/Exam/ExamPayloadBuilder.php` — payload aman peserta (tanpa kunci/bobot/skor)

### Panel Filament (`/admin`)

- Resource: `app/Filament/Resources/{Users,ExamTypes,Categories,Questions,Exams,ExamSessions,Participants,Enrollments,ActivityLogs}`
- Halaman khusus:
  - `app/Filament/Pages/ParticipantImport.php` — unggah, pratinjau, konfirmasi impor peserta
  - `app/Filament/Pages/QuestionImport.php` — unggah, pratinjau, konfirmasi impor soal
  - `app/Filament/Pages/SessionMonitor.php` — dashboard sesi, live score 5 detik, reset perangkat, tambah waktu
  - `app/Filament/Pages/SessionParticipants.php` — tambah peserta massal ke sesi, daftar token, cetak kartu
  - `app/Filament/Pages/ExamResults.php` — hasil per sesi/rekap ujian, tautan ekspor & berita acara
- Policy: `app/Policies/*`
- `app/Providers/Filament/AdminPanelProvider.php`

### Data

- Migrasi: `database/migrations/2026_12_28_*`
- Model: `app/Models/*`
- Enum: `app/Enums/*`
- Factory: `database/factories/*`
- Seeder: `DatabaseSeeder` (contoh), `LoadTestSeeder` (100 peserta uji beban)
- Konfigurasi domain: `config/exam.php`

---

## 5. Cakupan test

- `tests/Feature/Exam/ExamEngineTest.php` — aturan 4, 5, 6, 7, 9, 10, 11.
- `tests/Feature/Exam/ParticipantLoginTest.php` — aturan 1, 2, 3 dan enkripsi token/PIN.
- `tests/Feature/Exam/AutoSubmitTest.php` — aturan 8 dan idempotensi.
- `tests/Feature/Participant/ParticipantPortalTest.php` — login Livewire + throttle, onboarding, payload aman, endpoint jawaban/flag/status/submit, halaman hasil.
- `tests/Feature/Admin/MonitoringAndResultsTest.php` — dashboard, aksi pengawas, peringkat, rekap lintas sesi, ekspor Excel aman-formula, PDF, peserta sesi.
- `tests/Feature/Admin/FilamentFormsTest.php` — create soal/ujian/sesi/enrollment/user lewat form Filament.
- `tests/Feature/Import/ParticipantImportTest.php` & `QuestionImportTest.php` — impor, NIP 50 peserta, sel numerik ditolak, duplikat, konfirmasi ganti nama, template, sanitasi.
- `tests/Feature/AdminPanelAccessTest.php` — otorisasi panel dan render semua halaman admin.
- `tests/js/exam-app.test.mjs` — antrean offline, koalesensi revisi, respons stale, respons lama vs pilihan baru, kegagalan jaringan, auto-submit saat deadline.
- Test bawaan starter kit tetap dipertahankan; 22 di antaranya dilewati karena fitur Fortify terkait memang dinonaktifkan.

---

## 6. Hasil uji beban

Skrip: `tests/Load/exam-load-test.js`. Panduan lengkap ada di `DEPLOYMENT.md` bagian 8.

Hasil akhir (100 VU, 16 worker `artisan serve`, session/cache file, 20 soal per peserta, jeda jawaban 0,6–1,0 detik):

- 2.600 request HTTP, 0 gagal.
- 100/100 peserta submit dan melihat halaman hasil dengan skor.
- 2.000/2.000 jawaban tersimpan (diverifikasi langsung ke database).
- p95 simpan jawaban: **615,64 ms** (ambang < 1.000 ms); median 169 ms; 1.994/2.000 jawaban selesai < 1 detik (6 jawaban tertunda > 1 detik, maksimum 1,38 detik, tetapi semuanya tetap diterima server).
- p95 submit: **808,46 ms** (ambang < 2.000 ms).
- Pemantauan dashboard setiap 5 detik menunjukkan live score bergerak 0 → 39 → 155 → 267 → 388 seiring jawaban diterima; perhitungan dashboard 96–1.081 ms pada puncak beban.
- Catatan: skrip uji beban dijalankan dengan beberapa worker lokal untuk mensimulasikan PHP-FPM; bukan benchmark PHP-FPM produksi. Untuk produksi, gunakan PHP-FPM secukupnya dan session/cache file atau Redis.

---

## 7. Yang belum / opsional untuk dilanjutkan

Tidak ada fitur wajib guideline yang belum dibuat. Hal yang belum dilakukan atau perlu dipoles:

1. **Uji browser end-to-end nyata (Playwright/Chrome)** untuk klik-klik UI peserta, putus-sambung jaringan nyata via DevTools, dan pengecekan visual. Saat ini:
   - logika antrean offline diuji dengan Node + mock `fetch`/`localStorage`,
   - endpoint & Livewire diuji dengan Pest,
   - alur HTTP lengkap diuji dengan k6.
2. **Pengecekan visual manual** halaman peserta dan dashboard Filament di browser (CSS kustom halaman ujian sudah di-build, tetapi belum ditinjau tampilannya secara visual).
3. **Uji dashboard live score dengan browser sungguhan terbuka** saat beban berjalan; pada uji beban, dashboard dipantau lewat service `SessionDashboard` setiap 5 detik, sedangkan halaman `wire:poll.5s` diuji terpisah.
4. **Isi nama/NIP penandatangan berita acara** di `config/exam.php` bagian `berita_acara.signatures` (default masih garis titik-titik).
5. **Ganti akun contoh** dan jangan jalankan `DatabaseSeeder` di produksi tanpa mengganti kata sandi.
6. **Hapus/rapikan data uji beban** di database lokal dengan `php artisan migrate:fresh --seed` bila ingin mulai bersih.
7. Opsional: inisialisasi git dan commit pertama; saat ini workspace bukan repo git sehingga belum ada riwayat perubahan.

---

## 8. Cara melanjutkan besok

1. Buka folder proyek `C:\Users\HP\Herd\cat`.
2. Pastikan MySQL lokal berjalan; database `cat` dan `cat_testing` sudah ada.
3. Jika pernah mengubah `.env`/config dan perilaku terasa aneh:

   ```bash
   php artisan optimize:clear
   ```

4. Jalankan aplikasi:

   ```bash
   composer run dev
   ```

   atau dua terminal: `php artisan serve` dan `npm run dev` (jika perlu ubah tampilan). Untuk sekadar mencoba: `php artisan serve`, lalu buka `http://127.0.0.1:8000`.

5. Verifikasi cepat:

   ```bash
   php artisan test --compact
   node --test tests/js/exam-app.test.mjs
   vendor/bin/phpstan analyse --memory-limit=1G
   vendor/bin/pint --format agent
   ```

6. Untuk uji beban ulang, ikuti `DEPLOYMENT.md` bagian 8 (perlu k6; binary sementara sebelumnya ada di `C:\Users\HP\AppData\Local\Temp\opencode\k6\...` dan bisa diunduh ulang bila sudah terhapus).

Jika melanjutkan ke uji browser E2E, langkah pertama yang disarankan: tambahkan Playwright sebagai dev dependency, buat skrip untuk alur login → onboarding → jawab → putus koneksi → sambung → submit, lalu periksa payload jaringan tidak memuat kunci jawaban/skor sementara.
