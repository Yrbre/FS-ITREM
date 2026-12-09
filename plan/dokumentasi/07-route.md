# 07. Route, Perintah Artisan, dan Jadwal

Mendaftar seluruh route web aplikasi beserta otorisasinya, perintah artisan khusus ITREM, dan jadwal scheduler.

[← Kembali ke daftar isi](README.md)

Sumber: `php artisan route:list --except-vendor` (63 route), `routes/web.php`, `routes/console.php`, `php artisan schedule:list`.

## 1. Lapisan middleware

| Grup | Middleware | Berlaku untuk |
|---|---|---|
| Tamu | `guest` | `GET/POST /login` (+ `throttle:login` pada POST) |
| Terautentikasi | `auth`, `auth.session` | Semua route lain di `routes/web.php` |
| Gate `admin` | `can:admin` | Role `admin` |
| Gate `manage-items` | `can:manage-items` | Role `admin` dan `staff` |
| Policy item | `can:create,App\Models\Item`, `can:update,item`, `can:delete,item` | `ItemPolicy`, semuanya merujuk ke Gate `manage-items` |
| Rate limiter `login` | 5 per menit per `login` (huruf kecil) + IP | `POST /login` |
| Global web | `HandleInertiaRequests` (shared props) dan middleware web bawaan (session, CSRF, cookie terenkripsi) | Semua route web |

`auth.session` mengeluarkan sesi lain bila hash password lokal berubah. Sejak M14 password lokal tidak lagi diubah lewat aplikasi.

Singkatan kolom "Role": **S** = semua role login, **A/S** = Admin dan Staff, **A** = Admin, **T** = tamu.

## 2. Daftar route web

### 2.1 Autentikasi, profil, umum

| Method | URL | Nama | Controller | Role |
|---|---|---|---|---|
| GET | `/login` | `login` | `AuthController@create` | T |
| POST | `/login` | `login.store` | `AuthController@store` | T (throttle) |
| POST | `/logout` | `logout` | `AuthController@destroy` | S |
| GET | `/profile` | `profile.edit` | `ProfileController@edit` | S |
| PUT | `/profile` | `profile.update` | `ProfileController@update` | S |
| GET | `/` | `dashboard` | `DashboardController` (invokable) | S |
| GET | `/calendar` | `calendar` | `CalendarController` (invokable) | S |
| GET | `/panduan` | `manual.show` | `ManualController@show` | S (role lain: A) |
| GET | `/panduan/pdf` | `manual.pdf` | `ManualController@pdf` | S (role lain: A) |

### 2.2 Items

| Method | URL | Nama | Controller | Role |
|---|---|---|---|---|
| GET | `/items` | `items.index` | `ItemController@index` | S |
| GET | `/items/export` | `items.export` | `ExportController@items` | S |
| GET | `/items/create` | `items.create` | `ItemController@create` | A/S |
| POST | `/items` | `items.store` | `ItemController@store` | A/S |
| GET | `/items/{item}` | `items.show` | `ItemController@show` | S |
| GET | `/items/{item}/edit` | `items.edit` | `ItemController@edit` | A/S |
| PUT/PATCH | `/items/{item}` | `items.update` | `ItemController@update` | A/S |
| DELETE | `/items/{item}` | `items.destroy` | `ItemController@destroy` | A/S |
| POST | `/items/{item}/in-progress` | `items.in-progress` | `ItemController@markInProgress` | A/S |
| DELETE | `/items/{item}/in-progress` | `items.cancel-progress` | `ItemController@cancelInProgress` | A/S |
| POST | `/items/{item}/stop` | `items.stop` | `ItemController@stop` | A/S |
| POST | `/items/{item}/reactivate` | `items.reactivate` | `ItemController@reactivate` | A/S |

`/items/export` didaftarkan sebelum resource agar `export` tidak dibaca sebagai `{item}`.

### 2.3 Pembayaran dan bukti bayar

| Method | URL | Nama | Controller | Role |
|---|---|---|---|---|
| GET | `/items/{item}/pay` | `payments.create` | `PaymentController@create` | A/S |
| POST | `/items/{item}/pay` | `payments.store` | `PaymentController@store` | A/S |
| GET | `/payments` | `payments.index` | `PaymentController@index` | S |
| GET | `/payments/export` | `payments.export` | `ExportController@payments` | S |
| GET | `/payments/{payment}/edit` | `payments.edit` | `PaymentController@edit` | A |
| PUT/PATCH | `/payments/{payment}` | `payments.update` | `PaymentController@update` | A |
| DELETE | `/payments/{payment}` | `payments.destroy` | `PaymentController@destroy` | A |
| POST | `/payments/{payment}/attachments` | `payments.attachments.store` | `AttachmentController@store` | S |
| GET | `/attachments/{attachment}` | `attachments.show` | `AttachmentController@show` | S |
| GET | `/attachments/{attachment}/download` | `attachments.download` | `AttachmentController@download` | S |
| DELETE | `/attachments/{attachment}` | `attachments.destroy` | `AttachmentController@destroy` | S |
| POST | `/attachments/{attachment}/restore` | `attachments.restore` | `AttachmentController@restore` | S (`withTrashed`) |

