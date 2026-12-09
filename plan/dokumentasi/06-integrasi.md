# 06. Integrasi Eksternal

Menjelaskan kontrak ITREM dengan Bausec, wwebjs-api, server SMTP, dan penyimpanan file bukti bayar.

[← Kembali ke daftar isi](README.md)

Nilai konfigurasi dijelaskan di [08-instalasi-deployment.md](08-instalasi-deployment.md#4-variabel-env). Setelah mengubah `.env`, jalankan `php artisan config:clear`.

## 1. Bausec

Adapter: `app/Services/Auth/BausecAuthService.php`. Config: `itrem.bausec`.

### 1.1 Request

| Atribut | Nilai |
|---|---|
| Method dan URL | `POST {BAUSEC_URL}/api/auth/login` |
| Header | `Accept: application/json` |
| Body (JSON) | `{"login_field": "<NIK>", "password": "<password>"}` |
| Connect timeout | 5 detik |
| Total timeout | `BAUSEC_TIMEOUT` (default 10 detik) |
| Verifikasi TLS | `BAUSEC_VERIFY_SSL` (default `true`) |

### 1.2 Respons yang dibaca

Kode membaca key `user` di tingkat atas respons JSON. Bentuk yang diasumsikan:

```json
{
  "user": {
    "nik": "1234567",
    "name": "Nama Contoh",
    "email": "nama@contoh.co.id",
    "roles": [
      { "app_name": "IT-REM", "role_name": "IT-admin" },
      { "app_name": "APLIKASI-LAIN", "role_name": "User" }
    ]
  },
  "access_token": "(diabaikan)"
}
```

Contoh respons asli Bausec **belum dikonfirmasi** (keputusan F8 di `plan/m14-login-bausec.md`). Struktur `user` di tingkat atas (`user.roles[].app_name`, `role_name`) sudah sesuai dengan aplikasi HR-REPORT yang memakai API yang sama. Nama field di bawah adalah tebakan yang ditandai `shortcut` di kode dan harus dicocokkan setelah contoh respons diterima.

| Field ITREM | Dibaca dari (urutan fallback) |
|---|---|
| `nik` | `user.nik` → `user.username` → NIK yang diketik |
| `name` | `user.name` → `user.full_name` → NIK |
| `email` | `user.email` → null |
| `role` | `user.roles[]` dengan `app_name` = `BAUSEC_APP_NAME`; pemetaan di [01-pendahuluan.md](01-pendahuluan.md#5-pengguna-dan-role) |

### 1.3 Penanganan hasil

| Kondisi | Perilaku ITREM | Pesan ke user | Log |
|---|---|---|---|
| Koneksi gagal, DNS, TLS ditolak, timeout | `BausecUnavailableException` | "Server login (Bausec) tidak bisa dihubungi. Coba lagi nanti." | `error` lewat `reportError` |
| HTTP 4xx | Ditolak | "NIK atau password salah." (field `login`) | `info` "Login Bausec gagal" (login, IP, alasan) |
| HTTP 5xx, atau 2xx tanpa `user` | `BausecUnavailableException` | Sama dengan koneksi gagal | `error` |
| Tidak ada role untuk app ITREM | Ditolak | "NIK atau password salah." (sama dengan 4xx, M15) | `info` (alasan: tanpa role) |
| User lokal sudah dihapus | Ditolak | "NIK atau password salah." | `info` (alasan: user dihapus) |
| Berhasil | User lokal disinkron, login | Warning bila password = NIK atau = `nik` | `info` "Login Bausec berhasil" (nik, user_id, role, IP) |

Password dan `access_token` tidak disimpan dan tidak dicatat. Kode HTTP spesifik yang dikirim Bausec untuk kredensial salah (401 atau 422) belum dikonfirmasi; semua 4xx diperlakukan sama.

## 2. wwebjs-api (WhatsApp)

Adapter: `app/Services/WhatsApp/WhatsAppClient.php`. Config: `itrem.whatsapp`. wwebjs-api adalah server terpisah yang menjalankan WhatsApp Web; instalasinya di luar cakupan dokumen ini.

### 2.1 Header dan konfigurasi umum

| Atribut | Nilai |
|---|---|
| Base URL | `WHATSAPP_API_URL` (default `http://localhost:3000`) |
| Session | `WHATSAPP_SESSION_ID` (default `test`), di-URL-encode |
| Header auth | `x-api-key: <WHATSAPP_API_KEY>`; tidak dikirim bila kosong |
| Connect timeout | 5 detik |
| Dianggap terkonfigurasi | URL dan session terisi |

### 2.2 Endpoint yang dipakai

| Fungsi | Method dan path | Timeout | Dipakai oleh |
|---|---|---|---|
| Kirim pesan | `POST /client/sendMessage/{session}` | `WHATSAPP_TIMEOUT` (default 45 dtk) | Job reminder, pesan uji |
| Status session | `GET /session/status/{session}` | 10 dtk | `whatsapp:health`, Cek sekarang |
| Restart session | `GET /session/restart/{session}` | 60 dtk | Restart WhatsApp |
| Start session | `GET /session/start/{session}` | 60 dtk | Restart bila session tidak ada |

Endpoint yang hanya disebut di email peringatan untuk pemulihan manual: `GET /ping`, `GET /session/qr/{session}/image`. Mencari ID grup: `GET /client/getChats/{session}` lewat Swagger `{WHATSAPP_API_URL}/api-docs`, ambil `id._serialized` dari chat `isGroup: true`.

### 2.3 Kirim pesan

Body:

```json
{ "chatId": "120363000000000000@g.us", "contentType": "string", "content": "<isi pesan>" }
```

| Kondisi | Hasil |
|---|---|
| URL/session kosong | `RuntimeException` (tanpa HTTP) |
| `chatId` tidak berakhiran `@g.us` | `RuntimeException` "WHATSAPP_GROUP_ID belum diatur / format salah" |
| HTTP 2xx dan `success === true` | Berhasil; ID pesan dari `message.id._serialized` (boleh kosong) |
| HTTP non-2xx atau `success !== true` | `RuntimeException` dengan potongan error (maks 300 karakter) → retry |
| Gagal konek / DNS / connect timeout | `RuntimeException` dengan sebab singkat → retry |
| Request terkirim tapi respons melewati timeout (curl errno 28 "Operation timed out") | `WhatsAppTimeoutException` → log `failed`, tanpa retry |

`WHATSAPP_TIMEOUT` harus lebih kecil dari `retry_after` queue (90 detik) agar job tidak diambil dua worker.

### 2.4 Status session

- `connected = true` hanya bila HTTP 2xx dan `state === "CONNECTED"`.
- Tidak pernah melempar exception. Gagal konek menghasilkan `connected: false` dengan pesan singkat (maks 80 karakter, tanpa URL).

### 2.5 Restart session

1. Panggil `restart`.
2. Bila respons sukses dengan `message = "session_not_found"`, atau restart sukses tetapi status langsung `session_not_found`, panggil `start` sekali.
3. Gagal konek, timeout, atau non-2xx pada restart tidak memicu `start` (mencegah dua Chrome pada profil yang sama).
4. Setelah itu status dicek sekali. Total bisa ±2 menit; batas eksekusi PHP untuk request ini dinaikkan ke 150 detik.

### 2.6 Rate limit dan retry

| Aturan | Nilai |
|---|---|
| Batas kirim antrean | `WHATSAPP_PER_MINUTE` (default 5, dibatasi 1–60), merata: 1 pesan per `ceil(60/N)` detik |
| Nama limiter | `whatsapp` (`AppServiceProvider`) |
| Retry | Backoff 60, 300, 900, 1800, 3600 detik; tanpa batas jumlah; berhenti setelah 24 jam |
| Jeda saat pengiriman dimatikan | Job dilepas 600 detik |
| Pesan uji | Tidak lewat antrean, tidak terkena limiter |

## 3. SMTP

- Dipakai hanya untuk email peringatan WhatsApp terputus (`WhatsAppDownMail`, antrean `default`) dan email uji (sinkron).
- Konfigurasi `MAIL_*` standar Laravel. `MAIL_MAILER=log` (default `.env.example`) hanya menulis email ke log.
- Settings Umum menganggap mail terkonfigurasi bila mailer bukan `log`/`array` dan host mailer terisi.
- Penerima dari `WHATSAPP_ALERT_EMAILS` (dipisah koma). Alamat tidak valid dilewati dengan log `warning`.
- Isi email: waktu terputus (WIB), state, pesan API, jumlah reminder antre, langkah pemulihan, tautan ke Settings Umum. API key tidak dicantumkan.
- Server SMTP produksi belum dikonfirmasi.

## 4. Penyimpanan file bukti bayar

| Disk (`INVOICE_DISK`) | Driver | Root | Kegunaan |
|---|---|---|---|
| `local` (default) | local | `storage/app/private` | Disk lokal server |
| `invoice_share` | local | `INVOICE_SHARE_PATH`; bila kosong `storage/app/invoice_share` | Shared folder (`\\server\share`), drive jaringan (`Z:\itrem`), atau mount (`/mnt/itrem`) |

- Struktur folder (sejak M18): `invoices/{tahun}/{bulan}/{id item} - {nama item}/{uuid}.{ext}`, mis. `invoices/2026/Des/12 - Lisensi Microsoft 365/3f2a….pdf`. Bulan memakai tanggal upload, singkatan Indonesia `Jan Feb Mar Apr Mei Jun Jul Agu Sep Okt Nov Des`. Nama item dibersihkan (karakter `\ / : * ? " < > |` dan kontrol → `-`, spasi dirapatkan, titik/spasi di ujung dibuang, maks 60 karakter; kosong → hanya id item). Nama asli file disimpan di `attachments.original_name`. File lama tetap di path lamanya (`invoices/{tahun}/{bulan angka}/{id pembayaran}/…`) karena path dicatat per baris.
- Ganti nama item (sejak M19): folder `{id item} - {nama lama}` di semua tahun/bulan & disk ikut di-rename (bila folder tujuan sudah ada, file digabung) dan `attachments.path` diperbarui, termasuk bukti bayar di backup; path format lama tidak disentuh. Bila share tidak bisa diakses / rename gagal, nama item tetap tersimpan, folder & path tetap lama (file tetap bisa dibuka), warning di log, dan user melihat pesan peringatan.
- Akun yang menjalankan PHP (web server dan scheduler) harus punya izin baca/tulis ke root disk.
- `invoice_share` disetel `throw: false` dan `report: false`; kegagalan tulis dideteksi dari nilai kembali `storeAs` lalu dilaporkan ke user.
- Disk dicatat per baris `attachments`, jadi file lama tetap dibaca dari disk asalnya setelah `INVOICE_DISK` diganti.
- Driver lain (SFTP, S3, MinIO) belum disiapkan.
- PDF panduan selalu di disk `local` (`storage/app/private/manual`).
