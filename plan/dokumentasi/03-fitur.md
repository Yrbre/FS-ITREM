# 03. Fitur dan Aturan Bisnis

Menjelaskan perilaku setiap modul dari sisi sistem beserta aturan bisnis yang ditegakkan kode. Cara pakai layar ada di `docs/manual/`.

[← Kembali ke daftar isi](README.md)

## 1. Ringkasan modul

| Modul | Halaman Inertia | Service utama | Hak akses |
|---|---|---|---|
| Login | `Auth/Login` | `Auth\BausecAuthService` | Tamu |
| Dashboard | `Dashboard` | `DashboardService`, `CalendarService` | Semua role |
| Items & jadwal | `Items/Index`, `Items/Form`, `Items/Show` | `ItemService` | Lihat semua; ubah Admin/Staff |
| Pembayaran | `Payments/Create`, `Payments/Index`, `Payments/Edit` | `PaymentService` | Lihat semua; bayar Admin/Staff; edit/hapus Admin |
| Bukti bayar | (panel di detail item dan Pembayaran) | `AttachmentService` | Semua role |
| Export | (unduhan `.xlsx`) | `ExportService` | Semua role |
| Kalender | `Calendar` | `CalendarService` | Semua role |
| Log Reminder | `Reminders/Index` | `ReminderLogService` | Lihat semua; kirim ulang Admin |
| Master Data | `Master/{Categories,Vendors,Departments}/*` | `CategoryService`, `VendorService`, `DepartmentService` | Semua role |
| Settings Umum | `Settings/General` | `SettingService`, `WhatsAppHealthService` | Admin |
| Settings User | `Settings/Users/*` | `UserService` | Admin |
| Profil | `Profile/Edit` | `UserService` | Semua role |
| Panduan | `Manual/Show` + PDF | `ManualService` | Semua role |

