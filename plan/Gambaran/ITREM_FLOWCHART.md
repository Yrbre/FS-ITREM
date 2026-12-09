# ITREM · IT Reminder Management — Flowchart

Disusun dari source code branch `dev` (`72ad8c7`), diperbarui 8 Desember 2026, ditambah dokumen deploy `plan/deploy-jenkins.md` dan `plan/dokumentasi/14-deploy-production.md`. Pasangan dokumen: `ITREM_SYSTEM_OVERVIEW.png` (poster) dan `ITREM_SYSTEM_GUIDE.pdf` (panduan lengkap).

**Singkatan path**

| Singkatan | Path |
|---|---|
| `S/` | `app/Services/` |
| `R/` | `app/Repositories/` |
| `C/` | `app/Http/Controllers/` |
| `J/` | `app/Jobs/` |
| `M/` | `database/migrations/` |
| `DJ` | `plan/deploy-jenkins.md` |
| `DP` | `plan/dokumentasi/14-deploy-production.md` |

**Nama yang dipakai di ketiga dokumen**

- Proses bisnis: BP-01 Login & role · BP-02 Catat item + jadwal H-n · BP-03 Cek harian · BP-04 Kirim WhatsApp · BP-05 Tindak lanjut (In Progress / Stop / Aktifkan kembali) · BP-06 Bayar & Perpanjang · BP-07 Cek koneksi WhatsApp + email peringatan · BP-08 Purge bukti bayar.
- Status item (`app/Enums/ItemStatus.php`): Active, Due Soon, In Progress, Overdue, Stopped.
- Status log reminder (`app/Enums/ReminderStatus.php`): Queued, Sent, Failed, Cancelled. Tipe log (`ReminderType.php`): Scheduled, Overdue, Manual, Test.
- Role (`app/Enums/UserRole.php`): Admin, Staff, Manager.

---

## 1. Arsitektur sistem

```mermaid
flowchart LR
    U[User browser<br/>Admin / Staff / Manager] -->|HTTP| WEB[Laravel 12 + Inertia v3<br/>React 19 TS]
    WEB -->|POST /api/auth/login HTTPS| BAU[Bausec SSO]
    WEB --> DB[(SQL Server 2016<br/>dev: db_itrem_dev)]
    WEB -->|bukti bayar| DISK[(invoice_share<br/>share SYSTEM, di Linux mount /mnt/SYSTEM)]
    TS[cron /etc/cron.d/itrem-scheduler<br/>www-data, php8.3 schedule:run tiap menit] --> SCH[routes/console.php]
    SCH -->|reminders:check| DB
    SCH -->|whatsapp:health| WA
    SCH -->|attachments:purge| DISK
    DB -->|tabel jobs| WK[systemd itrem-queue, rencana<br/>queue:work --queue=whatsapp,default]
    WK -->|POST /client/sendMessage| WA[wwebjs-api<br/>WhatsApp gateway]
    WA --> GRP[Grup WhatsApp tim IT]
    WK -->|SMTP| MAIL[Email peringatan<br/>WHATSAPP_ALERT_EMAILS]
    JK[Jenkins svr-cicd] -.->|deploy release| WEB
```

| Komponen | Kondisi saat ini | Sumber |
|---|---|---|
| Database | SQL Server 2016 (`DB_CONNECTION=sqlsrv`); dev `db_itrem_dev` di 172.16.11.72:1433, driver ODBC 17 + `pdo_sqlsrv` untuk PHP 8.3. Migration kompatibel SQL Server: `noActionOnDelete` pengganti RESTRICT, unique terfilter `nik`/`email`, unique gabungan `reminder_logs` | `config/database.php:100`, `M/2026_01_01_000004…:14`, `M/2026_01_01_000006…:18,31`, `M/2026_12_01_000001…:25-26` |
| Tes otomatis | SQLite `:memory:`, tidak menyentuh SQL Server | `phpunit.xml:26-27` |
| Server app dev | `svr-ctc-dev` 172.16.10.39 (Ubuntu 22.04), Nginx port 9119, PHP-FPM 8.3 berdampingan dengan PHP 8.1 milik aplikasi lain (`php` default tetap 8.1; ITREM memanggil `php8.3`) | `DP` §3B, P3–P6 |
| Server produksi | Belum ditentukan (IP, port, DB masih placeholder) | `DP` §3C |

