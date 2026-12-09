# 10. Keamanan

Menjelaskan kontrol keamanan yang ada di ITREM, konfigurasi yang harus dijaga di server, dan risiko yang diketahui beserta mitigasinya.

[← Kembali ke daftar isi](README.md)

## 1. Autentikasi

| Kontrol | Implementasi |
|---|---|
| Sumber kebenaran kredensial | Bausec (`POST /api/auth/login`). Tidak ada login lokal maupun jalur darurat |
| Password | Tidak disimpan. Kolom `users.password` berisi hash string acak 40 karakter yang tidak diketahui siapa pun |
| `access_token` Bausec | Diabaikan; tidak disimpan di session maupun database |
| Parameter sensitif | `BausecAuthService::login(..., #[\SensitiveParameter] string $password)` sehingga password disamarkan di stack trace |
| Pembatasan percobaan | `throttle:login`: 5 per menit per NIK (huruf kecil) + IP. Kunci gabungan mencegah satu IP NAT kantor saling memblokir |
| Session fixation | Session di-regenerate setelah login; logout meng-invalidate session dan token CSRF |
| Peringatan password lemah | Password sama dengan NIK → flash warning (password tidak bisa diubah ITREM) |
| User nonaktif | User lokal yang di-soft delete ditolak walau Bausec menerima kredensial |
| Input dikembalikan | Form login gagal mengembalikan input tanpa password |
| TLS ke Bausec | Verifikasi sertifikat aktif (`BAUSEC_VERIFY_SSL=true`) |

## 2. Otorisasi

| Mekanisme | Definisi | Dipakai di |
|---|---|---|
| Gate `admin` | `role === admin` | Settings, edit/hapus pembayaran, kirim ulang reminder, panduan role lain |
| Gate `manage-items` | `role` admin atau staff | Bayar & Perpanjang, `ItemPolicy` (create, update, delete, aksi status) |
| Middleware `auth` | Semua route kecuali login | – |
| Pemeriksaan di controller | `ManualController::role()` (403 untuk role lain tanpa admin, 404 role tidak dikenal); `UserService::delete` (tidak bisa hapus diri sendiri) | – |

