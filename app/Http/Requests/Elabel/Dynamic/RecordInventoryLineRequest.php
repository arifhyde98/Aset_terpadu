<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveInventoryLine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordInventoryLineRequest extends FormRequest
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
            'review_token' => ['required', 'string', 'size:64'],
            'result' => ['required', 'string', Rule::in(ArchiveInventoryLine::RESULTS)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'actual_box_id' => ['nullable', 'integer', 'min:1'],
            'actual_location_note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lock_version.required' => 'Versi sesi pemeriksaan wajib disertakan. Muat ulang halaman sebelum menyimpan.',
            'lock_version.integer' => 'Versi sesi pemeriksaan tidak valid.',
            'review_token.required' => 'Muat ulang halaman dan periksa kembali dokumen ini.',
            'result.required' => 'Pilih hasil pemeriksaan dokumen.',
            'result.in' => 'Hasil pemeriksaan dokumen tidak valid.',
            'notes.max' => 'Catatan maksimal 1000 karakter.',
            'actual_location_note.max' => 'Keterangan lokasi aktual maksimal 255 karakter.',
        ];
    }
}
