<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Services\Elabel\Dynamic\ArchiveStorageService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateArchiveStorageSettingRequest extends FormRequest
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
        $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);

        return [
            'capacity_default' => ['required', 'integer', 'min:1', 'max:5000'],
            'label_format' => ['required', 'string', Rule::in(ArchiveStorageService::ALLOWED_LABEL_FORMATS)],
            'max_upload_bytes' => ['required', 'integer', 'min:1024', 'max:'.$systemMax],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'capacity_default.required' => 'Kapasitas bawaan box wajib diisi.',
            'capacity_default.min' => 'Kapasitas bawaan box minimal 1.',
            'label_format.in' => 'Format label yang dipilih tidak valid.',
            'max_upload_bytes.max' => 'Batas ukuran unggahan tidak boleh melebihi batas sistem.',
        ];
    }
}
