<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\ManualChapterRequest;
use App\Services\ManualService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/** Manual book (plan/m13 §5), semua role login; `?role=` selain role sendiri hanya untuk Admin. */
class ManualController extends Controller
{
    public function __construct(private ManualService $manuals) {}

    public function show(Request $request): Response
    {
        $role = $this->role($request);

        try {
            return Inertia::render('Manual/Show', [
                'role' => $role->value,
                'roles' => $request->user()->can('admin') ? array_column(UserRole::cases(), 'value') : [$role->value],
                'can_edit' => $request->user()->can('admin'),
                ...$this->manuals->page($role),
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    // edit/update/reset/preview: Admin saja (middleware `can:admin` di routes/web.php), plan/m17 §3.
    public function edit(Request $request): Response
    {
        try {
            $file = $this->file($this->queryFilters($request, ['bab'])['bab'] ?? $this->manuals->files()[0]);

            return Inertia::render('Manual/Edit', $this->manuals->editor($file));
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(ManualChapterRequest $request, string $file): RedirectResponse
    {
        try {
            $this->manuals->save($this->file($file), $request->validated('content'), $request->user()->id);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat menyimpan bab panduan. Silakan coba lagi.');
        }

        return to_route('manual.edit', ['bab' => $file])->with('success', 'Bab panduan disimpan.');
    }

    public function reset(string $file): RedirectResponse
    {
        try {
            $this->manuals->reset($this->file($file));
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat mengembalikan bab. Silakan coba lagi.');
        }

        return to_route('manual.edit', ['bab' => $file])->with('success', 'Bab dikembalikan ke isi bawaan.');
    }

    public function preview(Request $request): JsonResponse
    {
        $content = $request->validate(['content' => ['nullable', 'string', 'max:100000']])['content'] ?? '';

        try {
            return response()->json(['html' => $this->manuals->preview($content)]);
        } catch (Throwable $e) {
            $this->reportError($e);

            return response()->json(['message' => 'Pratinjau gagal dibuat.'], 500);
        }
    }

    /** Hanya nama file bab yang terdaftar di manual.php (cegah path traversal) → selain itu 404. */
    private function file(string $file): string
    {
        abort_unless(in_array($file, $this->manuals->files(), true), 404);

        return $file;
    }

    public function pdf(Request $request): BinaryFileResponse|RedirectResponse
    {
        $role = $this->role($request);

        try {
            return response()->download($this->manuals->pdf($role), "ITREM-Manual-{$role->label()}.pdf", ['Content-Type' => 'application/pdf']);
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat membuat PDF manual. Silakan coba lagi.');
        }
    }

    /** Role tidak dikenal → 404; role orang lain tanpa hak Admin → 403. */
    private function role(Request $request): UserRole
    {
        $value = $this->queryFilters($request, ['role'])['role'] ?? $request->user()->role->value;
        $role = UserRole::tryFrom($value) ?? abort(404);
        abort_unless($role === $request->user()->role || $request->user()->can('admin'), 403);

        return $role;
    }
}
