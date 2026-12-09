<?php

namespace App\Repositories;

use App\Models\Item;
use Illuminate\Support\Collection;

class ReminderScheduleRepository
{
    /** @return Collection<int, int> days_before jadwal aktif, terbesar dulu */
    public function days(Item $item): Collection
    {
        return $item->reminderSchedules()->orderByDesc('days_before')->pluck('days_before');
    }

    /**
     * Samakan jadwal aktif dengan `$days`: yang hilang di-soft-delete, yang pernah dihapus di-restore
     * (unique `item_id, days_before` ikut menghitung baris terhapus), sisanya dibuat baru.
     *
     * @param  array<int, int|string>  $days
     */
    public function sync(Item $item, array $days): void
    {
        $days = array_map('intval', $days);
        $rows = $item->reminderSchedules()->withTrashed()->get()->keyBy('days_before');

        foreach ($rows as $value => $row) {
            if (in_array($value, $days, true)) {
                $row->trashed() && $row->restore();
            } elseif (! $row->trashed()) {
                $row->delete();
            }
        }

        foreach (array_diff($days, $rows->keys()->all()) as $value) {
            $item->reminderSchedules()->create(['days_before' => $value]);
        }
    }
}
