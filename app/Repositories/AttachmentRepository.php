<?php

namespace App\Repositories;

use App\Models\Attachment;
use App\Models\Item;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class AttachmentRepository
{
    public function create(Payment $payment, array $data): Attachment
    {
        return $payment->attachments()->create($data);
    }

    public function delete(Attachment $attachment): void
    {
        $attachment->delete();
    }

    public function restore(Attachment $attachment): void
    {
        $attachment->restore();
    }

    /** Ikut ke backup bersama pembayarannya, dengan waktu hapus yang sama (plan/m11 A2). */
    public function trashFor(Payment $payment): void
    {
        $payment->attachments()->update(['deleted_at' => $payment->deleted_at]);
    }

    /** @return LazyCollection<int, Attachment> terhapus pada/sebelum `$before` (lewat masa backup) */
    public function expired(Carbon $before): LazyCollection
    {
        return Attachment::onlyTrashed()->where('deleted_at', '<=', $before)->lazyById();
    }

    /** @return Collection<int, Attachment> semua bukti bayar pembayaran item, termasuk yang terhapus (soft delete). */
    public function forItem(Item $item): Collection
    {
        return Attachment::withTrashed()
            ->where('attachable_type', (new Payment)->getMorphClass())
            ->whereIn('attachable_id', Payment::withTrashed()->where('item_id', $item->id)->select('id'))
            ->get();
    }

    /** Ganti awalan path `$from/` → `$to/` untuk semua baris, dalam satu transaksi. */
    public function movePaths(Collection $attachments, string $from, string $to): void
    {
        DB::transaction(fn () => $attachments->each(
            fn (Attachment $a) => $a->update(['path' => $to.substr($a->path, strlen($from))])
        ));
    }

    public function forceDelete(Attachment $attachment): void
    {
        $attachment->forceDelete();
    }
}