## 2. Alur request (login → role → proses)

```mermaid
flowchart TD
    A[GET /login] --> B[POST /login<br/>throttle:login 5/menit per NIK+IP<br/>AppServiceProvider.php:230]
    B --> C[C/AuthController.php:29 store]
    C --> D[S/Auth/BausecAuthService.php:31 login]
    D --> E{Bausec bisa dihubungi?}
    E -- Tidak --> E1[Flash: Server login Bausec tidak bisa dihubungi<br/>AuthController.php:37-40]
    E -- Ya --> F{HTTP 4xx?<br/>BausecAuthService.php:43}
    F -- Ya --> R[Tolak: NIK atau password salah.]
    F -- Tidak --> G{Ada role app IT-REM?<br/>BausecAuthService.php:77}
    G -- Tidak --> R
    G -- Ya --> H[IT-admin = Admin, Manager = Manager, lainnya = Staff<br/>BausecAuthService.php:21]
    H --> I[⚠ Petakan field nik/name/email<br/>BausecAuthService.php:56-63]
    I --> J[S/UserService.php:49 syncFromBausec<br/>cocokkan hanya NIK]
    J --> K{User lokal di-soft delete?}
    K -- Ya --> R
    K -- Tidak --> L[Auth::login + regenerate session]
    L --> M{Route}
    M -- semua role --> N[Dashboard, Items, Pembayaran, Calendar,<br/>Master Data, Log Reminder, Panduan, Export]
    M -- can:manage-items Admin/Staff --> O[Tambah/ubah/hapus item, aksi status, Bayar]
    M -- can:admin --> P[Settings, User, edit/hapus pembayaran,<br/>Kirim ulang, edit Panduan]
```

> ⚠ Nama field respons Bausec dan kode HTTP untuk password salah masih tebakan (komentar `shortcut:` di `BausecAuthService.php:56`). **? perlu dikonfirmasi** dengan contoh respons asli.

## 3. Alur proses end-to-end

```mermaid
flowchart TD
    A[BP-01 Login] --> B[BP-02 Admin/Staff catat item + jadwal H-n]
    B --> C[Status dihitung: Active / Due Soon / Overdue]
    C --> D[BP-03 reminders:check di jam Settings]
    D --> E{Tanggal kirim jatuh hari ini?}
    E -- Tidak --> D
    E -- Ya --> F[Log Queued + job SendWhatsAppReminder]
    F --> G[BP-04 worker kirim ke grup WA]
    G --> H{Berhasil?}
    H -- Ya --> I[Log Sent]
    H -- Tidak, error API --> J[Retry 1/5/15/30/60 mnt s.d. 24 jam]
    J --> K[Log Failed → Admin Kirim ulang]
    I --> L{Tindak lanjut user}
    L -- In Progress --> D
    L -- Stop --> M[Stopped: reminder berhenti]
    L -- BP-06 Bayar & Perpanjang --> N[Expired baru, jadwal baru, siklus baru]
    N --> D
    M -- Aktifkan kembali --> D
```

## 4. Status entitas utama

### 4.1 Item

```mermaid
stateDiagram-v2
    [*] --> Active: create item
    Active --> DueSoon: masuk H-n terbesar
    DueSoon --> Overdue: tanggal expired tiba
    Active --> Overdue: expired sudah lewat saat disimpan
    Active --> InProgress: markInProgress
    DueSoon --> InProgress: markInProgress
    Overdue --> InProgress: markInProgress
    InProgress --> Active: cancelInProgress / Bayar (dihitung ulang)
    InProgress --> DueSoon: cancelInProgress (dihitung ulang)
    InProgress --> Overdue: cancelInProgress (dihitung ulang)
    Overdue --> Active: Bayar & Perpanjang (dihitung ulang)
    DueSoon --> Active: Bayar & Perpanjang (dihitung ulang)
    Active --> Stopped: stop + alasan
    DueSoon --> Stopped: stop + alasan
    Overdue --> Stopped: stop + alasan
    InProgress --> Stopped: stop + alasan
    Stopped --> Active: reactivate (dihitung ulang)
```

