# Gambaran Sistem ITREM

> **ITREM — IT Renewal & Reminder Management.** Mencatat langganan/aset IT yang punya tanggal expired (domain, SSL, lisensi, hosting, dll.), mengirim pengingat WhatsApp ke grup sebelum dan sesudah expired, dan mencatat pembayaran perpanjangan.
> Kondisi per **1 Des 2026**: MVP + M8–M14. Detail alur data ada di `plan/flow-data.md`.

## 1. Gambaran besar

```
                    ┌────────────────────────────┐
  NIK + password ──►│  Bausec (SSO internal)     │  cek password & role aplikasi IT-REM
                    └─────────────┬──────────────┘
                                  │ OK + role
┌──────────────┐   browser   ┌────▼──────────────────────────────────────────┐
│ Admin        │────────────►│  ITREM (Laravel 12 + Inertia + React)         │
│ Staff        │◄────────────│  • Halaman web (Items, Pembayaran, Kalender…) │
│ Manager      │  halaman,   │  • Database (SQLite dev / DB server)          │
└──────────────┘  Excel, PDF │  • Penyimpanan file bukti bayar               │
                             └──┬───────────────┬────────────────┬───────────┘
              Task Scheduler /  │ antrean job   │ API            │ SMTP
              cron tiap menit   │ (queue)       ▼                ▼
                             ┌──▼────────┐  ┌──────────────┐  ┌──────────────┐
                             │ Scheduler │  │ wwebjs-api   │  │ Server email │
                             │ + Worker  │─►│ (WhatsApp)   │  │ (peringatan  │
                             └───────────┘  └──────┬───────┘  │  WA terputus)│
                                                   ▼          └──────────────┘
                                           Grup WhatsApp IT
```

## 2. Komponen

| Komponen | Teknologi | Fungsi |
|---|---|---|
| Aplikasi web | Laravel 12 (PHP 8.3), Inertia v3, React 19 + TypeScript, Tailwind v4, Vite | Semua halaman & logika |
| Pola kode | Controller → Service → Repository → Model | Controller tipis (try/catch + log), logika di Service, query di Repository |
| Database | SQLite (dev), soft delete di hampir semua tabel | Data item, jadwal, pembayaran, log, user |
| Login | API **Bausec** (`BAUSEC_URL`) | Cek NIK + password; role dari aplikasi `IT-REM` |
| WhatsApp | **wwebjs-api** (`WHATSAPP_API_URL`, session `WHATSAPP_SESSION_ID`) | Kirim pesan ke grup `WHATSAPP_GROUP_ID` |
| Antrean | Laravel queue (driver `database`, antrean `whatsapp`) | Kirim WA bertahap, maks `WHATSAPP_PER_MINUTE` (5)/menit |
| Penjadwal | Windows Task Scheduler / cron → `schedule:run` & `queue:work` tiap menit | Cek reminder harian, cek kesehatan WA, hapus backup bukti bayar |
| Email | SMTP (`MAIL_*`) | Peringatan ke `WHATSAPP_ALERT_EMAILS` bila WhatsApp terputus |
| File | Disk `INVOICE_DISK` (default storage lokal, bisa share/server lain) | Bukti bayar PDF/JPG ≤ 5 MB |
| Export | maatwebsite/excel | Excel Items & Pembayaran (judul + Excel Table) |
| Panduan | Markdown + dompdf | Manual per role, bisa diunduh PDF |

## 3. Pengguna & hak akses

Role berasal dari Bausec (aplikasi `IT-REM`): `IT-admin` → **Admin**, `Manager` → **Manager**, role lain → **Staff**. Akun tanpa role `IT-REM` ditolak.

| Fitur | Admin | Staff | Manager |
|---|:-:|:-:|:-:|
| Dashboard, Items, Pembayaran, Kalender, Log Reminder (lihat) | ✔ | ✔ | ✔ |
| Tambah/ubah/hapus item, Stop/Aktifkan, In Progress | ✔ | ✔ | – |
| Bayar & Perpanjang | ✔ | ✔ | – |
| Edit / hapus pembayaran | ✔ | – | – |
| Bukti bayar (unggah, lihat, hapus, pulihkan) | ✔ | ✔ | ✔ |
| Export Excel, Master Data, Profil, Panduan | ✔ | ✔ | ✔ |
| Kirim ulang reminder gagal | ✔ | – | – |
| Settings Umum (jam cek, WhatsApp, Restart, email uji) & Settings User | ✔ | – | – |

