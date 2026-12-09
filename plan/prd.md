# PRD — ITREM (IT Renewal & Reminder Management)

| | |
|---|---|
| **Versi** | 1.4 (draft) |
| **Tanggal** | 26 November 2026 |
| **Pemilik** | IT Division |
| **Stack** | Laravel 12 + Inertia.js v2 + React 19 + TypeScript + Tailwind v4, Service–Repository pattern, Queue (database), Scheduler, API WhatsApp internal |
| **Dokumen terkait** | `plan/erd.md`, `plan/Design/design.md`, `plan/index.html` (prototype), `plan/m0-ringkasan.md` … `m7` (rencana pembangunan) |

### Perubahan v1.4
- **Biaya item & jumlah bayar dihapus** — ITREM tidak menyimpan nominal uang (KPI Est. Cost, baris Biaya di pesan WhatsApp, total pembayaran ikut hilang).
- **Lokasi dihapus** dari master data & item.
- **Vendor cukup nama & catatan** (tanpa kontak/telepon/email).
- **Nomor referensi item dihapus**.
- Stop reminder tetap bisa diaktifkan kembali (F2.3).
- Timeout API WhatsApp diperpanjang (default 45 detik); timeout setelah pesan dikirim **tidak di-retry otomatis** agar tidak terkirim ganda (Admin memakai Kirim ulang).

### Perubahan v1.3
- **Tidak ada status aktif/nonaktif** untuk user & kategori — cukup **hapus** (soft delete); data terhapus = tidak aktif, riwayat tetap tersimpan.
- **Nomor pembayaran diganti nomor invoice** (wajib). Field opsional "No. invoice / PO" dihapus — info tambahan (mis. no. PO) cukup di **catatan**. Sesuai ERD v1.4.
- Stack UI: **Inertia + React + TypeScript** (bukan Blade); kode backend memakai **Service–Repository pattern** (lihat `m0-ringkasan.md` §3.3).

### Perubahan v1.2
- WhatsApp memakai **API internal yang sudah ada** (bukan gateway pihak ketiga).
- **Tanpa eskalasi** — semua reminder langsung ke grup sesuai jadwal.
- **1 pesan untuk 1 item** (bukan ringkasan).
- Riwayat perpanjangan diganti **Pembayaran**: setiap pembayaran dicatat dengan **periode bulan & tahun** dan **nomor pembayaran** (sejak v1.3: **nomor invoice**), terus berlanjut sampai item di-stop.

### Perubahan v1.1 (dari v1.0)
- Kategori **hanya pengelompokan** jenis reminder (Lisensi, Domain, SSL, dst.), tidak lagi menentukan jadwal.
- Jadwal reminder **diisi manual oleh user** per item.
- Notifikasi dikirim lewat **WhatsApp ke grup**, berulang **sampai item diperpanjang atau di-stop**. Email dihapus.
- Pengecekan harian jam **09:00**, jamnya disimpan di **settings** dan bisa diubah Admin.
- Pengiriman lewat **queue**: setiap reminder hanya dibuat **sekali** dan tetap di antrean sampai berhasil terkirim.
- ~~Biaya hanya IDR~~ (v1.4: biaya dihapus). Fitur recurring otomatis dihapus — tanggal expired baru diisi manual saat perpanjang.

---

## 1. Latar Belakang

Kewajiban IT seperti lisensi software, domain, SSL, langganan cloud, kontrak support, garansi perangkat, dan maintenance berkala saat ini dicatat terpisah (spreadsheet, chat, ingatan PIC). Akibatnya layanan sering **expired** tanpa disadari, pembayaran **terlambat**, dan tidak ada **riwayat** perpanjangan.

ITREM menjadi satu tempat untuk mencatat semua kewajiban tersebut dan **mengirim reminder otomatis ke grup WhatsApp tim IT** sesuai jadwal yang ditentukan user.

## 2. Tujuan & Ukuran Keberhasilan

| Tujuan | Metrik | Target |
|---|---|---|
| Tidak ada layanan expired tanpa tindakan | Item expired yang tidak diperpanjang / tidak di-stop | 0 per bulan |
| Reminder tepat waktu | % reminder terkirim di hari jadwalnya | ≥ 99% |
| Tidak ada pesan ganda | Reminder yang terkirim > 1× untuk jadwal yang sama | 0 |
| Data terpusat | % kewajiban IT yang tercatat di ITREM | 100% dalam 2 bulan |

