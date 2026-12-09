<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Models\Item;
use App\Models\User;
use App\Repositories\CategoryRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\ItemRepository;
use App\Repositories\ReminderScheduleRepository;
use App\Repositories\UserRepository;
use App\Repositories\VendorRepository;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ItemService
{
    public function __construct(
        private ItemRepository $items,
        private ReminderScheduleRepository $schedules,
        private CategoryRepository $categories,
        private VendorRepository $vendors,
        private DepartmentRepository $departments,
        private UserRepository $users,
        private SettingService $settings,
        private AttachmentService $attachments,
    ) {}

    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->items->paginate($filters)->through(fn (Item $item) => [
            ...Arr::only($item->attributesToArray(), ['id', 'name', 'status', 'expiry_date']),
            'category' => $item->category->only('id', 'name', 'style'),
            'vendor' => $item->vendor?->only('id', 'name'),
            'pic' => $item->pic->only('id', 'name'),
        ]);
    }

    /** Pilihan select; `$item` = form edit, nilai lama item ikut walau terhapus (`deleted: true`). */
    public function options(?Item $item = null): array
    {
        return [
            'categories' => $this->categories->options($item?->category_id),
            'vendors' => $this->vendors->options($item?->vendor_id),
            'departments' => $this->departments->options($item?->department_id),
            'pics' => $this->users->options($item?->pic_id),
        ];
    }

    /** Props halaman Items/Form (create bila `$item` null). */
    public function form(?Item $item = null): array
    {
        return [
            'item' => $item ? [...$item->attributesToArray(), 'schedules' => $this->schedules->days($item)->all()] : null,
            'options' => $this->options($item),
            'overdue_interval' => (int) $this->settings->get('reminder.overdue_interval_days'),
        ];
    }

    /** @param array $data hasil ItemRequest (termasuk `schedules`) */
    public function create(array $data): Item
    {
        return DB::transaction(function () use ($data) {
            $item = $this->items->create([...Arr::except($data, 'schedules'), 'status' => ItemStatus::Active]);
            $this->schedules->sync($item, $data['schedules']);

            return $this->refreshStatus($item);
        });
    }

    /** @return bool false = item tersimpan, tetapi folder bukti bayar gagal ikut ganti nama (plan/m19) */
    public function update(Item $item, array $data): bool
    {
        $oldName = $item->name;
        DB::transaction(function () use ($item, $data) {
            $this->items->update($item, Arr::except($data, 'schedules'));
            $this->schedules->sync($item, $data['schedules']);
            $this->refreshStatus($item);
        });

        return $item->name === $oldName || $this->attachments->renameItemFolders($item, $oldName);
    }

    /** Soft delete; jadwal & pembayaran tetap (job antre dibatalkan saat diproses, M4). */
    public function delete(Item $item): void
    {
        $this->items->delete($item);
    }

    /** Hitung ulang status (plan m3 §1.1) per `$today` (default hari ini Jakarta); stopped & in_progress (K3) tidak diubah. */
    public function refreshStatus(Item $item, ?CarbonInterface $today = null): Item
    {
        if (in_array($item->status, [ItemStatus::Stopped, ItemStatus::InProgress], true)) {
            return $item;
        }

        return $this->items->update($item, ['status' => $this->computedStatus($item, $today)]);
    }

    /** @throws DomainException bila status bukan active/due_soon/overdue */
    public function markInProgress(Item $item): Item
    {
        if (! in_array($item->status, [ItemStatus::Active, ItemStatus::DueSoon, ItemStatus::Overdue], true)) {
            throw new DomainException('Hanya item Active, Due Soon, atau Overdue yang bisa ditandai In Progress.');
        }

        return $this->items->update($item, ['status' => ItemStatus::InProgress]);
    }

    /** @throws DomainException bila item tidak sedang in_progress */
    public function cancelInProgress(Item $item): Item
    {
        if ($item->status !== ItemStatus::InProgress) {
            throw new DomainException('Item tidak sedang In Progress.');
        }

        return $this->items->update($item, ['status' => $this->computedStatus($item)]);
    }

    /** @throws DomainException bila item sudah stopped */
    public function stop(Item $item, string $reason, User $user): Item
    {
        if ($item->status === ItemStatus::Stopped) {
            throw new DomainException('Reminder item ini sudah dihentikan.');
        }

        return $this->items->update($item, [
            'status' => ItemStatus::Stopped,
            'stopped_at' => now(),
            'stopped_by' => $user->id,
            'stop_reason' => $reason,
        ]);
    }

    /** @throws DomainException bila item tidak stopped */
    public function reactivate(Item $item): Item
    {
        if ($item->status !== ItemStatus::Stopped) {
            throw new DomainException('Hanya item Stopped yang bisa diaktifkan kembali.');
        }

        return $this->items->update($item, [
            'status' => $this->computedStatus($item),
            'stopped_at' => null,
            'stopped_by' => null,
            'stop_reason' => null,
        ]);
    }

    /** Props halaman Items/Show. */
    public function detail(Item $item, User $user): array
    {
        $this->items->loadDetail($item);
        $today = $this->today()->toDateString();
        $logs = $this->items->cycleLogs($item)->keyBy(fn ($log) => $log->scheduled_for->toDateString());

        $schedules = $this->schedules->days($item)->map(function (int $days) use ($item, $logs, $today) {
            $sendDate = $item->expiry_date->copy()->subDays($days)->toDateString();

            return [
                'days_before' => $days,
                'send_date' => $sendDate,
                'state' => match ($logs->get($sendDate)?->status) {
                    ReminderStatus::Sent => 'terkirim',
                    ReminderStatus::Failed => 'gagal',
                    ReminderStatus::Cancelled => 'dilewati',
                    ReminderStatus::Queued => 'menunggu',
                    null => $sendDate >= $today ? 'menunggu' : 'dilewati',
                },
            ];
        });

        $payments = $item->payments->map(fn ($p) => [
            ...Arr::only($p->attributesToArray(), ['id', 'period_month', 'period_year', 'invoice_no', 'paid_at', 'new_expiry_date']),
            ...$this->attachments->props($p),
        ]);

        return [
            'item' => [
                ...$item->attributesToArray(),
                'category' => $item->category->only('id', 'name', 'style'),
                'vendor' => $item->vendor?->only('id', 'name'),
                'department' => $item->department?->only('id', 'name'),
                'pic' => $item->pic->only('id', 'name'),
                'stopped_by_user' => $item->stopper?->only('id', 'name'),
                'can' => ['update' => $user->can('update', $item), 'delete' => $user->can('delete', $item)],
            ],
            'schedules' => $schedules->values()->all(),
            'payments' => $payments->all(),
            'last_payment' => $payments->first(),
            'logs' => $item->reminderLogs->map(fn ($log) => Arr::only($log->toArray(),
                ['id', 'type', 'scheduled_for', 'status', 'attempts', 'error', 'sent_at']))->all(),
            'overdue_interval' => (int) $this->settings->get('reminder.overdue_interval_days'),
        ];
    }

    private function computedStatus(Item $item, ?CarbonInterface $today = null): ItemStatus
    {
        $today = ($today ?? $this->today())->toDateString();
        $dueSoonFrom = $item->expiry_date->copy()->subDays($this->schedules->days($item)->first() ?? 0)->toDateString();

        return match (true) {
            $today >= $item->expiry_date->toDateString() => ItemStatus::Overdue,
            $today >= $dueSoonFrom => ItemStatus::DueSoon, // K6: sejak jadwal pertama (days_before terbesar)
            default => ItemStatus::Active,
        };
    }

    private function today(): CarbonInterface
    {
        return today(config('itrem.timezone'));
    }
}
