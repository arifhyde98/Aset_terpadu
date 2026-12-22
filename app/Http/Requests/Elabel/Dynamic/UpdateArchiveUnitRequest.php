<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateArchiveUnitRequest extends FormRequest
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
        $unit = $this->route('unit');
        $unitId = is_object($unit) ? $unit->id : (int) $unit;
        $opdId = $this->input('opd_id', is_object($unit) ? $unit->opd_id : null);

        return [
            'opd_id' => ['sometimes', 'required', 'integer', 'exists:opds,id'],
            'kode' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('archive_units', 'kode')
                    ->where(fn ($q) => $q->where('opd_id', $opdId))
                    ->ignore($unitId),
            ],
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opd_id.exists' => 'OPD induk yang dipilih tidak ditemukan.',
            'kode.regex' => 'Kode unit hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
            'kode.unique' => 'Kode unit sudah digunakan pada OPD induk yang sama.',
            'nama.required' => 'Nama unit pengelola wajib diisi.',
        ];
    }
}
