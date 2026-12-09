<?php

namespace App\Services;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\AttachmentRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\ItemRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\ReminderScheduleRepository;
use App\Repositories\VendorRepository;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private PaymentRepository $payments,
        private ItemRepository $items,
        private ReminderScheduleRepository $schedules,
        private CategoryRepository $categories,
        private VendorRepository $vendors,
        private ItemService $itemService,
        private SettingService $settings,
        private AttachmentRepository $attachments,
        private AttachmentService $attachmentService,
    ) {}

    /**
     * Props halaman Payments/Create.
     *
     * @throws DomainException bila item stopped
     */
    public function form(Item $item): array
    {
        $this->assertPayable($item);

        return [
            'item' => [
                ...Arr::only($item->attributesToArray(), ['id', 'name', 'expiry_date', 'status']),
                'category' => $item->category->only('name', 'style'),
                'schedules' => $this->schedules->days($item)->all(),
            ],
            'last_payment' => $item->latestPayment
                ? Arr::only($item->latestPayment->toArray(), ['id', 'period_month', 'period_year', 'invoice_no', 'paid_at'])
                : null,
            'defaults' => [
                'period_month' => $item->expiry_date->month,
                'period_year' => $item->expiry_date->year,
                'paid_at' => today(config('itrem.timezone'))->toDateString(),
            ],
            'overdue_interval' => (int) $this->settings->get('reminder.overdue_interval_days'),
        ];
    }

    /**
     * Bayar & Perpanjang (plan m5 §1.1): catat pembayaran, geser expiry, lepas in_progress, sync jadwal.
     * Job reminder siklus lama batal sendiri saat dieksekusi (expiry != cycle_expiry_date).
     *
     * @param  array  $data  hasil PaymentRequest
     *
     * @throws DomainException bila item stopped
     * @throws ValidationException periode sudah dibayar / expiry baru tidak setelah expiry sekarang
     */
    public function pay(Item $item, array $data, User $user): Payment
    {
        $this->assertPayable($item);

        return DB::transaction(function () use ($item, $data, $user) {
            // shortcut: tanpa lockForUpdate, dua submit bersamaan periode sama → yang kedua kena unique index (500, tanpa data rusak); tambah lock bila sering terjadi.
            $existing = $this->payments->findPeriod($item->id, $data['period_year'], $data['period_month']);
            if ($existing && ! $existing->trashed()) {
                throw $this->duplicatePeriod($existing);
            }
            if ($data['new_expiry_date'] <= $item->expiry_date->toDateString()) {
                throw ValidationException::withMessages([
                    'new_expiry_date' => 'Tanggal expired baru harus setelah '.$item->expiry_date->locale('id')->translatedFormat('j F Y').'.',
                ]);
            }

            $row = [
                ...Arr::except($data, 'schedules'),
                'item_id' => $item->id,
                'previous_expiry_date' => $item->expiry_date->toDateString(),
                'created_by' => $user->id,
            ];
            $payment = $existing ? $this->payments->restoreWith($existing, $row) : $this->payments->create($row);

            // Status sementara Active agar refreshStatus menghitung ulang (in_progress dilepas).
            $this->items->update($item, ['expiry_date' => $data['new_expiry_date'], 'status' => ItemStatus::Active]);
            $this->schedules->sync($item, $data['schedules']);
            $this->itemService->refreshStatus($item);

            return $payment;
        });
    }

    /**
     * Koreksi pembayaran (admin); expiry item tidak diubah (PRD F6.3).
     *
     * @throws ValidationException periode bentrok dengan pembayaran lain item ini
     */
    public function update(Payment $payment, array $data): Payment
    {
        $other = $this->payments->findPeriod($payment->item_id, $data['period_year'], $data['period_month']);
        if ($other && $other->id !== $payment->id) {
            throw $other->trashed()
                ? ValidationException::withMessages(['period_month' => 'Periode '.$this->period($other).' pernah dipakai pembayaran yang sudah dihapus.'])
                : $this->duplicatePeriod($other);
        }

        return $this->payments->update($payment, $data);
    }

    /** Soft delete; expiry item tidak dikembalikan (admin mengoreksi manual lewat edit item). Bukti bayar ikut ke backup (M11 A2). */
    public function delete(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $this->payments->delete($payment);
            $this->attachments->trashFor($payment);
        });
    }

    /** Props halaman Payments/Index (tanpa `filters`). */
    public function index(array $filters): array
    {
        return [
            'payments' => $this->payments->paginate($filters)->through(fn (Payment $p) => [
                ...Arr::only($p->toArray(), ['id', 'period_month', 'period_year', 'invoice_no', 'paid_at', 'previous_expiry_date', 'new_expiry_date']),
                'item' => [...$p->item->only('id', 'name'), 'category' => $p->item->category->only('name', 'style')],
                'creator' => $p->creator->only('name'),
                ...$this->attachmentService->props($p),
            ]),
            'options' => [
                'categories' => $this->categories->options(),
                'vendors' => $this->vendors->options(),
                'years' => $this->payments->years()->all(),
            ],
        ];
    }

    /** Props halaman Payments/Edit. */
    public function edit(Payment $payment): array
    {
        return ['payment' => [...$payment->attributesToArray(), 'item' => $payment->item->only('id', 'name')]];
    }

    private function assertPayable(Item $item): void
    {
        if ($item->status === ItemStatus::Stopped) {
            throw new DomainException('Item ini sudah di-stop. Aktifkan kembali dulu sebelum dibayar.');
        }
    }

    /** `existing_payment_id` agar frontend bisa menautkan ke pembayaran yang sudah ada. */
    private function duplicatePeriod(Payment $existing): ValidationException
    {
        return ValidationException::withMessages([
            'period_month' => "Periode {$this->period($existing)} sudah dibayar (Invoice {$existing->invoice_no})",
            'existing_payment_id' => (string) $existing->id,
        ]);
    }

    private function period(Payment $payment): string
    {
        return Carbon::create($payment->period_year, $payment->period_month)->locale('id')->translatedFormat('F Y');
    }
}
