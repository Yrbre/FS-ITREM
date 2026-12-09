# M8 — Cek Koneksi WhatsApp & Email Peringatan

> Status: **DRAFT untuk direview user** — belum dikerjakan.
> Ringkasan singkat: `plan/m8-ringkasan.md`.
> Keputusan user (27 Nov 2026): **email hanya memberi informasi bahwa service WhatsApp tidak berjalan.** Reminder **tidak** dialihkan ke email — tetap antre & di-retry lewat WhatsApp.
> Dokumen terkait: `plan/prd.md` (F3, F4 — email sebelumnya di luar lingkup, ditambahkan kembali khusus untuk peringatan), `plan/m4-engine-reminder-whatsapp.md`, `plan/ops-task-schedule.md`.
> Sumber analisis: kode wwebjs-api user (`00_Repository\Wa_webJS-api\wwebjs-api`, `src/sessions.js`, `src/routes.js`).

## 1. Kenapa WhatsApp Web tiba-tiba terputus & harus scan QR ulang?

wwebjs-api menjalankan **WhatsApp Web di Chrome tanpa tampilan (Puppeteer)** dan menyimpan login di folder `sessions/session-<id>` (strategi `LocalAuth`). Ada dua jenis "putus" yang berbeda:

| Jenis | Tanda | Perlu scan QR? | Penyebab umum |
|---|---|---|---|
| **A. Session tertutup** (browser/proses mati, login masih tersimpan) | `GET /session/status/<id>` → `session closed` / `state: null` | **Tidak** — cukup `GET /session/restart/<id>` | Server/PC restart & sesi belum dinyalakan; Chrome crash (dipulihkan otomatis bila `RECOVER_SESSIONS=TRUE`); proses Node dihentikan. |
| **B. Perangkat di-logout oleh WhatsApp** | event `disconnected` (alasan `LOGOUT`/`UNPAIRED`), status tidak pernah `CONNECTED` lagi setelah restart, endpoint QR memberi kode baru | **Ya** | lihat daftar di bawah |

Penyebab jenis **B** (yang mengharuskan scan ulang):
1. **HP utama lama offline.** WhatsApp memutus perangkat tertaut bila HP utama tidak online sekitar **14 hari**.
2. **Perangkat dihapus dari HP** (WhatsApp → Perangkat tertaut → Keluar), atau login ke **lebih dari 4 perangkat tertaut** sehingga yang lama terlepas.
3. **Versi WhatsApp Web kedaluwarsa.** `.env.example` wwebjs-api mengunci `WEB_VERSION='2.2328.5'` (versi lama). Bila versi yang dikunci sudah tidak didukung WhatsApp, sesi gagal dimuat/ter-logout. Library `whatsapp-web.js` juga dipasang dari satu commit GitHub tertentu — perlu diperbarui berkala mengikuti perubahan WhatsApp Web.
4. **Folder `sessions/` hilang/rusak.** Mis. folder dihapus, volume Docker tidak dipersist, atau PC mati mendadak saat Chrome menulis profil (profil terkunci/korup).
5. **Deteksi otomasi oleh WhatsApp.** whatsapp-web.js **bukan API resmi**. Nomor baru, nomor pribadi, atau pola kirim yang terlihat seperti spam dapat dikeluarkan/diblokir sewaktu-waktu.

### Solusi / mitigasi