| Transisi | Siapa | File |
|---|---|---|
| Hitung ulang Active / Due Soon / Overdue | Sistem saat simpan item, bayar, dan `reminders:check` | `S/ItemService.php:96` `refreshStatus`, `:202` `computedStatus` |
| → In Progress | Admin, Staff | `S/ItemService.php:106` (hanya dari Active/Due Soon/Overdue) |
| In Progress → dihitung ulang | Admin, Staff | `S/ItemService.php:116` |
| → Stopped (+ `stopped_at`, `stopped_by`, `stop_reason`) | Admin, Staff | `S/ItemService.php:126` |
| Stopped → dihitung ulang | Admin, Staff | `S/ItemService.php:141` |
| Bayar → status sementara Active lalu dihitung ulang | Admin, Staff | `S/PaymentService.php:96-98` |

Catatan: `refreshStatus` tidak mengubah item In Progress dan Stopped (`ItemService.php:98`). Item In Progress **tetap** diproses `reminders:check` (`R/ItemRepository.php:165-170` hanya mengecualikan Stopped).

### 4.2 Log reminder

```mermaid
stateDiagram-v2
    [*] --> Queued: cek harian, jadwal jatuh hari ini
    [*] --> Cancelled: catch-up, jadwal tertinggal yang bukan H-n terkecil
    Queued --> Sent: API WA sukses
    Queued --> Cancelled: item dihapus / Stopped / expired berubah
    Queued --> Failed: timeout respons atau retry lewat 24 jam
    Failed --> Queued: Admin Kirim ulang
```

| Transisi | File |
|---|---|
| Buat log Queued / Cancelled | `S/ReminderCheckService.php:68-91`, `R/ReminderLogRepository.php:23` |
| Queued → Cancelled saat dieksekusi | `S/ReminderLogService.php:39-43` |
| Queued → Sent | `S/ReminderLogService.php:60`, `R/ReminderLogRepository.php:88` |
| Queued → Failed (timeout) | `S/ReminderLogService.php:52-55` |
| Queued → Failed (24 jam) | `J/SendWhatsAppReminder.php:24,53` |
| Failed → Queued | `S/ReminderLogService.php:76`, `R/ReminderLogRepository.php:104` |

## 5. Pola status per siklus

```mermaid
flowchart LR
    A[Active] --> B[Due Soon<br/>sejak H-n terbesar] --> C[Overdue<br/>sejak hari expired]
    C -->|Bayar & Perpanjang| A
    B -->|Bayar & Perpanjang| A
    A & B & C -.->|manual| D[In Progress]
    A & B & C & D -.->|manual + alasan| E[Stopped]
```

## 6. Proses bisnis

### BP-01 Login & role

Lihat bagian 2. Route `routes/web.php:21-24`; otorisasi di `routes/web.php:27-88` dan `app/Providers/AppServiceProvider.php:228,235`.

### BP-02 Catat item + jadwal H-n

```mermaid
flowchart TD
    A[POST /items<br/>can:create Item, routes/web.php:45-48] --> B[ItemRequest: jadwal min 1,<br/>tiap H-n 0-365, unik<br/>app/Http/Requests/ItemRequest.php:29-30]
    B --> C[C/ItemController.php:49 store]
    C --> D[S/ItemService.php:66 create<br/>transaksi DB]
    D --> E[R/ItemRepository create, status Active]
    E --> F[R/ReminderScheduleRepository.php:22 sync<br/>yang hilang soft delete, yang pernah dihapus restore]
    F --> G[S/ItemService.php:96 refreshStatus]
    G --> H{hari ini >= expired?}
    H -- Ya --> O[Overdue]
    H -- Tidak --> I{hari ini >= expired - H-n terbesar?}
    I -- Ya --> DS[Due Soon]
    I -- Tidak --> AC[Active]
```

