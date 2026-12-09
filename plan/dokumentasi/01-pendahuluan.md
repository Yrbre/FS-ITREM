# 01. Pendahuluan

Menjelaskan alasan ITREM dibangun, batas sistem, istilah yang dipakai, serta role dan hak aksesnya.

[← Kembali ke daftar isi](README.md)

## 1. Latar belakang

Kewajiban IT seperti lisensi software, domain, SSL, hosting, garansi perangkat, dan kontrak maintenance sebelumnya dicatat terpisah (spreadsheet, chat, ingatan PIC). Akibatnya layanan bisa expired tanpa disadari, perpanjangan terlambat, dan riwayat pembayaran tidak terkumpul.

## 2. Tujuan

| Tujuan | Cara ITREM mencapainya |
|---|---|
| Tidak ada layanan expired tanpa tindakan | Reminder otomatis sebelum expired dan berulang setelah expired sampai item dibayar atau di-stop |
| Reminder tepat waktu dan tidak ganda | Pengecekan harian terjadwal, antrean dengan retry, kunci unik di `reminder_logs` |
| Data terpusat | Satu daftar item dengan kategori, vendor, departemen, PIC, dan riwayat pembayaran |
| Jejak perpanjangan | Riwayat pembayaran per periode beserta bukti bayar |

## 3. Ruang lingkup

### 3.1 Termasuk

- Master data: Kategori, Vendor (nama dan catatan), Departemen. User dibuat otomatis dari login Bausec.
- Item dengan tanggal expired, PIC, dan jadwal reminder manual (H-n).
- Status item otomatis (Active, Due Soon, Overdue) dan manual (In Progress, Stopped).
- Reminder WhatsApp ke satu grup lewat antrean, dengan batas kirim per menit.
- Reminder overdue berulang dengan interval yang bisa diatur.
- Bayar & Perpanjang, riwayat pembayaran, bukti bayar (PDF/JPG) dengan backup 30 hari.
- Dashboard, kalender expired, export Excel (Items dan Pembayaran).
- Pemantauan koneksi WhatsApp dan email peringatan bila terputus.
- Panduan pemakai per role (web dan PDF).
- Login lewat Bausec.

### 3.2 Di luar lingkup

