<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/profile')->assertRedirect(route('login'));
        $this->put('/profile', [])->assertRedirect(route('login'));
    }

    public function test_edit_shows_own_profile_and_keeps_deleted_department(): void
    {
        $dept = Department::factory()->create();
        $user = User::factory()->role(UserRole::Manager)->create(['department_id' => $dept->id, 'phone' => '0812']);
        $dept->delete();
        Department::factory()->create()->delete(); // departemen terhapus lain tidak ikut

        $this->actingAs($user)->get('/profile')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Profile/Edit', false)
            ->where('user', ['name' => $user->name, 'email' => $user->email, 'phone' => '0812', 'department_id' => $dept->id, 'role' => 'manager'])
            ->has('departments', 1)
            ->where('departments.0', ['id' => $dept->id, 'name' => $dept->name, 'deleted' => true]));
    }

    public function test_user_updates_own_profile_and_role_is_ignored(): void
    {
        $user = User::factory()->role(UserRole::Staff)->create();
        $dept = Department::factory()->create();

        $this->actingAs($user)->from('/profile')->put('/profile', [
            'name' => 'Nama Baru', 'email' => 'baru@x.test', 'phone' => '0899', 'department_id' => $dept->id, 'role' => 'admin',
        ])->assertRedirect('/profile')->assertSessionHas('success');

        $user->refresh();
        $this->assertSame(['Nama Baru', 'baru@x.test', '0899', $dept->id], [$user->name, $user->email, $user->phone, $user->department_id]);
        $this->assertSame(UserRole::Staff, $user->role);
    }

    public function test_profile_validation(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'aktif@x.test']);
        User::factory()->create(['email' => 'lama@x.test'])->delete();
        $deleted = Department::factory()->create();
        $deleted->delete();
        $base = ['name' => 'A', 'email' => $user->email];

        $this->actingAs($user);
        $this->put('/profile', ['email' => 'aktif@x.test'] + $base)->assertSessionHasErrors('email');
        $this->put('/profile', ['email' => 'lama@x.test'] + $base)->assertSessionHasErrors('email');
        $this->put('/profile', ['name' => str_repeat('a', 101)] + $base)->assertSessionHasErrors('name');
        $this->put('/profile', ['department_id' => $deleted->id] + $base)->assertSessionHasErrors('department_id');
        // Email sendiri tidak bentrok dengan dirinya; email boleh kosong (akun Bausec tanpa email).
        $this->put('/profile', $base)->assertSessionHasNoErrors();
        $this->put('/profile', ['email' => null] + $base)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->email);
    }
}