| # | Tindakan | Mengatasi | Siapa |
|---|---|---|---|
| 1 | HP utama untuk nomor bot **selalu online** (Wi-Fi + daya), WhatsApp di HP selalu ter-update | B1 | user |
| 2 | **Jangan mengunci `WEB_VERSION` lama**: kosongkan `WEB_VERSION` (pakai versi terbaru yang dimuat WhatsApp) atau pakai `WEB_VERSION_CACHE_TYPE=remote` dengan versi terkini; perbarui `whatsapp-web.js` berkala | B3 | user (wwebjs-api) |
| 3 | Pastikan `RECOVER_SESSIONS=TRUE`, `AUTO_START_SESSIONS=TRUE`, `RELEASE_BROWSER_LOCK=TRUE`; jalankan wwebjs-api sebagai service yang auto-restart (PM2 / systemd / NSSM / Docker `restart: always`) | A, B4 | user |
| 4 | **Backup** folder `sessions/` & simpan di disk persisten (volume Docker) | B4 | user |
| 5 | Pakai **nomor khusus bot (WhatsApp Business)**, bukan nomor pribadi; rate-limit kirim sudah 20 pesan/menit di ITREM | B5 | user |
| 6 | **Deteksi dini + email peringatan** begitu service WhatsApp tidak berjalan, beserta langkah pemulihan (milestone ini) | semua — waktu henti lebih singkat | ITREM |
| 7 | Jangka panjang: **WhatsApp Business Cloud API (resmi Meta)** — tanpa QR, stabil, tetapi berbayar per percakapan & wajib template pesan yang disetujui Meta | B semua | keputusan user |

Kesimpulan: putus jenis **A** bisa dipulihkan otomatis tanpa QR; jenis **B** tidak bisa dicegah 100% dengan whatsapp-web.js, jadi ITREM perlu **memberi tahu Admin secepatnya** agar session dipulihkan. Selama putus, reminder **tidak hilang**: tetap antre dan di-retry sampai 24 jam (perilaku M4), lalu `failed` dan bisa *Kirim ulang*.

## 2. Tujuan Milestone

1. ITREM **memeriksa koneksi WhatsApp** secara berkala (bukan menunggu pengiriman gagal).
2. Bila **tidak berjalan / tidak tersambung**: kirim **email peringatan** ke penerima yang diatur Admin, berisi status & langkah pemulihan.
3. Status koneksi terlihat di aplikasi.

## 3. Keputusan yang Dibutuhkan dari User

| # | Topik | Pilihan | Usulan PM (default) |
|---|---|---|---|
| E1 | Isi email | ✅ **Diputuskan user:** hanya informasi bahwa service WhatsApp tidak berjalan | – |
| E2 | Penerima email | (a) alamat tetap di Settings (mis. email grup tim IT); (b) semua user role Admin | **(a)** satu/beberapa alamat di Settings |
| E3 | Pengulangan email selama masih putus | (a) sekali saja; (b) pengingat tiap X jam | **(b)** tiap **6 jam** |
| E4 | Server email | SMTP kantor / Gmail (App Password) / layanan lain | Diisi user di `.env` (`MAIL_*`) |
| E5 | Frekuensi cek | 1 / 5 / 10 menit | **5 menit** |

## 4. Teknologi

- **Laravel Mail** bawaan + SMTP dari `.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS`). Tanpa paket tambahan.
- Email dikirim lewat **queue** (`default`), jadi Queue Worker yang sudah ada ikut mengirim email.
- Cek status memakai endpoint wwebjs-api yang sudah ada: `GET /session/status/{session}` → `{ success, state: "CONNECTED" | … | null, message }`.

## 5. Backend

> Struktur kode mengikuti Service–Repository (`m0-ringkasan.md` §3.3).

### 5.1 Cek koneksi
- `WhatsAppClient::status(): array{connected: bool, state: ?string, message: string}` — `GET /session/status/{session}` dengan `x-api-key`, `connectTimeout(5)`, `timeout(10)`. Server tidak bisa dihubungi → `connected=false`, message "API WhatsApp tidak bisa dihubungi".
- `WhatsAppHealthService::check()`:
  - Panggil `status()`, simpan hasil ke setting `whatsapp.health` (`connected`, `state`, `message`, `checked_at`, `since` = kapan status ini dimulai, `alerted_at`).
  - **Transisi** `berjalan → tidak berjalan`: kirim **email peringatan** sekali.
  - **Masih tidak berjalan**: kirim email pengingat **maks 1× per 6 jam** (E3).
  - Kembali berjalan: hanya perbarui status (tanpa email).
- Command tipis `whatsapp:health`, dijadwalkan `everyFiveMinutes()->withoutOverlapping()` di `routes/console.php` (ikut Task Scheduler/cron yang sudah ada — tidak perlu task baru).
- Pengiriman reminder (`ReminderLogService::send`) **tidak berubah**.

