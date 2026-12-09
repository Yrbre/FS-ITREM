<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Models\Item;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ControllerErrorLoggingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->role(UserRole::Admin)->create();
    }

    public function test_unexpected_error_on_post_redirects_back_logs_error_without_password(): void
    {
        Log::spy();
        $this->mock(UserService::class)->shouldReceive('update')->andThrow(new RuntimeException('db down'));
        $admin = $this->admin();
        $user = User::factory()->create();

        $this->actingAs($admin)->from("/settings/users/{$user->id}/edit")->put("/settings/users/{$user->id}", [
            'phone' => '0812', 'password' => 'rahasia123',
        ])
            ->assertRedirect("/settings/users/{$user->id}/edit")
            ->assertSessionHas('error', 'Terjadi kesalahan saat memperbarui user. Silakan coba lagi.')
            ->assertSessionHasInput('phone', '0812');

        Log::shouldHaveReceived('log')->once()->withArgs(fn ($level, $message, $context) => $level === 'error'
            && $message === 'UserController@update: db down'
            && $context['action'] === 'UserController@update'
            && $context['user_id'] === $admin->id
            && $context['route'] === 'settings.users.update'
            && $context['params'] === ['user' => $user->id]
            && $context['exception'] instanceof RuntimeException
            && ! str_contains(json_encode(array_diff_key($context, ['exception' => 1])), 'rahasia123'));
    }

    public function test_unexpected_error_on_get_returns_500_and_logs_once(): void
    {
        Log::spy();
        $this->mock(DashboardService::class)->shouldReceive('kpi')->andThrow(new RuntimeException('query gagal'));

        $this->actingAs($this->admin())->get('/')->assertStatus(500);

        Log::shouldHaveReceived('log')->once()->withArgs(fn ($level, $message) => $level === 'error' && $message === 'DashboardController@__invoke: query gagal');
    }

    public function test_domain_exception_keeps_flash_and_logs_warning_with_route_params(): void
    {
        Log::spy();
        $item = Item::factory()->create(['status' => ItemStatus::Stopped]);

        $this->actingAs(User::factory()->role(UserRole::Staff)->create())
            ->post("/items/{$item->id}/in-progress")
            ->assertSessionHas('error', 'Hanya item Active, Due Soon, atau Overdue yang bisa ditandai In Progress.');

        Log::shouldHaveReceived('log')->once()->withArgs(fn ($level, $message, $context) => $level === 'warning'
            && $context['action'] === 'ItemController@markInProgress'
            && $context['params'] === ['item' => $item->id]);
    }

    public function test_validation_and_forbidden_pass_through_without_logging(): void
    {
        Log::spy();

        // ValidationException dilempar dari body action (bukan FormRequest).
        Http::fake(['*' => Http::response([], 401)]);
        $this->post('/login', ['login' => 'x', 'password' => 'salah'])->assertSessionHasErrors('login');
        $this->actingAs($this->admin())->post('/master/categories', [])->assertSessionHasErrors('name');
        $this->actingAs(User::factory()->role(UserRole::Staff)->create())->get('/settings/users')->assertForbidden();

        Log::shouldNotHaveReceived('log');
    }
}
