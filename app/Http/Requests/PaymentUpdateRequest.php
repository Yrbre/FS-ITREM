<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Field pembayaran (edit admin); periode unik per item dicek di PaymentService. */
class PaymentUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'period_month' => ['required', 'integer', 'between:1,12'],
            'period_year' => ['required', 'integer', 'between:2000,2100'],
            'invoice_no' => ['required', 'string', 'max:100'],
            'paid_at' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
