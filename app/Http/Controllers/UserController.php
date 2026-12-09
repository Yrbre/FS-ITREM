<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Services\UserService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class UserController extends Controller
{
    public function __construct(private UserService $users) {}

    public function index(Request $request): Response
    {
        $filters = $this->queryFilters($request, ['q', 'sort']);

        try {
            return Inertia::render('Settings/Users/Index', [
                'rows' => $this->users->paginate($filters['q'], $filters['sort']),
                'filters' => ['q' => $filters['q'], 'sort' => $filters['sort'] ?? ''],
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function edit(User $user): Response
    {
        try {
            return Inertia::render('Settings/Users/Form', [
                'row' => $user->only('id', 'name', 'email', 'role', 'department_id', 'phone'),
                'departments' => $this->users->departmentOptions($user),
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        try {
            $this->users->update($user, $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui user. Silakan coba lagi.');
        }

        return to_route('settings.users.index')->with('success', 'User diperbarui.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        try {
            $this->users->delete($user, $request->user());
        } catch (DomainException $e) {
            $this->reportError($e, 'warning');

            return to_route('settings.users.index')->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat menghapus user. Silakan coba lagi.');
        }

        return to_route('settings.users.index')->with('success', 'User dihapus.');
    }
}
