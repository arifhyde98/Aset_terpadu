<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadArchiveVersionRequest extends FormRequest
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
        return [
            'file' => ['required', 'file'],
            'kind' => ['sometimes', 'string', Rule::in(['primary', 'attachment'])],
            'logical_key' => ['sometimes', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'quick_scan' => ['sometimes', 'boolean'],
            'return_q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'return_type_id' => ['sometimes', 'nullable', 'integer'],
            'return_tahun' => ['sometimes', 'nullable', 'integer'],
            'return_medium' => ['sometimes', 'nullable', 'string', 'max:32'],
            'return_access_level' => ['sometimes', 'nullable', 'string', 'max:32'],
            'return_digital' => ['sometimes', 'nullable', 'string', 'max:32'],
            'return_page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Berkas unggahan wajib dipilih.',
            'logical_key.regex' => 'Kunci logis berkas hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).',
        ];
    }
}
