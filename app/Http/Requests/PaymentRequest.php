<?php

namespace App\Http\Requests;

/** Bayar & Perpanjang: field pembayaran + expiry baru (> expiry sekarang dicek di PaymentService) + jadwal (aturan M3) + bukti bayar opsional (M11). */
class PaymentRequest extends PaymentUpdateRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'new_expiry_date' => ['required', 'date_format:Y-m-d'],
            'schedules' => ['required', 'array', 'min:1'],
            'schedules.*' => ['required', 'integer', 'between:0,365', 'distinct'],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => AttachmentRequest::FILE_RULES,
        ];
    }
}
