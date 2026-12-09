<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Exports\ItemsExport;
use App\Exports\PaymentsExport;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** plan/m16 §4: sort server-side `sort=key` / `sort=-key`, daftar putih per modul, ikut paginasi & export. */
class IndexSortTest extends TestCase
{
    use RefreshDatabase;

    /** id baris halaman index (`$prop.data`) untuk URL itu. */
    private function ids(string $url, string $prop): array
    {
        return collect($this->get($url)->assertOk()->viewData('page')['props'][$prop]['data'])->pluck('id')->all();
    }

    public function test_items_sort_by_relation_and_column_with_default_fallback(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        $zeta = Vendor::factory()->create(['name' => 'Zeta']);
        $alpha = Vendor::factory()->create(['name' => 'Alpha']);
        $a = Item::factory()->create(['name' => 'B', 'vendor_id' => $zeta->id, 'expiry_date' => '2026-12-10', 'pic_id' => User::factory()->create(['name' => 'Yudi'])->id]);
        $b = Item::factory()->create(['name' => 'C', 'vendor_id' => $alpha->id, 'expiry_date' => '2026-12-01', 'pic_id' => User::factory()->create(['name' => 'Andi'])->id]);
        $c = Item::factory()->create(['name' => 'A', 'vendor_id' => $alpha->id, 'expiry_date' => '2026-12-20', 'pic_id' => User::factory()->create(['name' => 'Mira'])->id]);
        $alpha->delete(); // vendor terhapus tetap tampil, jadi tetap ikut diurutkan

        $this->assertSame([$b->id, $c->id, $a->id], $this->ids('/items?sort=vendor', 'items'));
        $this->assertSame([$a->id, $c->id, $b->id], $this->ids('/items?sort=-vendor', 'items'));
        $this->assertSame([$c->id, $a->id, $b->id], $this->ids('/items?sort=name', 'items'));
        $this->assertSame([$c->id, $b->id, $a->id], $this->ids('/items?sort=-id', 'items')); // terbaru dibuat
        $this->assertSame([$a->id, $b->id, $c->id], $this->ids('/items?sort=id', 'items')); // terlama
        $this->assertSame([$a->id, $c->id, $b->id], $this->ids('/items?sort=-pic', 'items'));
        $this->assertSame([$b->id, $a->id, $c->id], $this->ids('/items?sort=--name', 'items')); // tak dikenal → expiry_date
        $this->assertSame([$b->id, $a->id, $c->id], $this->ids('/items?sort=id;drop', 'items'));

        // Filter lama tetap diterima bersama sort.
        $this->assertSame([$c->id, $b->id], $this->ids("/items?vendor_id={$alpha->id}&sort=name", 'items'));

        $this->get('/items?sort=-vendor')->assertInertia(fn (Assert $p) => $p->where('filters.sort', '-vendor'));
        $this->get('/items')->assertInertia(fn (Assert $p) => $p->where('filters.sort', ''));
    }

    public function test_items_pagination_links_and_export_keep_sort(): void
    {
        Excel::fake();
        $this->freezeTime();
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        Item::factory()->count(21)->create(['status' => ItemStatus::Active]);

        $this->get('/items?sort=-name&q=')->assertInertia(fn (Assert $p) => $p
            ->where('items.next_page_url', fn (string $url) => str_contains($url, 'sort=-name') && str_contains($url, 'page=2')));

        $expected = Item::query()->orderByRaw('LOWER(name) desc')->orderByDesc('id')->pluck('id')->all();
        $this->get('/items/export?sort=-name')->assertOk();
        Excel::assertDownloaded('ITREM-Items-'.now()->format('Ymd-Hi').'.xlsx', fn (ItemsExport $e) => $e->query()->pluck('items.id')->all() === $expected);
    }

