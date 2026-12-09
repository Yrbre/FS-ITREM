<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorRequest;
use App\Models\Vendor;
use App\Services\VendorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class VendorController extends Controller
{
    public function __construct(private VendorService $vendors) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, ['q', 'sort']);

        try {
            return Inertia::render('Master/Vendors/Index', [
                'rows' => $this->vendors->paginate($filters['q'], $filters['sort']),
                'filters' => ['q' => $filters['q'], 'sort' => $filters['sort'] ?? ''],
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function create(): Response
    {
        try {
            return Inertia::render('Master/Vendors/Form', ['row' => null]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(VendorRequest $request): RedirectResponse
    {
        try {
            $this->vendors->create($request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menambah vendor. Silakan coba lagi.');
        }

        return to_route('master.vendors.index')->with('success', 'Vendor ditambahkan.');
    }

    public function edit(Vendor $vendor): Response
    {
        try {
            return Inertia::render('Master/Vendors/Form', ['row' => $vendor->only('id', 'name', 'notes')]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(VendorRequest $request, Vendor $vendor): RedirectResponse
    {
        try {
            $this->vendors->update($vendor, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui vendor. Silakan coba lagi.');
        }

        return to_route('master.vendors.index')->with('success', 'Vendor diperbarui.');
    }

    public function destroy(Vendor $vendor): RedirectResponse
    {
        try {
            $this->vendors->delete($vendor);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus vendor. Silakan coba lagi.');
        }

        return to_route('master.vendors.index')->with('success', 'Vendor dihapus.');
    }
}
