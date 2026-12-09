<?php

namespace App\Services;

use App\Exports\ItemsExport;
use App\Exports\PaymentsExport;
use App\Models\User;
use App\Repositories\ItemRepository;
use App\Repositories\PaymentRepository;
use DomainException;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Export Excel (plan/m12): filter sama dengan halaman index, dibatasi `itrem.export.max_rows` baris. */
class ExportService
{
    public function __construct(private ItemRepository $items, private PaymentRepository $payments) {}

    /** @throws DomainException bila hasil filter melebihi batas baris */
    public function items(array $filters, User $user): BinaryFileResponse
    {
        return $this->download('Items', new ItemsExport($this->items->exportQuery($filters), $filters, $user->name), $filters, $user);
    }

    /** @throws DomainException bila hasil filter melebihi batas baris */
    public function payments(array $filters, User $user): BinaryFileResponse
    {
        return $this->download('Pembayaran', new PaymentsExport($this->payments->exportQuery($filters), $filters, $user->name), $filters, $user);
    }

    private function download(string $type, FromQuery $export, array $filters, User $user): BinaryFileResponse
    {
        $rows = $export->query()->count();
        if ($rows > config('itrem.export.max_rows')) {
            throw new DomainException('Data terlalu banyak ('.number_format($rows, 0, ',', '.').' baris), persempit filter.');
        }

        Log::info("Export Excel {$type}", ['user_id' => $user->id, 'type' => $type, 'filters' => array_filter($filters), 'rows' => $rows]);

        return Excel::download($export, "ITREM-{$type}-".now(config('itrem.timezone'))->format('Ymd-Hi').'.xlsx');
    }
}