    public function test_payments_sort_by_relations_count_and_period(): void
    {
        Excel::fake();
        $this->freezeTime();
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        $itemZ = Item::factory()->create(['name' => 'Zoom', 'category_id' => Category::factory()->create(['name' => 'Alat'])->id]);
        $itemA = Item::factory()->create(['name' => 'Antivirus', 'category_id' => Category::factory()->create(['name' => 'Software'])->id]);
        $p1 = Payment::factory()->create(['item_id' => $itemZ->id, 'period_year' => 2026, 'period_month' => 1, 'created_by' => User::factory()->create(['name' => 'Budi'])->id]);
        $p2 = Payment::factory()->create(['item_id' => $itemA->id, 'period_year' => 2025, 'period_month' => 12, 'created_by' => User::factory()->create(['name' => 'Ani'])->id]);
        $p3 = Payment::factory()->create(['item_id' => $itemA->id, 'period_year' => 2026, 'period_month' => 2, 'created_by' => User::factory()->create(['name' => 'Citra'])->id]);
        $itemZ->delete(); // item terhapus tetap tampil di pembayaran
        foreach ([$p2, $p2, $p3] as $payment) {
            $payment->attachments()->create(['disk' => 'local', 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => $payment->created_by]);
        }
        $p3->attachments()->create(['disk' => 'local', 'path' => 'y.pdf', 'original_name' => 'y.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => $p3->created_by])->delete();

        $this->assertSame([$p3->id, $p1->id, $p2->id], $this->ids('/payments', 'payments'));
        $this->assertSame([$p2->id, $p1->id, $p3->id], $this->ids('/payments?sort=period', 'payments'));
        $this->assertSame([$p3->id, $p2->id, $p1->id], $this->ids('/payments?sort=-id', 'payments'));
        $this->assertSame([$p1->id, $p2->id, $p3->id], $this->ids('/payments?sort=id', 'payments'));
        $this->assertSame([$p2->id, $p3->id, $p1->id], $this->ids('/payments?sort=item', 'payments'));
        $this->assertSame([$p1->id, $p3->id, $p2->id], $this->ids('/payments?sort=-item', 'payments'));
        $this->assertSame([$p1->id, $p2->id, $p3->id], $this->ids('/payments?sort=category', 'payments'));
        $this->assertSame([$p3->id, $p1->id, $p2->id], $this->ids('/payments?sort=-creator', 'payments'));
        $this->assertSame([$p1->id, $p3->id, $p2->id], $this->ids('/payments?sort=attachments_count', 'payments'));
        $this->assertSame([$p3->id, $p1->id, $p2->id], $this->ids('/payments?sort=amount', 'payments'));

        $this->get('/payments?sort=-item')->assertInertia(fn (Assert $p) => $p->where('filters.sort', '-item'));

        $this->get('/payments/export?sort=-attachments_count')->assertOk();
        Excel::assertDownloaded('ITREM-Pembayaran-'.now()->format('Ymd-Hi').'.xlsx',
            fn (PaymentsExport $e) => $e->query()->pluck('payments.id')->all() === [$p2->id, $p3->id, $p1->id]);
    }

    public function test_reminder_logs_sort(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        $l1 = ReminderLog::factory()->create(['item_id' => Item::factory()->create(['name' => 'Beta'])->id, 'attempts' => 3]);
        $l2 = ReminderLog::factory()->create(['item_id' => Item::factory()->create(['name' => 'Alfa'])->id, 'attempts' => 1]);
        $l3 = ReminderLog::factory()->create(['item_id' => Item::factory()->create(['name' => 'Charlie'])->id, 'attempts' => 2]);
        $l3->item->delete();

        $this->assertSame([$l3->id, $l2->id, $l1->id], $this->ids('/reminders', 'logs'));
        $this->assertSame([$l2->id, $l1->id, $l3->id], $this->ids('/reminders?sort=item', 'logs'));
        $this->assertSame([$l1->id, $l2->id, $l3->id], $this->ids('/reminders?sort=id', 'logs'));
        $this->assertSame([$l3->id, $l1->id, $l2->id], $this->ids('/reminders?sort=-item', 'logs'));
        $this->assertSame([$l1->id, $l3->id, $l2->id], $this->ids('/reminders?sort=-attempts', 'logs'));
        $this->assertSame([$l3->id, $l2->id, $l1->id], $this->ids('/reminders?sort=error', 'logs'));

        $this->get('/reminders?sort=attempts')->assertInertia(fn (Assert $p) => $p->where('filters.sort', 'attempts'));
    }

    public function test_master_and_user_sort(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create(['name' => 'Admin', 'department_id' => null]));

        $catA = Category::factory()->create(['name' => 'Alpha', 'code' => 'ZZ']);
        $catB = Category::factory()->create(['name' => 'Beta', 'code' => 'AA']);
        Item::factory()->count(2)->create(['category_id' => $catA->id]);
        $this->assertSame([$catB->id, $catA->id], $this->ids('/master/categories?sort=code', 'rows'));
        $this->assertSame([$catA->id, $catB->id], $this->ids('/master/categories?sort=-items_count', 'rows'));
        $this->assertSame([$catA->id, $catB->id], $this->ids('/master/categories?sort=description', 'rows'));

        $v1 = Vendor::factory()->create(['name' => 'Alpha']);
        $v2 = Vendor::factory()->create(['name' => 'Beta']);
        $this->assertSame([$v2->id, $v1->id], $this->ids('/master/vendors?sort=-name', 'rows'));
        $v3 = Vendor::factory()->create(['name' => 'Aaron']);
        $this->assertSame([$v3->id, $v2->id, $v1->id], $this->ids('/master/vendors?sort=-id', 'rows'));
        $this->assertSame([$v1->id, $v2->id, $v3->id], $this->ids('/master/vendors?sort=id', 'rows'));
        $this->assertSame([$v3->id, $v1->id, $v2->id], $this->ids('/master/vendors', 'rows')); // default tetap nama

        $d1 = Department::factory()->create(['name' => 'Alpha', 'code' => 'ZZ']);
        $d2 = Department::factory()->create(['name' => 'Beta', 'code' => 'AA']);
        $this->assertSame([$d2->id, $d1->id], $this->ids('/master/departments?sort=code', 'rows'));
        $this->get('/master/departments?sort=-code&q=a')->assertInertia(fn (Assert $p) => $p
            ->where('filters', ['q' => 'a', 'sort' => '-code']));

        User::query()->delete();
        $u1 = User::factory()->role(UserRole::Staff)->create(['name' => 'Ani', 'department_id' => $d2->id]);
        $u2 = User::factory()->role(UserRole::Admin)->create(['name' => 'Budi', 'department_id' => $d1->id]);
        $d1->delete(); // departemen terhapus tetap tampil di user
        $this->actingAs($u2);
        $this->assertSame([$u2->id, $u1->id], $this->ids('/settings/users?sort=department', 'rows'));
        $this->assertSame([$u1->id, $u2->id], $this->ids('/settings/users?sort=-department', 'rows'));
        $this->get('/settings/users')->assertInertia(fn (Assert $p) => $p->where('filters.sort', ''));
    }

    public function test_text_sort_ignores_letter_case(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        $b = Item::factory()->create(['name' => 'banana']);
        $a = Item::factory()->create(['name' => 'Apple']);
        $c = Item::factory()->create(['name' => 'cherry']);
        $p1 = Payment::factory()->create(['item_id' => $b->id]);
        $p2 = Payment::factory()->create(['item_id' => $a->id]);

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids('/items?sort=name', 'items'));
        $this->assertSame([$c->id, $b->id, $a->id], $this->ids('/items?sort=-name', 'items'));
        $this->assertSame([$p2->id, $p1->id], $this->ids('/payments?sort=item', 'payments')); // subquery relasi
    }
}
