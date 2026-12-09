---
name: itrem-m17-panduan-edit
description: M17 keputusan — panduan diedit Admin di aplikasi, disimpan di DB (file .md = bawaan), editor teks+pratinjau, screenshot data demo
metadata:
  type: project
---

Keputusan user 2026-12-02 (semua pilihan rekomendasi): hanya **Admin** yang mengedit; hasil edit disimpan di tabel `manual_chapters` (file `docs/manual/bab/*.md` tetap isi bawaan, "Kembalikan ke bawaan" = soft delete); editor **Markdown + pratinjau** tanpa library baru, tanpa upload gambar; screenshot panduan diambil dari **salinan DB + DemoSeeder** (server tes 8813, Bausec palsu 8814, tanpa queue worker).

**Why:** aman saat deploy/git pull (isi edit tidak tertimpa/bentrok), tidak ada data asli di PDF, tidak ada WA terkirim.

**Status (2026-12-02): SELESAI** — committed by user in `27e2a8e Feat: Edit Panduan` (except the 24 new screenshots `public/manual/img/*.png`, uncommitted). Admin-only bab `12a-edit-panduan.md`. All markdown (file & DB) rendered with `html_input=escape`, `allow_unsafe_links=false`; file whitelist = `ManualService::files()`. Screenshot tooling: `scratchpad/m17/shots.mjs`, fake Bausec `scratchpad/m17/bausec.php` (DEMO-900 Admin, DEMO-901 Manager, DEMO-001 Staff). Inertia v3: editor keyed by `file|updated_at` so the form reloads after save. Migration `manual_chapters` run on user DB.

**How to apply:** perubahan teks panduan oleh tim tetap ke file `.md` (bawaan); Markdown dari DB dirender dengan HTML mentah di-escape. Rencana: `plan/m17-panduan-edit.md`. Lihat [[itrem-demo-seeder]], [[itrem-safety-rules]].
