<?php

namespace App\Repositories;

use App\Enums\ItemStatus;
use App\Enums\ReminderType;
use App\Models\Category;
use App\Models\Item;
use App\Models\ReminderLog;
use App\Models\User;
use App\Models\Vendor;
use App\Repositories\Concerns\SortsByWhitelist;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ItemRepository
{
    use SortsByWhitelist;

    /**
     * Filter: q (nama item, vendor, PIC), category_id, vendor_id, pic_id, department_id,
     * status, expiry_from, expiry_to (Y-m-d), sort (name, vendor, category, status, expiry_date, pic; default expiry_date naik).
     *
     * @param  array<string, string|null>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->select('id', 'name', 'status', 'expiry_date', 'category_id', 'vendor_id', 'pic_id')
            ->with(['category:id,name,code', 'vendor:id,name', 'pic:id,name'])
            ->paginate(20)
            ->withQueryString();
    }

    /** Query export Excel: filter & urutan sama dengan paginate(), semua kolom + relasi baris export. */
    public function exportQuery(array $filters): Builder
    {
        return $this->filtered($filters)->with([
            'category:id,name', 'vendor:id,name', 'department:id,name', 'pic:id,name', 'latestPayment',
            'reminderSchedules' => fn ($q) => $q->orderByDesc('days_before'),
        ]);
    }

    private function filtered(array $filters): Builder
    {
        $query = Item::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $w) => $w
                ->where('items.name', 'like', "%{$q}%")
                ->orWhereHas('vendor', fn (Builder $v) => $v->where('name', 'like', "%{$q}%"))
                ->orWhereHas('pic', fn (Builder $p) => $p->where('name', 'like', "%{$q}%"))))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $v) => $q->where('category_id', $v))
            ->when($filters['vendor_id'] ?? null, fn (Builder $q, $v) => $q->where('vendor_id', $v))
            ->when($filters['pic_id'] ?? null, fn (Builder $q, $v) => $q->where('pic_id', $v))
            ->when($filters['department_id'] ?? null, fn (Builder $q, $v) => $q->where('department_id', $v))
            ->when($filters['status'] ?? null, fn (Builder $q, $v) => $q->where('status', $v))
            ->when($filters['expiry_from'] ?? null, fn (Builder $q, $v) => $q->whereDate('expiry_date', '>=', $v))
            ->when($filters['expiry_to'] ?? null, fn (Builder $q, $v) => $q->whereDate('expiry_date', '<=', $v));

        return $this->applySort($query, $filters['sort'] ?? null, [
            'name' => 'items.name',
            'vendor' => Vendor::withTrashed()->select('name')->whereColumn('vendors.id', 'items.vendor_id'),
            'category' => Category::withTrashed()->select('name')->whereColumn('categories.id', 'items.category_id'),
            'status' => 'items.status',
            'expiry_date' => 'items.expiry_date',
            'pic' => User::withTrashed()->select('name')->whereColumn('users.id', 'items.pic_id'),
        ], 'expiry_date');
    }

    public function create(array $data): Item
    {
        return Item::create($data);
    }

    public function update(Item $item, array $data): Item
    {
        $item->update($data);

        return $item;
    }

    public function delete(Item $item): void
    {
        $item->delete();
    }

    /** Relasi untuk halaman detail: master ringkas, pembayaran (terbaru dulu) + bukti bayar, 20 log reminder terakhir. */
    public function loadDetail(Item $item): Item
    {
        return $item->load([
            'category:id,name,code', 'vendor:id,name', 'department:id,name',
            'pic:id,name', 'stopper:id,name',
            'payments' => fn ($q) => $q->orderByDesc('period_year')->orderByDesc('period_month')->orderByDesc('id'),
            'payments.attachments.uploader:id,name', 'payments.trashedAttachments',
            'reminderLogs' => fn ($q) => $q->latest('id')->limit(20),
        ]);
    }

    /** @return Collection<int, ReminderLog> log jadwal (type scheduled) siklus expiry saat ini */
    public function cycleLogs(Item $item): Collection
    {
        return $item->reminderLogs()
            ->where('type', ReminderType::Scheduled)
            ->whereDate('cycle_expiry_date', $item->expiry_date)
            ->get(['id', 'scheduled_for', 'status']);
    }

    /**
     * KPI dashboard dalam satu query (item tidak-stopped). Rentang tanggal setengah-terbuka `[from, to)`
     * agar aman untuk kolom date di MySQL maupun SQLite (yang menyimpan jam).
     *
     * @return array{total: int, due30: int, overdue: int}
     */
    public function kpi(string $today, string $due30End): array
    {
        $row = Item::query()->where('status', '!=', ItemStatus::Stopped)->toBase()->selectRaw(
            'count(*) as total,
            sum(case when expiry_date >= ? and expiry_date < ? then 1 else 0 end) as due30,
            sum(case when expiry_date < ? then 1 else 0 end) as overdue',
            [$today, $due30End, $today],
        )->first();

        return array_map('intval', (array) $row);
    }

    /** @return Collection<int, Item> item ringkas tidak-stopped (opsional satu status), urut expiry naik */
    public function upcoming(int $limit, ?ItemStatus $status = null): Collection
    {
        return Item::query()
            ->select('id', 'name', 'status', 'expiry_date', 'category_id', 'vendor_id', 'pic_id')
            ->with(['category:id,name,code', 'vendor:id,name', 'pic:id,name'])
            ->where('status', '!=', ItemStatus::Stopped)
            ->when($status, fn (Builder $q, ItemStatus $s) => $q->where('status', $s))
            ->orderBy('expiry_date')->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /** @return array<string, int> jumlah item per status (stopped ikut; pemanggil memilih) */
    public function countByStatus(): array
    {
        return Item::query()->groupBy('status')->selectRaw('status, count(*) as total')
            ->toBase()->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** @return Collection<int, Item> item tidak-stopped dengan expiry di `[from, to)`, untuk kalender */
    public function expiringBetween(string $from, string $to): Collection
    {
        return Item::query()
            ->select('id', 'name', 'status', 'expiry_date', 'category_id')
            ->with('category:id,name,code')
            ->where('status', '!=', ItemStatus::Stopped)
            ->where('expiry_date', '>=', $from)->where('expiry_date', '<', $to)
            ->orderBy('expiry_date')->orderBy('id')
            ->get();
    }

    /**
     * Item yang diproses `reminders:check` (bukan stopped; soft-deleted otomatis keluar), per potongan `chunkById`,
     * lengkap dengan jadwal & relasi untuk pesan WhatsApp.
     *
     * @param  callable(\Illuminate\Database\Eloquent\Collection<int, Item>): mixed  $callback
     */
    public function dueForCheck(callable $callback, int $size = 500): void
    {
        Item::query()
            ->where('status', '!=', ItemStatus::Stopped)
            ->with(['reminderSchedules', 'category:id,name', 'vendor:id,name', 'pic:id,name', 'latestPayment'])
            ->chunkById($size, $callback);
    }
}
