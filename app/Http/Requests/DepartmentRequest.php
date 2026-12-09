<?php

namespace App\Http\Requests;

use App\Rules\UniqueWithTrashed;
use Illuminate\Foundation\Http\FormRequest;

class DepartmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', new UniqueWithTrashed('departments', 'code', $this->route('department')?->id)],
        ];
    }
}
