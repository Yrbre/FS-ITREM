<?php

// Default reminder & WhatsApp. Baris di tabel settings (diubah Admin) menimpa nilai ini, lihat SettingService.
return [
    'check_time' => '09:00',
    'overdue_interval_days' => 1,
    'timezone' => 'Asia/Jakarta',

    'whatsapp' => [
        // wwebjs-api: POST {url}/client/sendMessage/{session}, header x-api-key bila API_KEY diset di server.
        'url' => env('WHATSAPP_API_URL', 'http://localhost:3000'),
        'api_key' => env('WHATSAPP_API_KEY'),
        'session' => env('WHATSAPP_SESSION_ID', 'test'),
        // Detik menunggu respons sendMessage; harus < retry_after queue (90) agar job tidak berjalan ganda.
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 45),
        // Maks pesan antrean per menit, dikirim merata (5 = 1 pesan tiap 12 detik). Tidak berlaku untuk Kirim pesan uji.
        'per_minute' => (int) env('WHATSAPP_PER_MINUTE', 5),
        // ID grup tujuan (…@g.us) & email peringatan WhatsApp terputus (dipisah koma): hanya dari .env, tidak bisa diubah di Settings.
        'group_id' => env('WHATSAPP_GROUP_ID'),
        'alert_emails' => env('WHATSAPP_ALERT_EMAILS'),
        'enabled' => true,
    ],

    // Login (plan/m14): POST {url}/api/auth/login; hanya role untuk `app_name` yang dibaca.
    'bausec' => [
        'url' => env('BAUSEC_URL', 'https://bausec.baracoal.com:9047'),
        'app_name' => env('BAUSEC_APP_NAME', 'IT-REM'),
        'timeout' => (int) env('BAUSEC_TIMEOUT', 10),
        'verify_ssl' => (bool) env('BAUSEC_VERIFY_SSL', true),
    ],

    // Bukti bayar (plan/m11): disk dari config/filesystems.php; yang dihapus disimpan `retention_days` hari lalu dihapus permanen.
    'invoice' => [
        'disk' => env('INVOICE_DISK', 'local'),
        'retention_days' => (int) env('INVOICE_RETENTION_DAYS', 30),
    ],

    // Export Excel (plan/m12): hasil filter di atas batas ditolak agar memori server tidak habis.
    'export' => [
        'max_rows' => 10000,
    ],

    // Manual book (plan/m13): `{path}/manual.php` daftar bab per role, `{path}/bab/*.md` isi bab.
    'manual' => [
        'path' => base_path('docs/manual'),
    ],

    // Dibaca DatabaseSeeder lewat config agar tetap jalan setelah `config:cache`.
    'seed_admin_password' => env('SEED_ADMIN_PASSWORD'),

    'category_styles' => [
        'LIC' => ['icon' => 'key-round',    'color' => 'info'],
        'DOM' => ['icon' => 'globe',        'color' => 'success'],
        'SSL' => ['icon' => 'shield-check', 'color' => 'warning'],
        'WEB' => ['icon' => 'repeat',       'color' => 'neutral'],
        'PWEB' => ['icon' => 'file-text',    'color' => 'info'],
        'WAR' => ['icon' => 'server',       'color' => 'neutral'],
        'MNT' => ['icon' => 'wrench',       'color' => 'danger'],
        '*' => ['icon' => 'tag',          'color' => 'neutral'],
    ],
];
