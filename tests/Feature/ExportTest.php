<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\UserRole;
use App\Exports\ItemsExport;
use App\Exports\PaymentsExport;
use App\Models\Category;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\PaymentRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/** plan/m12 §6: export Excel Items & Pembayaran. */
class ExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-30 16:50', 'Asia/Jakarta'));
    }

    private function user(UserRole $role = UserRole::Staff): User
    {
        return User::factory()->role($role)->create(['name' => 'Bariq']);
    }

    /** Baris data export (tanpa file) untuk diperiksa isinya. */
    private function rows(ItemsExport|PaymentsExport $export): array
    {
        return $export->query()->get()->map(fn ($row) => $export->map($row))->all();
    }

    /** Export sungguhan ke file sementara lalu dibaca lagi dengan PhpSpreadsheet. */
    private function sheet(ItemsExport|PaymentsExport $export): Worksheet
    {
        $disk = Storage::fake('exports');
        Excel::store($export, 'export.xlsx', 'exports');

        return IOFactory::load($disk->path('export.xlsx'))->getActiveSheet();
    }

    public function test_all_roles_can_download_with_filters_and_filename(): void
    {
        Excel::fake();

        foreach (UserRole::cases() as $role) {
            $this->actingAs($this->user($role))->get('/items/export?status=overdue&q=x')->assertOk();
            Excel::assertDownloaded('ITREM-Items-20261130-1650.xlsx', fn (ItemsExport $e) => $e->query()->toBase()->wheres !== []);

            $this->get('/payments/export?year=2026')->assertOk();
            Excel::assertDownloaded('ITREM-Pembayaran-20261130-1650.xlsx');
        }
    }

    public function test_guest_redirected_to_login(): void
    {
        $this->get('/items/export')->assertRedirect('/login');
        $this->get('/payments/export')->assertRedirect('/login');
    }

    public function test_too_many_rows_flashes_error_without_file(): void
    {
        Excel::fake();
        config(['itrem.export.max_rows' => 1]);
        Item::factory()->count(2)->create();

        $this->actingAs($this->user())->from('/items')->get('/items/export')
            ->assertRedirect('/items')->assertSessionHas('error', 'Data terlalu banyak (2 baris), persempit filter.');
    }

    public function test_items_headings_map_and_status_filter(): void
    {
        $category = Category::factory()->create(['name' => 'SSL']);
        $overdue = Item::factory()->create([
            'name' => 'Cert A', 'category_id' => $category->id, 'status' => ItemStatus::Overdue,
            'start_date' => '2025-11-25', 'expiry_date' => '2026-11-25', 'notes' => 'catatan',
        ]);
        $overdue->reminderSchedules()->createMany([['days_before' => 7], ['days_before' => 30]]);
        Payment::factory()->create(['item_id' => $overdue->id, 'period_month' => 12, 'period_year' => 2025, 'invoice_no' => 'INV-8']);
        Item::factory()->create(['status' => ItemStatus::Active]);

        $export = new ItemsExport(app(ItemRepository::class)->exportQuery(['status' => 'overdue']), [], 'Bariq');
        $this->assertSame(['No', 'Nama Item', 'Kategori', 'Vendor', 'Departemen', 'PIC', 'Status', 'Tanggal Mulai', 'Tanggal Expired',
            'Sisa Hari', 'Jadwal Reminder', 'Pembayaran Terakhir', 'Alasan Stop', 'Catatan'], $export->headings());

        $rows = $this->rows($export);
        $this->assertCount(1, $rows);
        [$no, $name, $cat, , , , $status, $start, $expiry, $days, $schedules, $payment, $stop, $notes] = $rows[0];
        $this->assertSame([1, 'Cert A', 'SSL', 'Overdue', -5, 'H-30, H-7', 'Des 2025 · INV-8', null, 'catatan'],
            [$no, $name, $cat, $status, $days, $schedules, $payment, $stop, $notes]);
        $this->assertSame('2025-11-25', Date::excelToDateTimeObject($start)->format('Y-m-d'));
        $this->assertSame('2026-11-25', Date::excelToDateTimeObject($expiry)->format('Y-m-d'));
    }

    public function test_payments_filter_by_period_excludes_deleted(): void
    {
        $keep = Payment::factory()->create(['period_month' => 1, 'period_year' => 2026, 'invoice_no' => 'INV-1', 'paid_at' => '2026-01-05']);
        foreach (['a.pdf', 'b.pdf', 'c.pdf'] as $file) {
            $keep->attachments()->create(['disk' => 'local', 'path' => $file, 'original_name' => $file, 'mime' => 'application/pdf', 'size' => 1, 'uploaded_by' => $keep->created_by]);
        }
        $keep->attachments()->first()->delete(); // bukti terhapus tidak dihitung
        Payment::factory()->create(['period_month' => 2, 'period_year' => 2026]);
        Payment::factory()->create(['period_month' => 1, 'period_year' => 2025]);
        Payment::factory()->create(['period_month' => 1, 'period_year' => 2026])->delete();

        $export = new PaymentsExport(app(PaymentRepository::class)->exportQuery(['month' => '1', 'year' => '2026']), [], 'Bariq');
        $this->assertSame(['No', 'Periode', 'No. Invoice', 'Item', 'Kategori', 'Vendor', 'Tanggal Bayar', 'Expired Lama', 'Expired Baru',
            'Jumlah Bukti Bayar', 'Diinput Oleh', 'Catatan'], $export->headings());

        $rows = $this->rows($export);
        $this->assertCount(1, $rows);
        $this->assertSame([1, 'Januari 2026', 'INV-1'], array_slice($rows[0], 0, 3));
        $this->assertSame('2026-01-05', Date::excelToDateTimeObject($rows[0][6])->format('Y-m-d'));
        $this->assertSame(2, $rows[0][9]);
    }

    public function test_items_layout_title_table_freeze(): void
    {
        $category = Category::factory()->create(['name' => 'SSL']);
        Item::factory()->count(2)->create(['category_id' => $category->id]);
        Item::first()->update(['name' => '=HYPERLINK("http://x")']);

        $sheet = $this->sheet(new ItemsExport(app(ItemRepository::class)->exportQuery([]), ['category_id' => (string) $category->id, 'status' => 'overdue'], 'Bariq'));

        $this->assertSame('Items', $sheet->getTitle());
        $this->assertSame('ITREM — Data Item', $sheet->getCell('A1')->getValue());
        $this->assertArrayHasKey('A1:N1', $sheet->getMergeCells());
        $this->assertSame('Diekspor 30 Nov 2026 16:50 oleh Bariq', $sheet->getCell('A2')->getValue());
        $this->assertSame('Filter: Kategori = SSL; Status = Overdue', $sheet->getCell('A3')->getValue());
        $this->assertSame('Nama Item', $sheet->getCell('B4')->getValue());
        $this->assertSame('A5', $sheet->getFreezePane());
        $this->assertSame('s', $sheet->getCell('B5')->getDataType()); // teks user tidak jadi rumus
        $this->assertSame('dd-mm-yyyy', $sheet->getStyle('I5')->getNumberFormat()->getFormatCode());
        $this->assertCount(5, $sheet->getStyle('G5:G6')->getConditionalStyles());

        $tables = $sheet->getTableCollection();
        $this->assertCount(1, $tables);
        $this->assertSame('TabelItems', $tables[0]->getName());
        $this->assertSame('A4:N6', $tables[0]->getRange());
        $this->assertSame(TableStyle::TABLE_STYLE_MEDIUM1, $tables[0]->getStyle()->getTheme());
        $this->assertTrue($tables[0]->getStyle()->getShowRowStripes());
    }

    public function test_empty_payments_export_has_no_data_row(): void
    {
        $sheet = $this->sheet(new PaymentsExport(app(PaymentRepository::class)->exportQuery(['year' => '1999']), [], 'Bariq'));

        $this->assertSame('ITREM — Riwayat Pembayaran', $sheet->getCell('A1')->getValue());
        $this->assertSame('Filter: semua data', $sheet->getCell('A3')->getValue());
        $this->assertSame('Tidak ada data', $sheet->getCell('B5')->getValue());
        $this->assertSame('TabelPembayaran', $sheet->getTableCollection()[0]->getName());
        $this->assertSame('A4:L5', $sheet->getTableCollection()[0]->getRange());
    }
}
