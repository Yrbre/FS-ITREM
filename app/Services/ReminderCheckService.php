<?php

namespace App\Services;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Jobs\SendWhatsAppReminder;
use App\Models\Item;
use App\Repositories\ItemRepository;
use App\Repositories\ReminderLogRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Logika `reminders:check` (ERD §3.2): buat log `queued` + job untuk reminder yang jatuh tempo hari ini. */
class ReminderCheckService
{
    public function __construct(
        private ItemRepository $items,
        private ReminderLogRepository $logs,
        private ItemService $itemService,
        private ReminderMessageService $messages,
        private SettingService $settings,
    ) {}

    /** @return array{queued: int, skipped: int} skipped = jadwal tertinggal yang dicatat `cancelled` (catch-up) */
    public function run(CarbonInterface $today): array
    {
        $interval = max(1, (int) $this->settings->get('reminder.overdue_interval_days'));
        $target = (string) config('itrem.whatsapp.group_id');
        $total = ['queued' => 0, 'skipped' => 0];

        $this->items->dueForCheck(function ($items) use ($today, $interval, $target, &$total) {
            foreach ($items as $item) {
                $this->itemService->refreshStatus($item, $today); // dulu, agar "Status" di pesan sudah terbaru
                foreach ($this->check($item, $today, $interval, $target) as $key => $n) {
                    $total[$key] += $n;
                }
            }
        });

        return $total;
    }

    /** @return array{queued: int, skipped: int} */
    private function check(Item $item, CarbonInterface $today, int $interval, string $target): array
    {
        $daysLeft = (int) Carbon::parse($today->toDateString())->diffInDays($item->expiry_date, false);
        $rows = []; // [type, schedule id|null, scheduled_for, status]

        if ($daysLeft > 0) {
            // Catch-up (F3.7): dari jadwal yang tanggal kirimnya <= hari ini, hanya days_before terkecil yang dikirim.
            $due = $item->reminderSchedules->where('days_before', '>=', $daysLeft)->sortBy('days_before')->values();
            foreach ($due as $i => $schedule) {
                $rows[] = [ReminderType::Scheduled, $schedule->id, $item->expiry_date->copy()->subDays($schedule->days_before),
                    $i === 0 ? ReminderStatus::Queued : ReminderStatus::Cancelled];
            }
        } elseif (-$daysLeft % $interval === 0) {
            $rows[] = [ReminderType::Overdue, null, $today, ReminderStatus::Queued];
        }

        $count = ['queued' => 0, 'skipped' => 0];
        if (! $rows) {
            return $count;
        }
        $message = $this->messages->build($item, $rows[0][0], $today);

        DB::transaction(function () use ($rows, $item, $target, $message, &$count) {
            foreach ($rows as [$type, $scheduleId, $scheduledFor, $status]) {
                $log = $this->logs->createUnlessExists([
                    'item_id' => $item->id,
                    'reminder_schedule_id' => $scheduleId,
                    'type' => $type,
                    'cycle_expiry_date' => $item->expiry_date->toDateString(),
                    'scheduled_for' => $scheduledFor->toDateString(),
                    'target' => $target,
                    'message' => $message,
                    'status' => $status,
                    'error' => $status === ReminderStatus::Cancelled ? 'dilewati: catch-up' : null,
                ]);
                if (! $log) {
                    continue; // sudah ada (check jalan 2x / hari sebelumnya): tanpa job kedua
                }
                if ($status === ReminderStatus::Queued) {
                    SendWhatsAppReminder::dispatch($log->id)->afterCommit();
                    $count['queued']++;
                } else {
                    $count['skipped']++;
                }
            }
        });

        return $count;
    }
}
