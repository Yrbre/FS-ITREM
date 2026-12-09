# M13 — Manual Book per Role + Unduh PDF

> Status: **DRAFT — keputusan user sudah masuk (D1–D5)**, siap dijalankan.
> Dokumen terkait: semua milestone M1–M12 (fitur yang dijelaskan), `plan/ops-task-schedule.md` (lampiran teknis), `plan/Design/design.md` (tampilan).

## 1. Keputusan user

| # | Keputusan |
|---|---|
| D1 | **Satu manual untuk satu role** → 3 manual: **Admin**, **Staff**, **Manager**. User otomatis melihat manual sesuai role-nya. |
| D2 | **Lampiran Teknis disertakan** — hanya di **manual Admin** (`.env`, Task Scheduler/cron, worker, backup). |
| D3 | PDF **hanya bisa diunduh setelah login** (tidak dari halaman login). |
| D4 | **Tanpa logo** — sampul cukup teks judul. |
| D5 | Package PDF **`barryvdh/laravel-dompdf`**. |

## 2. Cara kerja & package

```
docs/manual/
├── bab/                         ← satu file Markdown per bab (diedit tanpa programmer)
│   ├── 01-pengenalan.md
│   ├── ...
│   └── 99-lampiran-teknis.md
└── manual.php                   ← daftar bab per role (urutan & judul)
public/manual/img/*.png          ← screenshot

bab sesuai role  ──(Str::markdown, bawaan Laravel)──►  HTML  ├─► halaman "Panduan" (web)
                                                              └─► PDF (dompdf) ─► unduh
```

- **Satu bab = satu file**, dipakai bersama oleh beberapa role bila isinya sama → tidak ada teks ganda. Bab yang berbeda per role dibuat file terpisah (mis. `04-items-kelola.md` untuk Admin/Staff, `04-items-lihat.md` untuk Manager).
- Markdown → HTML: **`Str::markdown()`** (league/commonmark sudah terpasang).
- PDF: **`barryvdh/laravel-dompdf`** — murni PHP, tanpa program tambahan di server (aman di Windows/Laragon & Linux).
- **Cache per role**: `storage/app/private/manual/ITREM-Manual-{Role}.pdf`, dibuat ulang otomatis bila salah satu bab/gambar/daftar bab berubah.

| Pilihan pembuat PDF | Catatan |
|---|---|
| **barryvdh/laravel-dompdf** ✔ | Murni PHP, cukup untuk dokumen (CSS dasar, gambar, header/footer, nomor halaman) |
| spatie/browsershot | Butuh Node + Chrome di server — berlebihan |
| knplabs/snappy | Butuh binary wkhtmltopdf yang sudah tidak dirawat |

## 3. Isi manual per role

Hak akses saat ini (dasar penulisan):

| Fitur | Admin | Staff | Manager |
|---|---|---|---|
| Lihat Dashboard, Items, Pembayaran, Kalender, Log Reminder | ✔ | ✔ | ✔ |
| Tambah/ubah/hapus item, Stop/Aktifkan kembali, In Progress | ✔ | ✔ | – (lihat saja) |
| Bayar & Perpanjang | ✔ | ✔ | – |
| Edit / hapus pembayaran | ✔ | – | – |
| Bukti bayar (unggah, lihat, hapus, pulihkan) | ✔ | ✔ | ✔ |
| Export Excel | ✔ | ✔ | ✔ |
| Master Data (Kategori, Vendor, Departemen) | ✔ | ✔ | ✔ |
| Profil & ganti password | ✔ | ✔ | ✔ |
| Kirim ulang reminder gagal | ✔ | – | – |
| Settings (Umum: jam, WhatsApp, email, Restart; User) | ✔ | – | – |

Daftar bab:

| Bab | File | Admin | Staff | Manager |
|---|---|---|---|---|
| 1. Pengenalan ITREM & istilah | `01-pengenalan.md` | ✔ | ✔ | ✔ |
| 2. Masuk & tampilan (sidebar, topbar, lonceng, menu avatar) | `02-tampilan.md` | ✔ | ✔ | ✔ |
| 3. Dashboard | `03-dashboard.md` | ✔ | ✔ | ✔ |
| 4. Items — kelola (tambah/edit, jadwal H-n, Stop/Aktifkan, In Progress, hapus) | `04-items-kelola.md` | ✔ | ✔ | |
| 4. Items — melihat & mencari | `04-items-lihat.md` | | | ✔ |
| 5. Bayar & Perpanjang + unggah bukti bayar | `05-bayar.md` | ✔ | ✔ | |
| 6. Pembayaran & panel Bukti bayar (backup 30 hari, pulihkan) | `06-pembayaran.md` | ✔ | ✔ | ✔ |
| 6a. Edit & hapus pembayaran | `06a-pembayaran-admin.md` | ✔ | | |
| 7. Export Excel | `07-export.md` | ✔ | ✔ | ✔ |
| 8. Kalender | `08-kalender.md` | ✔ | ✔ | ✔ |
| 9. Master Data | `09-master-data.md` | ✔ | ✔ | ✔ |
| 10. Profil & ganti password | `10-profil.md` | ✔ | ✔ | ✔ |
| 11. Reminder WhatsApp & Log Reminder | `11-reminder.md` | ✔ | ✔ | ✔ |
| 11a. Kirim ulang reminder gagal | `11a-kirim-ulang.md` | ✔ | | |
| 12. Settings: Umum (jam, overdue, pengiriman, Status WhatsApp, Cek sekarang, Restart, pesan & email uji) | `12-settings-umum.md` | ✔ | | |
| 13. Settings: User (tambah, ubah role, reset password, hapus) | `13-settings-user.md` | ✔ | | |
| 14. Pertanyaan umum & masalah | `14-faq.md` | ✔ | ✔ | ✔ |
| Lampiran Teknis (`.env`, Task Scheduler/cron, worker, backup, batas kirim) | `99-lampiran-teknis.md` | ✔ | | |

