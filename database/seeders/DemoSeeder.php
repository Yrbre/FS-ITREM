<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ItemService;
use App\Services\PaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo: 100 item + 100 pembayaran fiktif. Manual: `php artisan db:seed --class=DemoSeeder`.
 * Item & pembayaran dibuat lewat ItemService/PaymentService agar jadwal & status sama dengan aplikasi.
 * Tidak membuat reminder log / job WhatsApp.
 */
class DemoSeeder extends Seeder
{
    public const MARKER = 'Data demo (DemoSeeder)';

    private const SCHEDULES = [30, 7, 1];

    public function run(ItemService $itemService, PaymentService $paymentService): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }
        if (Item::where('notes', self::MARKER)->exists()) {
            $this->command?->info('Item demo sudah ada, DemoSeeder dilewati.');

            return;
        }

        DB::transaction(fn () => $this->seedDemo($itemService, $paymentService));

        $this->command?->warn('Item demo yang overdue/due soon akan dikirimi reminder WhatsApp oleh `reminders:check`. '
            .'Jeda pengiriman di Settings → Umum atau matikan scheduler sebelum memakai data demo.');
    }

    private function seedDemo(ItemService $itemService, PaymentService $paymentService): void
    {
        $today = CarbonImmutable::today(config('itrem.timezone'));

        if (! Category::exists()) {
            foreach ([['DOM', 'Domain'], ['SSL', 'SSL Certificate'], ['LIC', 'Software License'], ['WEB', 'Web Hosting'], ['MNT', 'Maintenance']] as [$code, $name]) {
                Category::firstOrCreate(['code' => $code], ['name' => $name]);
            }
        }
        $categories = Category::orderBy('id')->get();

        $vendors = collect(range(1, 10))->map(fn ($n) => Vendor::firstOrCreate(
            ['name' => sprintf('Vendor Demo %02d', $n)], ['notes' => self::MARKER]));

        $departments = collect(['Keuangan', 'Operasional', 'SDM', 'Teknologi Informasi', 'Pengadaan'])
            ->map(fn ($name, $k) => Department::withTrashed()->firstOrCreate(
                ['code' => sprintf('DEMO-%02d', $k + 1)], ['name' => "$name (Demo)"]));

        $users = collect(['Andi', 'Budi', 'Citra', 'Dewi', 'Eko'])->map(fn ($name, $k) => User::withTrashed()->firstOrCreate(
            ['nik' => sprintf('DEMO-%03d', $k + 1)],
            [
                'name' => "$name Demo",
                'email' => sprintf('demo.%03d@contoh.co.id', $k + 1),
                'password' => Str::random(40),
                'role' => UserRole::Staff,
                'department_id' => $departments[$k]->id,
            ]));

        $invoice = 0;
        for ($i = 1; $i <= 100; $i++) {
            $category = $categories[$i % $categories->count()];
            $department = $departments[$i % 5];
            $user = $users[$i % 5];

            // 1–10 stopped, 11–18 in progress, 19–30 overdue, 31–45 due soon (≤ 30 hari), sisanya active.
            $expiry = $today->addDays(match (true) {
                $i <= 10 => -60 + ($i * 29) % 260,
                $i <= 18 => -10 + ($i * 7) % 31,
                $i <= 30 => -1 - ($i * 7) % 90,
                $i <= 45 => 1 + ($i * 3) % 30,
                default => 31 + ($i * 13) % 330,
            });

            // 20 item 2 pembayaran, 60 item 1, 20 item belum pernah bayar = 100 pembayaran.
            $paymentCount = match ($i % 5) {
                0 => 0,
                1 => 2,
                default => 1,
            };
            $first = $expiry->subYearsNoOverflow($paymentCount);

            $item = $itemService->create([
                'name' => $this->itemName($category, $department, $i),
                'category_id' => $category->id,
                'vendor_id' => $vendors[$i % 10]->id,
                'department_id' => $department->id,
                'pic_id' => $user->id,
                'start_date' => $first->subYearNoOverflow()->toDateString(),
                'expiry_date' => $first->toDateString(),
                'notes' => self::MARKER,
                'schedules' => self::SCHEDULES,
            ]);

            for ($k = $paymentCount - 1; $k >= 0; $k--) {
                $previous = $item->expiry_date;
                $paymentService->pay($item, [
                    'period_month' => $previous->month,
                    'period_year' => $previous->year,
                    'invoice_no' => sprintf('INV-DEMO-%04d', ++$invoice),
                    'paid_at' => min($previous->copy()->subDays($i % 14), $today)->toDateString(),
                    'new_expiry_date' => $expiry->subYearsNoOverflow($k)->toDateString(),
                    'schedules' => self::SCHEDULES,
                ], $user);
            }

            if ($i <= 10) {
                $itemService->stop($item, 'Tidak diperpanjang (data demo)', $user);
            } elseif ($i <= 18) {
                $itemService->markInProgress($item);
            }
        }
    }

    private function itemName(Category $category, Department $department, int $i): string
    {
        $dept = Str::before($department->name, ' (Demo)');

        return match ($category->code) {
            'DOM' => sprintf('demo-portal-%02d.contoh.id', $i),
            'SSL' => sprintf('SSL Wildcard Contoh %02d', $i),
            'LIC' => sprintf('Lisensi Antivirus Divisi %s %02d', $dept, $i),
            'WEB', 'PWEB' => sprintf('Hosting web-demo-%02d.contoh.id', $i),
            default => sprintf('%s Demo %02d', $category->name, $i),
        };
    }
}
