<?php

namespace App\Http\Controllers;

use App\Http\Requests\PaymentRequest;
use App\Http\Requests\PaymentUpdateRequest;
use App\Models\Item;
use App\Models\Payment;
use App\Services\AttachmentService;
use App\Services\PaymentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Daftar = semua role; bayar = `manage-items`; edit/hapus = admin (middleware di routes/web.php). */
class PaymentController extends Controller
{
    public const FILTERS = ['month', 'year', 'category_id', 'vendor_id', 'q', 'sort'];

    public function __construct(private PaymentService $payments, private AttachmentService $attachments) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, self::FILTERS);

        try {
            return Inertia::render('Payments/Index', [...$this->payments->index($filters), 'filters' => [...$filters, 'sort' => $filters['sort'] ?? '']]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function create(Item $item): Response|RedirectResponse
    {
        try {
            return Inertia::render('Payments/Create', $this->payments->form($item));
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return to_route('items.show', $item)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(PaymentRequest $request, Item $item): RedirectResponse
    {
        try {
            $payment = $this->payments->pay($item, $request->safe()->except('files'), $request->user());
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return to_route('items.show', $item)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat mencatat pembayaran. Silakan coba lagi.');
        }

        // Bukti bayar disimpan setelah pembayaran sukses; gagal simpan tidak membatalkan pembayaran (plan/m11 §4).
        if ($request->hasFile('files')) {
            try {
                $this->attachments->store($payment, $request->file('files'), $request->user());
            } catch (Throwable $e) {
                $this->reportError($e);

                return to_route('items.show', $item)->with('error', 'Pembayaran dicatat, tetapi bukti bayar gagal disimpan: penyimpanan bukti bayar tidak bisa diakses ('.config('itrem.invoice.disk').'). Tambahkan lagi dari riwayat pembayaran.');
            }
        }

        return to_route('items.show', $item)->with('success', 'Pembayaran dicatat, tanggal expired diperpanjang.');
    }

    public function edit(Payment $payment): Response
    {
        try {
            return Inertia::render('Payments/Edit', $this->payments->edit($payment));
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(PaymentUpdateRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $this->payments->update($payment, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui pembayaran. Silakan coba lagi.');
        }

        return to_route('payments.index')->with('success', 'Pembayaran diperbarui.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        try {
            $this->payments->delete($payment);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus pembayaran. Silakan coba lagi.');
        }

        return back()->with('success', 'Pembayaran dihapus.');
    }
}
