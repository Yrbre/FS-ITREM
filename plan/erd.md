# ERD — ITREM

> Versi 1.7 · Dokumen terkait: `plan/prd.md`
> Perubahan v1.7: kolom **`items.reference_no`** dihapus (migration `2026_11_27_000002`).
> Perubahan v1.6: kolom **`items.cost`, `items.location_id`, `payments.amount`, `vendors.contact_name/phone/email`** dan tabel **`locations`** dihapus lewat migration `2026_11_27_000001_drop_cost_location_vendor_contact`.
> Perubahan v1.5: kolom **`is_active` dihapus** dari `users` & `categories` — data yang dihapus (soft delete) = tidak aktif. **Soft delete** (`deleted_at`) dipakai di semua tabel data utama — users, departments, vendors, categories, items, reminder_schedules, payments, attachments. Tabel log & sistem tidak (lihat §6).
> Contoh kode §3 mengikuti Service–Repository pattern (`SettingService`, `ReminderCheckService`, `ReminderLogService`).
> Perubahan v1.4: `payments.payment_number` diganti **`invoice_no`** (nomor invoice, wajib). Kolom opsional `po_no` dihapus — info tambahan cukup di `notes`.
> Perubahan v1.3: ikon & warna kategori **tidak** disimpan di database (diatur di kode). **Tidak ada kolom ENUM di database** — semua kolom pilihan disimpan sebagai `varchar` dan nilainya dibatasi oleh PHP Enum di model (lihat §5).
> Perubahan v1.2: tabel `renewals` diganti **`payments`** (periode bulan/tahun + nomor pembayaran — sejak v1.4 menjadi nomor invoice); WhatsApp memakai API internal.
> Database: SQLite (dev) / MySQL (prod). Semua tabel memakai `id` BIGINT auto-increment dan `created_at`/`updated_at` kecuali disebutkan lain.

## 1. Diagram

```mermaid
erDiagram
    departments ||--o{ users : ""
    departments ||--o{ items : ""
    vendors     ||--o{ items : ""
    categories  ||--o{ items : "jenis reminder"
    users       ||--o{ items : "PIC"
    items       ||--o{ reminder_schedules : "jadwal manual"
    items       ||--o{ reminder_logs : ""
    reminder_schedules ||--o{ reminder_logs : ""
    items       ||--o{ payments : "riwayat pembayaran"
    users       ||--o{ payments : "diinput oleh"
    items       ||--o{ attachments : "polymorphic"
    payments    ||--o{ attachments : "polymorphic"
    users       ||--o{ audit_logs : ""
    users       ||--o{ settings : "diubah oleh"

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role "Enum UserRole"
        bigint department_id FK
        string phone
        timestamp deleted_at
    }
    departments {
        bigint id PK
        string name
        string code UK
        timestamp deleted_at
    }
    vendors {
        bigint id PK
        string name
        text notes
        timestamp deleted_at
    }
    categories {
        bigint id PK
        string name
        string code UK
        text description
        timestamp deleted_at
    }
    items {
        bigint id PK
        string name
        bigint category_id FK
        bigint vendor_id FK
        bigint department_id FK
        bigint pic_id FK
        date start_date
        date expiry_date
        string status "Enum ItemStatus"
        timestamp stopped_at
        bigint stopped_by FK
        string stop_reason
        text notes
        timestamp deleted_at
    }
    reminder_schedules {
        bigint id PK
        bigint item_id FK
        smallint days_before
        timestamp deleted_at
    }
    reminder_logs {
        bigint id PK
        bigint item_id FK
        bigint reminder_schedule_id FK "nullable"
        string type "Enum ReminderType"
        date cycle_expiry_date
        date scheduled_for
        string target "group id"
        text message
        string status "Enum ReminderStatus"
        smallint attempts
        text error
        string provider_message_id
        timestamp sent_at
    }
    payments {
        bigint id PK
        bigint item_id FK
        tinyint period_month "1-12"
        smallint period_year
        string invoice_no
        date paid_at
        date previous_expiry_date
        date new_expiry_date
        text notes
        bigint created_by FK
        timestamp deleted_at
    }
    settings {
        bigint id PK
        string key UK
        string value
        string type "Enum SettingType"
        bigint updated_by FK
    }
    attachments {
        bigint id PK
        string attachable_type
        bigint attachable_id
        bigint uploaded_by FK
        string original_name
        string path
        string mime
        int size
        timestamp deleted_at
    }
    audit_logs {
        bigint id PK
        bigint user_id FK
        string auditable_type
        bigint auditable_id
        string event
        json old_values
        json new_values
        string ip_address
        timestamp created_at
    }
```