## 3. Pengguna & Peran

| Peran | Hak akses |
|---|---|
| **IT Administrator** | Semua fitur: master data, kategori, user, **pengaturan sistem (jam kirim, grup WhatsApp)**, semua item. |
| **IT Staff / PIC** | CRUD item, isi jadwal reminder, perpanjang / stop reminder, upload dokumen. |
| **IT Supervisor / Manager** | Lihat semua item, dashboard, laporan, export Excel. |

## 4. Ruang Lingkup

### Termasuk (MVP)
1. Master data: **Kategori**, Vendor (nama & catatan), Departemen, User.
2. Registrasi item dengan tanggal expired dan PIC.
3. **Jadwal reminder manual** per item (H-sekian hari sebelum expired).
4. Pengiriman reminder otomatis ke **grup WhatsApp** lewat queue.
5. Reminder berulang setelah expired **sampai diperpanjang atau di-stop**.
6. **Bayar & Perpanjang**: catat pembayaran (periode bulan/tahun + nomor invoice), isi tanggal expired baru, ubah jadwal reminder.
7. **Pengaturan sistem** oleh Admin (jam pengecekan, grup WhatsApp, interval overdue).
8. Riwayat pembayaran per item, lampiran dokumen, audit trail.
9. Dashboard & laporan + export Excel.

### Tidak termasuk
Akuntansi, pemrosesan pembayaran, pengadaan, inventaris, approval bertingkat, email notification, multi-mata uang, perpanjangan otomatis (recurring).

---

## 5. Konsep Inti

### 5.1 Kategori
Kategori menjawab **"ini reminder untuk apa?"** — hanya untuk pengelompokan, filter, label, dan laporan. Kategori **tidak** memengaruhi jadwal.

| Field | Contoh |
|---|---|
| Nama | SSL Certificate |
| Kode | `SSL` |
| Deskripsi | Sertifikat SSL untuk domain perusahaan |

Contoh kategori awal (seeder): Software License, Domain, SSL Certificate, Cloud Subscription, Support Contract, Hardware Warranty, Maintenance.

Ikon & warna kategori **tidak** diisi user dan tidak disimpan di database — ditentukan di kode berdasarkan kode kategori (lihat `plan/erd.md` §5.2). Kategori baru yang belum dipetakan memakai ikon & warna default.

### 5.2 Jadwal Reminder (manual per item)
User menuliskan sendiri **berapa hari sebelum expired** reminder dikirim. Satu item boleh punya beberapa jadwal.

Contoh — item *SSL Wildcard*, expired **1 Desember 2026**:

| Jadwal (diisi user) | Tanggal kirim |
|---|---|
| H-30 | 1 Nov 2026 |
| H-7 | 24 Nov 2026 |
| H-1 | 30 Nov 2026 |
| *(otomatis)* Overdue | 1 Des 2026, lalu setiap hari sampai diperpanjang / di-stop |

Aturan:
- Nilai dalam **hari**, 0–365. `0` = kirim tepat di hari expired.
- Tidak boleh ada nilai yang sama dua kali pada satu item.
- Minimal 1 jadwal per item. Form menyediakan tombol cepat (H-30, H-14, H-7, H-3, H-1) agar tidak mengetik dari nol.
- Form menampilkan **preview tanggal kirim** begitu expiry & jadwal diisi.

### 5.3 Reminder sampai diperpanjang atau di-stop
- Setelah melewati tanggal expired, reminder **overdue** dikirim tiap `overdue_interval_days` (default **1 hari**, diatur di Settings) pada jam pengecekan.
- Reminder berhenti hanya jika:
  1. Item **diperpanjang** (tanggal expired baru diisi), atau
  2. Item **di-stop** oleh user (wajib isi alasan, mis. "Layanan tidak dipakai lagi").
- Item yang di-stop bisa **diaktifkan kembali**.

### 5.4 Bayar & Perpanjang
Setiap kali item dibayar, user mencatat **satu baris pembayaran**. Riwayat ini terus bertambah setiap periode sampai item di-stop.

1. User klik **Bayar & Perpanjang** pada item.
2. Isi form:

