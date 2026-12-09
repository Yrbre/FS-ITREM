<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    public static function masters(): array
    {
        return [
            'categories' => ['categories', 'Categories', Category::class, ['name' => 'Domain', 'code' => 'DOM', 'description' => 'Nama domain']],
            'vendors' => ['vendors', 'Vendors', Vendor::class, ['name' => 'Maju Jaya', 'notes' => 'x']],
            'departments' => ['departments', 'Departments', Department::class, ['name' => 'Keuangan', 'code' => 'FIN']],
        ];
    }

    /** M10 P1: semua role CRUD master data. */
    public static function mastersPerRole(): array
    {
        $cases = [];
        foreach (self::masters() as $m => $args) {
            foreach (UserRole::cases() as $role) {
                $cases["$m as {$role->value}"] = [$role, ...$args];
            }
        }

        return $cases;
    }

    private function admin(): User
    {
        return User::factory()->role(UserRole::Admin)->create();
    }

    #[DataProvider('mastersPerRole')]
    public function test_every_role_can_crud(UserRole $role, string $m, string $page, string $model, array $data): void
    {
        $this->actingAs(User::factory()->role($role)->create());
        $q = substr($data['name'], 0, 3);

        $this->get("/master/$m/create")->assertInertia(fn (Assert $p) => $p->component("Master/$page/Form", false)->where('row', null));

        $this->post("/master/$m", $data)->assertRedirect(route("master.$m.index"))->assertSessionHas('success');
        $row = $model::where('name', $data['name'])->firstOrFail();

        $this->get("/master/$m?q=$q")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component("Master/$page/Index", false)
                ->has('rows.data', 1)
                ->where('rows.data.0.id', $row->id)
                ->where('filters.q', $q));
        $this->get("/master/$m?q=tidakada")->assertInertia(fn (Assert $p) => $p->has('rows.data', 0));

        $this->get("/master/$m/{$row->id}/edit")->assertInertia(fn (Assert $p) => $p->where('row.id', $row->id));

        $this->put("/master/$m/{$row->id}", ['name' => 'Baru'] + $data)->assertRedirect(route("master.$m.index"));
        $this->assertSame('Baru', $row->fresh()->name);

        $this->delete("/master/$m/{$row->id}")->assertRedirect(route("master.$m.index"))->assertSessionHas('success');
        $this->assertSoftDeleted($row);
    }

    public function test_vendor_has_only_name_and_notes(): void
    {
        $this->actingAs($this->admin());
        $vendor = Vendor::factory()->create();

        $this->get('/master/vendors')->assertInertia(fn (Assert $p) => $p
            ->where('rows.data.0', fn ($row) => array_keys($row->all()) === ['id', 'name', 'notes']));
        $this->get("/master/vendors/{$vendor->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->where('row', fn ($row) => array_keys($row->all()) === ['id', 'name', 'notes']));
        $this->get('/settings/locations')->assertNotFound();
    }

    public function test_non_string_q_is_ignored(): void
    {
        $this->actingAs($this->admin());

        foreach (['master/categories', 'master/vendors', 'master/departments', 'settings/users'] as $m) {
            $this->get("/$m?q[]=x")->assertOk()->assertInertia(fn (Assert $p) => $p->where('filters.q', null));
        }
    }

    public function test_staff_and_manager_get_403_on_settings(): void
    {
        foreach ([UserRole::Staff, UserRole::Manager] as $role) {
            $this->actingAs(User::factory()->role($role)->create());

            $this->get('/settings/users')->assertForbidden();
            $this->put('/settings/users/1', [])->assertForbidden();
            $this->get('/settings/general')->assertForbidden();
            $this->put('/settings/general', [])->assertForbidden();
        }
    }

    public function test_old_settings_master_routes_are_gone(): void
    {
        $this->actingAs($this->admin());

        foreach (['categories', 'vendors', 'departments'] as $m) {
            $this->get("/settings/$m")->assertNotFound();
            $this->post("/settings/$m", [])->assertNotFound();
        }
    }

    public function test_unique_code_counts_soft_deleted_rows(): void
    {
        $this->actingAs($this->admin());

        foreach (['categories' => Category::class, 'departments' => Department::class] as $m => $model) {
            $active = $model::factory()->create(['code' => 'AKTIF']);
            $model::factory()->create(['code' => 'LAMA'])->delete();

            $this->post("/master/$m", ['name' => 'X', 'code' => 'AKTIF'])->assertSessionHasErrors(['code' => 'Kode sudah dipakai.']);
            $this->post("/master/$m", ['name' => 'X', 'code' => 'LAMA'])->assertSessionHasErrors(['code' => 'kode sudah dipakai oleh data yang dihapus.']);
            // Update tanpa mengubah kode tidak bentrok dengan dirinya sendiri.
            $this->put("/master/$m/{$active->id}", ['name' => 'Y', 'code' => 'AKTIF'])->assertSessionHasNoErrors();
        }
    }

    public function test_category_index_has_items_count_and_style_and_uppercases_code(): void
    {
        $this->actingAs($this->admin());
        $category = Category::factory()->create();
        Item::factory()->count(2)->for($category)->create();
        Item::factory()->for($category)->create()->delete();

        $this->get('/master/categories')->assertInertia(fn (Assert $p) => $p
            ->component('Master/Categories/Index', false)
            ->has('rows.data')
            ->where('rows.data.0.items_count', 2)
            ->has('rows.data.0.style.icon'));

        $this->post('/master/categories', ['name' => 'Lisensi', 'code' => 'lic-x'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categories', ['code' => 'LIC-X']);
    }

    public function test_category_used_by_item_can_be_deleted_and_item_keeps_it(): void
    {
        $this->actingAs($this->admin());
        $item = Item::factory()->create();

        $this->delete("/master/categories/{$item->category_id}")->assertSessionHas('success');

        $this->assertSoftDeleted('categories', ['id' => $item->category_id]);
        $this->assertNotNull($item->fresh()->category);
    }
}