### BP-02 lanjutan: ubah nama item → rename folder bukti bayar (M19)

```mermaid
flowchart TD
    A[PUT /items/item<br/>C/ItemController.php:82 update] --> B[S/ItemService.php:77 update<br/>transaksi DB: item + jadwal + refreshStatus]
    B --> C{Nama item berubah?<br/>:86}
    C -- Tidak --> OK[Flash sukses]
    C -- Ya --> D[S/AttachmentService.php:159 renameItemFolders]
    D --> E[Bukti bayar item, termasuk yang terhapus<br/>format baru saja, per disk dan bulan]
    E --> F[Pindah folder lalu update attachments.path<br/>:193 moveFolder]
    F --> G{Berhasil semua?}
    G -- Ya --> OK
    G -- Tidak --> W[Item tetap tersimpan, file di folder lama<br/>flash warning, ItemController.php:92-94]
```

### BP-03 Cek harian (`reminders:check`)

```mermaid
flowchart TD
    A[schedule:run tiap menit] --> B{Jam = reminder.check_time?<br/>routes/console.php:25-29}
    B -- Tidak --> Z[selesai]
    B -- Ya --> C[S/ReminderCheckService.php:27 run]
    C --> D[R/ItemRepository.php:164 dueForCheck<br/>semua item kecuali Stopped, per 500]
    D --> E[refreshStatus per item<br/>ReminderCheckService.php:35]
    E --> F{sisa hari > 0?<br/>:51}
    F -- Ya --> G[Jadwal dengan H-n >= sisa hari<br/>:53]
    G --> H[H-n terkecil = Queued,<br/>sisanya Cancelled 'dilewati: catch-up'<br/>:54-57]
    F -- Tidak --> I{hari lewat habis dibagi interval?<br/>:58}
    I -- Ya --> J[Overdue = Queued<br/>hari H-0 ikut, pesan 'hari ini']
    I -- Tidak --> Z
    H --> K[Pesan dibuat<br/>S/ReminderMessageService.php:108]
    J --> K
    K --> L[createUnlessExists<br/>R/ReminderLogRepository.php:23]
    L --> M{Unique violation?<br/>log sudah ada}
    M -- Ya --> N[Lewati, tanpa job]
    M -- Tidak --> P[Queued → dispatch SendWhatsAppReminder afterCommit<br/>:85]
```

> Anti dobel memakai unique **gabungan** `(item_id, type, cycle_expiry_date, scheduled_for)` di `M/2026_01_01_000006_create_reminder_logs_table.php:31` (dipulihkan 2026-12-04, commit `48754da`). `createUnlessExists` menganggap unique violation sebagai "sudah ada", jadi job hanya dibuat sekali per item/tipe/siklus/tanggal.

Catatan: hari expired (H-0) masuk cabang overdue (`ReminderCheckService.php:58`, `-0 % interval = 0`), sehingga pesannya berjudul `*OVERDUE ITREM* — hari ini` (`ReminderMessageService.php:111-119`). Ini sesuai contoh PRD (overdue mulai pada tanggal expired).

### BP-04 Kirim WhatsApp

