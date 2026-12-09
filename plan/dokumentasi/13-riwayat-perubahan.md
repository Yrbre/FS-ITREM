# 13. Riwayat Perubahan

Mencatat riwayat milestone ITREM, keputusan penting, dan item yang masih terbuka.

[← Kembali ke daftar isi](README.md)

## 1. Riwayat dokumen

| Versi | Tanggal | Perubahan | Penyusun |
|---|---|---|---|
| 1.0 | 1 Desember 2026 | Dokumentasi sistem pertama, diturunkan dari kode commit `599d3f3` | Tim IT |

## 2. Riwayat commit

Sumber: `git log` branch `dev`.

| Tanggal | Commit | Pesan | Milestone |
|---|---|---|---|
| 26 Nov 2026 | `47f6b33`, `a02192b` | Initial commit, Update README.md | – |
| 26 Nov 2026 | `6cbfe47` | Laravel 12 | Kerangka proyek |
| 27 Nov 2026 | `5e41d75` | All Feature Remainder | M1–M6 (MVP) |
| 27 Nov 2026 | `5b332e2` | Remove: Biaya, Lokasi, No Referensi | Revisi MVP |
| 30 Nov 2026 | `29b1418` | WA Service | M8 |
| 30 Nov 2026 | `253b92c` | Implement Try Catch | Penanganan error controller |
| 30 Nov 2026 | `ed48c5d` | Limit Whatsapp Sender 5 per Minute | M9 |
| 1 Des 2026 | `2665a01` | Feat: Export, Upload File, Panduan | M10–M13 |
| 1 Des 2026 | `599d3f3` | Login With BAUSEC | M14 |

Tanggal milestone diambil dari commit yang memuatnya; beberapa milestone digabung dalam satu commit.

## 3. Ringkasan milestone

| Milestone | Tanggal | Perubahan utama |
|---|---|---|
| M1 Fondasi | 27 Nov 2026 | Inertia + React + TypeScript, migration, enum, model, seeder, tabel `settings`, login lokal (diganti M14), Gate `admin`/`manage-items`, layout |
| M2 Master Data | 27 Nov 2026 | CRUD Kategori, Vendor, Departemen, Lokasi (dihapus kemudian), User |
| M3 Item & Jadwal | 27 Nov 2026 | CRUD item, jadwal H-n, perhitungan status, In Progress, Stop, Aktifkan kembali, filter |
| M4 Engine Reminder | 27 Nov 2026 | `reminders:check`, job `SendWhatsAppReminder`, queue `whatsapp`, catch-up, interval overdue, Settings Umum, pesan uji, kirim ulang |
| M5 Pembayaran | 27 Nov 2026 | Bayar & Perpanjang, riwayat, halaman Pembayaran, edit/hapus Admin |
| M6 Dashboard | 27 Nov 2026 | KPI, upcoming, board, focus, kalender, badge antrean |
| Revisi | 27 Nov 2026 | Hapus biaya item, jumlah bayar, lokasi, kontak vendor, nomor referensi item; timeout WhatsApp tidak di-retry |
| M7 Fase 1.1 | Tidak dikerjakan sebagai paket | Lampiran pembayaran digantikan M11, export digantikan M12. Audit trail, laporan, dan import Excel belum dibangun |
| M8 Kesehatan WhatsApp | 30 Nov 2026 | `whatsapp:health` tiap 5 menit, email peringatan + pengingat 6 jam, cek/restart session, email uji |
| Try/catch | 30 Nov 2026 | `Controller::reportError`, semua action dibungkus try/catch, log tanpa isi request |
| M9 Batas pengiriman | 30 Nov 2026 | Rate limit merata `WHATSAPP_PER_MINUTE` (default 5), worker tanpa `--stop-when-empty` |
| M10 Profil & Master Data | 1 Des 2026 | Halaman Profil; Master Data pindah ke menu `/master` dan terbuka untuk semua role |
| M11 Bukti bayar | 1 Des 2026 | Tabel `attachments`, upload PDF/JPG, disk `local`/`invoice_share`, backup 30 hari, `attachments:purge` |
| M12 Export Excel | 1 Des 2026 | Export Items dan Pembayaran (`maatwebsite/excel` 4.x), batas 10.000 baris |
| M13 Panduan | 1 Des 2026 | Panduan per role dari Markdown, halaman `/panduan`, PDF dompdf dengan cache |
| M14 Login Bausec | 1 Des 2026 | Login NIK + password ke Bausec, sinkron user lokal, kolom `users.nik`, hapus ganti password lokal, tambah user, dan reset password |
| M15 Keamanan login | 2 Des 2026 | Login hanya mencocokkan NIK (tutup celah pengambilalihan akun lewat email), satu pesan penolakan, perbaikan `SeederTest` |

