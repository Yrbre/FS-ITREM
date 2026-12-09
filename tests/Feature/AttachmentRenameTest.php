<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\AttachmentRepository;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** plan/m19: folder bukti bayar ikut ganti nama saat nama item diubah. */
class AttachmentRenameTest extends TestCase
{
    use RefreshDatabase;

    private const WARNING = 'Item disimpan. Folder bukti bayar belum bisa diganti namanya (penyimpanan tidak bisa diakses); file tetap bisa dibuka.';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
    }

    private function item(string $name = 'Lisensi M365'): Item
    {
        return Item::factory()->create(['name' => $name]);
    }

    /** Bukti bayar tersimpan nyata lewat service pada tanggal `$date`. */
    private function attachment(Item $item, string $date = '2026-11-24', ?Payment $payment = null): Attachment
    {
        Carbon::setTestNow(Carbon::parse("$date 09:00", 'Asia/Jakarta'));
        $payment ??= Payment::factory()->create(['item_id' => $item->id, 'period_year' => now()->year, 'period_month' => now()->month]);
        app(AttachmentService::class)->store($payment, [UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf')], $payment->creator);

        return $payment->attachments()->latest('id')->first();
    }

    private function rename(Item $item, array $override = [])
    {
        return $this->put("/items/{$item->id}", [
            ...$item->only('name', 'category_id', 'vendor_id', 'department_id', 'pic_id', 'notes'),
            'start_date' => $item->start_date->toDateString(),
            'expiry_date' => $item->expiry_date->toDateString(),
            'schedules' => [30],
            ...$override,
        ]);
    }

    public function test_rename_moves_folders_in_every_month_and_files_stay_downloadable(): void
    {
        $item = $this->item();
        $nov = $this->attachment($item);
        $des = $this->attachment($item, '2026-12-03');

        $this->rename($item, ['name' => 'Microsoft 365 E3'])->assertSessionHas('success', 'Item diperbarui.');

        foreach ([$nov, $des] as $old) {
            $new = $old->fresh();
            $this->assertSame(str_replace("{$item->id} - Lisensi M365/", "{$item->id} - Microsoft 365 E3/", $old->path), $new->path);
            Storage::disk('local')->assertExists($new->path);
            Storage::disk('local')->assertMissing(dirname($old->path));
            $this->get("/attachments/{$new->id}/download")->assertOk()->assertDownload('invoice.pdf');
        }
        $this->assertStringStartsWith('invoices/2026/Des/', $des->fresh()->path);
    }

    public function test_existing_target_folder_is_merged_and_old_folder_removed(): void
    {
        $item = $this->item();
        $old = $this->attachment($item);
        $target = "invoices/2026/Nov/{$item->id} - Baru";
        Storage::disk('local')->put("{$target}/sisa.pdf", 'x');

        $this->rename($item, ['name' => 'Baru'])->assertSessionHas('success');

        $this->assertSame("{$target}/".basename($old->path), $old->fresh()->path);
        Storage::disk('local')->assertExists([$old->fresh()->path, "{$target}/sisa.pdf"]);
        Storage::disk('local')->assertMissing(dirname($old->path));
    }

    public function test_same_clean_name_changes_nothing(): void
    {
        $item = $this->item('Lisensi M365?');
        $old = $this->attachment($item);

        $this->rename($item, ['name' => 'Lisensi M365*'])->assertSessionHas('success');

        $this->assertSame('Lisensi M365*', $item->fresh()->name);
        $this->assertSame($old->path, $old->fresh()->path);
        Storage::disk('local')->assertExists($old->path);
    }

    public function test_case_only_change_renames_folder(): void
    {
        $item = $this->item('lisensi');
        $old = $this->attachment($item);

        $this->rename($item, ['name' => 'LISENSI'])->assertSessionHas('success', 'Item diperbarui.');

        $this->assertStringContainsString("/{$item->id} - LISENSI/", $old->fresh()->path);
        Storage::disk('local')->assertExists($old->fresh()->path);
    }

    public function test_old_format_files_are_not_touched(): void
    {
        $item = $this->item();
        $payment = Payment::factory()->create(['item_id' => $item->id, 'period_year' => 2026, 'period_month' => 11]);
        $legacy = $payment->attachments()->create(['disk' => 'local', 'path' => "invoices/2026/11/{$payment->id}/lama.pdf",
            'original_name' => 'lama.pdf', 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => $payment->created_by]);
        Storage::disk('local')->put($legacy->path, 'x');
        $m18 = $this->attachment($item, payment: $payment);

        $this->rename($item, ['name' => 'Baru'])->assertSessionHas('success');

        $this->assertSame($legacy->path, $legacy->fresh()->path);
        Storage::disk('local')->assertExists([$legacy->path, $m18->fresh()->path]);
        $this->assertStringContainsString("/{$item->id} - Baru/", $m18->fresh()->path);
    }

    public function test_soft_deleted_attachments_and_payments_move_too(): void
    {
        $item = $this->item();
        $trashed = $this->attachment($item);
        $trashed->delete();
        $ofTrashedPayment = $this->attachment($item, '2026-12-03');
        $ofTrashedPayment->attachable->delete();

        $this->rename($item, ['name' => 'Baru'])->assertSessionHas('success');

        foreach ([$trashed, $ofTrashedPayment] as $a) {
            $path = Attachment::withTrashed()->find($a->id)->path;
            $this->assertStringContainsString("/{$item->id} - Baru/", $path);
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_unreachable_disk_keeps_item_saved_and_old_path_with_warning(): void
    {
        $item = $this->item();
        $ok = $this->attachment($item);
        $broken = $this->attachment($item, '2026-12-03');
        $broken->update(['disk' => 'broken']);
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => base_path('composer.json').'/x']]);

        $this->rename($item, ['name' => 'Baru'])
            ->assertRedirect(route('items.show', $item))->assertSessionHas('warning', self::WARNING);

        $this->assertSame('Baru', $item->fresh()->name);
        $this->assertSame($broken->path, $broken->fresh()->path);
        $this->assertStringContainsString("/{$item->id} - Baru/", $ok->fresh()->path); // folder lain tetap dipindah
    }

    public function test_db_failure_moves_folder_back(): void
    {
        $item = $this->item();
        $old = $this->attachment($item);
        $this->partialMock(AttachmentRepository::class)->shouldReceive('movePaths')->andThrow(new RuntimeException('DB mati'));

        $this->rename($item, ['name' => 'Baru'])->assertSessionHas('warning', self::WARNING);

        $this->assertSame($old->path, $old->fresh()->path);
        Storage::disk('local')->assertExists($old->path);
        Storage::disk('local')->assertMissing("invoices/2026/Nov/{$item->id} - Baru");
    }

    public function test_update_without_name_change_does_not_rename(): void
    {
        $item = $this->item();
        $old = $this->attachment($item);
        $old->update(['disk' => 'broken']); // rename yang terpanggil pasti gagal → warning

        $this->rename($item, ['expiry_date' => '2027-06-01'])->assertSessionHas('success', 'Item diperbarui.');

        $this->assertSame($old->path, $old->fresh()->path);
    }
}
