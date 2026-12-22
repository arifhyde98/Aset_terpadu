<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class UpdateArchiveItemRequest extends FormRequest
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
            'lock_version' => ['required', 'integer', 'min:1'],
            'nomor_dokumen' => ['sometimes', 'required', 'string', 'max:150'],
            'nama_dokumen' => ['sometimes', 'required', 'string', 'max:255'],
            'tahun_dokumen' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'metadata' => ['nullable', 'array'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lock_version.required' => 'Versi kunci dokumen (lock_version) wajib disertakan.',
        ];
    }
}
