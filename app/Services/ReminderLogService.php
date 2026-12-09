<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Jobs\SendWhatsAppReminder;
use App\Models\ReminderLog;
use App\Repositories\ReminderLogRepository;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsApp\WhatsAppTimeoutException;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Throwable;

class ReminderLogService
{
    public function __construct(
        private ReminderLogRepository $logs,
        private SettingService $settings,
        private WhatsAppClient $wa,
    ) {}

    /**
     * Dipanggil job SendWhatsAppReminder. HTTP sengaja tidak dalam transaksi agar attempts & error tetap tersimpan.
     *
     * @return bool false bila pengiriman dijeda (job di-release)
     *
     * @throws Throwable error API (job di-retry sesuai backoff); timeout respons tidak di-throw tapi langsung `failed`
     */
    public function send(int $logId): bool
    {
        $log = $this->logs->find($logId);
        if ($log->status !== ReminderStatus::Queued) {
            return true; // sudah terkirim / dibatalkan
        }

        $item = $log->item; // null bila item di-soft-delete
        if (! $item || $item->status === ItemStatus::Stopped || ! $item->expiry_date->equalTo($log->cycle_expiry_date)) {
            $this->logs->markCancelled($log); // sudah dibayar / di-stop / dihapus

            return true;
        }
        if (! $this->settings->get('whatsapp.enabled')) {
            return false;
        }

        $this->logs->incrementAttempts($log);
        try {
            $messageId = $this->wa->sendToGroup($log->target, $log->message);
        } catch (WhatsAppTimeoutException $e) {
            $this->logs->markFailed($log, $e->getMessage()); // retry otomatis bisa mengirim dua kali

            return true;
        } catch (Throwable $e) {
            $this->logs->recordError($log, $e->getMessage());
            throw $e;
        }
        $this->logs->markSent($log, $messageId);

        return true;
    }

    /** Dipanggil `failed()` job setelah retryUntil (24 jam) lewat. */
    public function markFailed(int $logId, string $error): void
    {
        $this->logs->markFailed($this->logs->find($logId), $error);
    }

    /**
     * Kirim ulang log `failed` ke WHATSAPP_GROUP_ID saat ini (gagal bisa karena ID grup lama salah/kosong).
     *
     * @throws DomainException bila log bukan `failed`
     */
    public function retry(ReminderLog $log): void
    {
        if (! $this->logs->requeueFailed($log, (string) config('itrem.whatsapp.group_id'))) {
            throw new DomainException('Hanya log yang gagal yang bisa dikirim ulang.');
        }

        SendWhatsAppReminder::dispatch($log->id);
    }

    /** @return array{queued: int, failed: int} shared prop `queue_stats` (lonceng topbar) */
    public function queueStats(): array
    {
        return $this->logs->countQueuedAndFailed();
    }

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->logs->paginate($filters)->through(fn (ReminderLog $log) => [
            ...Arr::only($log->toArray(), ['id', 'type', 'scheduled_for', 'status', 'attempts', 'error', 'sent_at']),
            'item' => $log->item?->only('id', 'name'),
        ]);
    }

    /**
     * Pesan uji sinkron ke WHATSAPP_GROUP_ID (F4.5); tidak membuat reminder_logs.
     *
     * @throws Throwable API / ID grup belum diatur atau salah format, atau error API
     */
    public function sendTest(): void
    {
        $this->wa->sendToGroup((string) config('itrem.whatsapp.group_id'), '✅ *Pesan uji ITREM* — koneksi API WhatsApp & grup berhasil ('.now()->format('d/m/Y H:i').').');
    }
}
