<?php

namespace App\Jobs;

use App\Services\ReminderLogService;
use DateTime;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/** Entry point antrean (ERD §3.3); logika kirim di ReminderLogService::send. */
class SendWhatsAppReminder implements ShouldQueue
{
    use Queueable;

    public $tries = 0; // tanpa batas jumlah, dibatasi retryUntil

    public function __construct(public int $logId)
    {
        $this->onQueue('whatsapp');
    }

    public function retryUntil(): DateTime
    {
        return now()->addDay();
    }

    public function backoff(): array
    {
        return [60, 300, 900, 1800, 3600];
    }

    public function middleware(): array
    {
        // Release tepat sisa jendela limiter (bawaan Laravel +3 detik membuat 5/menit turun jadi 4/menit).
        return [new class('whatsapp') extends RateLimited
        {
            protected function getTimeUntilNextRetry($key)
            {
                return max(1, $this->limiter->availableIn($key));
            }
        }];
    }

    public function handle(ReminderLogService $service): void
    {
        if (! $service->send($this->logId)) {
            $this->release(600); // pengiriman dijeda Admin (whatsapp.enabled = false), tetap antre
        }
    }

    public function failed(Throwable $e): void
    {
        app(ReminderLogService::class)->markFailed($this->logId, $e->getMessage());
    }
}
