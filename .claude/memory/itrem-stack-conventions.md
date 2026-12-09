---
name: itrem-stack-conventions
description: "ITREM stack, code conventions, and where plans/docs live"
metadata:
  node_type: memory
  type: project
  originSessionId: 93b3096d-1a61-4aeb-bd21-42cafac6343f
  modified: 2026-12-02T02:39:12.489Z
---

Stack: Laravel 12 (PHP 8.3 Laragon `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe`), Inertia v3, React 19 + TS strict, Tailwind v4, Vite, Ziggy, DB (diperbarui 2026-12-04): user dev DB is **SQL Server 2016** (`sqlsrv`, ODBC 17), database `db_itrem_dev` on the company DB server, login `it_dev` (db_owner); before that MySQL, earlier SQLite. Tests use SQLite :memory: (`phpunit.xml` also pins `INVOICE_DISK=local`). Migrations must work on SQLite/MySQL/SQL Server: `noActionOnDelete` not restrict; `reminder_logs.reminder_schedule_id` NO ACTION on sqlsrv (multiple cascade paths); nullable unique (`users.nik`, `users.email`) = filtered index on sqlsrv; driver branch via `DB::getDriverName() === 'sqlsrv'`. Queue `database`.

Conventions the user chose: Controller → Service → Repository → Model (concrete repos); every controller action try/catch + `reportError`; soft delete everywhere (delete = inactive, no `is_active`); PHP enums; font scale 1.2×; full-screen shell, collapsible sidebar; config values (WA group id, alert emails, Bausec) from `.env`.

Theme (diperbarui 2026-12-02, dari logo `plan/Design/baracoal_logo_color.png`): tokens in `resources/css/app.css` — primary `#035D30` (hover `#024A26`), accent `#41B34A` **decorative only** (focus ring `ring-accent`, active-menu inset bar, progress bar; never text on light bg), ink `#232020`, muted `#6F6969` (darkened for 4.5:1). Logo assets `public/images/baracoal-logo.png` (full) & `baracoal-mark.png` (symbol) used on login and sidebar. Badge danger/warning/info contrast < 4.5:1 (pre-existing, not yet fixed).

Plans: `plan/` (gitignored) — `prd.md`, `erd.md`, `Design/design.md`, `m1`…`m16`, `gambaran-sistem.md`, `flow-data.md`, professional docs in `plan/dokumentasi/` (README + 01–13). User manual per role: `docs/manual/bab/*.md` + `docs/manual/manual.php`, PDF via dompdf.

Milestones done: MVP + M8–M19 (M15 = security: NIK-only login; M16 = sortable compact index tables; M17 = Admin edits manual in-app + screenshots retaken; M18 = bukti bayar path `invoices/{Y}/{Bln}/{item_id} - {nama}` via `AttachmentService::folder()`; M19 = folder ikut rename saat nama item diubah, `ItemService::update()` return bool). 187/187 tests pass (diperbarui 2026-12-08). Flash `warning` didukung end-to-end (HandleInertiaRequests + toast AppLayout). `Payment::item()` sudah `withTrashed()`. Jebakan: heredoc/python lewat Bash (Git Bash) memakan backslash → kode PHP berisi `\\` ditulis pakai Write/Edit.

Test gotchas: run `php artisan test` with Laragon PHP 8.3; in `AuthTest` Bausec replies are set via `$this->reply`/`fakeBausec()` because `Http::fake` registered twice keeps the first stub; log assertions use `Event::listen(MessageLogged::class)`.

Related: [[itrem-login-bausec]], [[itrem-open-items]].