Tabel bawaan Laravel yang dipakai queue: `jobs`, `job_batches`, `failed_jobs` (sudah ada di migration `0001_01_01_000002_create_jobs_table.php`).

## 2. Detail Tabel

### 2.1 `categories`
Hanya pengelompokan jenis reminder — **tidak** menyimpan jadwal, ikon, maupun warna.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `name` | varchar(100) | "SSL Certificate" |
| `code` | varchar(30), unique | "SSL" |
| `description` | text nullable | |
| `deleted_at` | timestamp | soft delete — kategori terhapus tidak bisa dipilih untuk item baru, item lama tetap menampilkannya |

Ikon & warna tampilan ditentukan di kode berdasarkan `code` (lihat §5.2).

### 2.2 `items`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `name` | varchar(150) | |
| `category_id` | FK → categories, restrict | wajib |
| `vendor_id`, `department_id` | FK nullable, set null | |
| `pic_id` | FK → users | ditampilkan di pesan WhatsApp |
| `start_date` | date nullable | |
| `expiry_date` | date, **index** | dasar perhitungan reminder |
| `status` | varchar(20), default `active` | nilai dari `App\Enums\ItemStatus` |
| `stopped_at`, `stopped_by`, `stop_reason` | nullable | diisi saat Stop reminder |
| `deleted_at` | timestamp | soft delete |

Index: `(status, expiry_date)`, `(category_id)`, `(pic_id)`.

### 2.3 `reminder_schedules`
Jadwal reminder yang **diketik manual** oleh user, berlaku untuk siklus expiry saat ini.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `item_id` | FK → items, cascade | |
| `days_before` | smallint unsigned | 0–365. `7` = H-7 |
| `deleted_at` | timestamp | soft delete |

Unique: `(item_id, days_before)` — termasuk baris yang sudah di-soft-delete. Saat sync jadwal, nilai H-n yang pernah dihapus **di-restore**, bukan di-insert ulang (lihat §6).

Saat **Perpanjang**, user bisa mengedit baris-baris ini; baris yang dihapus (soft delete) tetap tertaut ke `reminder_logs` lama, jadi riwayat "H-7 terkirim" tetap terbaca.

### 2.4 `reminder_logs`
Satu baris = satu pesan WhatsApp. Berfungsi sebagai **kunci "hanya sekali"** dan riwayat pengiriman.

| Kolom | Tipe | Keterangan |
|---|---|---|
| `item_id` | FK, cascade | |
| `reminder_schedule_id` | FK nullable, set null | null untuk `overdue` / `manual` / `test` |
| `type` | varchar(20) | nilai dari `App\Enums\ReminderType` |
| `cycle_expiry_date` | date | `expiry_date` item saat log dibuat — membedakan siklus sebelum & sesudah perpanjang |
| `scheduled_for` | date | tanggal seharusnya dikirim |
| `target` | varchar(100) | ID grup WhatsApp saat log dibuat |
| `message` | text | isi pesan final (agar retry mengirim teks yang sama) |
| `status` | varchar(20), default `queued` | nilai dari `App\Enums\ReminderStatus` (`queued` → `sent` / `failed` / `cancelled`) |
| `attempts` | smallint | jumlah percobaan |
| `error` | text nullable | error terakhir dari API WhatsApp |
| `provider_message_id` | varchar nullable | id pesan dari API WhatsApp (jika ada) |
| `sent_at` | timestamp nullable | |

Unique: **`(item_id, type, cycle_expiry_date, scheduled_for)`** — satu item hanya mendapat satu pesan per tipe per hari per siklus, sehingga pengecekan yang jalan dua kali tidak membuat pesan ganda.

