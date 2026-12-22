<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArchiveUnitRequest extends FormRequest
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
            'opd_id' => ['required', 'integer', 'exists:opds,id'],
            'kode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('archive_units', 'kode')->where(fn ($q) => $q->where('opd_id', $this->input('opd_id'))),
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
            'opd_id.required' => 'OPD induk wajib dipilih.',
            'opd_id.exists' => 'OPD induk yang dipilih tidak ditemukan.',
            'kode.required' => 'Kode unit pengelola wajib diisi.',
            'kode.regex' => 'Kode unit hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'kode.unique' => 'Kode unit sudah digunakan pada OPD induk yang sama.',
            'nama.required' => 'Nama unit pengelola wajib diisi.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'opd_id' => 'OPD induk',
            'kode' => 'kode unit',
            'nama' => 'nama unit',
            'active' => 'status aktif',
        ];
    }
}
