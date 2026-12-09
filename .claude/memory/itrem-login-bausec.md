---
name: itrem-login-bausec
description: "Decisions for ITREM login via Bausec SSO (NIK, role mapping, no local fallback, messages)"
metadata:
  node_type: memory
  type: project
  originSessionId: 93b3096d-1a61-4aeb-bd21-42cafac6343f
  modified: 2026-12-02T02:39:18.003Z
---

Login = **NIK + password checked at Bausec** (`POST {BAUSEC_URL}/api/auth/login {login_field, password}`), app_name `IT-REM`. Local `users` table kept as an auto-synced copy (FKs: pic_id, created_by, uploaded_by…); random local password, `access_token` not stored.

Role mapping (user decision 2026-12-01): `IT-admin` → admin, `Manager` → manager, any other IT-REM role → staff; no IT-REM role → rejected.

No local login / no emergency fallback (user: "tidak perlu jalan darurat"). Seeder users are no longer used; old users without NIK are not linked (K2, 2026-12-02).

M15 decisions (2026-12-02): match local user **by NIK only** (email fallback allowed a Staff→Admin takeover via profile email edit); all rejections show one message "NIK atau password salah." (Bausec-down message stays separate); real reason only in log. Security headers (clickjacking), HTTPS, APP_DEBUG, WA API over HTTP, artisan serve: deferred/left by user.

**Why:** user's org standard is Bausec SSO, same as their HR-REPORT app.
**How to apply:** don't propose local auth or email-based account linking.

Related: [[itrem-open-items]].
