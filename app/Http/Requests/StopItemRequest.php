<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StopItemRequest extends FormRequest
{
    public function rules(): array
    {
        return ['stop_reason' => ['required', 'string', 'max:255']];
    }
}
