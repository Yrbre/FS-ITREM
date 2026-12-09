<?php

namespace App\Http\Controllers;

use App\Http\Requests\CategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, ['q', 'sort']);

        try {
            return Inertia::render('Master/Categories/Index', [
                'rows' => $this->categories->paginate($filters['q'], $filters['sort']),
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
            return Inertia::render('Master/Categories/Form', ['row' => null]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        try {
            $this->categories->create($request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menambah kategori. Silakan coba lagi.');
        }

        return to_route('master.categories.index')->with('success', 'Kategori ditambahkan.');
    }

    public function edit(Category $category): Response
    {
        try {
            return Inertia::render('Master/Categories/Form', ['row' => $category->only('id', 'name', 'code', 'description')]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        try {
            $this->categories->update($category, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui kategori. Silakan coba lagi.');
        }

        return to_route('master.categories.index')->with('success', 'Kategori diperbarui.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        try {
            $this->categories->delete($category);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus kategori. Silakan coba lagi.');
        }

        return to_route('master.categories.index')->with('success', 'Kategori dihapus.');
    }
}
