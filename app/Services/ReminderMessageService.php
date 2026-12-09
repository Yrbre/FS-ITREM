<?php

namespace App\Services;

use App\Enums\ReminderType;
use App\Models\Item;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class ReminderMessageService
{
    /** Teks WhatsApp format PRD F4.4; baris vendor & bayar terakhir hilang bila datanya kosong. */
    public function build(Item $item, ReminderType $type, CarbonInterface $today): string
    {
        $days = (int) Carbon::parse($today->toDateString())->diffInDays($item->expiry_date, false);
        $when = match (true) {
            $days > 0 => "{$days} hari lagi",
            $days === 0 => 'hari ini',
            default => 'lewat '.(-$days).' hari',
        };
        $payment = $item->latestPayment;

        $lines = [
            $type === ReminderType::Overdue ? "*OVERDUE ITREM* — {$when}" : "*REMINDER ITREM* — H-{$days}",
            '',
            "*{$item->name}*",
            'Kategori : '.$item->category->name,
            $item->vendor ? 'Vendor   : '.$item->vendor->name : null,
            'Expired  : '.$item->expiry_date->copy()->locale('id')->translatedFormat('l, j M Y')." ({$when})",
            'PIC      : '.$item->pic->name,
            'Status   : '.$item->status->label(),
            $payment ? 'Bayar terakhir : '.Carbon::create($payment->period_year, $payment->period_month)->locale('id')->translatedFormat('M Y').' · '.$payment->invoice_no : null,
            '',
            'Detail: '.route('items.show', $item),
        ];

        return implode("\n", array_filter($lines, fn ($line) => $line !== null));
    }
}
