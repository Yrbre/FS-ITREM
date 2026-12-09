<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->role(UserRole::Admin)->create(['name' => 'Admin']);
        $this->actingAs($this->admin);
    }

    public function test_admin_can_list_edit_and_delete_users_and_props_have_no_password(): void
    {
        $dept = Department::factory()->create();
        Department::factory()->create()->delete();
        $user = User::factory()->role(UserRole::Staff)->create(['name' => 'Sinta', 'email' => 'sinta@x.test']);
        $hash = $user->password;

        $this->get('/settings/users?q=sinta@')->assertInertia(fn (Assert $p) => $p
            ->component('Settings/Users/Index', false)
            ->has('rows.data', 1)
            ->missing('rows.data.0.password')
            ->missing('rows.data.0.remember_token'));

        $this->get("/settings/users/{$user->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->component('Settings/Users/Form', false)
            ->where('row.email', 'sinta@x.test')
            ->missing('row.password')
            ->has('departments', 1));

        // Name/email/role/password milik Bausec: diabaikan; Admin hanya mengubah phone & departemen.
        $this->put("/settings/users/{$user->id}", [
            'name' => 'X', 'email' => 'x@x.test', 'role' => 'admin', 'password' => 'barupass1', 'password_confirmation' => 'barupass1',
            'phone' => '0899', 'department_id' => $dept->id,
        ])->assertRedirect(route('settings.users.index'))->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(['Sinta', 'sinta@x.test', UserRole::Staff, $hash, '0899', $dept->id],
            [$user->name, $user->email, $user->role, $user->password, $user->phone, $user->department_id]);

        $this->get('/settings/users')->assertInertia(fn (Assert $p) => $p
            ->where('rows.data.1.department', ['id' => $dept->id, 'name' => $dept->name]));

        $this->delete("/settings/users/{$user->id}")->assertSessionHas('success');
        $this->assertSoftDeleted($user);
    }

    public function test_edit_keeps_current_deleted_department_but_rejects_other_deleted(): void
    {
        $active = Department::factory()->create(['name' => 'A Aktif']);
        $current = Department::factory()->create(['name' => 'B Lama']);
        $otherDeleted = Department::factory()->create();
        $user = User::factory()->create(['department_id' => $current->id]);
        $current->delete();
        $otherDeleted->delete();

        $this->get("/settings/users/{$user->id}/edit")->assertInertia(fn (Assert $p) => $p->where('departments', [
            ['id' => $active->id, 'name' => 'A Aktif', 'deleted' => false],
            ['id' => $current->id, 'name' => 'B Lama', 'deleted' => true],
        ]));

        $this->put("/settings/users/{$user->id}", ['department_id' => $current->id])->assertSessionHasNoErrors();
        $this->put("/settings/users/{$user->id}", ['department_id' => $otherDeleted->id])->assertSessionHasErrors('department_id');
        $this->put("/settings/users/{$user->id}", ['phone' => str_repeat('1', 31)])->assertSessionHasErrors('phone');
        $this->assertSame($current->id, $user->fresh()->department_id);
    }

    public function test_admin_cannot_delete_self(): void
    {
        $this->delete("/settings/users/{$this->admin->id}")
            ->assertRedirect(route('settings.users.index'))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted($this->admin);
    }
}
