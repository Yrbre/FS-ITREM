<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ItemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
    }

    private function user(UserRole $role = UserRole::Staff): User
    {
        return User::factory()->role($role)->create();
    }

    private function payload(array $override = []): array
    {
        return [
            'name' => 'SSL Wildcard',
            'category_id' => Category::factory()->create()->id,
            'vendor_id' => null,
            'department_id' => null,
            'pic_id' => User::factory()->create()->id,
            'start_date' => '2025-12-01',
            'expiry_date' => '2026-12-01',
            'notes' => null,
            'schedules' => [30, 7, 1],
            ...$override,
        ];
    }

    private function itemWithSchedules(array $attributes = []): Item
    {
        $item = Item::factory()->create($attributes);
        $item->reminderSchedules()->create(['days_before' => 7]);

        return $item;
    }

    public function test_staff_can_create_show_edit_update_and_delete(): void
    {
        $this->actingAs($this->user());

        $this->get('/items/create')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Items/Form', false)->where('item', null)->has('options.pics')->where('overdue_interval', 1));

        $this->post('/items', $this->payload())->assertSessionHasNoErrors()->assertSessionHas('success');
        $item = Item::sole();
        $this->assertSame(ItemStatus::DueSoon, $item->status);

        $this->get("/items/{$item->id}")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Items/Show', false)
            ->where('item.expiry_date', '2026-12-01')
            ->missing('item.cost')->missing('item.location')
            ->has('item.category.style')
            ->where('item.can', ['update' => true, 'delete' => true])
            ->where('schedules.0', ['days_before' => 30, 'send_date' => '2026-11-01', 'state' => 'dilewati'])
            ->where('schedules.1.send_date', '2026-11-24')
            ->where('schedules.2', ['days_before' => 1, 'send_date' => '2026-11-30', 'state' => 'menunggu'])
            ->has('payments', 0)->has('logs', 0)->where('last_payment', null)
            ->where('overdue_interval', 1));

        $this->get("/items/{$item->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->where('item.id', $item->id)->where('item.schedules', [30, 7, 1]));

        $this->put("/items/{$item->id}", $this->payload(['expiry_date' => '2027-06-01', 'schedules' => [14]]))
            ->assertRedirect(route('items.show', $item))->assertSessionHasNoErrors();
        $this->assertSame(ItemStatus::Active, $item->fresh()->status);
        $this->assertSame([14], $item->reminderSchedules()->pluck('days_before')->all());

        $this->delete("/items/{$item->id}")->assertRedirect(route('items.index'));
        $this->assertSoftDeleted($item);
        $this->assertSame(1, $item->reminderSchedules()->count()); // jadwal tidak ikut terhapus
    }

    public function test_schedule_validation(): void
    {
        $this->actingAs($this->user());

        $this->post('/items', $this->payload(['schedules' => []]))->assertSessionHasErrors('schedules');
        $this->post('/items', $this->payload(['schedules' => [7, 7]]))->assertSessionHasErrors(['schedules.0', 'schedules.1']);
        $this->post('/items', $this->payload(['schedules' => [366]]))->assertSessionHasErrors('schedules.0');
        $this->post('/items', $this->payload(['schedules' => [-1, 'x']]))->assertSessionHasErrors(['schedules.0', 'schedules.1']);
        $this->post('/items', $this->payload(['start_date' => '2027-01-01']))->assertSessionHasErrors('start_date');
        $this->assertSame(0, Item::count());
    }

    public function test_deleted_category_and_pic_rejected_except_current_value_on_edit(): void
    {
        $this->actingAs($this->user());
        $deletedCategory = Category::factory()->create();
        $deletedCategory->delete();
        $deletedPic = User::factory()->create();
        $deletedPic->delete();

        $this->post('/items', $this->payload(['category_id' => $deletedCategory->id, 'pic_id' => $deletedPic->id]))
            ->assertSessionHasErrors(['category_id', 'pic_id']);

        $item = $this->itemWithSchedules(['category_id' => $deletedCategory->id, 'pic_id' => $deletedPic->id]);
        $this->get("/items/{$item->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->where('options.categories', fn ($c) => collect($c)->contains(['id' => $deletedCategory->id, 'name' => $deletedCategory->name, 'deleted' => true])));
        $this->put("/items/{$item->id}", $this->payload(['category_id' => $deletedCategory->id, 'pic_id' => $deletedPic->id]))
            ->assertSessionHasNoErrors();
    }

    public function test_manager_can_view_but_not_change(): void
    {
        $this->actingAs($this->user(UserRole::Manager));
        $item = $this->itemWithSchedules();

        $this->get('/items')->assertOk();
        $this->get("/items/{$item->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('item.can', ['update' => false, 'delete' => false]));
        $this->get('/items/create')->assertForbidden();
        $this->post('/items', $this->payload())->assertForbidden();
        $this->get("/items/{$item->id}/edit")->assertForbidden();
        $this->put("/items/{$item->id}", $this->payload())->assertForbidden();
        $this->delete("/items/{$item->id}")->assertForbidden();
        $this->post("/items/{$item->id}/in-progress")->assertForbidden();
        $this->delete("/items/{$item->id}/in-progress")->assertForbidden();
        $this->post("/items/{$item->id}/stop", ['stop_reason' => 'x'])->assertForbidden();
        $this->post("/items/{$item->id}/reactivate")->assertForbidden();
    }

    public function test_actions_stop_requires_reason_and_reactivate_recomputes(): void
    {
        $this->actingAs($this->user());
        $item = $this->itemWithSchedules(['expiry_date' => '2026-11-20']);

        $this->post("/items/{$item->id}/stop", ['stop_reason' => ''])->assertSessionHasErrors('stop_reason');
        $this->post("/items/{$item->id}/stop", ['stop_reason' => str_repeat('x', 256)])->assertSessionHasErrors('stop_reason');

        $this->from("/items/{$item->id}")->post("/items/{$item->id}/stop", ['stop_reason' => 'Tidak dipakai'])
            ->assertRedirect("/items/{$item->id}")->assertSessionHas('success');
        $this->assertSame(ItemStatus::Stopped, $item->fresh()->status);

        $this->post("/items/{$item->id}/in-progress")->assertSessionHas('error');
        $this->assertSame(ItemStatus::Stopped, $item->fresh()->status);

        $this->post("/items/{$item->id}/reactivate")->assertSessionHas('success');
        $this->assertSame(ItemStatus::Overdue, $item->fresh()->status);
        $this->post("/items/{$item->id}/reactivate")->assertSessionHas('error');

        $this->post("/items/{$item->id}/in-progress")->assertSessionHas('success');
        $this->assertSame(ItemStatus::InProgress, $item->fresh()->status);
        $this->delete("/items/{$item->id}/in-progress")->assertSessionHas('success');
        $this->assertSame(ItemStatus::Overdue, $item->fresh()->status);
    }

    public function test_index_filters_search_and_sort(): void
    {
        $this->actingAs($this->user(UserRole::Manager));
        $vendor = Vendor::factory()->create(['name' => 'Cloudflare']);
        $a = Item::factory()->create(['name' => 'A', 'expiry_date' => '2026-12-10', 'status' => ItemStatus::DueSoon, 'vendor_id' => $vendor->id]);
        $b = Item::factory()->create(['name' => 'B', 'expiry_date' => '2027-03-01', 'status' => ItemStatus::Active]);
        $c = Item::factory()->create(['name' => 'C', 'expiry_date' => '2026-11-01', 'status' => ItemStatus::Overdue]);

        $ids = fn (string $query) => collect($this->get("/items?$query")->assertOk()->viewData('page')['props']['items']['data'])->pluck('id')->all();

        $this->assertSame([$c->id, $a->id, $b->id], $ids(''));
        $this->assertSame([$b->id, $a->id, $c->id], $ids('sort=-expiry_date'));
        $this->assertSame([$a->id], $ids('status=due_soon'));
        $this->assertSame([$a->id, $b->id], $ids('expiry_from=2026-12-01&expiry_to=2027-03-01'));
        $this->assertSame([$a->id], $ids('q=cloudf'));
        $this->assertSame([$a->id], $ids("vendor_id={$vendor->id}"));
        $this->assertSame([$c->id, $a->id, $b->id], $ids('status[]=x&sort=hacked'));

        $this->get('/items?status=active')->assertInertia(fn (Assert $p) => $p
            ->component('Items/Index', false)
            ->where('filters.status', 'active')
            ->where('filters.q', null)
            ->where('options', fn ($o) => array_keys($o->all()) === ['categories', 'vendors', 'departments', 'pics'])
            ->where('items.data.0', fn ($row) => array_keys($row->all()) === ['id', 'name', 'status', 'expiry_date', 'category', 'vendor', 'pic'])
            ->where('items.data.0.vendor', null)
            ->has('items.data.0.category.style'));
    }
}
