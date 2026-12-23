<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi penautan dokumen archive_items ke persyaratan Berkas Kegiatan (A6.1).
 */
class LinkArchiveDossierItemRequest extends FormRequest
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
            'archive_item_id' => ['bail', 'required', 'integer', 'min:1'],
            'lock_version' => RequireArchiveDossierLockVersionRequest::lockVersionRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archive_item_id.required' => 'Pilih dokumen yang akan ditautkan.',
            'archive_item_id.integer' => 'Identitas dokumen tidak valid.',
            'lock_version.required' => 'Versi data berkas kegiatan wajib disertakan.',
        ];
    }
}
