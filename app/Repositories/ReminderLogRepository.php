<?php

namespace App\Repositories;

use App\Enums\ReminderStatus;
use App\Models\Item;
use App\Models\ReminderLog;
use App\Repositories\Concerns\SortsByWhitelist;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

class ReminderLogRepository
{
    use SortsByWhitelist;

    public function find(int $id): ReminderLog
    {
        return ReminderLog::findOrFail($id);
    }

    /** Insert lewat unique `(item_id, type, cycle_expiry_date, scheduled_for)`; null = log sudah ada (tanpa job kedua). */
    public function createUnlessExists(array $data): ?ReminderLog
    {
        try {
            return ReminderLog::create($data);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * Filter: status, type, date_from, date_to (Y-m-d, terhadap scheduled_for), sort (item, type, scheduled_for, status, attempts, sent_at; default terbaru dulu).
     *
     * @param  array<string, string|null>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = ReminderLog::query()
            ->select('id', 'item_id', 'type', 'scheduled_for', 'status', 'attempts', 'error', 'sent_at')
            ->with(['item' => fn ($q) => $q->withTrashed()->select('id', 'name')])
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['type'] ?? null, fn (Builder $q, $v) => $q->where('type', $v))
            ->when($filters['date_from'] ?? null, fn (Builder $q, $v) => $q->whereDate('scheduled_for', '>=', $v))
            ->when($filters['date_to'] ?? null, fn (Builder $q, $v) => $q->whereDate('scheduled_for', '<=', $v));

        return $this->applySort($query, $filters['sort'] ?? null, [
            'item' => Item::withTrashed()->select('name')->whereColumn('items.id', 'reminder_logs.item_id'),
            'type' => 'reminder_logs.type',
            'scheduled_for' => 'reminder_logs.scheduled_for',
            'status' => 'reminder_logs.status',
            'attempts' => 'reminder_logs.attempts',
            'sent_at' => 'reminder_logs.sent_at',
        ], '-id')
            ->paginate(20)
            ->withQueryString();
    }

    /** @return array{queued: int, failed: int} */
    public function countQueuedAndFailed(): array
    {
        $counts = ReminderLog::query()
            ->whereIn('status', [ReminderStatus::Queued, ReminderStatus::Failed])
            ->groupBy('status')
            ->selectRaw('status, count(*) as total')
            ->pluck('total', 'status');

        return ['queued' => (int) ($counts['queued'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0)];
    }

    /** Jumlah log `sent` (semua tipe) pada siklus expiry item saat ini. */
    public function countSentInCycle(Item $item): int
    {
        return ReminderLog::query()->where('item_id', $item->id)->where('status', ReminderStatus::Sent)
            ->whereDate('cycle_expiry_date', $item->expiry_date)->count();
    }

    public function incrementAttempts(ReminderLog $log): void
    {
        $log->increment('attempts');
    }

    public function recordError(ReminderLog $log, string $error): void
    {
        $log->update(['error' => $error]);
    }

    public function markSent(ReminderLog $log, string $messageId): void
    {
        $log->update(['status' => ReminderStatus::Sent, 'sent_at' => now(), 'provider_message_id' => $messageId ?: null, 'error' => null]);
    }

    public function markCancelled(ReminderLog $log): void
    {
        $log->update(['status' => ReminderStatus::Cancelled]);
    }

    public function markFailed(ReminderLog $log, string $error): void
    {
        $log->update(['status' => ReminderStatus::Failed, 'error' => $error]);
    }

    /** Atomik: false bila log sudah bukan `failed` (mis. tombol diklik 2x), agar tidak ada job kedua. */
    public function requeueFailed(ReminderLog $log, string $target): bool
    {
        return ReminderLog::whereKey($log->id)->where('status', ReminderStatus::Failed)
            ->update(['status' => ReminderStatus::Queued, 'attempts' => 0, 'error' => null, 'target' => $target, 'updated_at' => now()]) === 1;
    }
}
