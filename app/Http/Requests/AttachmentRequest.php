<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Tambah bukti bayar (plan/m11 U2/U3): 1–10 file PDF/JPG, maks 5 MB; mimetypes = isi file, bukan hanya ekstensi. */
class AttachmentRequest extends FormRequest
{
    public const FILE_RULES = ['file', 'mimes:pdf,jpg,jpeg', 'mimetypes:application/pdf,image/jpeg', 'max:5120'];

    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => self::FILE_RULES,
        ];
    }
}
