<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveDossier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi pembaruan Berkas Kegiatan (A6.1).
 */
class UpdateArchiveDossierRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(ArchiveDossier::EDITABLE_STATUSES)],
            'lock_version' => RequireArchiveDossierLockVersionRequest::lockVersionRules(),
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
            'status.required' => 'Status kegiatan wajib dipilih.',
            'status.in' => 'Perubahan status melalui formulir edit hanya mendukung Draf atau Aktif. Gunakan aksi Tutup Kegiatan untuk mengunci berkas.',
            'lock_version.required' => 'Versi data berkas kegiatan wajib disertakan.',
        ];
    }
}