### 2.4 Reminder

| Method | URL | Nama | Controller | Role |
|---|---|---|---|---|
| GET | `/reminders` | `reminders.index` | `ReminderLogController@index` | S |
| POST | `/reminders/{log}/retry` | `reminders.retry` | `ReminderLogController@retry` | A |

### 2.5 Settings (prefix `/settings`, semua `can:admin`)

| Method | URL | Nama | Controller |
|---|---|---|---|
| GET | `/settings/general` | `settings.general.edit` | `SettingsGeneralController@edit` |
| PUT | `/settings/general` | `settings.general.update` | `SettingsGeneralController@update` |
| POST | `/settings/general/test` | `settings.general.test` | `SettingsGeneralController@test` |
| POST | `/settings/general/test-email` | `settings.general.test-email` | `SettingsGeneralController@testEmail` |
| POST | `/settings/general/health` | `settings.general.health` | `SettingsGeneralController@health` |
| POST | `/settings/general/restart-whatsapp` | `settings.general.restart-whatsapp` | `SettingsGeneralController@restartWhatsApp` |
| GET | `/settings/users` | `settings.users.index` | `UserController@index` |
| GET | `/settings/users/{user}/edit` | `settings.users.edit` | `UserController@edit` |
| PUT/PATCH | `/settings/users/{user}` | `settings.users.update` | `UserController@update` |
| DELETE | `/settings/users/{user}` | `settings.users.destroy` | `UserController@destroy` |

Tidak ada route tambah user atau reset password.

### 2.6 Master Data (prefix `/master`, semua role login)

Setiap resource memiliki enam nama route dengan pola sama: `index` (GET), `create` (GET), `store` (POST), `edit` (GET `/{id}/edit`), `update` (PUT/PATCH), `destroy` (DELETE). Tidak ada `show`.

| Resource | URL dasar | Prefix nama | Controller |
|---|---|---|---|
| Kategori | `/master/categories` | `master.categories.*` | `CategoryController` |
| Vendor | `/master/vendors` | `master.vendors.*` | `VendorController` |
| Departemen | `/master/departments` | `master.departments.*` | `DepartmentController` |

Jumlah: 6 nama route × 3 resource = 18 baris di `route:list` (PUT/PATCH satu baris).

### 2.7 Route vendor

Tidak termasuk 63 route di atas: `GET /up` (health check Laravel), `GET|PUT /storage/{path}` (disk `local` dengan `serve: true`, hanya melayani URL bertanda tangan; ITREM tidak membuat URL semacam itu), dan `/_inertia/devtools/*` (aktif hanya bila `APP_ENV=local` atau `INERTIA_DEVTOOLS_ENABLED=true`).

## 3. Perintah artisan khusus

| Perintah | Fungsi | Output |
|---|---|---|
| `php artisan reminders:check [--date=YYYY-MM-DD]` | Membuat log dan job reminder untuk hari ini (WIB) atau tanggal simulasi | `YYYY-MM-DD: N queued, M skipped (catch-up).` |
| `php artisan whatsapp:health` | Cek koneksi WhatsApp, simpan status, kirim email peringatan bila perlu | `CONNECTED: ...` atau `TERPUTUS: ...` |
| `php artisan attachments:purge` | Hapus permanen bukti bayar yang lewat masa backup | `N bukti bayar dihapus permanen (M file sudah hilang), K dilewati.` |

`--date` menjalankan logika penuh (membuat log dan job sungguhan). Gunakan hanya di lingkungan uji atau dengan pengiriman dimatikan.

## 4. Jadwal scheduler

| Cron | Perintah | Opsi | Catatan |
|---|---|---|---|
| `0 9 * * *` (default) | `reminders:check` | `timezone('Asia/Jakarta')`, `withoutOverlapping`, `onOneServer` | Jam dibaca dari setting `reminder.check_time` setiap `schedule:run` |
| `*/5 * * * *` | `whatsapp:health` | `withoutOverlapping` | |
| `0 0 * * *` | `attachments:purge` | `withoutOverlapping` | Zona waktu aplikasi (`Asia/Jakarta`) |

Scheduler hanya berjalan bila OS memanggil `php artisan schedule:run` tiap menit; worker antrean dijalankan terpisah. Lihat [08-instalasi-deployment.md](08-instalasi-deployment.md#7-scheduler-dan-worker).
