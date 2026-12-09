<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Repositories\ItemRepository;
use App\Repositories\ReminderLogRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Blok dashboard (plan m6 §1.1); tiap method dipanggil lewat closure prop agar partial reload hemat query. */
class DashboardService
{
    /** Urutan kolom board (K2). */
    private const BOARD = [ItemStatus::Overdue, ItemStatus::DueSoon, ItemStatus::InProgress, ItemStatus::Active];

    public function __construct(
        private ItemRepository $items,
        private ReminderLogRepository $logs,
    ) {}

    /** @return array{total: int, due30: int, overdue: int} overdue berdasar tanggal (K3) */
    public function kpi(): array
    {
        $today = $this->today();

        return $this->items->kpi(
            $today->toDateString(),
            $today->copy()->addDays(31)->toDateString(), // s.d. +30 hari inklusif
        );
    }

    public function upcoming(): array
    {
        return $this->items->upcoming(8)->map($this->summary(...))->all();
    }

    /** @return array<string, array{items: array, count: int}> kunci: overdue, due_soon, in_progress, active */
    public function board(): array
    {
        $counts = $this->items->countByStatus();

        return collect(self::BOARD)->mapWithKeys(fn (ItemStatus $status) => [$status->value => [
            'items' => $this->items->upcoming(5, $status)->map($this->summary(...))->all(),
            'count' => $counts[$status->value] ?? 0,
        ]])->all();
    }

    /** Item paling mendesak = expiry paling awal (overdue terlama dulu, lalu yang terdekat), atau null. */
    public function focus(): ?array
    {
        $item = $this->items->upcoming(1)->first();

        return $item ? [
            ...$this->summary($item),
            'days_left' => (int) Carbon::parse($this->today()->toDateString())->diffInDays($item->expiry_date, false),
            'reminders_sent' => $this->logs->countSentInCycle($item),
        ] : null;
    }

    private function summary(Item $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'status' => $item->status,
            'expiry_date' => $item->expiry_date->toDateString(),
            'category' => $item->category->only('name', 'style'),
            'vendor' => $item->vendor?->only('name'),
            'pic' => $item->pic->only('name'),
        ];
    }

    private function today(): CarbonInterface
    {
        return today(config('itrem.timezone'));
    }
}
