<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedPropsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shares_contract_props_without_secrets(): void
    {
        $user = User::factory()->role(UserRole::Admin)->create();

        $this->actingAs($user)->get('/')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard', false)
                ->where('auth.user', ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => 'admin'])
                ->missing('auth.user.password')
                ->missing('auth.user.remember_token')
                ->where('can', ['admin' => true, 'manage_items' => true])
                ->where('flash', ['success' => null, 'error' => null, 'warning' => null])
                ->where('queue_stats', ['queued' => 0, 'failed' => 0])
                ->where('enums.item_status.1', ['value' => 'due_soon', 'label' => 'Due Soon', 'color' => 'warning'])
                ->has('enums.reminder_status', 4)
                ->has('enums.reminder_type', 4)
                ->where('enums.user_role.2', ['value' => 'manager', 'label' => 'Manager'])
                ->has('ziggy.routes.dashboard')
                ->missing('ziggy.routes.storage.local')
                ->has('ziggy.location'));
    }

    public function test_can_flags_follow_role(): void
    {
        $cases = [
            [UserRole::Staff, ['admin' => false, 'manage_items' => true]],
            [UserRole::Manager, ['admin' => false, 'manage_items' => false]],
        ];

        foreach ($cases as [$role, $can]) {
            $this->actingAs(User::factory()->role($role)->create())->get('/')
                ->assertInertia(fn (Assert $page) => $page->where('can', $can));
        }
    }
}
