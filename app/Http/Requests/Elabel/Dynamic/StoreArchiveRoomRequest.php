<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArchiveRoomRequest extends FormRequest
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
        $unit = $this->attributes->get('archive_unit');
        $unitId = $unit?->id ?? 0;

        return [
            'kode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('archive_rooms', 'kode')->where(fn ($q) => $q->where('unit_id', $unitId)),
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
            'kode.required' => 'Kode ruangan wajib diisi.',
            'kode.unique' => 'Kode ruangan sudah digunakan pada unit ini.',
            'nama.required' => 'Nama ruangan wajib diisi.',
        ];
    }
}
