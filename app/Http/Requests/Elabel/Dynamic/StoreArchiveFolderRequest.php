<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArchiveFolderRequest extends FormRequest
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
        $boxId = (int) $this->input('archive_box_id');

        return [
            'archive_box_id' => ['required', 'integer', 'exists:archive_boxes,id'],
            'kode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('archive_folders', 'kode')->where(fn ($q) => $q->where('archive_box_id', $boxId)),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archive_box_id.required' => 'Box arsip wajib dipilih.',
            'kode.required' => 'Kode map wajib diisi.',
            'kode.unique' => 'Kode map sudah digunakan pada box yang sama.',
            'nama.required' => 'Nama map wajib diisi.',
        ];
    }
}
