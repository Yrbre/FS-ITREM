<?php

namespace App\Http\Middleware;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\UserRole;
use App\Services\ReminderLogService;
use App\Services\WhatsAppHealthService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** Kontrak: plan/m0-ringkasan.md §3.1 (SharedProps). */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => ['user' => $user?->only('id', 'name', 'email', 'role')],
            'can' => [
                'admin' => Gate::allows('admin'),
                'manage_items' => Gate::allows('manage-items'),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
            ],
            'queue_stats' => fn () => $user ? app(ReminderLogService::class)->queueStats() : ['queued' => 0, 'failed' => 0],
            'whatsapp_health' => fn () => $user ? Arr::only(app(WhatsAppHealthService::class)->current(), ['connected', 'state', 'since']) : null,
            'enums' => [
                'item_status' => ItemStatus::options(),
                'reminder_status' => ReminderStatus::options(),
                'reminder_type' => ReminderType::options(),
                'user_role' => UserRole::options(),
            ],
            'ziggy' => fn () => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
