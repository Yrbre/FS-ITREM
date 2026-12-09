<?php

namespace App\Exports\Concerns;

use Carbon\CarbonInterface;
use Maatwebsite\Excel\DefaultValueBinder;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tata letak bersama export (plan/m12 §3.3): judul baris 1, info ekspor baris 2–3, Excel Table bergaya Medium 1
 * mulai header baris 4, freeze A5, wrap kolom panjang, cetak landscape selebar 1 halaman.
 *
 * Kelas pemakai mendefinisikan const TITLE, TABLE, WRAP (huruf kolom), properti `$userName`,
 * dan `filterLabels()` (label Indonesia => nilai, null = filter tidak dipakai).
 */
trait TitledTable
{
    public function startCell(): string
    {
        return 'A4';
    }

    public function columnWidths(): array
    {
        return array_fill_keys(self::WRAP, 50);
    }

    /** Teks dari user (nama, catatan, filter) selalu ditulis sebagai teks: `=...` tidak boleh jadi rumus Excel. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return (new DefaultValueBinder)->bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $event) => $this->layout($event->sheet->getDelegate())];
    }

    /** @return array<string, string|null> */
    abstract protected function filterLabels(): array;

    /** Gaya tambahan per export (mis. warna status) setelah tabel jadi. */
    protected function decorate(Worksheet $sheet, int $lastRow): void {}

    protected function excelDate(?CarbonInterface $date): ?float
    {
        return $date ? Date::dateTimeToExcel($date) : null;
    }

    private function layout(Worksheet $sheet): void
    {
        $lastColumn = $sheet->getHighestColumn(4);
        $lastRow = $sheet->getHighestRow();
        if ($lastRow === 4) {
            $sheet->setCellValue('B5', 'Tidak ada data'); // tabel butuh minimal satu baris data agar file valid
            $lastRow = 5;
        }

        $filters = collect($this->filterLabels())->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v, $label) => "{$label} = {$v}")->implode('; ');
        $info = [
            1 => self::TITLE,
            2 => 'Diekspor '.now(config('itrem.timezone'))->locale('id')->translatedFormat('j M Y H:i').' oleh '.$this->userName,
            3 => 'Filter: '.($filters ?: 'semua data'),
        ];
        foreach ($info as $row => $text) {
            $sheet->setCellValue("A{$row}", $text);
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
        }
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A2:A3')->getFont()->setSize(10)->getColor()->setRGB('6B7280');

        $table = new Table("A4:{$lastColumn}{$lastRow}", self::TABLE);
        $table->setStyle((new TableStyle(TableStyle::TABLE_STYLE_MEDIUM1))->setShowRowStripes(true));
        $sheet->addTable($table);
        $sheet->freezePane('A5');

        $sheet->getStyle("A5:{$lastColumn}{$lastRow}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        foreach (self::WRAP as $column) {
            $sheet->getStyle("{$column}5:{$column}{$lastRow}")->getAlignment()->setWrapText(true);
        }

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(4, 4);

        $this->decorate($sheet, $lastRow);
    }
}