Index: `(status)`, `(scheduled_for)`.

### 2.5 `payments`
Satu baris = satu pembayaran item untuk satu periode. Baris terus bertambah setiap periode sampai item di-stop. Menyimpan pembayaran sekaligus menggeser `items.expiry_date` (dalam satu transaksi).

| Kolom | Tipe | Keterangan |
|---|---|---|
| `item_id` | FK → items, restrict | item yang dibayar (restrict: riwayat bayar tidak ikut terhapus) |
| `period_month` | tinyint unsigned | bulan periode, 1–12 (mis. `1` = Januari) |
| `period_year` | smallint unsigned | tahun periode, mis. `2026` |
| `invoice_no` | varchar(100) | nomor invoice, mis. `INV-2026-01-0042` |
| `paid_at` | date | tanggal pembayaran dilakukan |
| `previous_expiry_date` | date | expired sebelum dibayar |
| `new_expiry_date` | date | expired baru, harus > `previous_expiry_date` |
| `notes` | text nullable | catatan bebas (mis. no. PO, keterangan lain) |
| `created_by` | FK → users | user yang menginput |
| `deleted_at` | timestamp | soft delete — pembayaran salah input dihapus Admin tanpa hilang permanen |

Constraint & index:
- **Unique `(item_id, period_year, period_month)`** — satu item hanya dibayar sekali per periode (termasuk baris terhapus). Bila periode yang pernah dihapus diinput lagi, baris lama **di-restore lalu diisi data baru** (lihat §6).
- Index `(period_year, period_month)` — rekap pembayaran per bulan.
- Index `(invoice_no)` — pencarian nomor invoice.
- `CHECK (period_month BETWEEN 1 AND 12)`.

Contoh isi untuk item #7 *Langganan Internet Kantor*:

| id | item_id | period_month | period_year | invoice_no | paid_at | previous_expiry_date | new_expiry_date |
|---|---|---|---|---|---|---|---|
| 1 | 7 | 1 | 2026 | INV-2026-01-0042 | 2026-01-15 | 2026-01-15 | 2026-02-15 |
| 2 | 7 | 2 | 2026 | INV-2026-02-0017 | 2026-02-12 | 2026-02-15 | 2026-03-15 |
| 3 | 7 | 3 | 2026 | INV-2026-03-0051 | 2026-03-14 | 2026-03-15 | 2026-04-15 |

Query yang sering dipakai:
```sql
-- pembayaran terakhir sebuah item (untuk pesan WhatsApp & detail item)
SELECT * FROM payments WHERE item_id = ? AND deleted_at IS NULL ORDER BY period_year DESC, period_month DESC LIMIT 1;

-- rekap Januari 2026
SELECT c.name, COUNT(*) AS jumlah_item
FROM payments p JOIN items i ON i.id = p.item_id JOIN categories c ON c.id = i.category_id
WHERE p.period_year = 2026 AND p.period_month = 1 AND p.deleted_at IS NULL
GROUP BY c.name;
```

### 2.6 `settings`
Key-value yang bisa diubah Admin dari UI.

| key | type | default |
|---|---|---|
| `reminder.check_time` | time | `09:00` |
| `reminder.overdue_interval_days` | int | `1` |
| `whatsapp.group_id` | string | – |
| `whatsapp.enabled` | bool | `true` |

Nilai default juga ada di `config/itrem.php` sebagai fallback bila baris belum ada. URL & token API WhatsApp internal **tidak** disimpan di sini, tetapi di `.env` (`WHATSAPP_API_URL`, `WHATSAPP_API_TOKEN`).

### 2.7 Tabel pendukung
| Tabel | Catatan |
|---|---|
| `users` | Bawaan Laravel + `role` (varchar(20), `App\Enums\UserRole`), `department_id`, `phone`, `deleted_at` (user terhapus = tidak aktif, tidak bisa login). |
| `attachments` | Polymorphic (`Item` / `Payment`, mis. bukti bayar), file di `storage/app/private`, `deleted_at` (file fisik tidak dihapus saat soft delete). |
| `audit_logs` | Polymorphic, ditulis lewat `AuditService` (dipanggil trait `Auditable` & service lain). |
| `jobs`, `failed_jobs` | Bawaan Laravel, tempat job WhatsApp menunggu sampai terkirim. |

