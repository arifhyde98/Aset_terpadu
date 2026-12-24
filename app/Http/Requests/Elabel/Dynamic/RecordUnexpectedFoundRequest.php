<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class RecordUnexpectedFoundRequest extends FormRequest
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
            'lock_version' => ['required', 'integer', 'min:1'],
            'archive_item_id' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lock_version.required' => 'Versi sesi pemeriksaan wajib disertakan.',
            'archive_item_id.required' => 'Pilih dokumen yang ditemukan di box ini.',
            'notes.max' => 'Catatan temuan maksimal 1000 karakter.',
        ];
    }
}
