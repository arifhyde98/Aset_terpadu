<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class SelectActiveArchiveUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'integer', 'exists:archive_units,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_id.required' => 'Unit pengelola arsip wajib dipilih.',
            'unit_id.exists' => 'Unit pengelola arsip tidak ditemukan.',
        ];
    }
}
