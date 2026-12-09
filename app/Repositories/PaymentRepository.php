<?php

namespace App\Repositories;

use App\Models\Attachment;
use App\Models\Category;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\Concerns\SortsByWhitelist;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PaymentRepository
{
    use SortsByWhitelist;

    /** Pembayaran item untuk periode itu, termasuk yang terhapus (unique index juga menghitungnya). */
    public function findPeriod(int $itemId, int $year, int $month): ?Payment
    {
        return Payment::withTrashed()
            ->where(['item_id' => $itemId, 'period_year' => $year, 'period_month' => $month])
            ->first();
    }

    public function create(array $data): Payment
    {
        return Payment::create($data);
    }

    /** Hidupkan lagi baris terhapus periode yang sama dan isi dengan data baru (ERD §6). */
    public function restoreWith(Payment $payment, array $data): Payment
    {
        $payment->fill($data)->setAttribute('deleted_at', null)->save();

        return $payment;
    }

    public function update(Payment $payment, array $data): Payment
    {
        $payment->update($data);

        return $payment;
    }

    public function delete(Payment $payment): void
    {
        $payment->delete();
    }

    /**
     * Filter: month, year, category_id, vendor_id, q (invoice_no / nama item), sort (lihat filtered(); default periode terbaru dulu).
     *
     * @param  array<string, string|null>  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->select('id', 'item_id', 'period_month', 'period_year', 'invoice_no', 'paid_at',
                'previous_expiry_date', 'new_expiry_date', 'created_by')
            ->with(['item:id,name,category_id', 'item.category:id,name,code', 'creator:id,name', 'attachments.uploader:id,name', 'trashedAttachments'])
            ->paginate(20)
            ->withQueryString();
    }

    /** Query export Excel: filter & urutan sama dengan paginate() (terhapus tidak ikut), dengan jumlah bukti bayar. */
    public function exportQuery(array $filters): Builder
    {
        return $this->filtered($filters)
            ->with(['item:id,name,category_id,vendor_id', 'item.category:id,name', 'item.vendor:id,name', 'creator:id,name'])
            ->withCount('attachments');
    }

    /** @return Collection<int, int> tahun periode yang punya pembayaran, terbaru dulu */
    public function years(): Collection
    {
        return Payment::query()->distinct()->orderByDesc('period_year')->pluck('period_year');
    }

    private function filtered(array $filters): Builder
    {
        $query = Payment::query()
            ->when($filters['month'] ?? null, fn (Builder $q, $v) => $q->where('period_month', $v))
            ->when($filters['year'] ?? null, fn (Builder $q, $v) => $q->where('period_year', $v))
            ->when($filters['category_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('item', fn (Builder $i) => $i->where('category_id', $v)))
            ->when($filters['vendor_id'] ?? null, fn (Builder $q, $v) => $q->whereHas('item', fn (Builder $i) => $i->where('vendor_id', $v)))
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $w) => $w
                ->where('invoice_no', 'like', "%{$q}%")
                ->orWhereHas('item', fn (Builder $i) => $i->where('name', 'like', "%{$q}%"))));

        return $this->applySort($query, $filters['sort'] ?? null, [
            'period' => ['payments.period_year', 'payments.period_month'],
            'invoice_no' => 'payments.invoice_no',
            'item' => Item::withTrashed()->select('name')->whereColumn('items.id', 'payments.item_id'),
            'category' => Category::withTrashed()->select('categories.name')
                ->join('items', 'items.category_id', '=', 'categories.id')->whereColumn('items.id', 'payments.item_id'),
            'paid_at' => 'payments.paid_at',
            'previous_expiry_date' => 'payments.previous_expiry_date',
            'new_expiry_date' => 'payments.new_expiry_date',
            'creator' => User::withTrashed()->select('name')->whereColumn('users.id', 'payments.created_by'),
            // Sama dengan withCount('attachments') di export: bukti bayar terhapus tidak dihitung.
            'attachments_count' => Attachment::selectRaw('count(*)')
                ->whereColumn('attachable_id', 'payments.id')->where('attachable_type', (new Payment)->getMorphClass()),
        ], '-period');
    }
}