| Field | Wajib | Contoh |
|---|---|---|
| Periode bulan | ✔ | Januari |
| Periode tahun | ✔ | 2026 |
| Nomor invoice | ✔ | `INV-2026-01-0042` |
| Tanggal bayar | ✔ | 15 Jan 2026 |
| Tanggal expired baru | ✔ | 15 Feb 2026 |
| Catatan (mis. no. PO), bukti bayar | – | |

3. Form juga menampilkan jadwal reminder saat ini → user **boleh mengubahnya** untuk periode baru.
4. Simpan → pembayaran tercatat, `expiry_date` diganti, status kembali **Active**, reminder periode lama tidak dikirim lagi.

Aturan:
- Satu item hanya boleh punya **satu pembayaran per periode** (bulan + tahun). Jika periode yang sama diinput lagi, sistem menolak dan menampilkan pembayaran yang sudah ada.
- Tanggal expired baru harus lebih besar dari tanggal expired saat ini.
- Periode default di form = bulan & tahun dari tanggal expired saat ini, agar user tidak salah pilih.

Contoh riwayat pembayaran item *Langganan Internet Kantor* (bulanan):

| Periode | No. Invoice | Tgl Bayar | Expired baru |
|---|---|---|---|
| Jan 2026 | INV-2026-01-0042 | 15 Jan 2026 | 15 Feb 2026 |
| Feb 2026 | INV-2026-02-0017 | 12 Feb 2026 | 15 Mar 2026 |
| Mar 2026 | INV-2026-03-0051 | 14 Mar 2026 | 15 Apr 2026 |
| … | … | … | … |
| — | *Item di-stop 2 Nov 2026* | | |

### 5.5 Status Item

| Status | Kondisi |
|---|---|
| **Active** | Belum masuk jadwal reminder pertama |
| **Due Soon** | Sudah masuk jadwal reminder pertama, belum expired |
| **In Progress** | User menandai proses perpanjangan sedang berjalan (reminder **tetap** dikirim) |
| **Overdue** | Sudah lewat expired, belum diperpanjang |
| **Stopped** | Reminder dihentikan manual |

Status Active/Due Soon/Overdue dihitung ulang setiap pengecekan harian dan saat item disimpan.

---

## 6. Kebutuhan Fungsional

### F1 — Kategori
- F1.1 Admin CRUD kategori (nama, kode, deskripsi).
- F1.2 Hapus kategori = soft delete: tidak bisa dipilih untuk item baru, item lama tetap menampilkan kategorinya.
- F1.3 Daftar kategori menampilkan jumlah item per kategori.

### F2 — Item & Jadwal Reminder
- F2.1 Field item: nama, kategori, vendor, departemen, PIC, tanggal mulai, **tanggal expired**, catatan.
- F2.2 Input jadwal reminder manual (H-n hari), multi-baris, dengan tombol preset dan preview tanggal kirim.
- F2.3 Aksi pada item: **Edit**, **Tandai In Progress**, **Bayar & Perpanjang**, **Stop reminder**, **Aktifkan kembali**.
- F2.4 Filter & pencarian: kategori, vendor, PIC, departemen, status, rentang tanggal expired.
- F2.5 Detail item menampilkan: jadwal reminder + status tiap jadwal (menunggu / terkirim / gagal), **riwayat pembayaran** (periode, nomor invoice, tanggal bayar), lampiran, log reminder.

### F3 — Engine Reminder & Queue
- F3.1 **Pengecekan harian** oleh scheduler pada jam `reminder.check_time` (default **09:00**, zona `Asia/Jakarta`) yang diambil dari tabel `settings`.
- F3.2 Pengecekan **tidak mengirim langsung** — ia membuat **satu baris `reminder_logs` (status `queued`)** dan **satu job** `SendWhatsAppReminder` untuk setiap reminder yang jatuh tempo.
- F3.3 **Sekali saja:** kombinasi (item, jadwal, siklus expiry, tanggal kirim) dijaga unique di `reminder_logs`. Jika pengecekan jalan dua kali, reminder yang sama tidak dibuat ulang.
- F3.4 **Tetap di antrean sampai terkirim:** jika API WhatsApp gagal/down, job tetap tersimpan di tabel `jobs` dan di-retry dengan backoff (1, 5, 15, 30, 60 menit, lalu tiap 60 menit) hingga **24 jam**. Setelah itu job pindah ke `failed_jobs`, log jadi `failed`, dan Admin bisa klik **Kirim ulang**.
- F3.5 Sebelum mengirim, job mengecek ulang: log belum `sent`, item belum diperpanjang/di-stop. Jika sudah, job selesai tanpa mengirim (`cancelled`).
- F3.6 Job sukses → log `sent`, simpan `sent_at` dan message id dari API WhatsApp.
- F3.7 **Catch-up:** bila pengecekan terlewat (server mati), run berikutnya mengirim reminder yang tertinggal — tetapi jika ada beberapa jadwal tertinggal untuk item yang sama, hanya **yang terdekat** yang dikirim agar grup tidak dibanjiri.
- F3.8 Queue worker berjalan terus (`php artisan queue:work --queue=whatsapp`) dan dipantau supervisor / Task Scheduler Windows.

