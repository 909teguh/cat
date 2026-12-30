# Panduan Pengembangan Aplikasi Ujian Pindah Masuk ASN

BKPSDM Kota Padang · Draf 1 · 28 Desember 2026

## 1. Instruksi untuk AI pengembang

- Dokumen ini adalah acuan utama. Jika ada hal yang tidak diatur atau saling bertentangan, tanyakan dulu, jangan menebak.
- Kerjakan per tahap (bagian 11). Selesaikan dan uji satu tahap sebelum lanjut.
- Utamakan desain berbasis konfigurasi. Jangan menulis percabangan khusus untuk ujian pindah masuk.
- Gunakan Bahasa Indonesia untuk seluruh antarmuka. Nama kelas dan kode memakai bahasa Inggris.
- Setiap aturan bisnis di bagian 6 wajib memiliki test otomatis.
- Butir bertanda **\[ASUMSI\]** belum diputuskan pemilik proyek. Buat mudah diubah.

## 2. Konteks dan ruang lingkup

Aplikasi ujian berbasis komputer untuk seleksi ASN daerah lain yang ingin pindah ke Pemerintah Kota Padang. Peserta belum ada di database mana pun, sehingga didaftarkan lewat impor Excel. Ujian berlangsung di ruang CAT milik instansi, 25–50 peserta per sesi. Ke depan aplikasi bisa dipakai untuk jenis ujian lain.

Tidak termasuk versi 1: pendaftaran mandiri, unggah berkas, soal esai, pengawasan kamera, integrasi SIMPEG atau SIASN, dan ujian jarak jauh.

Pembatasan jaringan diputuskan saat deployment. Aplikasi tetap harus bisa berjalan di jaringan lokal tanpa internet: semua aset disimpan lokal, tanpa CDN.

## 3. Teknologi

- Laravel 13, PHP 8.3 atau lebih baru
- Livewire 4 dan Alpine.js untuk halaman ujian
- Filament 5 untuk panel admin dan pengawas
- Tailwind CSS
- MySQL 8 **\[ASUMSI\]**
- Pustaka baca-tulis XLSX yang kompatibel, misalnya OpenSpout
- Pest untuk pengujian
- Proyek dan database terpisah dari SIMPEG

## 4. Peran pengguna

| Peran | Hak akses |
| --- | --- |
| Admin | Kelola pengguna, jenis ujian, bank soal, jadwal, peserta, hasil |
| Pengawas | Lihat status sesi, tampilkan PIN, reset perangkat, tambah waktu |
| Peserta | Login dan mengerjakan ujiannya sendiri |

Admin dan pengawas memakai tabel `users`. Peserta memakai tabel dan guard autentikasi terpisah.

## 5. Fitur

### 5.1 Peserta

- Impor Excel dengan kolom **NIP** dan **Nama**, disertai template unduhan.
- NIP disimpan sebagai string 18 digit angka. Kolom NIP pada template berformat teks. Tolak sel numerik karena presisinya sudah rusak.
- Pratinjau sebelum disimpan: baris valid, baris gagal beserta alasannya, dan duplikat.
- NIP yang sudah ada tidak dibuat ulang. Perubahan nama ditampilkan untuk dikonfirmasi.

### 5.2 Bank soal

- Admin mendefinisikan kategori. Satu kategori memiliki banyak soal, satu soal memiliki satu kategori.
- Soal pilihan ganda dengan satu jawaban benar, opsi A–E, gambar opsional **\[ASUMSI\]**.
- Tingkat kesulitan: mudah, sedang, sulit **\[ASUMSI\]**.
- Entri manual dan impor Excel dengan kolom: `kategori`, `tingkat`, `pertanyaan`, `opsi_a` sampai `opsi_e`, `kunci`. Impor juga memakai pratinjau dan validasi.
- Soal yang pernah dipakai tidak dihapus permanen, hanya dinonaktifkan.

### 5.3 Ujian dan sesi

- **Jenis ujian**: nama dan pengaturan bawaan.
- **Ujian**: durasi, passing grade, komposisi soal.
- **Komposisi**: kategori, tingkat (opsional), jumlah soal, bobot per soal.
- **Sesi**: jadwal buka dan tutup, PIN, daftar peserta.
- Cetak kartu peserta berisi nama, NIP, token, dan jadwal.

### 5.4 Pengawasan dan hasil

- Dashboard sesi: belum login, sedang mengerjakan, selesai, jumlah soal terjawab, sisa waktu, dan live score (skor sementara) tiap peserta. Skor dihitung di server, diperbarui tiap 5 detik dengan wire:poll, dan hanya terlihat oleh pengawas dan admin.
- Aksi pengawas: reset perangkat, tambah waktu dengan alasan wajib.
- Hasil: skor total dan per kategori, status lulus, urutan peringkat, ekspor Excel, dan berita acara PDF.

## 6. Aturan bisnis

