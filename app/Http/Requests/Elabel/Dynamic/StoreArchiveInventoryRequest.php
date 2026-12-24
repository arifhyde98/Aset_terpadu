<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class StoreArchiveInventoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'qr_code' => ['nullable', 'string', 'max:200'],
            'archive_box_id' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'qr_code.max' => 'Kode QR terlalu panjang.',
            'archive_box_id.integer' => 'Pilihan box arsip tidak valid.',
            'notes.max' => 'Catatan awal maksimal 1000 karakter.',
        ];
    }
}