| Hal | Keterangan |
|---|---|
| Nominal uang | Tidak ada biaya item maupun jumlah bayar (kolom sudah dihapus, lihat [04-data.md](04-data.md#7-riwayat-skema)) |
| Akuntansi, pemrosesan pembayaran, pengadaan, inventaris | Tidak ditangani |
| Approval bertingkat | Tidak ada alur persetujuan |
| Reminder lewat email | Email hanya untuk peringatan WhatsApp terputus |
| Perpanjangan otomatis (recurring) | Expired baru selalu diisi manual saat bayar |
| Lokasi, kontak vendor, nomor referensi item | Dihapus sejak 27 November 2026 |
| Audit trail umum dan import Excel | Belum dibangun (rencana Fase 1.1, lihat [13-riwayat-perubahan.md](13-riwayat-perubahan.md)) |
| Login lokal / jalur darurat | Tidak ada; semua login lewat Bausec |
| Multi-grup WhatsApp, ringkasan mingguan | Rencana Fase 2, belum dibangun |
| API JSON publik | Tidak ada; semua halaman lewat Inertia |

## 4. Istilah dan singkatan

| Istilah | Arti |
|---|---|
| Item | Satu kewajiban IT yang punya tanggal expired |
| Expired / `expiry_date` | Tanggal berakhirnya item pada siklus saat ini |
| Siklus | Rentang sampai satu `expiry_date`. Bayar & Perpanjang memulai siklus baru |
| Jadwal H-n / `days_before` | Reminder dikirim n hari sebelum expired (0–365). Satu item punya minimal satu jadwal |
| Catch-up | Aturan saat beberapa jadwal terlewat: hanya H-n terkecil yang dikirim, sisanya dicatat dilewati |
| Interval overdue | Setelah expired, reminder dikirim tiap N hari (1–30) |
| Log reminder | Baris `reminder_logs`: satu rencana pengiriman beserta statusnya |
| Antrean / queue | Tabel `jobs`; job dikerjakan oleh `queue:work` |
| Worker | Proses `php artisan queue:work` |
| Scheduler | Proses `php artisan schedule:run` yang dipanggil tiap menit |
| Bausec | Layanan SSO internal untuk memeriksa NIK dan password |
| wwebjs-api | Server REST pembungkus WhatsApp Web yang dipakai untuk mengirim pesan |
| Session WhatsApp | Sesi login WhatsApp Web di wwebjs-api (`WHATSAPP_SESSION_ID`) |
| Soft delete | Baris ditandai `deleted_at`, tidak benar-benar dihapus |
| Backup bukti bayar | Bukti bayar yang di-soft delete; bisa dipulihkan selama `INVOICE_RETENTION_DAYS` |
| PIC | Person in charge, user penanggung jawab item |
| NIK | Nomor induk karyawan, dipakai sebagai login |
| ADR | Architecture Decision Record |
| SSO | Single sign-on |
| WIB | Waktu Indonesia Barat (`Asia/Jakarta`) |

## 5. Pengguna dan role

ITREM punya tiga role (`App\Enums\UserRole`). Role ditentukan ulang setiap login dari role Bausec yang `app_name`-nya sama dengan `BAUSEC_APP_NAME` (default `IT-REM`, perbandingan tanpa membedakan huruf besar/kecil dan spasi di tepi).

| Role Bausec (`role_name`) untuk app ITREM | Role ITREM | Peruntukan |
|---|---|---|
| `IT-admin` | `admin` | IT Administrator |
| `Manager` | `manager` | IT Supervisor / Manager |
| Role lain apa pun untuk app ITREM | `staff` | IT Staff / PIC |
| Tidak ada role untuk app ITREM | Ditolak login | – |

- Bila user punya beberapa role untuk app ITREM, dipilih yang tertinggi: admin, lalu manager, lalu staff.
- Role untuk aplikasi lain di Bausec diabaikan.
- Pemetaan ditulis di `BausecAuthService::ROLES` (kode), bukan di config.
- User yang dihapus di ITREM (soft delete) ditolak walau masih punya role di Bausec. Menghapus user = memblokir akses ITREM.

## 6. Matriks hak akses

Sumber: middleware di `routes/web.php`, Gate di `AppServiceProvider`, dan `ItemPolicy`. Detail route ada di [07-route.md](07-route.md).

| Fitur | Admin | Staff | Manager |
|---|:-:|:-:|:-:|
| Dashboard, Kalender | Ya | Ya | Ya |
| Lihat daftar dan detail item | Ya | Ya | Ya |
| Tambah, ubah, hapus item | Ya | Ya | Tidak |
| In Progress, batal In Progress, Stop, Aktifkan kembali | Ya | Ya | Tidak |
| Bayar & Perpanjang | Ya | Ya | Tidak |
| Lihat daftar pembayaran | Ya | Ya | Ya |
| Ubah dan hapus pembayaran | Ya | Tidak | Tidak |
| Tambah, lihat, unduh, hapus, pulihkan bukti bayar | Ya | Ya | Ya |
| Export Excel Items dan Pembayaran | Ya | Ya | Ya |
| Lihat Log Reminder | Ya | Ya | Ya |
| Kirim ulang reminder gagal | Ya | Tidak | Tidak |
| Master Data (Kategori, Vendor, Departemen): CRUD | Ya | Ya | Ya |
| Profil sendiri (nama, email, No. HP, departemen) | Ya | Ya | Ya |
| Panduan role sendiri (web dan PDF) | Ya | Ya | Ya |
| Panduan role lain | Ya | Tidak | Tidak |
| Settings Umum (jam cek, interval overdue, saklar kirim, uji pesan/email, cek/restart WhatsApp) | Ya | Tidak | Tidak |
| Settings User (ubah No. HP dan departemen, hapus user) | Ya | Tidak | Tidak |

Catatan:

- Master Data dan bukti bayar sengaja terbuka untuk semua role (keputusan milestone M10 dan M11). Manager bisa menambah dan menghapus bukti bayar.
- Nama, email, dan role user dikelola Bausec. Perubahan nama/email di Profil akan ditimpa saat login berikutnya bila Bausec mengirim nilainya.
- Admin tidak bisa menghapus akunnya sendiri.
