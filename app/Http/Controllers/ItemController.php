<?php

namespace App\Http\Controllers;

use App\Http\Requests\ItemRequest;
use App\Http\Requests\StopItemRequest;
use App\Models\Item;
use App\Services\ItemService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Otorisasi lewat middleware `can:` di routes/web.php (ItemPolicy). */
class ItemController extends Controller
{
    public const FILTERS = ['q', 'category_id', 'vendor_id', 'pic_id', 'department_id', 'status', 'expiry_from', 'expiry_to', 'sort'];

    public function __construct(private ItemService $items) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, self::FILTERS);

        try {
            return Inertia::render('Items/Index', [
                'items' => $this->items->paginate($filters),
                'filters' => [...$filters, 'sort' => $filters['sort'] ?? ''],
                'options' => $this->items->options(),
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function create(): Response
    {
        try {
            return Inertia::render('Items/Form', $this->items->form());
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        try {
            $item = $this->items->create($request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menambah item. Silakan coba lagi.');
        }

        return to_route('items.show', $item)->with('success', 'Item ditambahkan.');
    }

    public function show(Request $request, Item $item): Response
    {
        try {
            return Inertia::render('Items/Show', $this->items->detail($item, $request->user()));
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function edit(Item $item): Response
    {
        try {
            return Inertia::render('Items/Form', $this->items->form($item));
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        try {
            $foldersRenamed = $this->items->update($item, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui item. Silakan coba lagi.');
        }

        return $foldersRenamed
            ? to_route('items.show', $item)->with('success', 'Item diperbarui.')
            : to_route('items.show', $item)->with('warning', 'Item disimpan. Folder bukti bayar belum bisa diganti namanya (penyimpanan tidak bisa diakses); file tetap bisa dibuka.');
    }

    public function destroy(Item $item): RedirectResponse
    {
        try {
            $this->items->delete($item);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus item. Silakan coba lagi.');
        }

        return to_route('items.index')->with('success', 'Item dihapus.');
    }

    public function markInProgress(Item $item): RedirectResponse
    {
        return $this->action(fn () => $this->items->markInProgress($item), 'Item ditandai In Progress.');
    }

    public function cancelInProgress(Item $item): RedirectResponse
    {
        return $this->action(fn () => $this->items->cancelInProgress($item), 'In Progress dibatalkan.');
    }

    public function stop(StopItemRequest $request, Item $item): RedirectResponse
    {
        return $this->action(fn () => $this->items->stop($item, $request->validated('stop_reason'), $request->user()), 'Reminder dihentikan.');
    }

    public function reactivate(Item $item): RedirectResponse
    {
        return $this->action(fn () => $this->items->reactivate($item), 'Reminder diaktifkan kembali.');
    }

    /** Aksi tanpa form: transisi status yang tidak sah (DomainException) jadi flash `error`. */
    private function action(callable $run, string $success): RedirectResponse
    {
        try {
            $run();
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat mengubah status item. Silakan coba lagi.');
        }

        return back()->with('success', $success);
    }
}
