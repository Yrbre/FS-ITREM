<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttachmentRequest;
use App\Models\Attachment;
use App\Models\Payment;
use App\Services\AttachmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Bukti bayar pembayaran: semua role boleh tambah, lihat, unduh, hapus (ke backup) & pulihkan (plan/m11 U4, A1). */
class AttachmentController extends Controller
{
    public function __construct(private AttachmentService $attachments) {}

    public function store(AttachmentRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $this->attachments->store($payment, $request->file('files'), $request->user());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Bukti bayar gagal disimpan: penyimpanan bukti bayar tidak bisa diakses ('.config('itrem.invoice.disk').'). Silakan coba lagi.');
        }

        return back()->with('success', 'Bukti bayar ditambahkan.');
    }

    public function show(Attachment $attachment): StreamedResponse
    {
        return $this->respond($attachment, inline: true);
    }

    public function download(Attachment $attachment): StreamedResponse
    {
        return $this->respond($attachment, inline: false);
    }

    public function destroy(Attachment $attachment): RedirectResponse
    {
        try {
            $this->attachments->delete($attachment);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus bukti bayar. Silakan coba lagi.');
        }

        return back()->with('success', 'Bukti bayar dipindah ke backup ('.config('itrem.invoice.retention_days').' hari).');
    }

    public function restore(Attachment $attachment): RedirectResponse
    {
        try {
            $this->attachments->restore($attachment);
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat memulihkan bukti bayar. Silakan coba lagi.');
        }

        return back()->with('success', 'Bukti bayar dipulihkan.');
    }

    private function respond(Attachment $attachment, bool $inline): StreamedResponse
    {
        try {
            return $this->attachments->response($attachment, $inline);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }
}