## 3. Alur Data Reminder

```
 09:00 (settings.reminder.check_time)
        │
        ▼
 reminders:check ──► hitung reminder jatuh tempo hari ini
        │                (scheduled + overdue)
        │
        ├─ INSERT reminder_logs (status=queued)   ◄── unique key menolak duplikat
        │
        └─ dispatch SendWhatsAppReminder(log_id) ──► tabel jobs
                                                        │
                                   queue:work --queue=whatsapp
                                                        │
                       ┌────────────────────────────────┼───────────────────────┐
                       ▼                                ▼                       ▼
            item dibayar/stopped?             kirim ke API WA OK        API WA error
            → log cancelled                   → log sent, sent_at       → attempts++, release
                                                                          (tetap di jobs, retry
                                                                           s.d. 24 jam → failed)
```

Kode mengikuti **Service–Repository pattern** (`plan/m0-ringkasan.md` §3.3): command & job hanya entry point, logika di service, query di repository.

### 3.1 Penjadwalan (routes/console.php)
```php
use App\Services\SettingService;

Schedule::command('reminders:check')
    ->dailyAt(app(SettingService::class)->get('reminder.check_time'))   // fallback config('itrem.check_time'), aman bila tabel belum ada
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();
```
`schedule:run` dijalankan tiap menit (cron / Windows Task Scheduler), sehingga perubahan jam oleh Admin langsung berlaku keesokan harinya (atau hari itu juga bila jam barunya belum lewat). Nilai setting di-cache dan cache dihapus saat Admin menyimpan.

### 3.2 Logika `reminders:check`
Command `reminders:check` hanya memanggil `ReminderCheckService::run($today)`. Item kandidat diambil `ItemRepository::dueForCheck()`, log dibuat lewat `ReminderLogRepository`, status item lewat `ItemService::refreshStatus()`.
```
today = tanggal hari ini (Asia/Jakarta)

untuk setiap item WHERE status != 'stopped' AND deleted_at IS NULL:

  # jadwal sebelum expired
  jatuh_tempo = [s untuk s di item.reminder_schedules
                 jika (expiry_date − s.days_before) <= today
                 dan belum ada log (item, 'scheduled', expiry_date, expiry_date − s.days_before)]
  jika today < expiry_date dan jatuh_tempo tidak kosong:
      s = jatuh_tempo dengan days_before terkecil      # catch-up: hanya yang terdekat
      buat log + dispatch job                          # sisanya dicatat 'cancelled' (skipped)

  # setelah expired, sampai diperpanjang / di-stop
  jika today >= expiry_date
     dan (today − expiry_date) % overdue_interval_days == 0:
      buat log type 'overdue' + dispatch job

  update status item
```

### 3.3 Job `SendWhatsAppReminder` → `ReminderLogService::send()`
Job tipis: atur antrean & retry, logika kirim ada di service.

```php
// app/Jobs/SendWhatsAppReminder.php
class SendWhatsAppReminder implements ShouldQueue
{
    use Queueable;

    public $tries = 0;                                          // tanpa batas jumlah, dibatasi waktu

    public function __construct(public int $logId) { $this->onQueue('whatsapp'); }

    public function retryUntil(): DateTime { return now()->addDay(); }
    public function backoff(): array { return [60, 300, 900, 1800, 3600]; }
    public function middleware(): array { return [new RateLimited('whatsapp')]; }

    public function handle(ReminderLogService $service): void
    {
        if (! $service->send($this->logId)) {                   // false = pengiriman dijeda Admin
            $this->release(600);                                // tetap di antrean
        }
    }

    public function failed(Throwable $e): void
    {
        app(ReminderLogService::class)->markFailed($this->logId, $e->getMessage());
    }
}
```

