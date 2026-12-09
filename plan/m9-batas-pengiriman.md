# M9 — Batas Pengiriman WhatsApp: Maks 5 Pesan / Menit (Bertahap)

> Status: **DRAFT** — belum dikerjakan.
> Dokumen terkait: `plan/m4-engine-reminder-whatsapp.md`, `plan/ops-task-schedule.md`, `plan/erd.md` §3.3.

## 1. Kondisi sekarang

| Bagian | Nilai sekarang | Akibat |
|---|---|---|
| Batas kirim (`AppServiceProvider`) | `RateLimiter::for('whatsapp', fn () => Limit::perMinute(20))` | Sampai **20 pesan** bisa keluar **sekaligus di awal menit**, lalu berhenti sampai menit berikutnya. |
| Job `SendWhatsAppReminder` | middleware `RateLimited('whatsapp')`, `$tries = 0`, `retryUntil` 24 jam | Job yang kena batas **dikembalikan ke antrean** (tidak memanggil API, jadi tidak dobel) dan dicoba lagi saat kuota tersedia. |
| Worker Windows (Task Scheduler) | `queue:work --queue=whatsapp,default --stop-when-empty --max-time=55` tiap menit | Worker **berhenti begitu tidak ada job yang siap**, termasuk saat job sedang menunggu kuota. |

Contoh: 12 reminder jatuh tempo jam 09:00 → sekarang 12 pesan bisa terkirim dalam beberapa detik (masih di bawah 20). Grup dibanjiri dan nomor bot lebih berisiko ditandai spam.

## 2. Target

- **Maks 5 pesan per menit**, dikirim **bertahap** (± **1 pesan tiap 12 detik**), bukan 5 sekaligus lalu diam.
- Berlaku untuk semua job di antrean `whatsapp` (reminder terjadwal, overdue, kirim ulang).
- Angka bisa diubah tanpa ubah kode.
- **Tidak berlaku** untuk *Kirim pesan uji* (sinkron, satu pesan) dan email peringatan (antrean `default`).

## 3. Perubahan

### 3.1 Batas bertahap (backend)
```php
// app/Providers/AppServiceProvider.php
$perMinute = max(1, (int) config('itrem.whatsapp.per_minute'));      // default 5
RateLimiter::for('whatsapp', fn () => Limit::perSecond(1, intdiv(60, $perMinute)));  // 1 pesan tiap 12 detik
```
- `Limit::perSecond(1, 12)` = 1 izin per jendela 12 detik → 5 pesan/menit **tersebar rata**.
- Config baru `config/itrem.php` → `whatsapp.per_minute` dari env **`WHATSAPP_PER_MINUTE=5`** (+ `.env.example`, README).
- Rate limiter memakai cache aplikasi → berlaku **global** walau ada lebih dari satu worker (Task Scheduler + `composer run dev`).
- Job yang kena batas di-*release* dengan jeda sampai jendela berikutnya — **API WhatsApp tidak dipanggil**, jadi tidak ada risiko pesan ganda.

### 3.2 Worker tidak boleh berhenti saat job menunggu kuota (ops)
Dengan `--stop-when-empty`, worker Windows keluar ketika semua job sedang menunggu jeda 12 detik → pesan berikutnya baru diambil run menit berikutnya (efektif **1 pesan/menit**). Ubah argumen task **Queue Worker**:

| | Argumen |
|---|---|
| Lama | `queue:work --queue=whatsapp,default --stop-when-empty --max-time=55` |
| **Baru** | `queue:work --queue=whatsapp,default --sleep=3 --max-time=55` |

- Worker tetap hidup ±55 detik, memeriksa antrean tiap 3 detik → job yang jedanya habis langsung diambil.
- Task tetap dijalankan tiap menit dengan *Do not start a new instance*, jadi tetap satu worker.
- Linux (systemd/Supervisor) tidak perlu diubah — worker memang berjalan terus.
- Perbarui `plan/ops-task-schedule.md` §3 dan README.

### 3.3 Kapasitas & batas 24 jam
| Jumlah pesan antre | Waktu habis terkirim (5/menit) |
|---|---|
| 5 | ± 1 menit |
| 30 | ± 6 menit |
| 100 | ± 20 menit |
| 300 | ± 1 jam |

- Job punya `retryUntil` 24 jam → antrean > ± **7.200 pesan** sehari akan mulai `failed`. Untuk ITREM (puluhan–ratusan item) aman; dicatat sebagai batas.
- Retry karena API gagal (jeda 1, 5, 15, 30, 60 menit) tetap berjalan dan **tetap ikut kuota** 5/menit.

## 4. Tampilan (opsional, frontend kecil)
- Panel lonceng / Log Reminder: teks bantu "Pengiriman bertahap: maks 5 pesan/menit" agar status `queued` yang lama tidak dikira macet.

## 5. Tes (backend)
- Konfigurasi limiter: `per_minute=5` → jendela 12 detik, 1 izin per jendela; nilai 0/negatif → aman (minimal 1).
- 6 job berturut-turut dengan `RateLimiter` sungguhan (cache array): job ke-2 di-*release* (tidak memanggil `Http`), setelah `Carbon::setTestNow(+12 detik)` job berikutnya terkirim.
- Pesan uji (`sendTest`) tidak terkena limiter.
- Seluruh `php artisan test` tetap lulus.

## 6. Kriteria selesai
- Tes lulus.
- Uji nyata: buat ±10 item jatuh tempo hari ini (H-0 / overdue), jalankan `reminders:check` → di grup pesan masuk **satu per ±12 detik**, maks 5 per menit; Log Reminder berubah `queued` → `sent` bertahap; tidak ada pesan ganda.
- Argumen task **Queue Worker** di Windows sudah diganti (lihat 3.2).

## 7. Pembagian tugas
| Agen / pihak | Tugas |
|---|---|
| backend | 3.1 (limiter + config + env example + README), 5 (tes), perbarui `ops-task-schedule.md` 3.2 |
| PM / user | Ganti argumen task **Queue Worker** di Task Scheduler (perintah PowerShell disiapkan) |
| frontend (opsional) | Teks bantu §4 |

## 8. Keputusan user
| # | Pertanyaan | Default |
|---|---|---|
| L1 | 5 pesan/menit **merata** (1 tiap 12 detik) atau **5 sekaligus** lalu tunggu menit berikutnya? | Merata |
| L2 | Tambah teks bantu di UI (§4)? | Tidak |