```mermaid
flowchart TD
    A[queue:work --queue=whatsapp,default] --> B[J/SendWhatsAppReminder.php:46 handle<br/>queue whatsapp, :21]
    B --> C[RateLimited whatsapp: 1 izin per 60/N detik<br/>AppServiceProvider.php:233, N = WHATSAPP_PER_MINUTE]
    C --> D[S/ReminderLogService.php:32 send]
    D --> E{Status log masih Queued?}
    E -- Tidak --> X[selesai]
    E -- Ya --> F{Item ada, bukan Stopped,<br/>expired = cycle_expiry_date?<br/>:40}
    F -- Tidak --> G[Cancelled]
    F -- Ya --> H{Pengiriman aktif?<br/>:45}
    H -- Tidak --> I[release 600 detik<br/>SendWhatsAppReminder.php:49]
    H -- Ya --> J[attempts+1, WhatsAppClient::sendToGroup<br/>S/WhatsApp/WhatsAppClient.php:57]
    J --> K{Hasil}
    K -- sukses --> L[Sent + provider_message_id]
    K -- timeout respons --> M[⚠ Failed langsung<br/>pesan mungkin sudah masuk]
    K -- error lain --> N[catat error, throw<br/>backoff 60/300/900/1800/3600 dtk<br/>SendWhatsAppReminder.php:29]
    N --> O{lewat 24 jam?<br/>retryUntil :24}
    O -- Tidak --> C
    O -- Ya --> P[Failed<br/>failed :53]
    P --> Q[Admin Kirim ulang<br/>POST /reminders/log/retry, can:admin<br/>ReminderLogService.php:76]
    M --> Q
    Q --> D
```

> ⚠ Job ada di antrean `whatsapp`. Worker yang dijalankan tanpa `--queue=whatsapp,default` hanya membaca `default`, sehingga reminder tidak pernah terkirim. Kirim ulang setelah timeout bisa membuat pesan dobel di grup (cek grup dulu).

### BP-05 Tindak lanjut (In Progress / Stop / Aktifkan kembali)

```mermaid
flowchart TD
    A[Detail item] --> B{Aksi Admin/Staff<br/>routes/web.php:49-54, can:update item}
    B -- POST in-progress --> C{Status Active/Due Soon/Overdue?<br/>ItemService.php:108}
    C -- Ya --> C1[In Progress<br/>reminder tetap dikirim]
    C -- Tidak --> E1[Error DomainException]
    B -- DELETE in-progress --> D[Hitung ulang status<br/>ItemService.php:116]
    B -- POST stop + alasan --> F{Sudah Stopped?}
    F -- Ya --> E1
    F -- Tidak --> F1[Stopped + stopped_at/by/reason<br/>ItemService.php:126<br/>job antre jadi Cancelled saat dieksekusi]
    B -- POST reactivate --> G{Stopped?}
    G -- Ya --> G1[Hitung ulang status, kosongkan data stop<br/>ItemService.php:141]
    G -- Tidak --> E1
```

### BP-06 Bayar & Perpanjang

```mermaid
flowchart TD
    A[GET/POST /items/item/pay<br/>can:manage-items, routes/web.php:56-59] --> B[PaymentRequest: periode, invoice,<br/>tgl bayar, expired baru, jadwal, bukti opsional]
    B --> C[C/PaymentController.php:51 store]
    C --> D[S/PaymentService.php:71 pay]
    D --> E{Item Stopped?<br/>:154}
    E -- Ya --> E1[Error: aktifkan kembali dulu]
    E -- Tidak --> F{Periode sudah dibayar?<br/>:77-80}
    F -- Ya --> F1[Error validasi + link pembayaran lama]
    F -- Tidak --> G{Expired baru > expired sekarang?<br/>:81}
    G -- Tidak --> G1[Error validasi]
    G -- Ya --> H[Simpan payment atau restore baris terhapus<br/>previous_expiry_date dicatat]
    H --> I[Item: expiry_date baru, status Active<br/>:96]
    I --> J[Sync jadwal + refreshStatus<br/>:97-98]
    J --> K{Ada file bukti?<br/>PaymentController.php:66}
    K -- Ya --> L[S/AttachmentService.php:34 store<br/>disk INVOICE_DISK, folder :225<br/>invoices/Thn/Bln/id - nama item/uuid.ext]
    L --> L1{Disk bisa ditulis?}
    L1 -- Tidak --> L2[Pembayaran tetap tercatat,<br/>flash error bukti gagal]
    K -- Tidak --> M[Selesai]
    L1 -- Ya --> M
    M --> N[Job siklus lama jadi Cancelled saat dieksekusi<br/>expired != cycle_expiry_date]
```

