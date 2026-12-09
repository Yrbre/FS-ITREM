<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\UserService;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** Login lewat API Bausec (plan/m14) lalu sinkron user lokal. Password & access_token tidak pernah disimpan atau dicatat. */
class BausecAuthService
{
    /** Satu pesan untuk semua penolakan agar penyerang tidak tahu password Bausec-nya benar (plan/m15 §3); alasan asli ada di log. */
    private const REJECTED = 'NIK atau password salah.';

    /** role_name Bausec (huruf kecil) → role ITREM; role lain untuk app ini = Staff. */
    private const ROLES = ['it-admin' => UserRole::Admin, 'manager' => UserRole::Manager];

    public function __construct(private UserService $users) {}

    /**
     * Periksa login ke Bausec lalu buat/perbarui user lokal. Tidak memanggil `Auth::login`.
     *
     * @throws BausecUnavailableException server tidak bisa dihubungi, timeout, 5xx, atau respons tanpa `user`
     * @throws ValidationException di key `login`, selalu pesan yang sama: kredensial salah (4xx), tanpa role untuk app ini, atau user lokal sudah dihapus
     */
    public function login(string $login, #[\SensitiveParameter] string $password): User
    {
        try {
            $response = Http::connectTimeout(5)
                ->timeout(config('itrem.bausec.timeout'))
                ->withOptions(['verify' => config('itrem.bausec.verify_ssl')])
                ->acceptJson()
                ->post(rtrim(config('itrem.bausec.url'), '/').'/api/auth/login', ['login_field' => $login, 'password' => $password]);
        } catch (ConnectionException $e) {
            throw new BausecUnavailableException('Bausec tidak bisa dihubungi: '.$e->getMessage(), previous: $e);
        }

        if ($response->clientError()) {
            $this->reject($login, "HTTP {$response->status()}");
        }
        $user = $response->json('user');
        if (! $response->successful() || ! is_array($user)) {
            throw new BausecUnavailableException("Bausec membalas HTTP {$response->status()} tanpa data user.");
        }

        $role = $this->role($user['roles'] ?? []);
        if (! $role) {
            $this->reject($login, 'tanpa role '.config('itrem.bausec.app_name'));
        }

        // shortcut: nama field user.nik/username/name/full_name/email ditebak (contoh respons asli belum ada, F8); sesuaikan setelah contoh diterima.
        $nik = $this->text($user['nik'] ?? null) ?? $this->text($user['username'] ?? null) ?? $login;
        $profile = [
            'nik' => $nik,
            'name' => $this->text($user['name'] ?? null) ?? $this->text($user['full_name'] ?? null) ?? $nik,
            'email' => $this->text($user['email'] ?? null),
            'role' => $role,
        ];

        try {
            $local = $this->users->syncFromBausec($profile);
        } catch (DomainException $e) {
            $this->reject($login, $e->getMessage());
        }

        Log::info('Login Bausec berhasil', ['nik' => $nik, 'user_id' => $local->id, 'role' => $role->value, 'ip' => request()->ip()]);

        return $local;
    }

    /** Role tertinggi (admin > manager > staff) dari role untuk app ITREM; null bila tidak ada. */
    private function role(mixed $roles): ?UserRole
    {
        $mine = collect(is_array($roles) ? $roles : [])
            ->filter(fn ($r) => is_array($r) && strcasecmp(trim((string) ($r['app_name'] ?? '')), trim(config('itrem.bausec.app_name'))) === 0)
            ->map(fn ($r) => self::ROLES[strtolower(trim((string) ($r['role_name'] ?? '')))] ?? UserRole::Staff);

        foreach ([UserRole::Admin, UserRole::Manager, UserRole::Staff] as $role) {
            if ($mine->contains($role)) {
                return $role;
            }
        }

        return null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @throws ValidationException */
    private function reject(string $login, string $reason): never
    {
        Log::info('Login Bausec gagal', ['login' => $login, 'ip' => request()->ip(), 'reason' => $reason]);

        throw ValidationException::withMessages(['login' => self::REJECTED]);
    }
}
