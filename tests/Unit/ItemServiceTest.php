<?php

namespace Tests\Unit;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Models\Item;
use App\Models\ReminderLog;
use App\Models\ReminderSchedule;
use App\Models\User;
use App\Services\ItemService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ItemServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ItemService
    {
        return app(ItemService::class);
    }

    /** Item expired 2026-12-01 dengan jadwal H-30/H-7/H-1 (contoh PRD §7.1). */
    private function item(ItemStatus $status = ItemStatus::Active, array $days = [30, 7, 1]): Item
    {
        $item = Item::factory()->create(['expiry_date' => '2026-12-01', 'status' => $status]);
        foreach ($days as $d) {
            $item->reminderSchedules()->create(['days_before' => $d]);
        }

        return $item;
    }

    public static function statusCases(): array
    {
        return [
            'sebelum jadwal pertama' => ['2026-10-31', ItemStatus::Active, ItemStatus::Active],
            'tepat jadwal pertama (K6)' => ['2026-11-01', ItemStatus::Active, ItemStatus::DueSoon],
            'sehari sebelum expired' => ['2026-11-30', ItemStatus::Active, ItemStatus::DueSoon],
            'hari expired' => ['2026-12-01', ItemStatus::DueSoon, ItemStatus::Overdue],
            'overdue kembali active setelah perpanjang' => ['2026-10-01', ItemStatus::Overdue, ItemStatus::Active],
            'stopped tetap' => ['2026-12-05', ItemStatus::Stopped, ItemStatus::Stopped],
            'in progress tetap walau expired (K3)' => ['2026-12-05', ItemStatus::InProgress, ItemStatus::InProgress],
        ];
    }

    #[DataProvider('statusCases')]
    public function test_refresh_status(string $today, ItemStatus $from, ItemStatus $expected): void
    {
        Carbon::setTestNow(Carbon::parse("$today 08:00", 'Asia/Jakarta'));
        $item = $this->item($from);

        $this->service()->refreshStatus($item);

        $this->assertSame($expected, $item->fresh()->status);
    }

    public function test_today_uses_jakarta_timezone(): void
    {
        // 2026-10-31 18:00 UTC = 2026-11-01 01:00 WIB → sudah masuk H-30.
        Carbon::setTestNow(Carbon::parse('2026-10-31 18:00', 'UTC'));

        $this->assertSame(ItemStatus::DueSoon, $this->service()->refreshStatus($this->item())->status);
    }

    public function test_sync_restores_deleted_schedule_instead_of_inserting(): void
    {
        $data = Item::factory()->raw(['expiry_date' => '2026-12-01']);
        $item = $this->service()->create([...$data, 'schedules' => [30, 7, 1]]);
        $h7 = ReminderSchedule::where('item_id', $item->id)->where('days_before', 7)->sole();

        $this->service()->update($item, [...$data, 'schedules' => [30, 1]]);
        $this->assertSoftDeleted($h7);

        $this->service()->update($item, [...$data, 'schedules' => ['7', 30, 14]]);

        $this->assertNotSoftDeleted($h7);
        $this->assertSame(4, ReminderSchedule::withTrashed()->where('item_id', $item->id)->count());
        $this->assertEqualsCanonicalizing([30, 14, 7], $item->reminderSchedules()->pluck('days_before')->all());
    }

    public function test_status_transitions(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        $item = $this->item();
        $user = User::factory()->create();

        $this->service()->markInProgress($item);
        $this->assertSame(ItemStatus::InProgress, $item->fresh()->status);
        $this->service()->cancelInProgress($item);
        $this->assertSame(ItemStatus::DueSoon, $item->fresh()->status);

        $this->service()->stop($item, 'Tidak dipakai', $user);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'stopped', 'stopped_by' => $user->id, 'stop_reason' => 'Tidak dipakai']);
        $this->expectExceptionThrown(fn () => $this->service()->markInProgress($item));
        $this->expectExceptionThrown(fn () => $this->service()->cancelInProgress($item));
        $this->expectExceptionThrown(fn () => $this->service()->stop($item, 'lagi', $user));

        $this->service()->reactivate($item);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'status' => 'due_soon', 'stopped_at' => null, 'stopped_by' => null, 'stop_reason' => null]);
        $this->expectExceptionThrown(fn () => $this->service()->reactivate($item));
    }

    public function test_detail_schedules_follow_prd_example_and_cycle_logs(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-26 09:00', 'Asia/Jakarta'));
        $item = $this->item(days: [30, 14, 7, 1]);
        $log = fn (int $days, ReminderStatus $status, string $cycle = '2026-12-01') => ReminderLog::factory()->create([
            'item_id' => $item->id, 'type' => ReminderType::Scheduled, 'status' => $status,
            'cycle_expiry_date' => $cycle, 'scheduled_for' => Carbon::parse($cycle)->subDays($days),
        ]);
        $log(30, ReminderStatus::Sent);
        $log(7, ReminderStatus::Failed);
        $log(1, ReminderStatus::Sent, '2025-12-01'); // siklus lama, tidak dihitung
        // H-14 (2026-11-17) tanpa log dan sudah lewat → dilewati

        $detail = $this->service()->detail($item, User::factory()->create());

        $this->assertSame([
            ['days_before' => 30, 'send_date' => '2026-11-01', 'state' => 'terkirim'],
            ['days_before' => 14, 'send_date' => '2026-11-17', 'state' => 'dilewati'],
            ['days_before' => 7, 'send_date' => '2026-11-24', 'state' => 'gagal'],
            ['days_before' => 1, 'send_date' => '2026-11-30', 'state' => 'menunggu'],
        ], $detail['schedules']);
        $this->assertCount(3, $detail['logs']);
        $this->assertSame(['id', 'type', 'scheduled_for', 'status', 'attempts', 'error', 'sent_at'], array_keys($detail['logs'][0]));
        $this->assertSame([], $detail['payments']);
        $this->assertNull($detail['last_payment']);
    }

    private function expectExceptionThrown(callable $run): void
    {
        try {
            $run();
            $this->fail('DomainException tidak dilempar.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }
}