```php
// app/Services/ReminderLogService.php
public function __construct(
    private ReminderLogRepository $logs,
    private SettingService $settings,
    private WhatsAppClient $wa,                                 // App\Services\WhatsApp, wrapper API WhatsApp internal
) {}

/** @return bool false bila pengiriman dijeda (job di-release) */
public function send(int $logId): bool
{
    $log = $this->logs->find($logId);
    if ($log->status !== ReminderStatus::Queued) return true;              // sudah terkirim / dibatalkan

    $item = $log->item;                                                      // null bila item di-soft-delete
    if (! $item || $item->status === ItemStatus::Stopped || ! $item->expiry_date->equalTo($log->cycle_expiry_date)) {
        $this->logs->markCancelled($log);                                    // sudah dibayar / di-stop
        return true;
    }
    if (! $this->settings->get('whatsapp.enabled')) return false;           // dijeda, tetap antre

    $this->logs->incrementAttempts($log);
    try {
        $messageId = $this->wa->sendToGroup($log->target, $log->message);    // non-2xx / timeout → exception
    } catch (Throwable $e) {
        $this->logs->recordError($log, $e->getMessage());
        throw $e;                                                            // job di-retry sesuai backoff
    }
    $this->logs->markSent($log, $messageId);                                 // status sent, sent_at, provider_message_id
    return true;
}
```
Pemanggilan HTTP sengaja **tidak** dibungkus `DB::transaction`, agar `attempts` & `error` tetap tersimpan walau API gagal. Satu log hanya punya satu job, jadi tidak perlu `lockForUpdate`.

## 4. Urutan Migration

1. `departments`, `vendors` (`locations` dihapus di v1.6)
2. alter `users` (role, department_id, phone, deleted_at)
3. `categories`
4. `items`
5. `reminder_schedules`
6. `reminder_logs`
7. `payments`
8. `settings`
9. `attachments`, `audit_logs`

## 5. Enum & Tampilan di Kode

### 5.1 Enum di model (bukan di database)
Kolom pilihan dibuat `string` di migration — **tanpa** `$table->enum()` dan tanpa CHECK constraint. Daftar nilai yang sah, label, dan warna badge didefinisikan di PHP Enum (`app/Enums`) lalu di-cast di model. Menambah/mengubah nilai cukup ubah kode, tanpa migration.

| Kolom | PHP Enum | Nilai |
|---|---|---|
| `users.role` | `UserRole` | `admin`, `staff`, `manager` |
| `items.status` | `ItemStatus` | `active`, `due_soon`, `in_progress`, `overdue`, `stopped` |
| `reminder_logs.type` | `ReminderType` | `scheduled`, `overdue`, `manual`, `test` |
| `reminder_logs.status` | `ReminderStatus` | `queued`, `sent`, `failed`, `cancelled` |
| `settings.type` | `SettingType` | `string`, `int`, `bool`, `time` |
| `audit_logs.event` | `AuditEvent` | `created`, `updated`, `deleted`, `stopped`, `reactivated`, `paid` |

Migration:
```php
$table->string('status', 20)->default('active')->index();
```

Enum:
```php
// app/Enums/ItemStatus.php
enum ItemStatus: string
{
    case Active     = 'active';
    case DueSoon    = 'due_soon';
    case InProgress = 'in_progress';
    case Overdue    = 'overdue';
    case Stopped    = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Active     => 'Active',
            self::DueSoon    => 'Due Soon',
            self::InProgress => 'In Progress',
            self::Overdue    => 'Overdue',
            self::Stopped    => 'Stopped',
        };
    }

    public function color(): string   // token warna dari design.md
    {
        return match ($this) {
            self::Active     => 'success',
            self::DueSoon    => 'warning',
            self::InProgress => 'info',
            self::Overdue    => 'danger',
            self::Stopped    => 'neutral',
        };
    }
}
```

Model:
```php
// app/Models/Item.php
protected function casts(): array
{
    return [
        'status'      => ItemStatus::class,
        'expiry_date' => 'date',
    ];
}
```

Validasi request:
```php
'status' => ['required', Rule::enum(ItemStatus::class)],
```

### 5.2 Ikon & warna kategori
Kategori di database hanya menyimpan `name`, `code`, dan `description`. Ikon & warna diambil dari peta di kode berdasarkan `code`. Kode yang tidak ada di peta memakai default.

