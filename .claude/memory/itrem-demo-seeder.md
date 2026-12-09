---
name: itrem-demo-seeder
description: DemoSeeder 100 item + 100 pembayaran untuk demo — cara jalan, penanda, risiko WhatsApp
metadata:
  type: project
---

`database/seeders/DemoSeeder.php` (2026-12-02): jalankan manual `php artisan db:seed --class=DemoSeeder` (tidak dipanggil `DatabaseSeeder`). Membuat 100 item fiktif (status campur: active/due_soon/overdue/stopped/in_progress) lewat `ItemService`, 100 pembayaran lewat `PaymentService::pay` (`INV-DEMO-0001..0100`), 10 vendor demo, 5 departemen `DEMO-0x`, 5 user staff NIK `DEMO-001..005`. Penanda: `notes = "Data demo (DemoSeeder)"` (`DemoSeeder::MARKER`); jalan kedua dilewati; ditolak di production; tidak membuat reminder log/job. Tes: `tests/Feature/DemoSeederTest.php`.

**Why:** user minta data demo 100 item & 100 pembayaran.
**How to apply:** jangan menjalankan seeder ke DB user tanpa izin. Ingatkan: setelah seeding, `reminders:check` akan mengirim WA asli untuk item demo overdue/due soon — jeda WhatsApp di Settings atau matikan scheduler dulu. Uji coba di salinan DB: set env `DB_DATABASE=<salinan>`. Tes di production: panggil `(new DemoSeeder)->setContainer($this->app)->__invoke()` (hindari prompt konfirmasi).

Related: [[itrem-safety-rules]], [[itrem-stack-conventions]].
