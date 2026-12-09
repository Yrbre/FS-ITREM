# M4 — Engine Reminder, Queue WhatsApp, Settings
> **Revisi 27 Nov 2026 (keputusan user):** tidak ada **biaya item** (`items.cost`) maupun **jumlah bayar** (`payments.amount`) — ITREM tidak menyimpan nominal uang; **lokasi dihapus** (tabel `locations`, `items.location_id`); **vendor cukup nama & catatan**. Stop reminder tetap bisa **diaktifkan kembali**. Bagian dokumen ini yang masih menyebut biaya/jumlah/lokasi/kontak vendor dianggap tidak berlaku.

> Bergantung pada: M3. Fitur PRD: F3, F4, F5. Keputusan terkait: **K4 (spesifikasi API WhatsApp internal)**.
> Milestone paling kritis — fokus utama pada tes, karena target PRD "0 pesan ganda" & "≥ 99% tepat waktu".

## 1. Backend

> **Struktur kode** (Service–Repository, `m0-ringkasan.md` §3.3): command `reminders:check` & job `SendWhatsAppReminder` hanya entry point. Logika ada di `ReminderCheckService` (§1.3), `ReminderMessageService` (§1.2), `ReminderLogService` (`send` dipanggil job, `markFailed`, kirim ulang, `queueStats` — kode di ERD §3.3); query log di `ReminderLogRepository`; item kandidat dari `ItemRepository::dueForCheck()`; adapter API di `App\Services\WhatsApp\WhatsAppClient`. Settings umum lewat `SettingService`.

### 1.1 `App\Services\WhatsApp\WhatsAppClient` (adapter API luar)
- `sendToGroup(string $groupId, string $message): string` → mengembalikan message id (atau `''` bila API tidak memberi id).
- Pakai `Http::withToken(config('itrem.whatsapp.token'))->timeout(15)->post(...)`; non-2xx / timeout → **lempar exception** (job retry).
- Body & path request **menunggu K4**. Sampai spesifikasi ada, ditulis sesuai asumsi `{group_id, message}` dan diuji dengan `Http::fake()`.

### 1.2 `App\Services\ReminderMessageService`
- `build(Item $item, ReminderType $type, Carbon $today): string` — format persis PRD F4.4. Header `⚠️ *REMINDER ITREM* — H-n` atau `🔴 *OVERDUE ITREM* — lewat n hari`. Baris yang datanya kosong (vendor, biaya, bayar terakhir) dihilangkan. Rupiah format `Rp 4.500.000`, tanggal bahasa Indonesia. Link `route('items.show', $item)` memakai `APP_URL`.
- Pesan disimpan di `reminder_logs.message` saat log dibuat (retry mengirim teks yang sama).

### 1.3 `ReminderCheckService::run(Carbon $today)` + command tipis `reminders:check` (ERD §3.2)
- Proses item `status != stopped`, `chunkById(500)`.
- **Scheduled**: jadwal yang tanggal kirimnya ≤ hari ini dan belum punya log; jika hari ini < expiry → kirim **hanya yang `days_before` terkecil**, sisanya dicatat log `cancelled` (alasan "dilewati: catch-up") agar tidak diproses lagi.
- **Overdue**: hari ini ≥ expiry dan `(hari ini − expiry) % overdue_interval_days == 0` → log `overdue`.
- Insert log memakai unique key; duplikat ditangkap (`insertOrIgnore` / tangkap `UniqueConstraintViolationException`) → **tidak dispatch** job kedua.
- Dispatch `SendWhatsAppReminder($log->id)` **setelah commit** (`afterCommit`).
- Panggil `ItemService::refreshStatus()` tiap item.
- Opsi `--date=Y-m-d` untuk tes/simulasi.
- Output ringkas: jumlah queued, skipped.
- Target performa: < 1 menit untuk 10.000 item (diuji dengan factory sekali, tidak dijadikan tes CI).

### 1.4 Job `SendWhatsAppReminder` (ERD §3.3)
- `queue = whatsapp`, `retryUntil = +24 jam`, `backoff = [60, 300, 900, 1800, 3600]`, middleware `RateLimited('whatsapp')` (20/menit).
- Urutan cek di `handle`: log bukan `queued` → selesai; item stopped/soft-deleted atau `expiry_date != cycle_expiry_date` → `cancelled`; `whatsapp.enabled = false` → `release(600)`; kirim; sukses → `sent`, `sent_at`, `provider_message_id`.
- Setiap percobaan `attempts++`, simpan `error` terakhir.
- `failed()` → log `failed` + error.
- Job hanya untuk tipe `scheduled` & `overdue`. Pesan uji tidak lewat job (lihat §1.6).

### 1.5 Scheduler (`routes/console.php`)
- `Schedule::command('reminders:check')->dailyAt(app(SettingService::class)->get('reminder.check_time'))->timezone('Asia/Jakarta')->withoutOverlapping()->onOneServer()`.
- `SettingService::get` harus aman saat tabel belum ada (sudah di M1).

