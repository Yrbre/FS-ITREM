<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Item;
use App\Models\ReminderLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Tes plan/m6 §1.3: KPI, upcoming, board, kalender, focus, partial reload. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
    }

    private function item(string $expiry, ItemStatus $status, string $name): Item
    {
        return Item::factory()->create(['expiry_date' => $expiry, 'status' => $status, 'name' => $name]);
    }

    /** Hari ini 2026-11-24; +30 hari = 2026-12-24. */
    private function seedItems(): array
    {
        return [
            'a' => $this->item('2026-11-10', ItemStatus::Overdue, 'A'),
            'b' => $this->item('2026-11-20', ItemStatus::InProgress, 'B'), // overdue menurut tanggal (K3)
            'c' => $this->item('2026-11-24', ItemStatus::DueSoon, 'C'),
            'g' => $this->item('2026-11-24', ItemStatus::Active, 'G'),
            'd' => $this->item('2026-12-24', ItemStatus::Active, 'D'),
            'e' => $this->item('2026-12-25', ItemStatus::Active, 'E'),
            'f' => Item::factory()->stopped()->create(['expiry_date' => '2026-11-15']),
        ];
    }

    public function test_dashboard_props(): void
    {
        $items = $this->seedItems();
        ReminderLog::factory()->create(['item_id' => $items['a']->id, 'cycle_expiry_date' => '2026-11-10', 'status' => ReminderStatus::Sent]);
        ReminderLog::factory()->create(['item_id' => $items['a']->id, 'cycle_expiry_date' => '2026-11-10', 'status' => ReminderStatus::Failed, 'scheduled_for' => '2026-11-01']);
        ReminderLog::factory()->create(['item_id' => $items['a']->id, 'cycle_expiry_date' => '2025-11-10', 'status' => ReminderStatus::Sent]);

        $this->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Dashboard', false)
            ->where('kpi', ['total' => 6, 'due30' => 3, 'overdue' => 2])
            ->where('upcoming', fn ($rows) => collect($rows)->pluck('name')->all() === ['A', 'B', 'C', 'G', 'D', 'E'])
            ->has('upcoming.0', fn (Assert $row) => $row
                ->where('id', $items['a']->id)->where('name', 'A')->where('status', 'overdue')->where('expiry_date', '2026-11-10')
                ->has('category', fn (Assert $c) => $c->has('name')->has('style'))
                ->where('vendor', null)->has('pic', fn (Assert $u) => $u->has('name')))
            ->where('board.overdue.count', 1)->where('board.overdue.items.0.name', 'A')
            ->where('board.due_soon.count', 1)->where('board.in_progress.count', 1)->where('board.in_progress.items.0.name', 'B')
            ->where('board.active.count', 3)
            ->where('calendar', ['month' => '2026-11', 'prev' => '2026-10', 'next' => '2026-12', 'days' => [
                '2026-11-10' => ['count' => 1, 'worst' => 'danger'],
                '2026-11-20' => ['count' => 1, 'worst' => 'info'],
                '2026-11-24' => ['count' => 2, 'worst' => 'warning'],
            ]])
            ->has('items_by_date', 3)
            ->has('items_by_date.2026-11-24', 2)
            ->has('items_by_date.2026-11-24.0', fn (Assert $row) => $row->hasAll(['id', 'name', 'status', 'category']))
            ->where('focus.name', 'A')->where('focus.days_left', -14)->where('focus.reminders_sent', 1));
    }

    public function test_month_param(): void
    {
        $this->seedItems();

        $this->get('/?month=2026-12')->assertInertia(fn (Assert $p) => $p
            ->where('calendar.month', '2026-12')->where('calendar.next', '2027-01')
            ->where('calendar.days', ['2026-12-24' => ['count' => 1, 'worst' => 'success'], '2026-12-25' => ['count' => 1, 'worst' => 'success']])
            ->where('kpi.due30', 3)); // KPI tetap per hari ini

        foreach (['2026-13', 'abc', '2026-1'] as $bad) {
            $this->get("/?month={$bad}")->assertInertia(fn (Assert $p) => $p->where('calendar.month', '2026-11'));
        }
        $this->get('/?month[]=2026-12')->assertInertia(fn (Assert $p) => $p->where('calendar.month', '2026-11'));
    }

    public function test_partial_reload_returns_only_calendar_props(): void
    {
        $this->seedItems();

        $response = $this->get('/?month=2026-12', [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Data' => 'calendar,items_by_date',
            'X-Inertia-Partial-Component' => 'Dashboard',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])->assertOk();

        $props = $response->json('props');
        $this->assertSame('2026-12', $props['calendar']['month']);
        $this->assertArrayHasKey('items_by_date', $props);
        foreach (['kpi', 'upcoming', 'board', 'focus'] as $key) {
            $this->assertArrayNotHasKey($key, $props);
        }
    }

    public function test_board_limits_items_and_focus_null_without_items(): void
    {
        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('focus', null)->where('kpi', ['total' => 0, 'due30' => 0, 'overdue' => 0])
            ->where('board.active', ['items' => [], 'count' => 0]));

        Item::factory()->count(7)->create(['status' => ItemStatus::Active]);
        Item::factory()->stopped()->create();

        $this->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('board.active.count', 7)->has('board.active.items', 5)
            ->where('board.overdue.count', 0)
            ->has('upcoming', 7));
    }

    public function test_calendar_page_for_staff(): void
    {
        $this->seedItems();
        $this->actingAs(User::factory()->role(UserRole::Staff)->create());

        $this->get('/calendar?month=2026-11')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Calendar', false)
            ->where('calendar.days.2026-11-20', ['count' => 1, 'worst' => 'info'])
            ->has('items_by_date.2026-11-10', 1)
            ->missing('kpi'));
    }
}