```php
// config/itrem.php
'category_styles' => [
    'LIC' => ['icon' => 'key-round',    'color' => 'info'],
    'DOM' => ['icon' => 'globe',        'color' => 'success'],
    'SSL' => ['icon' => 'shield-check', 'color' => 'warning'],
    'SUB' => ['icon' => 'repeat',       'color' => 'neutral'],
    'SUP' => ['icon' => 'file-text',    'color' => 'info'],
    'WAR' => ['icon' => 'server',       'color' => 'neutral'],
    'MNT' => ['icon' => 'wrench',       'color' => 'danger'],
    '*'   => ['icon' => 'tag',          'color' => 'neutral'],   // default
],
```

```php
// app/Models/Category.php
public function style(): array
{
    $styles = config('itrem.category_styles');
    return $styles[$this->code] ?? $styles['*'];
}
```

Di Blade: `<x-badge :color="$category->style()['color']" :icon="$category->style()['icon']">{{ $category->name }}</x-badge>`.

## 6. Soft Delete

Kolom `deleted_at` (timestamp nullable, `$table->softDeletes()`) + trait `SoftDeletes` di model. Data yang dihapus dari UI **tidak hilang** dan tidak tampil di daftar.

| Tabel | Soft delete | Alasan |
|---|---|---|
| `users`, `departments`, `vendors`, `categories` | ✔ | master data; masih dirujuk item & pembayaran lama |
| `items` | ✔ | riwayat pembayaran & log tetap terbaca |
| `reminder_schedules` | ✔ | log lama tetap tertaut ke jadwal H-n-nya |
| `payments` | ✔ | salah input bisa dihapus tanpa hilang permanen |
| `attachments` | ✔ | file tetap ada di storage |
| `reminder_logs` | ✘ | riwayat pengiriman & kunci "hanya sekali" — tidak pernah dihapus dari UI |
| `settings` | ✘ | key-value tetap, tidak ada hapus |
| `audit_logs` | ✘ | jejak audit tidak boleh dihapus |
| `jobs`, `failed_jobs`, `cache`, `sessions` | ✘ | tabel sistem Laravel |

Aturan:
- **FK tidak berjalan saat soft delete.** `cascade` / `set null` / `restrict` di §2 hanya berlaku pada *force delete* (tidak ada di UI). Akibat soft delete diatur di service:
  - Hapus **item** → item hilang dari daftar & tidak diproses `reminders:check` (query bawaan `SoftDeletes` sudah mengecualikan); job yang masih antre dibatalkan (`ReminderLogService::send` → `cancelled`). Jadwal & pembayarannya **tidak** ikut dihapus.
  - **Tidak ada status aktif/nonaktif** (`is_active`) — hapus = tidak aktif.
  - Hapus **kategori** boleh walau masih dipakai item: kategori hilang dari pilihan item baru, item lama tetap menampilkan kategorinya (`withTrashed`). Edit item lama boleh mempertahankan kategori terhapus.
  - Hapus **user** ditolak untuk diri sendiri; user terhapus tidak bisa login & tidak muncul di pilihan PIC, item yang PIC-nya terhapus tetap menampilkan namanya.
- **Relasi untuk tampilan memakai `withTrashed()`** (`Item::category`, `vendor`, `department`, `pic`, `Payment::creator`) agar nama tetap tampil di riwayat walau datanya sudah dihapus.
- **Unique + soft delete:** unique key tetap menghitung baris terhapus.
  - `categories.code`, `departments.code`, `users.email`: validasi `unique` (termasuk terhapus) menolak dengan pesan "sudah dipakai oleh data yang dihapus".
  - `reminder_schedules (item_id, days_before)` & `payments (item_id, period_year, period_month)`: service **me-restore** baris terhapus lalu mengisinya, bukan insert baru.
- **Query di repository** otomatis mengecualikan baris terhapus; SQL mentah / `DB::table()` wajib menambah `whereNull('deleted_at')`.
- Tidak ada halaman "Tempat sampah" / restore di MVP; pemulihan data oleh developer lewat `tinker` bila perlu.
