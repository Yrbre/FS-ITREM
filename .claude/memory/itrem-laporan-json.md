---
name: itrem-laporan-json
description: laporan.json kantor-ai-template TIDAK lagi diperbarui (keputusan user 2026-12-02)
metadata:
  type: feedback
---

Jangan memperbarui `laporan.json` di kantor-ai-template lagi — baik PM maupun agen `backend`/`frontend`. Skill `/pm` dan definisi agen sudah diubah (2026-12-02).

**Why:** user meminta berhenti update JSON kantor-ai-template; status kerja cukup dilaporkan ke user dan disimpan di `.claude/memory/checkpoint-terakhir.md`.
**How to apply:** jangan menulis `"itrem: Sedang: …"` sebelum memanggil agen dan jangan menyuruh agen mengisinya di brief.

Related: [[user-profile]], [[checkpoint-terakhir]].
