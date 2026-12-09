<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Services\Auth\BausecAuthService;
use App\Services\Auth\BausecUnavailableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class AuthController extends Controller
{
    public function __construct(private BausecAuthService $bausec) {}

    public function create(): Response
    {
        try {
            return Inertia::render('Auth/Login');
        } catch (Throwable $e) {
            $this->reportError($e);
            abort(500);
        }
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        ['login' => $login, 'password' => $password] = $request->validated();

        try {
            $user = $this->bausec->login($login, $password);
            Auth::login($user, $request->boolean('remember'));
            $request->session()->regenerate();
        } catch (BausecUnavailableException $e) {
            $this->reportError($e);

            return back()->withInput($request->except('password'))->with('error', 'Server login (Bausec) tidak bisa dihubungi. Coba lagi nanti.');
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->withInput($request->except('password'))->with('error', 'Terjadi kesalahan saat masuk. Silakan coba lagi.');
        }

        $redirect = redirect()->intended(route('dashboard'));

        // Password milik Bausec, jadi ITREM hanya bisa mengingatkan (plan/m14 F5).
        return in_array($password, [$login, $user->nik], true)
            ? $redirect->with('warning', 'Password Anda masih sama dengan NIK. Segera ganti password di Bausec.')
            : $redirect;
    }

    public function destroy(Request $request): RedirectResponse
    {
        try {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } catch (Throwable $e) {
            $this->reportError($e);

            return back()->with('error', 'Terjadi kesalahan saat keluar. Silakan coba lagi.');
        }

        return redirect()->route('login');
    }
}
