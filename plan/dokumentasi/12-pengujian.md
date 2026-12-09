# 12. Pengujian

Menjelaskan cara menjalankan tes ITREM, kondisi tes saat ini, cakupan per fitur, dan pola tes yang dipakai.

[← Kembali ke daftar isi](README.md)

## 1. Menjalankan tes

```bash
php artisan test                       # semua tes
php artisan test --testsuite=Unit      # hanya Unit
php artisan test --filter=PaymentTest  # satu kelas / nama tes
php artisan test --parallel            # opsional, butuh paket paratest (belum terpasang)
```

Lingkungan tes diatur di `phpunit.xml`, sehingga tes tidak menyentuh database, mail, atau antrean sungguhan:

| Variabel | Nilai tes |
|---|---|
| `APP_ENV` | `testing` |
| `DB_CONNECTION` / `DB_DATABASE` | `sqlite` / `:memory:` |
| `CACHE_STORE`, `SESSION_DRIVER` | `array` |
| `QUEUE_CONNECTION` | `sync` |
| `MAIL_MAILER` | `array` |
| `BCRYPT_ROUNDS` | `4` |
| `APP_LOCALE` | `id` |

Tes tidak membutuhkan Bausec, wwebjs-api, atau SMTP; semua panggilan HTTP dipalsukan.

## 2. Hasil saat ini

Dijalankan 1 Desember 2026 pada commit `599d3f3` (PHP 8.3, PHPUnit 11.5.58):

| Ukuran | Nilai |
|---|---|
| Jumlah tes | 162 |
| Lulus | 162 |
| Gagal | 0 |
| Assertion | 1917 |
| Durasi | ±25–80 detik (tergantung mesin) |

Semua tes lulus per 2 Des 2026 (setelah M15). `SeederTest` disesuaikan: seeder sengaja tidak membuat user karena semua user berasal dari login Bausec.

## 3. Daftar suite dan cakupan

| Kelas | Suite | Jumlah | Cakupan |
|---|---|---|---|
| `ItemServiceTest` | Unit | 11 | Perhitungan status per tanggal (data provider), zona waktu Jakarta, restore jadwal terhapus, transisi status, status jadwal di detail item |
| `ReminderEngineTest` | Unit | 28 | `reminders:check` (H-n, idempoten, catch-up, interval overdue, item stopped/terhapus), job (batal saat diperpanjang, sukses, error API, timeout tanpa retry, retry saat gagal konek, ID grup kosong, saklar mati), format pesan, rate limiter merata, pesan uji tanpa limiter |
| `SettingServiceTest` | Unit | 4 | Cast tipe setting, fallback config, cache |
| `AuthTest` | Feature | 16 | Login Bausec (user baru, sinkron ulang, role tertinggi, satu pesan untuk semua penolakan + alasan di log, skenario serangan ganti email (M15), kredensial salah, Bausec mati tanpa password/token di log, user terhapus, warning password = NIK, fallback field NIK/email, email bentrok dilewati, throttle), logout, route password lokal sudah tidak ada |
| `AttachmentTest` | Feature | 11 | Upload (tipe, ukuran, jumlah), simpan semua atau tidak sama sekali, lihat/unduh, hapus ke backup, pulihkan, purge (file hilang, disk tidak terbaca) |
| `ControllerErrorLoggingTest` | Feature | 4 | `reportError`: konteks tanpa isi request, exception framework dilempar ulang |
| `DashboardTest` | Feature | 5 | KPI, upcoming, board, focus, kalender |
| `ExportTest` | Feature | 7 | Export Items dan Pembayaran (`Excel::fake`), filter, batas baris, hak akses |
| `ItemTest` | Feature | 6 | CRUD item oleh Staff, Manager hanya melihat, validasi jadwal, master terhapus ditolak kecuali nilai lama, Stop/Aktifkan kembali, filter dan urutan |
| `ManualTest` | Feature | 6 | Panduan per role, 403/404 role, PDF |
| `PaymentTest` | Feature | 13 | Bayar & Perpanjang, periode ganda, restore periode terhapus, expired baru harus lebih besar, item stopped, edit/hapus Admin, bukti bayar saat bayar |
| `ProfileTest` | Feature | 4 | Ubah profil, validasi email unik dan departemen |
| `RemindersTest` | Feature | 10 | Settings Umum (Admin saja, simpan menghapus cache), pesan uji, Log Reminder dan filter, kirim ulang, opsi `--date` |
| `SeederTest` | Feature | 1 | Seeder bisa dijalankan ulang, membuat kategori & settings, tanpa user |
| `Settings\MasterDataTest` | Feature | 16 | CRUD master oleh semua role, kode unik termasuk terhapus, Settings 403 untuk Staff/Manager |
| `Settings\UserManagementTest` | Feature | 3 | Ubah No. HP/departemen, hapus user, tidak bisa hapus diri sendiri |
| `SharedPropsTest` | Feature | 2 | Shared props Inertia (`auth`, `can`, `enums`, `queue_stats`) |
| `WhatsAppHealthTest` | Feature | 15 | `whatsapp:health`, email peringatan dan pengingat 6 jam, penerima tidak valid, email uji, cek manual, restart/start session |
| **Total** | | **162** | |

Jumlah per kelas dihitung dari `vendor/bin/phpunit --list-tests` (data provider dihitung per kasus).

## 4. Pola tes

| Alat | Jumlah pemakaian | Kegunaan |
|---|---|---|
| `RefreshDatabase` + SQLite in-memory | Semua tes DB | Database bersih per tes, tanpa mock repository |
| `Http::fake` | 21 | Memalsukan Bausec dan wwebjs-api (termasuk timeout dan error koneksi) |
| `Queue::fake` | 11 | Memastikan job `SendWhatsAppReminder` di-dispatch atau tidak |
| `Carbon::setTestNow` | 20 | Mengunci "hari ini" untuk aturan tanggal |
| `Log::spy` | 6 | Memastikan isi log (mis. password tidak tercatat) |
| `Storage::fake` | 4 | Disk bukti bayar palsu |
| `Mail::fake` | 3 | Email peringatan dan email uji |
| `Excel::fake` | 2 | Export tanpa membuat file sungguhan |
| `assertInertia` | Feature | Nama page dan props; argumen `false` agar tes tidak bergantung pada file page frontend |
| `actingAs` + factory | Feature | Login tanpa Bausec untuk tes selain `AuthTest` |

Aturan menulis tes baru:

- Logika di Service diuji lewat Unit atau Feature dengan database nyata (SQLite in-memory).
- Integrasi luar diuji di seam yang disediakan framework (`Http::fake`, `Queue::fake`, `Mail::fake`, `Storage::fake`), bukan dengan interface tiruan.
- Setiap aturan tanggal memakai `Carbon::setTestNow` dengan zona `Asia/Jakarta`.

## 5. Typecheck dan build frontend

| Perintah | Fungsi | Hasil 1 Desember 2026 |
|---|---|---|
| `npm run typecheck` (`tsc --noEmit`) | Pemeriksaan tipe TypeScript | Lulus tanpa error |
| `npm run build` (`vite build`) | Build aset produksi ke `public/build` | Tidak dijalankan saat penyusunan dokumen ini (menulis ke `public/build`) |

Tidak ada tes otomatis JavaScript; logika bisnis berada di PHP. Detail frontend: [11-frontend.md](11-frontend.md).

## 6. Kriteria selesai per perubahan

1. `php artisan test` lulus.
2. `npm run typecheck` tanpa error.
3. `npm run build` sukses.
4. Halaman yang berubah tampil tanpa error konsol dengan data seeder.
