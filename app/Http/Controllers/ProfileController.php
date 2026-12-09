<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileRequest;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ProfileController extends Controller
{
    public function __construct(private UserService $users) {}

    public function edit(Request $request): Response
    {
        try {
            $user = $request->user();

            return Inertia::render('Profile/Edit', [
                'user' => $user->only('name', 'email', 'phone', 'department_id', 'role'),
                'departments' => $this->users->departmentOptions($user),
            ]);
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function update(ProfileRequest $request): RedirectResponse
    {
        try {
            $this->users->updateProfile($request->user(), $request->validated());
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput()->with('error', 'Terjadi kesalahan saat memperbarui profil. Silakan coba lagi.');
        }

        return back()->with('success', 'Profil diperbarui.');
    }
}
