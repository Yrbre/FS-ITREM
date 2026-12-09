<?php

namespace App\Exports;

use App\Exports\Concerns\TitledTable;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

/** plan/m12 §3.2: satu baris per pembayaran (yang terhapus tidak ikut), filter & urutan sama dengan halaman Pembayaran. */
class PaymentsExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithColumnWidths, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithTitle
{
    use TitledTable;

    private const TITLE = 'ITREM — Riwayat Pembayaran';

    private const TABLE = 'TabelPembayaran';

    private const WRAP = ['L'];

    private int $row = 0;

    /** @param array<string, string|null> $filters filter halaman Pembayaran (untuk baris info) */
    public function __construct(private Builder $query, private array $filters, private string $userName) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Pembayaran';
    }

    public function headings(): array
    {
        return ['No', 'Periode', 'No. Invoice', 'Item', 'Kategori', 'Vendor', 'Tanggal Bayar', 'Expired Lama', 'Expired Baru',
            'Jumlah Bukti Bayar', 'Diinput Oleh', 'Catatan'];
    }

    /** @param Payment $payment */
    public function map(mixed $payment): array
    {
        return [
            ++$this->row,
            $this->monthName($payment->period_month).' '.$payment->period_year,
            $payment->invoice_no,
            $payment->item->name,
            $payment->item->category->name,
            $payment->item->vendor?->name,
            $this->excelDate($payment->paid_at),
            $this->excelDate($payment->previous_expiry_date),
            $this->excelDate($payment->new_expiry_date),
            (int) $payment->attachments_count,
            $payment->creator->name,
            $payment->notes,
        ];
    }

    public function columnFormats(): array
    {
        return ['G' => 'dd-mm-yyyy', 'H' => 'dd-mm-yyyy', 'I' => 'dd-mm-yyyy', 'J' => '0'];
    }

    protected function filterLabels(): array
    {
        $f = $this->filters;
        $name = fn (string $model, ?string $id) => $id ? ($model::withTrashed()->whereKey($id)->value('name') ?? $id) : null;
        $month = $f['month'] ?? null;

        return [
            'Bulan' => in_array($month, array_map('strval', range(1, 12)), true) ? $this->monthName((int) $month) : $month,
            'Tahun' => $f['year'] ?? null,
            'Kategori' => $name(Category::class, $f['category_id'] ?? null),
            'Vendor' => $name(Vendor::class, $f['vendor_id'] ?? null),
            'Cari' => $f['q'] ?? null,
        ];
    }

    private function monthName(int $month): string
    {
        return Carbon::create(2000, $month)->locale('id')->translatedFormat('F');
    }
}
