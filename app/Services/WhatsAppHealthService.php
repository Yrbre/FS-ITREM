<?php

namespace App\Services;

use App\Mail\WhatsAppDownMail;
use App\Services\WhatsApp\WhatsAppClient;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Cek koneksi WhatsApp berkala + email peringatan (plan/m8 §5.1). Reminder tetap lewat WhatsApp; email hanya memberi tahu. */
class WhatsAppHealthService
{
    private const KEY = 'whatsapp.health';

    private const REMIND_HOURS = 6;

    private const EMPTY = ['connected' => null, 'state' => null, 'message' => null, 'checked_at' => null, 'since' => null, 'alerted_at' => null];

    public function __construct(
        private WhatsAppClient $wa,
        private SettingService $settings,
        private ReminderLogService $logs,
    ) {}

    /** @return array{connected: ?bool, state: ?string, message: ?string, checked_at: ?string, since: ?string, alerted_at: ?string} semua null bila belum pernah dicek */
    public function current(): array
    {
        return [...self::EMPTY, ...(json_decode((string) $this->settings->get(self::KEY), true) ?: [])];
    }

    /**
     * Cek status lalu simpan. Email saat berubah jadi terputus, lalu pengingat maks 1× per 6 jam selama masih terputus.
     * Tanpa penerima (WHATSAPP_ALERT_EMAILS): tidak ada email dan `alerted_at` tetap kosong (email terkirim begitu penerima diisi).
     */
    public function check(): array
    {
        $prev = $this->current();
        $status = $this->wa->status();
        $now = now()->toIso8601String();

        $health = [
            ...$status,
            'checked_at' => $now,
            'since' => $prev['connected'] === $status['connected'] ? $prev['since'] : $now,
            'alerted_at' => $status['connected'] || $prev['connected'] !== false ? null : $prev['alerted_at'],
        ];

        $due = ! $health['alerted_at'] || Carbon::parse($health['alerted_at'])->lte(now()->subHours(self::REMIND_HOURS));
        if (! $status['connected'] && $due && $to = $this->recipients()) {
            Mail::to($to)->queue(new WhatsAppDownMail($health, $this->logs->queueStats()['queued']));
            $health['alerted_at'] = $now;
        }

        // Kolom settings.value varchar(255): message sudah dibatasi 80 karakter di WhatsAppClient::status().
        $this->settings->set(self::KEY, json_encode($health, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $health;
    }

    /**
     * Restart session di server lalu langsung cek sekali (session biasanya masih memuat ulang, jadi bisa belum CONNECTED).
     *
     * @return array hasil {@see check()} + `started`: true bila session dibuat ulang lewat start (lihat {@see WhatsAppClient::restartSession()})
     *
     * @throws \RuntimeException restart gagal; status tetap dicek dulu agar kartu Status tidak tertinggal
     */
    public function restart(): array
    {
        try {
            $started = $this->wa->restartSession();
        } catch (\RuntimeException $e) {
            $this->check();

            throw $e;
        }

        return [...$this->check(), 'started' => $started];
    }

    /**
     * Email uji sinkron agar error SMTP langsung terlihat di flash.
     *
     * @throws DomainException WHATSAPP_ALERT_EMAILS kosong / tidak ada alamat valid; error transport mail diteruskan
     */
    public function sendTestEmail(): void
    {
        if (! $to = $this->recipients()) {
            throw new DomainException('WHATSAPP_ALERT_EMAILS belum diatur di .env.');
        }

        Mail::raw('Email uji ITREM berhasil ('.now()->format('d/m/Y H:i').'). Peringatan service WhatsApp akan dikirim ke alamat ini.', fn ($m) => $m->to($to)->subject('ITREM: Email uji'));
    }

    /** @return list<string> alamat valid dari WHATSAPP_ALERT_EMAILS (dipisah koma); yang tidak valid dilewati + log warning */
    public function recipients(): array
    {
        $emails = array_filter(array_map('trim', explode(',', (string) config('itrem.whatsapp.alert_emails'))));
        if ($invalid = array_filter($emails, fn ($e) => ! filter_var($e, FILTER_VALIDATE_EMAIL))) {
            Log::warning('WHATSAPP_ALERT_EMAILS berisi alamat tidak valid, dilewati.', ['invalid' => array_values($invalid)]);
        }

        return array_values(array_diff($emails, $invalid));
    }
}