- Otorisasi dipasang di route (`can:*`), sehingga terlihat di satu tempat (`routes/web.php`). Matriks lengkap: [01-pendahuluan.md](01-pendahuluan.md#6-matriks-hak-akses).
- Frontend menerima `can.admin` dan `can.manage_items` hanya untuk menyembunyikan tombol; penegakan tetap di server.
- Role diperbarui setiap login. Perubahan role di Bausec baru berlaku setelah user login ulang; session yang sedang aktif tetap memakai role lama sampai logout atau kedaluwarsa.

## 3. Session dan CSRF

| Atribut | Nilai |
|---|---|
| Driver | `database` |
| Lifetime | `SESSION_LIFETIME` (default 120 menit tidak aktif) |
| Cookie | `http_only=true`, `same_site=lax`; `secure` mengikuti `SESSION_SECURE_COOKIE` (isi `true` bila HTTPS) |
| Enkripsi payload | `SESSION_ENCRYPT=false` (cookie tetap dienkripsi `APP_KEY`) |
| CSRF | Middleware web bawaan Laravel; token kedaluwarsa = HTTP 419 |
| `auth.session` | Mengeluarkan sesi lain bila hash password lokal berubah |

## 4. Validasi input dan upload

- Semua input form divalidasi FormRequest (lihat [03-fitur.md](03-fitur.md)). Filter query string non-string diabaikan.
- Pilihan master harus menunjuk baris aktif, kecuali nilai lama.
- Upload bukti bayar:

| Kontrol | Nilai |
|---|---|
| Tipe | `mimes:pdf,jpg,jpeg` dan `mimetypes:application/pdf,image/jpeg` (diperiksa dari isi file) |
| Ukuran | Maks 5120 KB per file |
| Jumlah | Maks 10 per request |
| Nama file di disk | UUID + ekstensi hasil deteksi; nama asli hanya disimpan di database |
| Lokasi | Disk privat (`storage/app/private` atau share), bukan di `public/` |

## 5. Akses file

- Bukti bayar hanya bisa dilihat/diunduh lewat `/attachments/{id}` dan `/attachments/{id}/download` setelah login.
- Respons memakai `Content-Type` dari database dan `X-Content-Type-Options: nosniff`.
- Semua role login dapat mengakses semua bukti bayar (keputusan M11). Tidak ada pembatasan per item atau per departemen.
- Disk `local` bawaan Laravel 12 memiliki `serve: true` (route `storage/{path}`), yang hanya melayani URL bertanda tangan sementara. ITREM tidak membuat URL semacam itu.
- PDF panduan di `storage/app/private/manual`, diunduh lewat route yang memeriksa role.

## 6. Rahasia dan konfigurasi

| Rahasia | Lokasi | Catatan |
|---|---|---|
| `APP_KEY` | `.env` | Jangan diganti setelah produksi berjalan (cookie dan session lama tidak terbaca) |
| `DB_PASSWORD` | `.env` | Bila server DB |
| `MAIL_PASSWORD` | `.env` | |
| `WHATSAPP_API_KEY` | `.env` | Tidak pernah dicantumkan di email peringatan atau log |
| `WHATSAPP_GROUP_ID`, `WHATSAPP_ALERT_EMAILS` | `.env` | Bukan kata sandi, tetapi sengaja tidak bisa diubah dari UI |

- `.env` tercantum di `.gitignore` dan tidak boleh di-commit. Batasi hak baca file ke akun aplikasi.
- `APP_DEBUG=false` di produksi agar stack trace dan isi `.env` tidak tampil.
- Inertia devtools hanya aktif bila `APP_ENV=local` atau `INERTIA_DEVTOOLS_ENABLED=true`; jangan aktifkan di produksi.

## 7. Logging tanpa data sensitif

- `Controller::reportError` hanya mencatat nama action, `user_id`, nama route, parameter route (id), pesan, dan exception. Isi request tidak dicatat.
- Log login mencatat NIK, `user_id`, role, IP, dan alasan gagal; tidak mencatat password atau token.
- Log export mencatat `user_id`, tipe, filter, jumlah baris.
- Pesan error WhatsApp dipotong (maks 300 karakter untuk error API, 80 karakter untuk status) dan pesan status tidak memuat URL.
- NIK dan IP adalah data pribadi; atur retensi log (`LOG_STACK=daily` + batas hari di `config/logging.php`). Kebijakan retensi log belum dikonfirmasi.

## 8. Risiko yang diketahui dan mitigasi

| No | Risiko | Dampak | Mitigasi saat ini | Tindak lanjut |
|---|---|---|---|---|
| R1 | Bausec tidak tersedia | Tidak ada yang bisa login | Pesan jelas di halaman login; reminder tetap berjalan | Diterima (keputusan M14 F3) |
| R2 | `BAUSEC_VERIFY_SSL=false` dipakai permanen | Kredensial bisa disadap (MITM) | Default `true`; komentar di `.env.example` | Pasang CA internal di server |
| R3 | Nama field respons Bausec ditebak | NIK/nama/email salah dipetakan | Fallback berlapis; ditandai `shortcut` di kode | Sesuaikan setelah contoh respons asli (F8) diterima |
| R4 | Pengambilalihan akun lewat email (ditutup M15) | Dulu: Staff mengganti email Profil ke email IT-admin yang belum pernah login, lalu akunnya naik jadi Admin | User lokal dicocokkan **hanya lewat NIK**; email Bausec yang bentrok dilewati (user baru tanpa email) | Selesai |
| R5 | Session aktif mempertahankan role lama | Pencabutan akses tidak langsung berlaku | Lifetime 120 menit; Admin bisa menghapus user lokal | Hapus juga baris di tabel `sessions` user terkait bila perlu pencabutan segera |
| R6 | Bukti bayar dapat diakses semua role | Dokumen keuangan terlihat oleh Manager/Staff | Keputusan bisnis M11; hanya user login | Tinjau ulang bila ada kebutuhan pembatasan |
| R7 | Master Data bisa diubah semua role | Perubahan tidak terkontrol | Soft delete; kode unik; belum ada audit trail | Audit trail (rencana Fase 1.1) |
| R8 | Timeout WhatsApp dan Kirim ulang | Pesan ganda di grup | Timeout tidak di-retry otomatis; pesan di UI meminta cek grup dulu | Prosedur di [09-operasional.md](09-operasional.md#35-log-reminder-failed) |
| R9 | Dua submit bayar bersamaan untuk periode yang sama | Submit kedua gagal HTTP 500 (data tetap utuh karena unique index) | Unique index `(item_id, period_year, period_month)` | Tambah lock bila sering terjadi (ditandai `shortcut` di kode) |
| R10 | Isi pesan WhatsApp terlihat seluruh anggota grup | Nama item, vendor, PIC tersebar | Satu grup tim IT; tanpa nominal | Batasi keanggotaan grup |
| R11 | Path `invoice_share` tidak tersedia bagi akun layanan | Upload gagal, purge tertunda | Pesan error jelas; purge melewati disk yang tidak terbaca | Pakai path UNC dan akun layanan dengan izin tulis |
| R12 | Header keamanan HTTP (CSP, HSTS) | Belum dikonfirmasi | Tidak dikonfigurasi di aplikasi | Atur di web server produksi |