> Folder bukti bayar (M18): `invoices/{Y}/{Bln}/{item_id} - {nama item bersih}/{uuid}.{ext}`, bulan berbahasa Indonesia (Jan … Agu … Des), nama dibersihkan dari karakter yang dilarang share Windows dan dipotong 60 karakter (`S/AttachmentService.php:225-240`). File format lama `invoices/Y/m/{payment_id}` tidak disentuh. Di server Linux `INVOICE_SHARE_PATH=/mnt/SYSTEM` (mount CIFS share `\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM`); path UNC hanya berlaku di PC Windows, dan bila dipakai di Linux upload gagal dengan pesan "penyimpanan bukti bayar tidak bisa diakses" (`C/PaymentController.php:72`, `C/AttachmentController.php:26`). Pemilik file di share = akun layanan mount; pengunggah tercatat di `attachments.uploaded_by`.
>
> Edit/hapus pembayaran hanya Admin (`routes/web.php:61`). Hapus pembayaran tidak mengembalikan tanggal expired (`PaymentService.php:121`). Dua submit bersamaan periode sama: yang kedua HTTP 500 karena unique index (`shortcut:` di `PaymentService.php:76`).

### BP-07 Cek koneksi WhatsApp + email peringatan

```mermaid
flowchart TD
    A[whatsapp:health tiap 5 menit<br/>routes/console.php:31-36] --> B[S/WhatsAppHealthService.php:196 check]
    B --> C[GET /session/status/session<br/>WhatsAppClient.php:25]
    C --> D{state = CONNECTED?}
    D -- Ya --> E[Simpan status di settings whatsapp.health]
    D -- Tidak --> F{Belum pernah dikirim atau<br/>terakhir >= 6 jam lalu?<br/>:209}
    F -- Tidak --> E
    F -- Ya --> G{WHATSAPP_ALERT_EMAILS terisi?}
    G -- Tidak --> E
    G -- Ya --> H[Mail::queue WhatsAppDownMail<br/>queue default, app/Mail/WhatsAppDownMail.php]
    H --> E
```

### BP-08 Purge bukti bayar

```mermaid
flowchart TD
    A[attachments:purge harian 00:00<br/>routes/console.php:38-43] --> B[S/AttachmentService.php:100 purge]
    B --> C[Bukti terhapus lebih lama dari INVOICE_RETENTION_DAYS<br/>default 30, config/itrem.php:35]
    C --> D{Disk bisa dibaca?<br/>folder invoices ada, :110}
    D -- Tidak --> E[Lewati, log error, coba lagi besok]
    D -- Ya --> F{File ada?}
    F -- Tidak --> G[Hapus baris, log warning]
    F -- Ya --> H[Hapus file lalu baris]
```

## 7. Notifikasi

```mermaid
sequenceDiagram
    participant TS as cron (schedule:run)
    participant APP as reminders:check
    participant DB as SQL Server (jobs, reminder_logs)
    participant WK as queue:work (itrem-queue)
    participant WA as wwebjs-api
    participant G as Grup WA tim IT
    participant SMTP as SMTP
    participant A as WHATSAPP_ALERT_EMAILS
    TS->>APP: schedule:run (jam Settings, default 09:00 WIB)
    APP->>DB: log Queued + job (queue whatsapp)
    WK->>DB: ambil job
    WK->>WA: POST /client/sendMessage/{session} (chatId = WHATSAPP_GROUP_ID)
    WA->>G: "REMINDER ITREM — H-n" / "OVERDUE ITREM — ..."
    WA-->>WK: success + message id
    WK->>DB: log Sent
    TS->>WA: whatsapp:health tiap 5 menit (GET /session/status)
    WA-->>TS: bukan CONNECTED
    TS->>DB: job email (queue default)
    WK->>SMTP: WhatsAppDownMail
    SMTP->>A: "ITREM: Service WhatsApp tidak berjalan" (ulang tiap 6 jam)
```

