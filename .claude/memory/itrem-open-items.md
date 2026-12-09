---
name: itrem-open-items
description: ITREM decisions still waiting on the user (as of 2026-12-02)
metadata:
  node_type: memory
  type: project
  originSessionId: 93b3096d-1a61-4aeb-bd21-42cafac6343f
  modified: 2026-12-02T02:39:22.441Z
---

- Bausec real response sample (F8) not received: field names `nik/username/name/email` and HTTP code for wrong password are guesses (`shortcut:` comment in `BausecAuthService`).
- `composer.json` still `php ^8.2` while maatwebsite/excel 4.x needs PHP ≥ 8.3; production PHP version unknown.
- Production `.env`: `BAUSEC_*`, `WHATSAPP_GROUP_ID`, `WHATSAPP_ALERT_EMAILS`, `MAIL_*`; (`php artisan migrate` for `nik` already run on dev DB, verified 2026-12-02).
- (2026-12-04) Migrations made SQL Server-compatible (see [[itrem-stack-conventions]]); reminder_logs composite unique restored with user approval → 177/177 tests. Old MySQL DB (if still used) was migrated with the broken per-column unique — needs migrate:fresh or a fix migration.
- SQL Server is 2016; Laravel 12 officially needs 2017+ (`Schema::getIndexes/getForeignKeys` use `STRING_AGG` → `db:show`, `db:table` fail). Possible SET NULL chain departments→users→items unverified until real migrate.
- (2026-12-04) Master Data routes (`routes/web.php:84-88`) have no role gate: Manager can CRUD, PRD says Manager read-only — needs user decision.
- Dashboard Upcoming table: at 1440 even with sidebar collapsed, PIC/Aksi columns need horizontal scroll (seen with demo data); user chose to leave it (option 2).
- For LAN access: use `npm run build` (public/hot points to localhost) — explained, Vite-over-IP not implemented.

- (2026-12-03) Bukti bayar akan disimpan di shared folder `\\172.16.10.24\it\IT INFRA\All Tagihan\SYSTEM` (dapat diakses dari PC dev). User sendiri mengisi `.env`: `INVOICE_DISK=invoice_share`, `INVOICE_SHARE_PATH` dalam kutip tunggal (kutip ganda memproses `\\`). File lama di disk local tidak ikut pindah.

**How to apply:** re-check these before claiming production readiness; update or delete entries as they resolve.

Related: [[itrem-login-bausec]], [[itrem-stack-conventions]].