### F4 — WhatsApp
- F4.1 Pesan dikirim ke **grup WhatsApp** yang ID-nya disimpan di Settings (`whatsapp.group_id`). **1 pesan untuk 1 item** — jika 5 item jatuh tempo di hari yang sama, grup menerima 5 pesan (diberi jeda sesuai rate-limit).
- F4.2 Pengiriman memakai **API WhatsApp internal yang sudah ada**. ITREM cukup membungkusnya dalam satu class `WhatsAppClient` (`sendToGroup($groupId, $message)`). URL & token API disimpan di `.env` (`WHATSAPP_API_URL`, `WHATSAPP_API_TOKEN`), bukan di database. Respons non-2xx / timeout dianggap gagal → job di-retry.
- F4.3 Tidak ada eskalasi: semua reminder langsung dikirim ke grup sesuai jadwal.
- F4.4 Format pesan:

```
⚠️ *REMINDER ITREM* — H-7

*SSL Wildcard *.company.co.id*
Kategori : SSL Certificate
Vendor   : Sectigo
Expired  : Selasa, 1 Des 2026 (7 hari lagi)
PIC      : Bariq Fajar
Status   : Due Soon
Bayar terakhir : Des 2025 · INV-2025-12-0008

Detail: https://itrem.company.co.id/items/12
```

Untuk overdue, header menjadi `🔴 *OVERDUE ITREM* — lewat 3 hari`.

- F4.5 Admin dapat mengirim **pesan uji** dari halaman Settings untuk memastikan API WhatsApp & grup benar.

### F5 — Pengaturan Sistem (Admin)

| Key | Default | Keterangan |
|---|---|---|
| `reminder.check_time` | `09:00` | Jam pengecekan & pengiriman harian |
| `reminder.overdue_interval_days` | `1` | Interval reminder setelah expired |
| `whatsapp.group_id` | – | ID grup WhatsApp tujuan |
| `whatsapp.enabled` | `true` | Matikan sementara semua pengiriman (job tetap antre) |

Perubahan settings tercatat di audit trail dan langsung berlaku pada pengecekan berikutnya.

### F6 — Pembayaran & Dokumen
- F6.1 Setiap pembayaran menyimpan: **periode bulan & tahun**, **nomor invoice**, tanggal bayar, expired lama → baru, catatan, user yang input.
- F6.2 Satu pembayaran per item per periode (unique item + bulan + tahun).
- F6.3 Pembayaran yang salah input bisa diedit/dihapus (soft delete) oleh Admin (tercatat di audit trail). Menghapus pembayaran **tidak** mengembalikan tanggal expired otomatis — Admin mengoreksi expired secara manual.
- F6.4 Halaman **Pembayaran**: daftar semua pembayaran lintas item, filter per bulan/tahun, kategori, vendor; cari berdasarkan nomor invoice.
- F6.5 Lampiran bukti bayar (PDF, gambar, xlsx, docx; maks 10 MB) pada item atau pembayaran.

### F7 — Dashboard (lihat `plan/index.html`)
- KPI: Total Items, Due in 30 Days, Overdue.
- Tabel Upcoming, Board status, Kalender jatuh tempo, Focus card.
- Indikator **antrean WhatsApp**: jumlah reminder `queued` / `failed` (ikon lonceng).

### F8 — Laporan & Export
Item per kategori/vendor/departemen, item overdue, **rekap pembayaran per bulan/tahun** (jumlah item dibayar, item yang belum dibayar di periode tsb.), log reminder WhatsApp. Export `.xlsx`.

### F9 — Audit Trail
Catat create/update/delete/stop/bayar pada item, jadwal, pembayaran, kategori, settings, user: siapa, kapan, nilai lama → baru.

