<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Item;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\User;
use App\Services\ReminderLogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** plan/m5 §1.6: Bayar & Perpanjang, edit/hapus admin, halaman Pembayaran. */
class PaymentTest extends TestCase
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

    /** Expired 2026-12-01, jadwal H-7 (hari ini = H-7). */
    private function item(array $attributes = []): Item
    {
        $item = Item::factory()->create(['expiry_date' => '2026-12-01', 'status' => ItemStatus::DueSoon, ...$attributes]);
        $item->reminderSchedules()->create(['days_before' => 7]);

        return $item;
    }

    private function payload(array $override = []): array
    {
        return [
            'period_month' => 12,
            'period_year' => 2026,
            'invoice_no' => 'INV-2026-12-0011',
            'paid_at' => '2026-11-24',
            'new_expiry_date' => '2027-12-01',
            'notes' => 'PO-77',
            'schedules' => [30, 7],
            ...$override,
        ];
    }

    public function test_create_page_props(): void
    {
        $item = $this->item();
        Payment::factory()->create(['item_id' => $item->id, 'period_month' => 11, 'period_year' => 2025, 'invoice_no' => 'INV-OLD']);

        $this->actingAs($this->user())->get("/items/{$item->id}/pay")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Payments/Create', false)
            ->where('item.id', $item->id)
            ->where('item.expiry_date', '2026-12-01')
            ->where('item.status', 'due_soon')
            ->has('item.category.style')
            ->where('item.schedules', [7])
            ->where('last_payment.invoice_no', 'INV-OLD')->missing('last_payment.amount')
            ->where('defaults', ['period_month' => 12, 'period_year' => 2026, 'paid_at' => '2026-11-24'])
            ->where('overdue_interval', 1));
    }

    public function test_pay_saves_payment_extends_expiry_releases_in_progress_and_syncs_schedules(): void
    {
        $user = $this->user();
        $item = $this->item(['status' => ItemStatus::InProgress]);

        $this->actingAs($user)->post("/items/{$item->id}/pay", $this->payload())
            ->assertRedirect(route('items.show', $item))->assertSessionHasNoErrors()->assertSessionHas('success');

        $payment = Payment::sole();
        $this->assertSame('2026-12-01', $payment->previous_expiry_date->toDateString());
        $this->assertSame('2027-12-01', $payment->new_expiry_date->toDateString());
        $this->assertSame($user->id, $payment->created_by);
        $this->assertSame('PO-77', $payment->notes);

        $item->refresh();
        $this->assertSame('2027-12-01', $item->expiry_date->toDateString());
        $this->assertSame(ItemStatus::Active, $item->status);
        $this->assertEqualsCanonicalizing([30, 7], $item->reminderSchedules()->pluck('days_before')->all());
    }

    public function test_pay_recomputes_due_soon_from_new_schedules(): void
    {
        $item = $this->item();

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload(['new_expiry_date' => '2026-12-20', 'schedules' => [30]]))
            ->assertSessionHasNoErrors();

        $this->assertSame(ItemStatus::DueSoon, $item->fresh()->status);
    }

    public function test_duplicate_period_is_rejected_with_old_invoice_and_id(): void
    {
        $item = $this->item();
        $old = Payment::factory()->create(['item_id' => $item->id, 'period_month' => 12, 'period_year' => 2026, 'invoice_no' => 'INV-LAMA']);

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload())->assertSessionHasErrors([
            'period_month' => 'Periode Desember 2026 sudah dibayar (Invoice INV-LAMA)',
            'existing_payment_id' => (string) $old->id,
        ]);
        $this->assertSame('2026-12-01', $item->fresh()->expiry_date->toDateString());
        $this->assertSame(1, Payment::count());
    }

    public function test_new_expiry_must_be_after_current_expiry(): void
    {
        $item = $this->item();

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload(['new_expiry_date' => '2026-12-01']))
            ->assertSessionHasErrors('new_expiry_date');
        $this->assertSame(0, Payment::count());
    }

    public function test_stopped_item_cannot_be_paid(): void
    {
        $item = $this->item(['status' => ItemStatus::Stopped]);
        $this->actingAs($this->user());

        $this->get("/items/{$item->id}/pay")->assertRedirect(route('items.show', $item))->assertSessionHas('error');
        $this->post("/items/{$item->id}/pay", $this->payload())->assertRedirect(route('items.show', $item))->assertSessionHas('error');
        $this->assertSame(0, Payment::count());
        $this->assertSame('2026-12-01', $item->fresh()->expiry_date->toDateString());
    }

    public function test_manager_cannot_pay_but_can_list(): void
    {
        $item = $this->item();
        $this->actingAs($this->user(UserRole::Manager));

        $this->get("/items/{$item->id}/pay")->assertForbidden();
        $this->post("/items/{$item->id}/pay", $this->payload())->assertForbidden();
        $this->get('/payments')->assertOk();
    }

    public function test_prd_7_3_overdue_then_paid_stops_overdue_reminders(): void
    {
        Queue::fake();
        $item = $this->item(['status' => ItemStatus::Active]);
        foreach (['2026-12-01', '2026-12-02', '2026-12-03'] as $date) {
            Carbon::setTestNow(Carbon::parse("{$date} 09:00", 'Asia/Jakarta'));
            $this->artisan('reminders:check', ['--date' => $date])->assertSuccessful();
        }
        $this->assertSame(3, ReminderLog::where('type', ReminderType::Overdue)->count());
        $this->assertSame(ItemStatus::Overdue, $item->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-03 13:00', 'Asia/Jakarta'));
        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload(['paid_at' => '2026-12-03']))
            ->assertSessionHasNoErrors();
        $this->assertSame(ItemStatus::Active, $item->fresh()->status);

        $this->artisan('reminders:check', ['--date' => '2026-12-04'])->assertSuccessful();
        $this->assertSame(3, ReminderLog::count());

        // Job overdue 3 Des yang masih antre batal sendiri karena expiry sudah bergeser.
        $log = ReminderLog::where('scheduled_for', '2026-12-03')->sole();
        app(ReminderLogService::class)->send($log->id);
        $this->assertSame(ReminderStatus::Cancelled, $log->fresh()->status);
    }

    public function test_paying_a_deleted_period_again_restores_the_row(): void
    {
        $item = $this->item();
        $deleted = Payment::factory()->create(['item_id' => $item->id, 'period_month' => 12, 'period_year' => 2026, 'invoice_no' => 'INV-SALAH']);
        $deleted->delete();

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload())->assertSessionHasNoErrors();

        $payment = Payment::sole();
        $this->assertSame($deleted->id, $payment->id);
        $this->assertSame('INV-2026-12-0011', $payment->invoice_no);
        $this->assertSame('2026-12-01', $payment->previous_expiry_date->toDateString());
    }

    public function test_only_admin_can_edit_update_and_delete(): void
    {
        $item = $this->item();
        $payment = Payment::factory()->create(['item_id' => $item->id, 'period_month' => 11, 'period_year' => 2026]);
        $data = ['period_month' => 11, 'period_year' => 2026, 'invoice_no' => 'INV-FIX', 'paid_at' => '2026-11-20', 'notes' => null];

        $this->actingAs($this->user());
        $this->get("/payments/{$payment->id}/edit")->assertForbidden();
        $this->put("/payments/{$payment->id}", $data)->assertForbidden();
        $this->delete("/payments/{$payment->id}")->assertForbidden();

        $this->actingAs($this->user(UserRole::Admin));
        $this->get("/payments/{$payment->id}/edit")->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Payments/Edit', false)->where('payment.id', $payment->id)->where('payment.item', ['id' => $item->id, 'name' => $item->name]));
        $this->put("/payments/{$payment->id}", $data)->assertRedirect(route('payments.index'))->assertSessionHasNoErrors();
        $this->assertSame('INV-FIX', $payment->fresh()->invoice_no);

        $this->delete("/payments/{$payment->id}")->assertRedirect()->assertSessionHas('success');
        $this->assertSoftDeleted($payment);
        $this->assertSame('2026-12-01', $item->fresh()->expiry_date->toDateString());
    }

    public function test_update_rejects_period_of_another_payment(): void
    {
        $item = $this->item();
        $a = Payment::factory()->create(['item_id' => $item->id, 'period_month' => 10, 'period_year' => 2026, 'invoice_no' => 'INV-A']);
        $b = Payment::factory()->create(['item_id' => $item->id, 'period_month' => 11, 'period_year' => 2026]);

        $this->actingAs($this->user(UserRole::Admin))->put("/payments/{$b->id}", [
            'period_month' => 10, 'period_year' => 2026, 'invoice_no' => 'INV-B', 'paid_at' => '2026-11-20',
        ])->assertSessionHasErrors(['period_month' => 'Periode Oktober 2026 sudah dibayar (Invoice INV-A)', 'existing_payment_id' => (string) $a->id]);
    }

    public function test_validation_messages_in_indonesian_when_locale_id(): void
    {
        app()->setLocale('id');
        $item = $this->item();

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", $this->payload(['invoice_no' => '', 'period_month' => 13]))
            ->assertSessionHasErrors([
                'invoice_no' => 'Nomor invoice wajib diisi.',
                'period_month' => 'Bulan periode harus antara 1 dan 12.',
            ]);
    }

    public function test_index_filters_by_month_year_without_deleted(): void
    {
        $category = Category::factory()->create();
        $item = $this->item(['name' => 'Internet Kantor', 'category_id' => $category->id]);
        Payment::factory()->create(['item_id' => $item->id, 'period_month' => 12, 'period_year' => 2026, 'invoice_no' => 'INV-X1']);
        Payment::factory()->create(['item_id' => $item->id, 'period_month' => 11, 'period_year' => 2026]);
        Payment::factory()->create(['period_month' => 12, 'period_year' => 2026]);
        Payment::factory()->create(['period_month' => 12, 'period_year' => 2025]);
        Payment::factory()->create(['period_month' => 12, 'period_year' => 2026])->delete();

        $this->actingAs($this->user(UserRole::Manager));

        $this->get('/payments')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Payments/Index', false)
            ->has('payments.data', 4)
            ->where('payments.data.3.period_year', 2025) // urut periode desc
            ->missing('total')
            ->where('options.years', [2026, 2025])
            ->has('options.categories')->has('options.vendors')
            ->where('filters', ['month' => null, 'year' => null, 'category_id' => null, 'vendor_id' => null, 'q' => null, 'sort' => '']));

        $this->get('/payments?month=12&year=2026')->assertInertia(fn (Assert $p) => $p
            ->has('payments.data', 2)
            ->has('payments.data.0', fn (Assert $row) => $row
                ->hasAll(['id', 'period_month', 'period_year', 'invoice_no', 'paid_at', 'previous_expiry_date', 'new_expiry_date'])->missing('amount')
                ->has('item.category.style')->has('creator.name')->etc()));

        $this->get("/payments?category_id={$category->id}&q=internet")->assertInertia(fn (Assert $p) => $p
            ->has('payments.data', 2));
        $this->get('/payments?q=INV-X1')->assertInertia(fn (Assert $p) => $p->has('payments.data', 1));
    }
}
