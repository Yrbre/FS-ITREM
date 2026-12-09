<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Services\AttachmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/** plan/m11 §6: upload, lihat/unduh, backup & pulihkan, ikut terhapus bersama pembayaran, purge. */
class AttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        Storage::fake('local');
        Storage::fake('invoice_share');
    }

    private function user(UserRole $role = UserRole::Staff): User
    {
        return User::factory()->role($role)->create();
    }

    private function pdf(string $name = 'invoice.pdf', int $kb = 100): File
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    private function jpg(string $name = 'struk.jpg'): File
    {
        return UploadedFile::fake()->image($name);
    }

    /** Bukti bayar tersimpan nyata di disk `local` (lewat service). */
    private function attachment(?Payment $payment = null, string $name = 'invoice.pdf'): Attachment
    {
        $payment ??= Payment::factory()->create();
        app(AttachmentService::class)->store($payment, [$this->pdf($name)], $payment->creator);

        return $payment->attachments()->latest('id')->first();
    }

    public function test_upload_pdf_and_jpg_to_default_disk(): void
    {
        $user = $this->user();
        $payment = Payment::factory()->create();

        $this->actingAs($user)->from('/payments')
            ->post("/payments/{$payment->id}/attachments", ['files' => [$this->pdf(), $this->jpg()]])
            ->assertRedirect('/payments')->assertSessionHas('success');

        $rows = $payment->attachments()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['local', 'local'], $rows->pluck('disk')->all());
        $this->assertSame(['application/pdf', 'image/jpeg'], $rows->pluck('mime')->all());
        $this->assertSame(['invoice.pdf', 'struk.jpg'], $rows->pluck('original_name')->all());
        $this->assertSame(100 * 1024, $rows[0]->size);
        $this->assertSame($user->id, $rows[0]->uploaded_by);
        $folder = preg_quote("invoices/2026/Nov/{$payment->item_id} - {$payment->item->name}/", '#');
        $this->assertMatchesRegularExpression("#^{$folder}[0-9a-f-]{36}\\.pdf$#", $rows[0]->path);
        $this->assertStringEndsWith('.jpg', $rows[1]->path);
        Storage::disk('local')->assertExists($rows->pluck('path')->all());
    }

    /** plan/m18: folder `invoices/{Y}/{Bln}/{id item} - {nama bersih}`. */
    public function test_folder_uses_indonesian_month_and_clean_item_name(): void
    {
        $folder = function (string $name, string $date = '2026-11-24 09:00') {
            Carbon::setTestNow(Carbon::parse($date, 'Asia/Jakarta'));
            $payment = Payment::factory()->create();
            $payment->item->update(['name' => $name]);

            return dirname($this->attachment($payment)->path);
        };

        foreach (['2026-01-05' => 'Jan', '2026-05-31 23:59' => 'Mei', '2026-08-01 00:00' => 'Agu', '2027-12-31' => 'Des'] as $date => $month) {
            $this->assertMatchesRegularExpression('#^invoices/'.substr($date, 0, 4)."/{$month}/\\d+ - Lisensi$#", $folder('Lisensi', $date));
        }
        $this->assertStringEndsWith(' - Lisensi- M365 - 2026- -Pro- ok', $folder(' .Lisensi/ M365  :  2026? *Pro* ok. '));
        $this->assertStringEndsWith(' - a-b-c-d-e-f', $folder('a\\b"c<d>e|f'));
        $this->assertStringEndsWith(' - '.str_repeat('a', 59), $folder(str_repeat('a', 59).'.'.str_repeat('b', 40)));
        $this->assertMatchesRegularExpression('#/Nov/\d+$#', $folder(' ... '));

        $payment = Payment::factory()->create();
        $payment->item->delete();
        $this->assertStringEndsWith("/{$payment->item_id} - {$payment->item->name}", dirname($this->attachment($payment->fresh())->path));
    }

    public function test_upload_follows_configured_disk_and_old_files_stay_readable(): void
    {
        $old = $this->attachment();
        config(['itrem.invoice.disk' => 'invoice_share']);
        $new = $this->attachment($old->attachable);

        $this->assertSame('invoice_share', $new->disk);
        Storage::disk('invoice_share')->assertExists($new->path);
        Storage::disk('invoice_share')->assertMissing($old->path);

        $this->actingAs($this->user(UserRole::Manager));
        $this->get("/attachments/{$old->id}/download")->assertOk()->assertDownload('invoice.pdf');
        $this->get("/attachments/{$new->id}/download")->assertOk();
    }

    public function test_rejects_wrong_type_too_large_and_fake_jpg(): void
    {
        $payment = Payment::factory()->create();
        $this->actingAs($this->user());

        $fakeJpg = tempnam(sys_get_temp_dir(), 'itrem');
        file_put_contents($fakeJpg, 'bukan gambar');

        foreach ([
            UploadedFile::fake()->image('a.png'),
            UploadedFile::fake()->create('a.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            UploadedFile::fake()->create('a.exe', 10, 'application/x-msdownload'),
            $this->pdf('besar.pdf', 5121),
            new UploadedFile($fakeJpg, 'palsu.jpg', null, null, true),
        ] as $file) {
            $this->post("/payments/{$payment->id}/attachments", ['files' => [$file]])->assertSessionHasErrors('files.0');
        }
        $this->post("/payments/{$payment->id}/attachments", ['files' => []])->assertSessionHasErrors('files');
        $this->post("/payments/{$payment->id}/attachments", ['files' => array_fill(0, 11, $this->pdf())])
            ->assertSessionHasErrors(['files' => 'Bukti bayar maksimal 10 item.']);

        $this->assertSame(0, Attachment::withTrashed()->count());
    }

    public function test_all_roles_can_upload_view_delete_and_restore_guest_goes_to_login(): void
    {
        $attachment = $this->attachment();

        foreach (UserRole::cases() as $role) {
            $this->actingAs($this->user($role));
            $this->post("/payments/{$attachment->attachable_id}/attachments", ['files' => [$this->pdf()]])->assertSessionHas('success');
            $this->get("/attachments/{$attachment->id}")->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename=invoice.pdf');
            $this->delete("/attachments/{$attachment->id}")->assertSessionHas('success', 'Bukti bayar dipindah ke backup (30 hari).');
            $this->post("/attachments/{$attachment->id}/restore")->assertSessionHas('success');
        }

        auth()->logout();
        $this->get("/attachments/{$attachment->id}")->assertRedirect('/login');
        $this->post("/payments/{$attachment->attachable_id}/attachments", ['files' => [$this->pdf()]])->assertRedirect('/login');
    }

    public function test_delete_keeps_file_and_restore_within_retention(): void
    {
        $attachment = $this->attachment();
        $this->actingAs($this->user());

        $this->delete("/attachments/{$attachment->id}");
        $this->assertSoftDeleted($attachment);
        Storage::disk('local')->assertExists($attachment->path);
        $this->get("/attachments/{$attachment->id}")->assertNotFound();

        Carbon::setTestNow(now()->addDays(29));
        $this->post("/attachments/{$attachment->id}/restore")->assertSessionHas('success');
        $this->assertNotSoftDeleted($attachment);

        $attachment->delete();
        Carbon::setTestNow(now()->addDays(31));
        $this->post("/attachments/{$attachment->id}/restore")->assertSessionHas('error', 'Masa backup bukti bayar ini sudah lewat.');
        $this->assertSoftDeleted($attachment);
    }

    public function test_deleting_payment_trashes_its_attachments_and_blocks_restore(): void
    {
        $payment = Payment::factory()->create();
        $a = $this->attachment($payment);
        $b = $this->attachment($payment, 'kedua.pdf');
        $other = $this->attachment();

        $this->actingAs($this->user(UserRole::Admin))->delete("/payments/{$payment->id}")->assertSessionHas('success');

        $payment->refresh();
        foreach ([$a, $b] as $attachment) {
            $this->assertSoftDeleted($attachment);
            $this->assertEquals($payment->deleted_at, $attachment->fresh()->deleted_at);
        }
        $this->assertNotSoftDeleted($other);

        $this->post("/attachments/{$a->id}/restore")->assertSessionHas('error');
        $this->assertSoftDeleted($a);
    }

    public function test_purge_removes_expired_files_and_rows_keeps_recent_handles_missing_and_broken_disk(): void
    {
        $expired = $this->attachment();
        $missing = $this->attachment(name: 'hilang.pdf');
        $broken = $this->attachment(name: 'rusak.pdf');
        $broken->update(['disk' => 'broken']);
        // Root di bawah sebuah file → disk tidak bisa dibuat/dibaca, seperti folder jaringan putus.
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => base_path('composer.json').'/x']]);
        foreach ([$expired, $missing, $broken] as $attachment) {
            $attachment->delete();
        }
        Storage::disk('local')->delete($missing->path);

        Carbon::setTestNow(now()->addDays(2));
        $recent = $this->attachment(name: 'baru.pdf');
        $recent->delete();

        Carbon::setTestNow(now()->addDays(29)); // 31 hari setelah tiga pertama, 29 hari setelah $recent
        Log::spy();
        $this->artisan('attachments:purge')->expectsOutputToContain('2 bukti bayar dihapus permanen (1 file sudah hilang), 1 dilewati')->assertSuccessful();

        $this->assertModelMissing($expired);
        $this->assertModelMissing($missing);
        Storage::disk('local')->assertMissing($expired->path);
        $this->assertSoftDeleted($broken);
        $this->assertSoftDeleted($recent);
        Storage::disk('local')->assertExists($recent->path);
        Log::shouldHaveReceived('warning')->once();
        Log::shouldHaveReceived('error')->once();

        Artisan::call('schedule:list');
        $this->assertMatchesRegularExpression('#0\s+0 \* \* \*\s+php artisan attachments:purge#', Artisan::output());
    }

    public function test_store_removes_already_saved_files_when_one_fails(): void
    {
        $payment = Payment::factory()->create();
        $bad = new class('rusak.pdf', tmpfile()) extends File
        {
            public function storeAs($path, $name = null, $options = [])
            {
                return false;
            }
        };
        $bad->mimeTypeToReport = 'application/pdf';

        try {
            app(AttachmentService::class)->store($payment, [$this->pdf(), $bad], $payment->creator);
            $this->fail('Exception diharapkan.');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Attachment::withTrashed()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_pay_with_files_saves_payment_and_attachments(): void
    {
        $item = Item::factory()->create(['expiry_date' => '2026-12-01', 'status' => ItemStatus::DueSoon]);

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", [...$this->payPayload(), 'files' => [$this->pdf(), $this->jpg()]])
            ->assertRedirect("/items/{$item->id}")->assertSessionHas('success');

        $this->assertSame(2, Payment::sole()->attachments()->count());
    }

    public function test_pay_keeps_payment_when_files_fail_to_save(): void
    {
        $item = Item::factory()->create(['expiry_date' => '2026-12-01', 'status' => ItemStatus::DueSoon]);
        config(['itrem.invoice.disk' => 'broken', 'filesystems.disks.broken' => ['driver' => 'local', 'root' => base_path('composer.json').'/x']]);

        $this->actingAs($this->user())->post("/items/{$item->id}/pay", [...$this->payPayload(), 'files' => [$this->pdf()]])
            ->assertRedirect("/items/{$item->id}")
            ->assertSessionHas('error', fn (string $m) => str_contains($m, 'Pembayaran dicatat') && str_contains($m, '(broken)'));

        $this->assertSame('2027-12-01', $item->fresh()->expiry_date->toDateString());
        $this->assertSame(0, Payment::sole()->attachments()->count());
    }

    public function test_props_on_item_show_and_payments_index(): void
    {
        $payment = Payment::factory()->create();
        $kept = $this->attachment($payment);
        $trashed = $this->attachment($payment, 'lama.pdf');
        $trashed->delete();
        $expired = $this->attachment($payment, 'kadaluarsa.pdf');
        $expired->forceFill(['deleted_at' => now()->subDays(31)])->save();

        $this->actingAs($this->user(UserRole::Manager));
        $expect = fn (string $prefix) => fn (Assert $p) => $p
            ->where("{$prefix}.attachments_count", 1)
            ->where("{$prefix}.attachments.0", [
                'id' => $kept->id, 'original_name' => 'invoice.pdf', 'mime' => 'application/pdf', 'size' => 100 * 1024,
                'created_at' => $kept->created_at->toJSON(), 'uploaded_by' => $payment->creator->name,
            ])
            ->where("{$prefix}.trashed_attachments", [[
                'id' => $trashed->id, 'original_name' => 'lama.pdf',
                'deleted_at' => $trashed->deleted_at->toJSON(), 'purge_at' => $trashed->deleted_at->addDays(30)->toJSON(),
            ]]);

        $this->get("/items/{$payment->item_id}")->assertInertia($expect('payments.0'));
        $this->get('/payments')->assertInertia($expect('payments.data.0'));
    }

    private function payPayload(): array
    {
        return [
            'period_month' => 12, 'period_year' => 2026, 'invoice_no' => 'INV-1', 'paid_at' => '2026-11-24',
            'new_expiry_date' => '2027-12-01', 'schedules' => [7],
        ];
    }
}