- Bahasa Indonesia sederhana, **langkah bernomor + screenshot** (diambil otomatis dari aplikasi dengan data contoh, login sesuai role, 1440px), kotak **Catatan** / **Peringatan** untuk hal penting.
- Penomoran bab di PDF dibuat otomatis berurutan per role (Manager tidak melihat lompatan nomor).

## 4. Tampilan PDF

- **Sampul (tanpa logo, D4)**: "ITREM — IT Renewal & Reminder Management", judul **"Manual Book — {Admin | Staff | Manager}"**, versi & tanggal pembuatan.
- **Daftar isi** dari judul bab.
- **Header/footer** tiap halaman: "ITREM — Manual Book {Role}" · "Halaman x / y".
- A4 portrait, font sans, gambar menyesuaikan lebar halaman; warna mengikuti design.md (monokrom + aksen status).

## 5. Di aplikasi

- Menu sidebar **Panduan** (ikon `BookOpen`) untuk **semua role**, di bawah Settings/Master Data.
- Halaman `/panduan`: manual sesuai **role user yang login**, daftar isi (samping di desktop, atas di mobile), tombol **Unduh PDF**.
- **Admin** mendapat pilihan tambahan **"Lihat manual: Admin / Staff / Manager"** untuk membaca & mengunduh manual role lain (mis. untuk dibagikan ke tim). Staff & Manager hanya manual role-nya sendiri.
- Tidak ada tautan di halaman login (D3).

### Kontrak
| Route | Method & URL | Akses | Hasil |
|---|---|---|---|
| `manual.show` | GET `/panduan?role=` | login; `role` selain role sendiri hanya untuk Admin (selain itu 403) | page `Manual/Show` props `role`, `roles` (Admin: 3, lainnya: 1), `html`, `toc [{id, title}]`, `updated_at` |
| `manual.pdf` | GET `/panduan/pdf?role=` | sama | unduh `ITREM-Manual-{Role}.pdf` |

## 6. Pembagian tugas

| Pihak | Tugas |
|---|---|
| **frontend** | Menulis isi bab di `docs/manual/bab/*.md` sesuai §3 (memeriksa alur langsung di aplikasi per role), mengambil screenshot per role ke `public/manual/img/`, halaman `Manual/Show` + menu Panduan + pilihan role (Admin) + tombol Unduh PDF |
| **backend** | `composer require barryvdh/laravel-dompdf`, `docs/manual/manual.php` (bab per role), `ManualService` (gabung bab per role → HTML + daftar isi + penomoran, render PDF dengan sampul/header/footer, cache per role), route & controller (try/catch + log), tes |
| **PM** | Review isi tiap manual terhadap hak akses §3 & alur aplikasi, cek ketiga PDF |

## 7. Tes

- `/panduan` untuk Admin, Staff, Manager menampilkan bab sesuai §3 (Staff tidak memuat Settings & Lampiran Teknis; Manager tidak memuat Bayar & Perpanjang / kelola item); tamu → login.
- `?role=admin` oleh Staff/Manager → 403; Admin bisa ketiganya.
- `/panduan/pdf` mengunduh `application/pdf` dengan nama `ITREM-Manual-{Role}.pdf`; teks PDF memuat judul bab yang benar untuk role itu.
- Cache: unduhan kedua tidak membuat ulang; ubah satu bab → PDF role yang memakai bab itu dibuat ulang.
- Gambar hilang tidak membuat PDF gagal.

## 8. Selesai bila

- Tes, typecheck, build lulus.
- Login sebagai **Admin / Staff / Manager** → menu **Panduan** menampilkan manual sesuai role; Admin bisa memilih manual role lain.
- Tiga PDF (A4, sampul teks tanpa logo, daftar isi, header/footer bernomor, screenshot terbaca) sesuai alur & hak akses aplikasi saat ini; Lampiran Teknis hanya di manual Admin.
