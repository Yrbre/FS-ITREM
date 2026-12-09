<?php

namespace App\Http\Controllers;

use App\Services\ExportService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Download Excel, semua role login; query string sama dengan halaman index masing-masing. */
class ExportController extends Controller
{
    public function __construct(private ExportService $exports) {}

    public function items(Request $request): BinaryFileResponse|RedirectResponse
    {
        return $this->run(fn () => $this->exports->items($this->queryFilters($request, ItemController::FILTERS), $request->user()));
    }

    public function payments(Request $request): BinaryFileResponse|RedirectResponse
    {
        return $this->run(fn () => $this->exports->payments($this->queryFilters($request, PaymentController::FILTERS), $request->user()));
    }

    /** Terlalu banyak baris (DomainException) jadi flash `error` berisi pesannya. */
    private function run(callable $export): BinaryFileResponse|RedirectResponse
    {
        try {
            return $export();
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat membuat file Excel. Silakan coba lagi.');
        }
    }
}
