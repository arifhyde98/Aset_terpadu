<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembaruan Templat Berkas Kegiatan (Paket A6.2).
 */
class UpdateArchiveDossierTemplateRequest extends FormRequest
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
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'items' => ['bail', 'required', 'array', 'min:1', 'max:50'],
            'items.*.expected_label' => ['bail', 'required', 'string', 'max:255'],
            'items.*.required' => ['nullable', 'boolean'],
            'items.*.sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'lock_version' => ['bail', 'required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama templat wajib diisi.',
            'nama.max' => 'Nama templat maksimal 255 karakter.',
            'deskripsi.max' => 'Deskripsi templat maksimal 2000 karakter.',
            'items.required' => 'Templat wajib memiliki minimal satu persyaratan dokumen.',
            'items.min' => 'Templat wajib memiliki minimal satu persyaratan dokumen.',
            'items.max' => 'Maksimal 50 persyaratan per templat.',
            'items.*.expected_label.required' => 'Nama persyaratan pada setiap baris wajib diisi.',
            'items.*.expected_label.max' => 'Nama persyaratan maksimal 255 karakter.',
            'items.*.sort_order.integer' => 'Urutan persyaratan harus berupa angka bulat.',
            'lock_version.required' => 'Versi data templat wajib disertakan.',
            'lock_version.integer' => 'Versi data templat wajib berupa bilangan bulat positif.',
            'lock_version.min' => 'Versi data templat wajib berupa bilangan bulat positif.',
        ];
    }
}
