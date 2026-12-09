<?php

namespace App\Http\Controllers;

use App\Http\Requests\SettingsGeneralRequest;
use App\Services\ReminderLogService;
use App\Services\SettingService;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsAppHealthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Settings Umum (F5), pesan uji (F4.5), email uji & cek koneksi WhatsApp (M8). Admin saja (middleware `can:admin` di routes/web.php). */
class SettingsGeneralController extends Controller
{
    public function __construct(private SettingService $settings) {}

    public function edit(WhatsAppClient $wa, WhatsAppHealthService $health): Response
    {
        try {
            return Inertia::render('Settings/General', [
                'settings' => $this->settings->general(),
                'whatsapp_group_id' => config('itrem.whatsapp.group_id'),
                'alert_emails' => $health->recipients(),
                'api_configured' => $wa->configured(),
                'health' => Arr::except($health->current(), 'alerted_at'),
                'mail_configured' => ! in_array(config('mail.default'), ['log', 'array'], true) && filled(config('mail.mailers.'.config('mail.default').'.host')),
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(SettingsGeneralRequest $request): RedirectResponse
    {
        try {
            $this->settings->updateGeneral($request->validated(), $request->user()->id);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menyimpan pengaturan. Silakan coba lagi.');
        }

        return to_route('settings.general.edit')->with('success', 'Pengaturan disimpan.');
    }

    // test/testEmail/restart: kegagalan API WhatsApp/mail memang diharapkan (pesannya ditampilkan ke admin), jadi level warning.
    public function test(ReminderLogService $logs): RedirectResponse
    {
        try {
            $logs->sendTest();
        } catch (Throwable $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', 'Pesan uji gagal: '.$e->getMessage());
        }

        return back()->with('success', 'Pesan uji terkirim ke grup WhatsApp.');
    }

    public function testEmail(WhatsAppHealthService $health): RedirectResponse
    {
        try {
            $health->sendTestEmail();
        } catch (Throwable $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', 'Email uji gagal: '.$e->getMessage());
        }

        return back()->with('success', 'Email uji terkirim.');
    }

    public function health(WhatsAppHealthService $health): RedirectResponse
    {
        try {
            $h = $health->check();
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat mengecek koneksi WhatsApp. Silakan coba lagi.');
        }

        return $h['connected']
            ? back()->with('success', 'WhatsApp tersambung.')
            : back()->with('error', "WhatsApp tidak tersambung: {$h['message']}");
    }

    public function restartWhatsApp(WhatsAppHealthService $health): RedirectResponse
    {
        set_time_limit(150); // restart (60 dtk) + start (60 dtk) bisa melebihi max_execution_time default 30

        try {
            $h = $health->restart();
        } catch (Throwable $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', 'Restart WhatsApp gagal: '.$e->getMessage());
        }

        return back()->with('success', match (true) {
            $h['started'] && $h['connected'] => 'WhatsApp dimulai ulang dari login tersimpan dan sudah tersambung.',
            $h['started'] => 'WhatsApp dimulai ulang dari login tersimpan dan sedang memuat — tekan Cek sekarang dalam ±30 detik. Bila tetap terputus, scan QR dari HP nomor bot.',
            $h['connected'] => 'WhatsApp di-restart dan sudah tersambung.',
            default => 'Restart dikirim. WhatsApp sedang memuat ulang — tekan Cek sekarang dalam ±30 detik. Bila tetap terputus, scan QR dari HP nomor bot.',
        });
    }
}
