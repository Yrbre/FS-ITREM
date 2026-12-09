---
name: itrem-safety-rules
description: "Hard rules for working in ITREM — git, .env, processes, deletions, WhatsApp, secrets"
metadata:
  node_type: memory
  type: feedback
  originSessionId: 93b3096d-1a61-4aeb-bd21-42cafac6343f
  modified: 2026-12-02T02:39:07.426Z
---

- No commit/push/deploy/data deletion without explicit permission. Agents must not touch the git index (no `git add/rm/checkout/restore/stash`; only status/diff/log). The user commits themselves.
- Don't edit `.env` (user edits it); never read the wwebjs-api project's `.env`.
- Don't kill the user's processes: Vite dev (5173), `php artisan serve` (ports 8000 & 8001, also `composer run dev`), `queue:work`/`queue:listen`. Test servers use other ports (e.g. 8813, fake Bausec 8814) and a SQLite copy in scratchpad, then are killed. (diperbarui 2026-12-02: user `.env` now MySQL → every artisan command on the copy must override `DB_CONNECTION=sqlite` + `DB_DATABASE`, verify with `db:show` first; don't download manual PDFs from a test server — PDF cache in `storage/app/private/manual/` is shared with the user's app; `php artisan migrate` on the user's DB is blocked by the classifier → ask the user to run it.)
- Deletions: check state **separately** first, then delete with guards (ids + names); stop if state changed.
- No real WhatsApp sends or WA session restarts without permission; never contact real Bausec in tests (use `Http::fake`).
- No money amounts or secrets in reports/memory.
- When the user intentionally changes code (e.g. seeder, messages), adapt tests to their change — don't revert their files.

**Why:** an earlier session deleted the user's real uploaded files by checking and deleting in one command; agents also once attempted forbidden git commands.
**How to apply:** put these limits verbatim into every subagent brief.

Related: [[user-profile]].