1. Login peserta memerlukan NIP, token unik per peserta per sesi, dan PIN sesi. Batasi percobaan login.
2. Login hanya diterima di antara jadwal buka dan tutup sesi.
3. Satu peserta hanya aktif di satu perangkat sampai direset pengawas.
4. Saat ujian dimulai, sistem memilih soal secara acak dari bank sesuai komposisi, mengacak urutan soal dan opsi, lalu menyimpan salinannya. Refresh atau login ulang tidak mengubah paket.
5. Sesi tidak bisa diaktifkan jika stok soal aktif tidak memenuhi komposisi.
6. Batas waktu = waktu mulai + durasi + tambahan waktu, dihitung di server. Peserta terlambat tetap mendapat durasi penuh **\[ASUMSI\]**.
7. Jawaban disimpan setiap kali dipilih. Server menolak jawaban setelah batas waktu atau setelah submit.
8. Saat waktu habis, ujian disubmit otomatis oleh scheduler, meskipun browser sudah tertutup.
9. Submit bersifat idempoten.
10. Skor = jumlah bobot jawaban benar. Salah atau kosong bernilai 0 **\[ASUMSI\]**. Lulus jika skor total mencapai passing grade **\[ASUMSI\]**.
11. Koreksi pada bank soal tidak mengubah paket atau hasil yang sudah ada.

## 7. Model data

| Tabel | Kolom utama |
| --- | --- |
| `users` | name, email, password, role |
| `participants` | nip (unik), name |
| `exam_types` | name, settings (JSON) |
| `categories` | name |
| `questions` | category\_id, difficulty, body, image\_path, is\_active |
| `question_options` | question\_id, body, is\_correct |
| `exams` | exam\_type\_id, name, duration\_minutes, passing\_grade |
| `exam_compositions` | exam\_id, category\_id, difficulty, question\_count, weight |
| `exam_sessions` | exam\_id, name, opens\_at, closes\_at, pin, status |
| `enrollments` | exam\_session\_id, participant\_id, token (terenkripsi), device\_id, started\_at, extra\_minutes, submitted\_at, score, status |
| `enrollment_questions` | enrollment\_id, question\_id, position, snapshot (JSON), selected\_option\_id, is\_flagged, revision, answered\_at |
| `activity_logs` | enrollment\_id, user\_id, event, meta (JSON), created\_at |

Batasan unik: (`exam_session_id`, `participant_id`) dan (`enrollment_id`, `question_id`).

## 8. Keamanan

- Kunci jawaban, bobot, dan penanda benar tidak boleh ada di HTML, properti publik Livewire, atau respons ke browser.
- ID milik peserta diambil dari sesi login di server, bukan dari input browser. Skor sementara tidak boleh terkirim ke browser peserta sebelum submit.
- Token dibuat acak, 6–8 karakter, tanpa karakter yang membingungkan seperti 0/O dan 1/I.
- Soal yang berisi teks berformat harus disanitasi.
- Catat login, mulai, ubah jawaban, pindah tab, reset, tambah waktu, dan submit.

## 9. Pengalaman pengguna

Alur peserta: login → konfirmasi data diri → tata tertib dan simulasi singkat → mulai → kerjakan → tinjau → submit → lihat nilai.

- Satu soal per layar, tombol sebelumnya, berikutnya, dan ragu-ragu.
- Grid nomor dengan status terjawab, ragu-ragu, dan kosong. Status dibedakan dengan warna dan ikon.
- Timer selalu terlihat, dengan peringatan pada 10 dan 1 menit terakhir.
- Indikator simpan: menyimpan, tersimpan, atau gagal.
- Jika koneksi putus, jawaban diantrekan di browser lalu dikirim ulang. Gunakan `revision` agar jawaban lama tidak menimpa yang baru.
- Konfirmasi submit menampilkan jumlah soal kosong dan ragu-ragu. Setelah submit (termasuk autosubmit), peserta langsung melihat skor total dan skor per kategori miliknya sendiri, tanpa kunci jawaban. Status lulus tidak ditampilkan \[ASUMSI\].
- Bisa dipakai penuh dengan mouse. Ukuran teks dapat diperbesar.

## 10. Kebutuhan non-fungsional

- Mampu melayani 100 peserta serentak (dua kali kapasitas ruangan).
- Simpan jawaban selesai dalam waktu kurang dari 1 detik pada jaringan lokal.
- Perpindahan soal tidak memuat ulang halaman.
- Zona waktu Asia/Jakarta.
- Tersedia prosedur backup dan restore database.

## 11. Tahapan pengerjaan

1. Fondasi: proyek, autentikasi dua guard, peran, migrasi, seeder contoh.
2. Bank soal: kategori, soal, impor.
3. Peserta, ujian, komposisi, sesi, kartu peserta.
4. Mesin ujian: pembuatan paket, pengerjaan, timer, autosubmit, penilaian.
5. Dashboard pengawas, live score, dan log.
6. Hasil, ekspor, berita acara.
7. Uji beban, pengujian akhir, panduan deployment.

## 12. Kriteria diterima

- Impor 50 peserta berhasil dan NIP tidak berubah satu digit pun.
- Dua peserta menerima paket acak yang sesuai komposisi.
- Refresh, mati listrik komputer, atau pindah komputer setelah direset tidak menghilangkan jawaban yang sudah tersimpan.
- Jawaban yang dikirim setelah batas waktu ditolak.
- Kunci jawaban tidak ditemukan di lalu lintas jaringan peserta.
- Simulasi 100 peserta serentak berjalan tanpa jawaban hilang, dengan dashboard live score terbuka. Live score berubah dalam 5 detik setelah jawaban tersimpan, dan peserta melihat nilainya segera setelah submit.
