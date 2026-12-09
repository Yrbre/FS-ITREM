# Dokumentasi Sistem ITREM

Dokumen induk dokumentasi teknis ITREM (IT Renewal & Reminder Management) untuk tim IT, pengembang, dan admin server.

## Kontrol dokumen

| Atribut | Nilai |
|---|---|
| Judul | Dokumentasi Sistem ITREM |
| Versi | 1.0 |
| Tanggal | 1 Desember 2026 |
| Status | Final untuk rilis MVP + M8–M14 (beberapa butir masih "belum dikonfirmasi", lihat [13-riwayat-perubahan.md](13-riwayat-perubahan.md#5-item-terbuka)) |
| Penyusun | Tim IT |
| Sumber kebenaran | Kode pada branch `dev`, commit `599d3f3` (Login With BAUSEC) |

## Ringkasan sistem

ITREM adalah aplikasi web internal Divisi IT untuk mencatat kewajiban IT yang memiliki tanggal expired (lisensi, domain, SSL, hosting, garansi, kontrak maintenance). Sistem menghitung status setiap item, mengirim reminder otomatis ke satu grup WhatsApp tim IT sebelum dan sesudah expired lewat antrean, serta mencatat pembayaran perpanjangan beserta bukti bayarnya. Login memakai akun Bausec (SSO internal); hak akses diturunkan dari role Bausec untuk aplikasi ITREM. Aplikasi dibangun dengan Laravel 12, Inertia v3, dan React 19 (TypeScript).

## Daftar isi

| No | Dokumen | Isi |
|---|---|---|
| 01 | [01-pendahuluan.md](01-pendahuluan.md) | Latar belakang, ruang lingkup, istilah, role, matriks hak akses |
| 02 | [02-arsitektur.md](02-arsitektur.md) | Diagram konteks, stack, pola kode, penanganan error, ADR |
| 03 | [03-fitur.md](03-fitur.md) | Fitur per modul dan aturan bisnis |
| 04 | [04-data.md](04-data.md) | ERD dan kamus data |
| 05 | [05-alur-proses.md](05-alur-proses.md) | Alur proses dan diagram urutan |
| 06 | [06-integrasi.md](06-integrasi.md) | Bausec, wwebjs-api, SMTP, penyimpanan file |
| 07 | [07-route.md](07-route.md) | Daftar route, middleware, perintah artisan, jadwal |
| 08 | [08-instalasi-deployment.md](08-instalasi-deployment.md) | Prasyarat, instalasi, variabel `.env`, scheduler, go-live, update |
| 09 | [09-operasional.md](09-operasional.md) | Pemantauan, backup & restore, runbook |
| 10 | [10-keamanan.md](10-keamanan.md) | Autentikasi, otorisasi, file, rahasia, risiko |
| 11 | [11-frontend.md](11-frontend.md) | Struktur frontend dan UI (disusun terpisah) |
| 12 | [12-pengujian.md](12-pengujian.md) | Cara menjalankan tes, cakupan, pola tes |
| 13 | [13-riwayat-perubahan.md](13-riwayat-perubahan.md) | Riwayat milestone, keputusan, item terbuka |
| 14 | [14-deploy-production.md](14-deploy-production.md) | Deploy Jenkins ke server production: urutan, cek, tindakan bila gagal (versi teks: `Note_Deploy_Production_itrem.txt`) |

Dokumen terkait di luar folder ini:

| Dokumen | Keterangan |
|---|---|
| `docs/manual/` | Panduan pemakai akhir per role (menu **Panduan** di aplikasi). Tidak diulang di sini. |
| `plan/ops-task-schedule.md` | Langkah rinci Task Scheduler Windows dan cron/systemd Linux |
| `plan/Design/flow-data.md`, `plan/Design/gambaran-sistem.md` | Ringkasan alur dan komponen (konteks) |
| `plan/prd.md`, `plan/erd.md`, `plan/m*.md` | Rencana per milestone. Bila bertentangan dengan dokumen ini, ikuti dokumen ini (diturunkan dari kode). |

## Konvensi dokumen

- Bahasa Indonesia baku. Nama class, kolom, route, dan perintah ditulis dalam `kode`.
- Path relatif terhadap folder proyek `itrem/`.
- Contoh nilai bersifat fiktif (mis. `120363000000000000@g.us`, `it@contoh.co.id`). Tidak ada nilai rahasia atau data pribadi.
- "Belum dikonfirmasi" berarti hal tersebut tidak bisa dipastikan dari kode dan perlu verifikasi pihak terkait.
- Satu topik dijelaskan di satu file; file lain merujuk dengan tautan.
- ITREM tidak menyimpan nominal uang; tidak ada contoh nominal di dokumen ini.
