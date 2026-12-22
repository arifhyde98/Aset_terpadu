<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreArchiveRackRequest extends FormRequest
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
        $roomId = (int) $this->input('room_id');

        return [
            'room_id' => ['required', 'integer', 'exists:archive_rooms,id'],
            'kode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('archive_racks', 'kode')->where(fn ($q) => $q->where('room_id', $roomId)),
            ],
            'levels' => ['required', 'integer', 'min:1', 'max:20'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'room_id.required' => 'Ruangan wajib dipilih.',
            'kode.required' => 'Kode rak wajib diisi.',
            'kode.unique' => 'Kode rak sudah digunakan pada ruangan yang sama.',
            'levels.min' => 'Jumlah tingkat rak minimal 1.',
        ];
    }
}
