<?php

namespace App\Http\Requests;

use App\Rules\UniqueWithTrashed;
use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30', new UniqueWithTrashed('categories', 'code', $this->route('category')?->id)],
            'description' => ['nullable', 'string'],
        ];
    }
}
