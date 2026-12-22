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