### F10 — User & Akses
Login email + password, reset password, Admin CRUD user & peran.

---

## 7. Alur Utama

### 7.1 Membuat item
1. PIC klik **Add Item** → isi data, pilih kategori *SSL Certificate*, expired 1 Des 2026.
2. Isi jadwal: H-30, H-7, H-1 → preview menampilkan 1 Nov, 24 Nov, 30 Nov.
3. Simpan.

### 7.2 Pengecekan & pengiriman (24 Nov 2026, 09:00)
1. Scheduler menjalankan `reminders:check`.
2. Menemukan jadwal H-7 SSL Wildcard jatuh hari ini → belum ada di `reminder_logs` → buat log `queued` + dispatch job.
3. Worker mengambil job → kirim ke grup WhatsApp.
   - Sukses → log `sent`.
   - API WhatsApp down → job tetap di `jobs`, dicoba lagi 09:01, 09:06, 09:21, … sampai terkirim (maks 24 jam).
4. Jika `reminders:check` tidak sengaja dijalankan lagi hari itu, log sudah ada → tidak dibuat ulang.

### 7.3 Overdue → Bayar & Perpanjang
1. 1–3 Des: item Overdue, pesan overdue terkirim tiap hari 09:00.
2. 3 Des siang: PIC klik **Bayar & Perpanjang**, isi periode **Desember 2026**, nomor invoice `INV-2026-12-0011`, expired baru 1 Des 2027, ubah jadwal menjadi H-30 & H-7, upload bukti bayar.
3. Reminder overdue berhenti; 4 Des tidak ada pesan. Jadwal berikutnya: 1 Nov 2027 & 24 Nov 2027.
4. Desember 2027 dibayar lagi → baris pembayaran baru (Des 2027). Begitu seterusnya sampai item di-stop.

### 7.4 Stop
PIC klik **Stop reminder** → isi alasan "Domain tidak diperpanjang, migrasi ke domain baru" → status Stopped, job yang masih antre untuk item ini dibatalkan saat dieksekusi (F3.5).

---

## 8. Kebutuhan Non-Fungsional

| Aspek | Kebutuhan |
|---|---|
| Zona waktu | `Asia/Jakarta`; H-n dihitung per tanggal kalender lokal. |
| Keandalan | Queue `database`; job tidak hilang saat server restart. Worker dipantau & auto-restart. |
| Idempotensi | Unique key di `reminder_logs` + pengecekan status di dalam job. |
| Performa | Pengecekan harian < 1 menit untuk 10.000 item. Rate-limit pengiriman WhatsApp (mis. 1 pesan / 3 detik) agar nomor tidak diblokir. |
| Keamanan | URL & token API WhatsApp di `.env`; CSRF; otorisasi Policy per peran; file di storage privat. |
| Data | **Soft delete** untuk semua data utama: user, departemen, vendor, kategori, item, jadwal reminder, pembayaran, lampiran (log reminder, settings & audit tidak dihapus — `plan/erd.md` §6). Tidak ada data nominal uang. |
| UI | Inertia + React + TypeScript, mengikuti `plan/Design/design.md` (font 1,2×, sidebar bisa dibuka/tutup); responsif. |

## 9. Rilis Bertahap

| Fase | Isi |
|---|---|
| **MVP** | F1, F2, F3, F4, F5, F6.1–F6.4, F7, F10 |
| **Fase 1.1** | F6.5 (lampiran), F8, F9, import Excel |
| **Fase 2** | Ringkasan mingguan, multi-grup per kategori |

## 10. Keputusan

| Topik | Keputusan |
|---|---|
| Koneksi WhatsApp | Memakai API WhatsApp internal yang sudah ada |
| Eskalasi | Tidak ada — langsung kirim ke grup sesuai jadwal |
| Format pengiriman | 1 pesan untuk 1 item |
| Biaya | Tidak disimpan (v1.4) |
| Pencatatan bayar | Per item per periode (bulan + tahun) dengan nomor invoice |
| Stack & arsitektur | Laravel + Inertia + React + TypeScript + Tailwind; Service–Repository pattern |

### Yang perlu disiapkan dari API WhatsApp internal
- Endpoint & format request untuk kirim ke grup (body, header auth).
- Format ID grup yang dipakai.
- Contoh respons sukses & gagal (untuk menentukan kapan job dianggap berhasil / di-retry).