## 4. Menu & halaman

| Menu | URL | Isi |
|---|---|---|
| Dashboard | `/` | Ringkasan per status (Overdue, Due Soon, In Progress, Active) |
| Items | `/items` | Daftar + filter, detail, form, jadwal H-n, Stop/Aktifkan, In Progress, Bayar, Export |
| Pembayaran | `/payments` | Riwayat pembayaran + bukti bayar, Export |
| Kalender | `/calendar` | Tanggal expired per bulan |
| Log Reminder | `/reminders` | Riwayat pesan WA (queued/sent/failed/cancelled), Kirim ulang |
| Master Data ▾ | `/master/categories`, `/vendors`, `/departments` | CRUD data referensi |
| Settings ▾ | `/settings/general`, `/settings/users` | Pengaturan umum & daftar user (Admin) |
| Panduan | `/panduan` | Manual sesuai role + unduh PDF |
| Profil (menu avatar) | `/profile` | Nama, email, telepon, departemen |

## 5. Data utama

```
Category ─┐                      ┌─ ReminderSchedule (H-30, H-7, H-1 …)
Vendor ───┼──► Item ─────────────┼─ ReminderLog (setiap pesan WA)
Department┘    │  pic_id ─► User └─ Payment ──► Attachment (bukti bayar)
               │                       created_by ─► User
               └ stopped_by ─► User
Setting (jam cek, interval overdue, WA aktif/jeda, …)
```

| Tabel | Isi penting |
|---|---|
| `users` | Salinan user dari Bausec: NIK, nama, email, role + telepon & departemen (milik ITREM). Tanpa password yang dipakai. |
| `categories`, `vendors`, `departments` | Data referensi (vendor: nama + catatan) |
| `items` | Nama, kategori, vendor, departemen, PIC, tanggal mulai & expired, status, alasan stop, catatan |
| `reminder_schedules` | Hari sebelum expired untuk mengirim pengingat per item |
| `payments` | Periode, no. invoice, tanggal bayar, expired lama → baru, catatan |
| `attachments` | File bukti bayar per pembayaran (backup 30 hari setelah dihapus) |
| `reminder_logs` | Pesan, target, tipe (scheduled/overdue/manual/test), status, error |
| `settings` | Pengaturan yang bisa diubah Admin dari web |

Status item: **Active** → **Due Soon** (sejak jadwal pengingat pertama) → **Overdue** (hari H dan sesudahnya). **In Progress** dan **Stopped** diatur manual oleh user.

## 6. Proses otomatis

| Perintah | Kapan | Fungsi |
|---|---|---|
| `reminders:check` | Harian, jam di Settings (`reminder.check_time`) | Perbarui status item, buat log + job WA untuk jadwal yang jatuh hari ini & item overdue |
| `queue:work --queue=whatsapp,default` | Tiap menit (maks 55 detik) | Kirim WA bertahap (5/menit), kirim email |
| `whatsapp:health` | Tiap 5 menit | Cek session WhatsApp; email peringatan bila terputus |
| `attachments:purge` | Harian | Hapus permanen bukti bayar yang sudah > `INVOICE_RETENTION_DAYS` (30) hari di backup |

## 7. Konfigurasi `.env` (ringkas)

| Kelompok | Variabel |
|---|---|
| Login | `BAUSEC_URL`, `BAUSEC_APP_NAME`, `BAUSEC_TIMEOUT`, `BAUSEC_VERIFY_SSL` |
| WhatsApp | `WHATSAPP_API_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_SESSION_ID`, `WHATSAPP_GROUP_ID`, `WHATSAPP_TIMEOUT`, `WHATSAPP_PER_MINUTE` |
| Peringatan email | `WHATSAPP_ALERT_EMAILS`, `MAIL_*` |
| Bukti bayar | `INVOICE_DISK`, `INVOICE_SHARE_PATH`, `INVOICE_RETENTION_DAYS` |

## 8. Dokumen terkait

`prd.md` (kebutuhan), `erd.md` (struktur data), `Design/design.md` (tampilan), `m1`–`m14` (rencana per milestone), `ops-task-schedule.md` (scheduler Windows/Linux), `flow-data.md` (alur data proses).
