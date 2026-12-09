<?php

namespace App\Exports;

use App\Enums\ItemStatus;
use App\Exports\Concerns\TitledTable;
use App\Models\Category;
use App\Models\Department;
use App\Models\Item;
use App\Models\User;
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
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** plan/m12 §3.1: satu baris per item, filter & urutan sama dengan halaman Items. */
class ItemsExport implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithColumnWidths, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithTitle
{
    use TitledTable;

    private const TITLE = 'ITREM — Data Item';

    private const TABLE = 'TabelItems';

    private const WRAP = ['M', 'N'];

    /** Warna sel Status [isi, teks]. */
    private const STATUS_COLORS = [
        'Overdue' => ['FEE2E2', '991B1B'],
        'Due Soon' => ['FEF3C7', '92400E'],
        'In Progress' => ['DBEAFE', '1E40AF'],
        'Active' => ['DCFCE7', '166534'],
        'Stopped' => ['E5E7EB', '374151'],
    ];

    private int $row = 0;

    private Carbon $today;

    /** @param array<string, string|null> $filters filter halaman Items (untuk baris info) */
    public function __construct(private Builder $query, private array $filters, private string $userName)
    {
        $this->today = Carbon::parse(today(config('itrem.timezone'))->toDateString());
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function title(): string
    {
        return 'Items';
    }

    public function headings(): array
    {
        return ['No', 'Nama Item', 'Kategori', 'Vendor', 'Departemen', 'PIC', 'Status', 'Tanggal Mulai', 'Tanggal Expired',
            'Sisa Hari', 'Jadwal Reminder', 'Pembayaran Terakhir', 'Alasan Stop', 'Catatan'];
    }

    /** @param Item $item */
    public function map(mixed $item): array
    {
        $payment = $item->latestPayment;

        return [
            ++$this->row,
            $item->name,
            $item->category->name,
            $item->vendor?->name,
            $item->department?->name,
            $item->pic->name,
            $item->status->label(),
            $this->excelDate($item->start_date),
            $this->excelDate($item->expiry_date),
            (int) $this->today->diffInDays($item->expiry_date, false),
            $item->reminderSchedules->map(fn ($s) => "H-{$s->days_before}")->implode(', '),
            $payment ? Carbon::create($payment->period_year, $payment->period_month)->locale('id')->translatedFormat('M Y').' · '.$payment->invoice_no : null,
            $item->stop_reason,
            $item->notes,
        ];
    }

    public function columnFormats(): array
    {
        return ['H' => 'dd-mm-yyyy', 'I' => 'dd-mm-yyyy', 'J' => '0'];
    }

    protected function filterLabels(): array
    {
        $f = $this->filters;
        $name = fn (string $model, ?string $id) => $id ? ($model::withTrashed()->whereKey($id)->value('name') ?? $id) : null;

        return [
            'Cari' => $f['q'] ?? null,
            'Kategori' => $name(Category::class, $f['category_id'] ?? null),
            'Vendor' => $name(Vendor::class, $f['vendor_id'] ?? null),
            'PIC' => $name(User::class, $f['pic_id'] ?? null),
            'Departemen' => $name(Department::class, $f['department_id'] ?? null),
            'Status' => isset($f['status']) ? (ItemStatus::tryFrom($f['status'])?->label() ?? $f['status']) : null,
            'Expired dari' => $f['expiry_from'] ?? null,
            'Expired sampai' => $f['expiry_to'] ?? null,
        ];
    }

    protected function decorate(Worksheet $sheet, int $lastRow): void
    {
        $rules = [];
        foreach (self::STATUS_COLORS as $label => [$fill, $font]) {
            $rule = (new Conditional)->setConditionType(Conditional::CONDITION_CELLIS)
                ->setOperatorType(Conditional::OPERATOR_EQUAL)->addCondition("\"{$label}\"");
            $rule->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getEndColor()->setRGB($fill);
            $rule->getStyle()->getFill()->getStartColor()->setRGB($fill);
            $rule->getStyle()->getFont()->getColor()->setRGB($font);
            $rules[] = $rule;
        }
        $sheet->getStyle("G5:G{$lastRow}")->setConditionalStyles($rules);
    }
}