## 4. Keputusan penting

| Tanggal | Keputusan | Sumber |
|---|---|---|
| – | Frontend memakai TypeScript | `plan/m0-ringkasan.md` K9 |
| – | Board dashboard memakai status item; tanpa prioritas dan progress bar | K2 |
| – | In Progress tetap In Progress setelah expired; KPI overdue dihitung dari tanggal | K3 |
| – | Due Soon dimulai sejak jadwal reminder pertama (H-n terbesar) | K6 |
| 27 Nov 2026 | Tidak ada nominal uang; lokasi dan kontak vendor dihapus | Revisi M0 |
| 27 Nov 2026 | Email hanya untuk peringatan WhatsApp terputus, bukan pengganti reminder | M8 |
| – | Maks 5 pesan per menit, merata | M9 |
| – | Master Data dapat dikelola semua role | M10 |
| – | Bukti bayar: PDF/JPG maks 5 MB, banyak file, semua role, backup 30 hari | M11 U1–U4, A1–A3 |
| – | Satu panduan per role; lampiran teknis hanya untuk Admin; PDF hanya setelah login | M13 D1–D3 |
| – | Login hanya lewat Bausec, tanpa login lokal cadangan | M14 F3 |
| – | `IT-admin` → admin, `Manager` → manager, lainnya → staff | M14 F2 |
| – | User terhapus di ITREM ditolak login | M14 F4 |
| – | Nama dan email ditimpa Bausec setiap login; No. HP dan departemen milik ITREM | M14 F6 |
| – | ~~User lama dicocokkan lewat email~~ → diganti: user dicocokkan hanya lewat NIK; user seeder/lama tidak disambungkan | M14 F7, M15 |
| 2 Des 2026 | Semua penolakan login memakai satu pesan "NIK atau password salah."; alasan hanya di log | M15 |
| 2 Des 2026 | Ditunda/dibiarkan: HTTPS, `APP_DEBUG`, WA API lewat HTTP, `php artisan serve`, header keamanan | M15 audit |

Tanda "–" berarti tanggal keputusan tidak tercatat di dokumen sumber; keputusan berlaku sejak milestone terkait (lihat §3).

## 5. Item terbuka

| No | Item | Dampak | Pemilik |
|---|---|---|---|
| T1 | Versi PHP produksi belum dikonfirmasi; `maatwebsite/excel` 4.x butuh PHP ≥ 8.3 (`composer.json` masih `^8.2`) | Export gagal / `composer install` gagal di PHP 8.2 | Admin server |
| T2 | Contoh respons JSON Bausec (F8) belum diterima; kode membaca `user` di tingkat atas dan menebak nama field `nik`/`username`/`name`/`full_name`/`email` | NIK, nama, email bisa salah dipetakan | Tim Bausec, backend |
| T3 | Nilai `.env` produksi belum diisi: `BAUSEC_*`, `WHATSAPP_GROUP_ID`, `WHATSAPP_ALERT_EMAILS`, `MAIL_*`, `APP_URL`, DB | Login, reminder, dan email tidak berfungsi | Admin server |
| T4 | `php artisan migrate` untuk kolom `users.nik` perlu dijalankan di setiap lingkungan | Login Bausec gagal tanpa kolom `nik` | Admin server |
| T5 | ~~`SeederTest` gagal~~ — selesai di M15 (tes disesuaikan, seeder tanpa user) | – | – |
| T6 | Jenis database, web server, dan jadwal backup produksi belum dikonfirmasi | Prosedur [08](08-instalasi-deployment.md) dan [09](09-operasional.md) perlu disesuaikan | Admin server |
| T7 | CA internal untuk sertifikat Bausec belum dipastikan terpasang di server | Login gagal atau `BAUSEC_VERIFY_SSL=false` dipakai | Admin server |
| T8 | Audit trail, laporan, dan import Excel (Fase 1.1) belum dibangun | Perubahan data tidak terlacak | PM |
| T9 | Kode HTTP Bausec untuk kredensial salah (401/422) belum dikonfirmasi | Semua 4xx dianggap kredensial salah | Tim Bausec |