### 5.2 Settings baru
- `email.recipients` (string, daftar email dipisah koma).
- `whatsapp.health` (json, internal — tidak diedit dari UI).

### 5.3 Email (Mailable `WhatsAppDownMail`, antre di queue `default`)
- Subjek: "⚠️ ITREM: Service WhatsApp tidak berjalan".
- Isi: status/state & pesan dari API, sejak kapan, jumlah reminder yang sedang tertahan di antrean, **langkah pemulihan**:
  1. Pastikan wwebjs-api berjalan (`{WHATSAPP_API_URL}/ping`).
  2. Restart session: `GET /session/restart/{session}`.
  3. Bila diminta login ulang: scan QR di `{WHATSAPP_API_URL}/session/qr/{session}/image` dari HP nomor bot.
- Tautan ke halaman Settings → Umum (pakai `APP_URL`).

### 5.4 Settings & pengecekan manual
- Halaman *Settings → Umum*: field **Email penerima peringatan** (validasi tiap alamat), tombol **Kirim email uji**, kartu **Status WhatsApp** (state, sejak, terakhir dicek) + tombol **Cek sekarang**.
- Route baru (admin): `settings.general.test-email` POST, `settings.general.health` POST.
- Shared prop baru `whatsapp_health {connected, state, since}` (lazy) untuk indikator di topbar.

### 5.5 Tes (wajib)
- `status()`: CONNECTED, `session closed`, server mati (`Http::fake`).
- Health (`Mail::fake`): transisi putus → 1 email; cek berikutnya masih putus < 6 jam → tidak ada email; ≥ 6 jam → pengingat; kembali CONNECTED → tidak ada email & status diperbarui; tanpa penerima → tidak error, tanpa email.
- Pengiriman reminder tidak berubah (tes M4 tetap hijau).
- Settings: validasi email, kirim email uji, cek sekarang, non-admin 403.

## 6. Frontend
- *Settings → Umum*: field Email penerima peringatan, tombol Kirim email uji; kartu **Status WhatsApp** (badge Tersambung/Terputus, sejak, terakhir dicek, tombol Cek sekarang, langkah pemulihan singkat bila terputus).
- Topbar: indikator kecil di panel lonceng — "WhatsApp: Tersambung / Terputus sejak …" (warna `success`/`danger`, dengan teks, bukan warna saja).

## 7. Kontrak

| Route | Method & URL | Page / hasil | Props / field |
|---|---|---|---|
| `settings.general.edit` | GET `/settings/general` | `Settings/General` | `settings` + `email_recipients`; `health {connected, state, message, since, checked_at}`; `mail_configured` |
| `settings.general.update` | PUT `/settings/general` | redirect + flash | + `email_recipients` (string) |
| `settings.general.test-email` | POST `/settings/general/test-email` | redirect + flash | – |
| `settings.general.health` | POST `/settings/general/health` | redirect + flash (status terbaru) | – |
| shared | semua page | – | `whatsapp_health {connected, state, since}` |

## 8. Kriteria Selesai
- `php artisan test` lulus semua; typecheck & build sukses.
- Uji nyata (bersama user): hentikan wwebjs-api atau putus session → dalam ≤ 5 menit email peringatan masuk; status di Settings & lonceng "Terputus"; nyalakan kembali → status "Tersambung", reminder yang tertahan terkirim lewat WhatsApp.
- `ops-task-schedule.md` & README diperbarui (konfigurasi `MAIL_*`).

## 9. Pembagian Tugas
| Agen | Tugas | Paralel? |
|---|---|---|
| backend | §5 (cek status, health service + command, settings email, Mailable, tes) | ya |
| frontend | §6 sesuai kontrak §7 | ya |

## 10. Di Luar Lingkup
- **Mengirim reminder lewat email** (keputusan user: email hanya peringatan).
- Email "tersambung kembali" (tidak diminta).
- Auto-scan QR / login otomatis (tidak mungkin — butuh HP pemilik nomor).
- Webhook realtime dari wwebjs-api ke ITREM (opsi lanjutan bila cek tiap 5 menit dirasa lambat).
- Migrasi ke WhatsApp Business Cloud API (keputusan terpisah, lihat §1 solusi #7).
