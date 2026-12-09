<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->role === UserRole::Admin);
        // Per login (NIK) + IP: kantor di balik satu IP (NAT) tidak saling memblokir.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('login')).'|'.$request->ip()));

        // Maks N pesan/menit merata: 1 izin per jendela ceil(60/N) detik (5 -> 12 dtk) agar grup tidak dibanjiri (plan/m9).
        RateLimiter::for('whatsapp', fn () => Limit::perSecond(1, (int) ceil(60 / min(60, max(1, (int) config('itrem.whatsapp.per_minute'))))));

        Gate::define('manage-items', fn (User $user) => in_array($user->role, [UserRole::Admin, UserRole::Staff], true));
    }
}