| Event | Kanal | Penerima | Isi | File |
|---|---|---|---|---|
| Tanggal H-n | WhatsApp | 1 grup (`WHATSAPP_GROUP_ID`) | `*REMINDER ITREM* — H-n`, nama item, kategori, vendor, expired, PIC, status, bayar terakhir, link Detail | `S/ReminderMessageService.php:108-133` |
| Hari expired, lalu tiap `overdue_interval_days` | WhatsApp | grup yang sama | `*OVERDUE ITREM* — hari ini / lewat n hari` | idem |
| WA terputus | Email | `WHATSAPP_ALERT_EMAILS` | sejak kapan, state, jumlah antrean, langkah pemulihan | `app/Mail/WhatsAppDownMail.php` |
| Kirim pesan uji (Admin) | WhatsApp | grup | "Pesan uji ITREM", tanpa log | `S/ReminderLogService.php:104` |
| Kirim email uji (Admin) | Email | `WHATSAPP_ALERT_EMAILS` | "Email uji ITREM" | `S/WhatsAppHealthService.php:246` |
| Log Failed / Queued | In-app | semua role (lonceng topbar) | jumlah antrean & gagal | `app/Http/Middleware/HandleInertiaRequests.php:38` |

Tidak ada notifikasi personal ke PIC (nomor HP user hanya disimpan di profil). Link `Detail:` dibuat dari `route('items.show')` berbasis `APP_URL` (`S/ReminderMessageService.php:34`; server dev `http://172.16.10.39:9119`), bisa diklik bila HP di jaringan kantor; setelah login user diarahkan ke detail item (`redirect()->intended`, `C/AuthController.php:47`). Di server dev `WHATSAPP_*` di `.env` masih kosong, jadi belum mengirim ke grup.

## 8. Penjadwal

| Jadwal | Perintah | Fungsi | File |
|---|---|---|---|
| Tiap menit (cron `/etc/cron.d/itrem-scheduler`, user `www-data`) | `php8.3 artisan schedule:run`, log `shared/storage/logs/scheduler.log` | Pemicu semua jadwal Laravel | `DP` D2 |
| Jam `reminder.check_time` (default 09:00, Asia/Jakarta), `withoutOverlapping`, `onOneServer` | `reminders:check` | BP-03 | `routes/console.php:25-29` |
| Tiap 5 menit | `whatsapp:health` | BP-07 | `routes/console.php:36` |
| Harian 00:00 | `attachments:purge` | BP-08 | `routes/console.php:43` |
| Terus (systemd `itrem-queue`, user `www-data`) — **rencana, belum dipasang di server dev** | `php8.3 artisan queue:work --queue=whatsapp,default --sleep=3 --max-time=3600` | BP-04 + email | `DP` D3, `DJ` §3 |

> ⚠ Server dev dan PC developer sama-sama memakai `db_itrem_dev`. `reminders:check` memakai `onOneServer` (`routes/console.php:29`), tetapi `whatsapp:health`, `attachments:purge`, dan queue worker tidak; bila keduanya aktif, cek/email/purge dan pengambilan job bisa berjalan dobel. Aktifkan scheduler dan worker hanya di satu tempat.

Pemicu non-cron: simpan item (`ItemService::create/update`), Bayar (`PaymentService::pay`), batal In Progress dan Aktifkan kembali menghitung ulang status saat itu juga.

## 9. Deploy (Jenkins → server Linux)

```mermaid
flowchart TD
    A[Checkout<br/>itbaracoal/itrem main] --> B[composer install<br/>npm ci]
    B --> C[php8.3 artisan test<br/>187 tes, SQLite memory<br/>npm run typecheck]
    C --> D[npm run build<br/>composer --no-dev<br/>tar /tmp/itrem-N.tar.gz]
    D --> E[scp ke svr-ctc-dev]
    E --> F[Ekstrak releases/itrem-N<br/>link shared .env dan storage]
    F --> G[migrate --force<br/>optimize]
    G --> H[symlink current pindah<br/>reload php8.3-fpm<br/>queue:restart]
    H --> I{GET /up = 200?}
    I -- Ya --> J[Simpan 5 release terakhir]
    I -- Tidak --> K[Rollback otomatis<br/>ke release sebelumnya]
```