### 1.6 Halaman Settings Umum (F5) & pesan uji (F4.5)
- Field: `reminder.check_time` (HH:MM), `reminder.overdue_interval_days` (1–30), `whatsapp.group_id`, `whatsapp.enabled`. Simpan → `updated_by`, hapus cache.
- **Kirim pesan uji**: dikirim **langsung (sinkron)** lewat `WhatsAppClient`, hasil sukses/gagal ditampilkan di halaman. Tidak membuat `reminder_logs` (kolom `item_id` wajib di ERD). → enum `ReminderType::Test` tetap ada tapi tidak dipakai di MVP.
- Tampilkan status konfigurasi: `WHATSAPP_API_URL` terisi atau tidak (tanpa menampilkan token).

### 1.7 Log reminder & kirim ulang
- Halaman log: filter status/tipe/tanggal, paginate.
- **Kirim ulang** (admin) untuk log `failed`: set `queued`, `attempts = 0`, dispatch job baru.
- Shared prop `queue_stats` di `HandleInertiaRequests` diisi dari `reminder_logs` (`queued`, `failed`) — sebagai lazy closure (`fn () => ...`) agar hanya dihitung saat dirender.

### 1.8 Tes (wajib)
| Skenario | Harapan |
|---|---|
| H-7 jatuh hari ini | 1 log queued + 1 job |
| Command dijalankan 2× hari yang sama | tetap 1 log, 1 job |
| Server mati, H-30 & H-7 tertinggal | hanya H-7 dikirim, H-30 `cancelled` |
| Expired 3 hari lalu, interval 1 | log overdue hari ini |
| Interval 2, lewat 3 hari | tidak ada log |
| Item stopped | tidak ada log |
| Job: item sudah diperpanjang sebelum job jalan | log `cancelled`, API tidak dipanggil |
| Job: API 500 | exception, log tetap `queued`, `attempts` naik, `error` terisi |
| Job: sukses | `sent`, `sent_at`, message id |
| Job: `whatsapp.enabled=false` | di-release, API tidak dipanggil |
| `failed()` | log `failed` |
| Format pesan H-7 & overdue | sama dengan contoh PRD F4.4 |
| Settings: non-admin 403; simpan menghapus cache | |
| Kirim ulang log failed | status queued + job didispatch |

## 2. Frontend
- `Pages/Settings/General.tsx` (di `SettingsLayout`): form 4 field (`useForm`) + kartu "Pesan uji" (tombol dengan state loading `processing`, hasil dari `flash`) + info status API.
- `Pages/Reminders/Index.tsx`: tabel log (Item, Tipe, Jadwal kirim, Status badge, Percobaan, Error terpotong + tooltip, Terkirim) + filter reaktif + tombol **Kirim ulang** untuk `failed` (`can.admin`, `router.post` dengan `preserveScroll`).
- Lonceng topbar: dot merah bila `queue_stats.failed > 0`; dropdown "Antre: n · Gagal: n" + link ke `reminders.index`. Halaman Reminders me-refresh angka setiap 30 detik dengan `router.reload({ only: ['logs', 'queue_stats'] })` (polling Inertia, tanpa websocket).
- Detail item (M3): kartu log reminder memakai `StatusBadge` `reminder_status`.

## 3. Kontrak

| Route name | Method & URL | Page Inertia | Props | Field |
|---|---|---|---|---|
| `settings.general.edit` | GET `/settings/general` | `Settings/General` | `settings: { check_time, overdue_interval_days, group_id, enabled }`, `api_configured` (bool) | – |
| `settings.general.update` | PUT `/settings/general` | redirect + flash | – | `check_time`, `overdue_interval_days`, `group_id`, `enabled` |
| `settings.general.test` | POST `/settings/general/test` | redirect + flash `success` / `error` (isi error API) | – | – |
| `reminders.index` | GET `/reminders` | `Reminders/Index` | `logs` (paginator, tiap baris + `item{id,name}`), `filters` | – |
| `reminders.retry` | POST `/reminders/{log}/retry` | redirect back + flash | – | – |

## 4. Operasional (dokumentasi di README)
- Dev: `composer run dev` sudah menjalankan server, Vite & `queue:listen`; tambahkan `--queue=whatsapp,default`.
- Prod: `npm run build` sekali saat deploy (React dibundel, tidak perlu Node di server setelah build).
- Prod (Windows): Task Scheduler tiap 1 menit `php artisan schedule:run`, dan worker `php artisan queue:work --queue=whatsapp --tries=0` yang auto-restart (Task Scheduler "on failure restart" atau NSSM). Detail final menyesuaikan server prod.

## 5. Kriteria Selesai
- Semua tes §1.8 lulus, typecheck & build sukses.
- Simulasi lokal: `php artisan reminders:check --date=2026-11-24` dengan `Http::fake` / endpoint dummy → log terkirim.
- **Spesifikasi API WhatsApp (K4) sudah diterima** dan `WhatsAppClient` disesuaikan; pesan uji sukses ke grup sungguhan (dicoba user).

## 6. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §1 (+ README §4) | ya |
| frontend | §2 | ya |
