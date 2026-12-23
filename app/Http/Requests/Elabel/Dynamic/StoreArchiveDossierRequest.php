<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveDossier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi penambahan Berkas Kegiatan (A6.1).
 */
class StoreArchiveDossierRequest extends FormRequest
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
            'nama' => ['bail', 'required', 'string', 'max:255'],
            'tahun' => ['bail', 'required', 'integer', 'min:1900', 'max:2100'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'responsible_user_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(ArchiveDossier::EDITABLE_STATUSES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama kegiatan wajib diisi.',
            'nama.max' => 'Nama kegiatan maksimal 255 karakter.',
            'tahun.required' => 'Tahun kegiatan wajib diisi.',
            'tahun.integer' => 'Tahun kegiatan harus berupa angka.',
            'tahun.min' => 'Tahun kegiatan minimal 1900.',
            'tahun.max' => 'Tahun kegiatan maksimal 2100.',
            'keterangan.max' => 'Keterangan maksimal 2000 karakter.',
            'status.in' => 'Status awal kegiatan hanya boleh Draf atau Aktif.',
        ];
    }
}
