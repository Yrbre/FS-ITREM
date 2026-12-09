<?php

namespace App\Http\Controllers;

use App\Http\Requests\DepartmentRequest;
use App\Models\Department;
use App\Services\DepartmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DepartmentController extends Controller
{
    public function __construct(private DepartmentService $departments) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, ['q', 'sort']);

        try {
            return Inertia::render('Master/Departments/Index', [
                'rows' => $this->departments->paginate($filters['q'], $filters['sort']),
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
            return Inertia::render('Master/Departments/Form', ['row' => null]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        try {
            $this->departments->create($request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menambah departemen. Silakan coba lagi.');
        }

        return to_route('master.departments.index')->with('success', 'Departemen ditambahkan.');
    }

    public function edit(Department $department): Response
    {
        try {
            return Inertia::render('Master/Departments/Form', ['row' => $department->only('id', 'name', 'code')]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        try {
            $this->departments->update($department, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui departemen. Silakan coba lagi.');
        }

        return to_route('master.departments.index')->with('success', 'Departemen diperbarui.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        try {
            $this->departments->delete($department);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus departemen. Silakan coba lagi.');
        }

        return to_route('master.departments.index')->with('success', 'Departemen dihapus.');
    }
}