| Tahap | Rincian | Sumber |
|---|---|---|
| Jenkins | `svr-cicd` 172.16.10.54 (Ubuntu 22.04); repo `git@github.com:itbaracoal/itrem.git` branch `main` | `DJ` §4 baris 88-95, `DP` §3A |
| Test | `phpunit.xml` memakai SQLite `:memory:` — tidak menyentuh SQL Server | `DJ` baris 108-119 |
| Paket | `npm run build` sebelum `composer --no-dev` (Vite membaca `vendor/tightenco/ziggy`); tanpa `.git`, `node_modules`, `tests`, `storage`, `plan` | `DJ` baris 121-137 |
| Server | `/var/www/itremainder/{releases/itrem-N, current -> releases/itrem-N, shared/.env, shared/storage}`; user deploy `jenkins-itremainder`; Nginx :9119 root `current/public` | `DJ` §2, `DP` §3B |
| Prepare & Activate | ekstrak → link `.env` & `storage` → `migrate --force` → `optimize` → pindah `current` → `sudo systemctl reload php8.3-fpm` → `queue:restart` | `DJ` baris 150-190 |
| Health & cleanup | `http://172.16.10.39:9119/up` HTTP 200 (5 percobaan); simpan 5 release | `DJ` baris 192-226 |
| Rollback | hanya bila `current` sudah menunjuk release gagal; migration **tidak** dibatalkan (backup DB dulu) | `DJ` baris 229-244, §5 |

Bukti bayar di server: share `\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM` di-mount CIFS ke `/mnt/SYSTEM` (akun layanan, uid `jenkins-itremainder`, gid `www-data`), `.env` server `INVOICE_SHARE_PATH=/mnt/SYSTEM` (`DP` P12, P15). Server `svr-ctc-dev` menunggu reboot kernel; keputusan ada di admin. **? perlu dikonfirmasi**: server dan DB produksi (masih placeholder di `DP` §3C), pemasangan queue worker, isi `WHATSAPP_*` di server.

## 10. Ringkasan file per proses

| BP | Route | Controller | Service / Repository | View (React) |
|---|---|---|---|---|
| BP-01 | `GET/POST /login`, `POST /logout` | `AuthController` | `Auth/BausecAuthService`, `UserService::syncFromBausec`, `UserRepository` | `Pages/Auth/Login.tsx` |
| BP-02 | `resource items` | `ItemController` | `ItemService`, `ItemRepository`, `ReminderScheduleRepository`, `AttachmentService::renameItemFolders` (ubah nama item) | `Pages/Items/*` |
| BP-03 | – (`reminders:check`) | – | `ReminderCheckService`, `ReminderMessageService`, `ItemRepository::dueForCheck`, `ReminderLogRepository` | – |
| BP-04 | `GET /reminders`, `POST /reminders/{log}/retry` | `ReminderLogController` | `Jobs/SendWhatsAppReminder`, `ReminderLogService`, `WhatsApp/WhatsAppClient` | `Pages/Reminders/Index.tsx` |
| BP-05 | `POST/DELETE items/{item}/in-progress`, `stop`, `reactivate` | `ItemController` | `ItemService` | `Pages/Items/Show.tsx` |
| BP-06 | `GET/POST items/{item}/pay`, `payments.*`, `attachments.*` | `PaymentController`, `AttachmentController` | `PaymentService`, `AttachmentService`, `PaymentRepository`, `AttachmentRepository` | `Pages/Payments/*` |
| BP-07 | `settings/general/*` (Admin) | `SettingsGeneralController` | `WhatsAppHealthService`, `SettingService` | `Pages/Settings/*` |
| BP-08 | – (`attachments:purge`) | – | `AttachmentService::purge`, `AttachmentRepository::expired` | – |

*Nomor baris mengacu pada source saat dokumen ini disusun.*
