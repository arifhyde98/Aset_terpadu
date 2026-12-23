<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembaruan persyaratan dokumen pada Berkas Kegiatan (A6.1).
 */
class UpdateArchiveDossierEntryRequest extends FormRequest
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
            'expected_label' => ['bail', 'required', 'string', 'max:255'],
            'required' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'lock_version' => RequireArchiveDossierLockVersionRequest::lockVersionRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expected_label.required' => 'Nama persyaratan dokumen wajib diisi.',
            'expected_label.max' => 'Nama persyaratan dokumen maksimal 255 karakter.',
            'required.required' => 'Sifat persyaratan (Wajib / Opsional) harus ditentukan.',
            'lock_version.required' => 'Versi data berkas kegiatan wajib disertakan.',
        ];
    }
}
