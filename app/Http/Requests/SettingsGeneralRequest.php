<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SettingsGeneralRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'check_time' => ['required', 'date_format:H:i'],
            'overdue_interval_days' => ['required', 'integer', 'between:1,30'],
            'enabled' => ['required', 'boolean'],
        ];
    }
}
