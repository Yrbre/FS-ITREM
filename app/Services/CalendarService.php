<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Repositories\ItemRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Kalender expiry per bulan (plan m6 §3): props `calendar` & `items_by_date` berbagi satu query. */
class CalendarService
{
    /** Terburuk dulu: overdue (danger) > due_soon (warning) > in_progress (info) > active (success). */
    private const SEVERITY = [ItemStatus::Overdue, ItemStatus::DueSoon, ItemStatus::InProgress, ItemStatus::Active];

    /** @var array<string, Collection<string, Collection<int, Item>>> item per tanggal, per bulan 'Y-m' */
    private array $byMonth = [];

    public function __construct(private ItemRepository $items) {}

    /** @param  mixed  $month  input `?month=Y-m` mentah; tidak valid → bulan ini (Asia/Jakarta) */
    public function calendar(mixed $month): array
    {
        $start = $this->start($month);

        return [
            'month' => $start->format('Y-m'),
            'prev' => $start->copy()->subMonth()->format('Y-m'),
            'next' => $start->copy()->addMonth()->format('Y-m'),
            'days' => $this->grouped($start)->map(fn (Collection $items) => [
                'count' => $items->count(),
                'worst' => $items->sortBy(fn (Item $i) => array_search($i->status, self::SEVERITY, true))->first()->status->color(),
            ])->all(),
        ];
    }

    /** @param  mixed  $month  lihat calendar() */
    public function itemsByDate(mixed $month): array
    {
        return $this->grouped($this->start($month))->map(fn (Collection $items) => $items->map(fn (Item $i) => [
            'id' => $i->id,
            'name' => $i->name,
            'status' => $i->status,
            'category' => $i->category->only('name', 'style'),
        ])->all())->all();
    }

    private function start(mixed $month): Carbon
    {
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return Carbon::createFromFormat('!Y-m', $month);
        }

        return Carbon::parse(today(config('itrem.timezone'))->format('Y-m-01'));
    }

    /** @return Collection<string, Collection<int, Item>> */
    private function grouped(Carbon $start): Collection
    {
        return $this->byMonth[$start->format('Y-m')] ??= $this->items
            ->expiringBetween($start->toDateString(), $start->copy()->addMonth()->toDateString())
            ->groupBy(fn (Item $i) => $i->expiry_date->toDateString());
    }
}
