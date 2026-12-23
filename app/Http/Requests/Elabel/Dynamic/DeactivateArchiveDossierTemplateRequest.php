<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi penonaktifan Templat Berkas Kegiatan (Paket A6.2) dengan lock_version ketat.
 */
class DeactivateArchiveDossierTemplateRequest extends FormRequest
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
            'lock_version' => ['bail', 'required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lock_version.required' => 'Versi data templat wajib disertakan.',
            'lock_version.integer' => 'Versi data templat wajib berupa bilangan bulat positif.',
            'lock_version.min' => 'Versi data templat wajib berupa bilangan bulat positif.',
        ];
    }
}
