<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Models\Item;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_100_items_and_payments_consistently_and_is_rerunnable(): void
    {
        $existing = User::factory()->create();

        $this->seed(DemoSeeder::class);

        $this->assertSame(100, Item::where('notes', DemoSeeder::MARKER)->count());
        $this->assertSame(100, Payment::count());
        foreach (ItemStatus::cases() as $status) {
            $this->assertTrue(Item::where('status', $status)->exists(), "status {$status->value} tidak muncul");
        }
        $this->assertSame(3, Item::first()->reminderSchedules()->count());
        $this->assertSame(0, ReminderLog::count());
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(5, User::where('nik', 'like', 'DEMO-%')->count());
        $this->assertSame($existing->name, $existing->fresh()->name);
        $this->assertSame(100, Payment::distinct()->count('invoice_no'));

        foreach (Item::with('payments', 'latestPayment')->get() as $item) {
            foreach ($item->payments as $p) {
                $this->assertTrue($p->previous_expiry_date->lt($p->new_expiry_date));
                $this->assertSame([$p->previous_expiry_date->year, $p->previous_expiry_date->month], [$p->period_year, $p->period_month]);
            }
            if ($item->latestPayment) {
                $this->assertTrue($item->latestPayment->new_expiry_date->eq($item->expiry_date));
            }
        }
        $this->assertSame(0, Payment::query()->groupBy('item_id', 'period_year', 'period_month')->havingRaw('count(*) > 1')->count());

        $this->seed(DemoSeeder::class);
        $this->assertSame(100, Item::count());
        $this->assertSame(100, Payment::count());
        $this->assertSame(6, User::count());
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        try {
            // langsung, bukan db:seed: perintah itu meminta konfirmasi interaktif di production
            (new DemoSeeder)->setContainer($this->app)->__invoke();
            $this->fail('DemoSeeder harus ditolak di production.');
        } catch (RuntimeException) {
            $this->assertSame(0, Item::count());
        }
    }
}
