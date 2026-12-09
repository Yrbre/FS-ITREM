<?php

use App\Services\AttachmentService;
use App\Services\ReminderCheckService;
use App\Services\SettingService;
use App\Services\WhatsAppHealthService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('reminders:check {--date= : Tanggal simulasi Y-m-d (default hari ini Asia/Jakarta)}', function (ReminderCheckService $service) {
    $tz = config('itrem.timezone');
    $today = $this->option('date') ? Carbon::createFromFormat('!Y-m-d', $this->option('date'), $tz) : today($tz);

    ['queued' => $queued, 'skipped' => $skipped] = $service->run($today);
    $this->info("{$today->toDateString()}: {$queued} queued, {$skipped} skipped (catch-up).");
})->purpose('Buat log & job WhatsApp untuk reminder yang jatuh tempo hari ini');

// Jam dibaca dari settings (fallback config bila tabel belum ada); berubah tanpa restart karena schedule:run tiap menit.
Schedule::command('reminders:check')
    ->dailyAt(app(SettingService::class)->get('reminder.check_time'))
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('whatsapp:health', function (WhatsAppHealthService $service) {
    $health = $service->check();
    $this->info(($health['connected'] ? 'CONNECTED' : 'TERPUTUS').": {$health['message']}");
})->purpose('Cek koneksi WhatsApp; email peringatan ke penerima di Settings bila terputus');

Schedule::command('whatsapp:health')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('attachments:purge', function (AttachmentService $service) {
    ['purged' => $purged, 'missing' => $missing, 'skipped' => $skipped] = $service->purge();
    $this->info("{$purged} bukti bayar dihapus permanen ({$missing} file sudah hilang), {$skipped} dilewati.");
})->purpose('Hapus permanen bukti bayar yang lewat masa backup (INVOICE_RETENTION_DAYS)');

Schedule::command('attachments:purge')->daily()->withoutOverlapping();
