<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;

/** Peringatan service WhatsApp tidak berjalan (plan/m8 §5.3). Sengaja tanpa API key. HTML inline: view di resources/ milik frontend. */
class WhatsAppDownMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param array{state: ?string, message: string, since: string} $health */
    public function __construct(public array $health, public int $queued)
    {
        $this->onQueue('default');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '⚠️ ITREM: Service WhatsApp tidak berjalan');
    }

    public function content(): Content
    {
        $api = rtrim((string) config('itrem.whatsapp.url'), '/');
        $session = rawurlencode((string) config('itrem.whatsapp.session'));
        $since = Carbon::parse($this->health['since'])->timezone(config('itrem.timezone'))->format('d/m/Y H:i');
        $e = fn ($v) => e((string) $v);

        return new Content(htmlString: <<<HTML
            <p>Service WhatsApp ITREM <strong>tidak berjalan</strong> sejak {$e($since)} WIB.</p>
            <ul>
              <li>State: {$e($this->health['state'] ?? '-')}</li>
              <li>Pesan API: {$e($this->health['message'])}</li>
              <li>Reminder tertahan di antrean: {$this->queued}</li>
            </ul>
            <p>Reminder tidak hilang: tetap antre dan dikirim ulang lewat WhatsApp setelah tersambung (maks. 24 jam, setelah itu <em>gagal</em> dan bisa dikirim ulang).</p>
            <p><strong>Langkah pemulihan</strong> (sertakan header <code>x-api-key</code> bila API key aktif):</p>
            <ol>
              <li>Pastikan wwebjs-api berjalan: {$e("{$api}/ping")}</li>
              <li>Restart session: {$e("{$api}/session/restart/{$session}")}</li>
              <li>Bila diminta login ulang, scan QR dari HP nomor bot: {$e("{$api}/session/qr/{$session}/image")}</li>
            </ol>
            <p>Status &amp; tombol <em>Cek sekarang</em>: <a href="{$e(route('settings.general.edit'))}">Settings → Umum</a></p>
            HTML);
    }
}