Matriks lengkap: [01-pendahuluan.md](01-pendahuluan.md#6-matriks-hak-akses).

## 2. Login

- Form berisi NIK (`login`), password, dan "ingat saya" (`remember`).
- Kredensial diperiksa ke Bausec; user lokal dibuat atau diperbarui (lihat [06-integrasi.md](06-integrasi.md#1-bausec)).
- Batas 5 percobaan per menit per kombinasi NIK + IP (`throttle:login`). Percobaan ke-6 dibalas HTTP 429.
- Bila password sama dengan NIK, login tetap berhasil dengan flash `warning` agar user mengganti password di Bausec.
- Setelah login, session di-regenerate dan user diarahkan ke halaman tujuan semula atau Dashboard.

## 3. Dashboard

| Bagian | Isi | Aturan |
|---|---|---|
| KPI | Total item, akan expired dalam 30 hari, overdue | Hanya item bukan `stopped`. "30 hari" = `expiry_date` dalam `[hari ini, hari ini + 31)`. Overdue dihitung dari tanggal (`expiry_date < hari ini`), bukan dari status, sehingga item In Progress yang lewat expired tetap terhitung |
| Upcoming | 8 item bukan stopped dengan expired paling awal | Urut `expiry_date`, lalu `id` |
| Board | Kolom Overdue, Due Soon, In Progress, Active | Masing-masing 5 item teratas + jumlah total per status |
| Focus | Item paling mendesak | Expired paling awal; menampilkan sisa hari dan jumlah reminder `sent` pada siklus ini |
| Kalender mini | Sama dengan modul Kalender | Ganti bulan memakai partial reload |

Semua prop dikirim sebagai closure sehingga partial reload hanya menghitung prop yang diminta.

## 4. Items dan jadwal reminder

### 4.1 Data dan validasi

| Field | Aturan |
|---|---|
| `name` | Wajib, maks 150 |
| `category_id`, `pic_id` | Wajib; harus aktif kecuali nilai lama item |
| `vendor_id`, `department_id` | Opsional; harus aktif kecuali nilai lama |
| `start_date` | Opsional, `Y-m-d`, tidak boleh setelah `expiry_date` |
| `expiry_date` | Wajib, `Y-m-d` |
| `notes` | Opsional |
| `schedules[]` | Wajib minimal satu; bilangan bulat 0–365; tidak boleh duplikat |

Simpan item dan sinkron jadwal berjalan dalam satu transaksi, lalu status dihitung ulang.

### 4.2 Daftar item

- Filter: `q` (nama item, nama vendor, nama PIC), `category_id`, `vendor_id`, `pic_id`, `department_id`, `status`, `expiry_from`, `expiry_to`.
- Urutan `sort`: `expiry_date` (default), `-expiry_date`, `name`, `-name`; urutan kedua `id`.
- 20 baris per halaman. Nilai filter yang bukan string atau kosong diabaikan.

### 4.3 Status item

| Status | Kapan |
|---|---|
| `overdue` | Hari ini ≥ `expiry_date` |
| `due_soon` | Hari ini ≥ `expiry_date` − H-n terbesar (jadwal pertama) |
| `active` | Selain dua kondisi di atas |
| `in_progress` | Diset manual; tidak diubah otomatis |
| `stopped` | Diset manual dengan alasan; tidak diubah otomatis |

- "Hari ini" selalu dihitung di server dalam `Asia/Jakarta`.
- Status dihitung ulang saat item dibuat/diubah, saat dibayar, dan oleh `reminders:check` setiap hari.

### 4.4 Transisi status manual

| Aksi | Syarat | Hasil |
|---|---|---|
| Tandai In Progress | Status `active`, `due_soon`, atau `overdue` | `in_progress`. Reminder tetap dikirim |
| Batal In Progress | Status `in_progress` | Status dihitung ulang dari tanggal |
| Stop | Belum `stopped`; alasan wajib (maks 255) | `stopped`, mencatat `stopped_at`, `stopped_by`, `stop_reason`. Reminder berhenti; job antre dibatalkan saat diproses |
| Aktifkan kembali | Status `stopped` | Status dihitung ulang; data stop dikosongkan |
| Hapus | – | Soft delete. Jadwal dan pembayaran tetap; job antre dibatalkan saat diproses |

Transisi tidak sah ditolak dengan pesan (`DomainException`).

### 4.5 Detail item

Menampilkan data item, jadwal dengan tanggal kirim dan statusnya pada siklus ini, riwayat pembayaran beserta bukti bayar, dan 20 log reminder terakhir.

| Status jadwal | Asal |
|---|---|
| `terkirim` | Log `sent` |
| `gagal` | Log `failed` |
| `dilewati` | Log `cancelled`, atau belum ada log dan tanggal kirim sudah lewat |
| `menunggu` | Log `queued`, atau belum ada log dan tanggal kirim hari ini/ke depan |

## 5. Reminder

### 5.1 Pengecekan harian (`reminders:check`)

Dijalankan scheduler pada jam `reminder.check_time` (default 09:00 WIB). Untuk setiap item bukan `stopped` dan tidak terhapus (diproses per 500 baris):

1. Status item dihitung ulang.
2. `sisa = expiry_date − hari ini` (hari kalender).
3. Bila `sisa > 0`: ambil jadwal yang tanggal kirimnya sudah tiba (`days_before ≥ sisa`).
   - Jadwal dengan `days_before` terkecil → log `queued` + job WhatsApp.
   - Jadwal lain yang tertinggal → log `cancelled` dengan error `dilewati: catch-up`.
4. Bila `sisa ≤ 0`: kirim reminder `overdue` hanya bila `(-sisa) mod interval = 0`. Hari overdue yang terlewat (server mati) tidak dikirim susulan.
5. Log dibuat lewat kunci unik; bila sudah ada, tidak ada job kedua.

Aturan lain:

- Interval overdue (`reminder.overdue_interval_days`) 1–30 hari; minimal dipakai 1.
- Target pesan = `WHATSAPP_GROUP_ID` saat log dibuat.
- Job di-dispatch setelah transaksi commit.
- Simulasi tanggal: `php artisan reminders:check --date=YYYY-MM-DD`.

### 5.2 Format pesan

```
*REMINDER ITREM* — H-7          (atau *OVERDUE ITREM* — lewat 3 hari)

*Nama Item*
Kategori : ...
Vendor   : ...                  (hilang bila kosong)
Expired  : Senin, 8 Des 2026 (7 hari lagi)
PIC      : ...
Status   : Due Soon
Bayar terakhir : Des 2025 · INV-001   (hilang bila belum ada pembayaran)

Detail: {APP_URL}/items/{id}
```

### 5.3 Pengiriman (job `SendWhatsAppReminder`)

| Kondisi saat job diproses | Hasil |
|---|---|
| Log bukan `queued` | Selesai tanpa kirim |
| Item terhapus, `stopped`, atau `expiry_date` ≠ `cycle_expiry_date` (sudah dibayar) | Log `cancelled` |
| Saklar `whatsapp.enabled` mati | Job dilepas ke antrean lagi 600 detik; log tetap `queued` |
| Kirim sukses | Log `sent`, `sent_at`, `provider_message_id` |
| Timeout respons (melewati `WHATSAPP_TIMEOUT`) | Log `failed` tanpa retry otomatis (pesan mungkin sudah masuk) |
| Error lain (koneksi, HTTP non-2xx, `success` ≠ true) | `attempts` dan `error` dicatat; retry dengan jeda 60, 300, 900, 1800, 3600 detik (jeda terakhir berulang) |
| Lewat 24 jam sejak dispatch | Log `failed` (`failed()` job) |

- `attempts` bertambah setiap kali API dipanggil.
- Batas kirim merata: 1 pesan per `ceil(60 / WHATSAPP_PER_MINUTE)` detik (default 12 detik). Job yang belum dapat jatah dilepas kembali tepat sisa jendela; tidak memanggil API.
- Pesan uji dari Settings tidak terkena batas ini dan tidak membuat log.

### 5.4 Kirim ulang (Admin)

- Hanya log `failed`. Perubahan status ke `queued` dilakukan atomik sehingga klik ganda tidak membuat job kedua.
- `attempts` direset ke 0, `error` dikosongkan, `target` diganti `WHATSAPP_GROUP_ID` saat ini.

### 5.5 Log Reminder dan badge antrean

- Filter: `status`, `type`, `date_from`, `date_to` (terhadap `scheduled_for`). Terbaru dulu, 20 per halaman.
- Shared prop `queue_stats` berisi jumlah log `queued` dan `failed` untuk badge di topbar.

## 6. Pembayaran (Bayar & Perpanjang)

### 6.1 Validasi

| Field | Aturan |
|---|---|
| `period_month` | Wajib, 1–12 |
| `period_year` | Wajib, 2000–2100 |
| `invoice_no` | Wajib, maks 100 |
| `paid_at` | Wajib, `Y-m-d` |
| `notes` | Opsional |
| `new_expiry_date` | Wajib, `Y-m-d`, harus setelah `expiry_date` item saat ini |
| `schedules[]` | Wajib, seperti form item |
| `files[]` | Opsional, maks 10, aturan sama dengan bukti bayar |

### 6.2 Aturan bayar

- Item `stopped` tidak bisa dibayar; harus diaktifkan kembali dulu.
- Satu periode (bulan/tahun) hanya sekali per item. Bila periode sudah dibayar, error menampilkan nomor invoice dan `existing_payment_id`.
- Bila periode yang sama pernah dihapus, baris lama dipulihkan dan diisi data baru.
- Dalam satu transaksi: simpan pembayaran (`previous_expiry_date` = expired lama), ganti `expiry_date` item, lepas `in_progress`, sinkron jadwal, hitung ulang status.
- Job reminder siklus lama yang masih antre otomatis `cancelled` saat diproses.
- Bukti bayar disimpan setelah pembayaran sukses. Gagal simpan file tidak membatalkan pembayaran; user diminta menambahkan lagi.
- Nilai awal form: periode = bulan/tahun expired saat ini, tanggal bayar = hari ini.

### 6.3 Edit dan hapus (Admin)

- Edit hanya mengubah data pembayaran. `expiry_date` item tidak berubah.
- Periode hasil edit tidak boleh bentrok dengan pembayaran lain item yang sama, termasuk yang sudah dihapus.
- Hapus = soft delete. Expired item tidak dikembalikan (koreksi manual lewat edit item). Bukti bayarnya ikut masuk backup.

### 6.4 Daftar pembayaran

Filter `month`, `year`, `category_id`, `vendor_id`, `q` (nomor invoice atau nama item). Periode terbaru dulu, 20 per halaman.

## 7. Bukti bayar

| Aturan | Nilai |
|---|---|
| Tipe | PDF, JPG/JPEG; diperiksa dari ekstensi dan isi file (`mimes` + `mimetypes`) |
| Ukuran | Maks 5 MB per file |
| Jumlah | 1–10 file per unggah; jumlah per pembayaran tidak dibatasi |
| Lokasi | Disk `INVOICE_DISK`, path `invoices/{YYYY}/{MM}/{payment_id}/{uuid}.{ext}` |
| Nama asli | Disimpan di `original_name`, dipakai saat unduh |
| Lihat | Ditampilkan inline di browser dengan `X-Content-Type-Options: nosniff` |
| Hapus | Soft delete (backup) |
| Pulihkan | Selama masa backup dan pembayarannya masih ada |
| Purge | `attachments:purge` harian menghapus permanen file dan baris yang dihapus lebih dari `INVOICE_RETENTION_DAYS` (default 30) hari |

- Unggah banyak file bersifat semua atau tidak sama sekali.
- Disk dicatat per file. Mengganti `INVOICE_DISK` hanya berlaku untuk unggahan baru.
- Purge: bila folder `invoices` di disk tidak terbaca (share jaringan putus), baris dilewati dan dicoba lagi besok. Bila hanya file yang hilang, baris tetap dihapus dengan log `warning`.

## 8. Export Excel

| Export | Route | Filter | Nama file |
|---|---|---|---|
| Items | `GET /items/export` | Sama dengan daftar item (§4.2) | `ITREM-Items-YYYYMMDD-HHmm.xlsx` |
| Pembayaran | `GET /payments/export` | Sama dengan daftar pembayaran (§6.4) | `ITREM-Pembayaran-YYYYMMDD-HHmm.xlsx` |

- Batas 10.000 baris (`itrem.export.max_rows`). Di atas itu ditolak dengan pesan agar filter dipersempit.
- Pembayaran terhapus tidak ikut.
- Isi: judul, waktu ekspor dan nama pengekspor, ringkasan filter, lalu Excel Table (`TabelItems`/`TabelPembayaran`) dengan header beku dan filter.
- Kolom Items: No, Nama Item, Kategori, Vendor, Departemen, PIC, Status (berwarna), Tanggal Mulai, Tanggal Expired, Sisa Hari, Jadwal Reminder, Pembayaran Terakhir, Alasan Stop, Catatan.
- Kolom Pembayaran: No, Periode, No. Invoice, Item, Kategori, Vendor, Tanggal Bayar, Expired Lama, Expired Baru, Jumlah Bukti Bayar, Diinput Oleh, Catatan.
- Setiap export dicatat di log `info` (user, tipe, filter, jumlah baris).

## 9. Kalender

- Parameter `?month=YYYY-MM`; nilai tidak valid diganti bulan berjalan (WIB).
- Menampilkan item bukan `stopped` yang expired di bulan itu, dikelompokkan per tanggal.
- Warna tanggal mengikuti status terburuk: overdue, due soon, in progress, active.

## 10. Master Data

| Data | Field | Aturan khusus |
|---|---|---|
| Kategori | `name` (maks 100), `code` (maks 30), `description` | `code` diubah ke huruf besar; unik termasuk baris terhapus. Ikon dan warna dari `itrem.category_styles` berdasarkan kode |
| Vendor | `name` (maks 150), `notes` | – |
| Departemen | `name` (maks 100), `code` (maks 30) | `code` unik termasuk baris terhapus |

- Pencarian `q`, urut nama, 20 per halaman. Daftar kategori menampilkan jumlah item aktif.
- Hapus = soft delete. Item yang memakai data itu tetap menampilkannya.

## 11. Settings

### 11.1 Umum (Admin)

| Setting | Key | Tipe | Default | Validasi |
|---|---|---|---|---|
| Jam pengecekan | `reminder.check_time` | `time` | `09:00` | `H:i` |
| Interval overdue | `reminder.overdue_interval_days` | `int` | `1` | 1–30 |
| Pengiriman aktif | `whatsapp.enabled` | `bool` | `true` | boolean |

Halaman juga menampilkan (hanya baca) ID grup dan penerima email dari `.env`, status koneksi WhatsApp, serta tombol:

| Tombol | Perilaku |
|---|---|
| Kirim pesan uji | Kirim sinkron ke grup; tidak membuat log; tidak terkena rate limit |
| Kirim email uji | Kirim sinkron ke `WHATSAPP_ALERT_EMAILS`; error SMTP langsung tampil |
| Cek sekarang | Menjalankan pengecekan kesehatan WhatsApp |
| Restart WhatsApp | Restart session; bila session hilang, start ulang. Bisa sampai ±2 menit |

Perubahan jam pengecekan berlaku tanpa restart karena `schedule:run` membaca setting setiap menit.

### 11.2 User (Admin)

- User dibuat otomatis saat login Bausec pertama; tidak ada tambah user atau reset password.
- Admin hanya mengubah No. HP dan departemen, atau menghapus user (soft delete = blokir akses).
- Admin tidak bisa menghapus dirinya sendiri.

## 12. Profil

- User mengubah nama (maks 100), email (opsional, unik termasuk baris terhapus), No. HP (maks 30), dan departemen.
- Nama dan email ditimpa Bausec saat login berikutnya bila Bausec mengirim nilainya. Password dikelola Bausec.

## 13. Panduan

- Isi dari `docs/manual/bab/*.md`; daftar bab per role di `docs/manual/manual.php`. Bab bernomor otomatis; file `99-*` (lampiran) tanpa nomor.
- User melihat panduan role sendiri. Admin bisa memilih role lain lewat `?role=`. Role tidak dikenal = 404; role lain tanpa hak Admin = 403.
- PDF dibuat dompdf dan di-cache di `storage/app/private/manual/ITREM-Manual-{Role}.pdf`. PDF dibuat ulang bila bab, gambar (`public/manual/img`), `manual.php`, atau template `resources/views/pdf/manual.blade.php` lebih baru dari cache.

## 14. Pemantauan WhatsApp

- `whatsapp:health` tiap 5 menit memanggil status session dan menyimpan hasil di setting `whatsapp.health` (JSON).
- Saat berubah menjadi terputus, email peringatan dikirim ke `WHATSAPP_ALERT_EMAILS`, lalu diulang paling sering sekali per 6 jam selama masih terputus.
- Tanpa penerima, tidak ada email dan email langsung terkirim begitu penerima diisi.
- Shared prop `whatsapp_health` (connected, state, since) dipakai indikator di tampilan.

Detail endpoint: [06-integrasi.md](06-integrasi.md#2-wwebjs-api-whatsapp).
