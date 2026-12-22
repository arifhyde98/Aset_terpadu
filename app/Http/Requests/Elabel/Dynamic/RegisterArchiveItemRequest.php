<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterArchiveItemRequest extends FormRequest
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
            'archive_type_id' => ['required', 'integer', 'exists:archive_types,id'],
            'medium' => ['required', 'string', Rule::in(ArchiveItem::MEDIUMS)],
            'access_level' => ['sometimes', 'string', Rule::in(ArchiveItem::ACCESS_LEVELS)],
            'archive_box_id' => ['nullable', 'integer', 'exists:archive_boxes,id'],
            'folder_id' => ['nullable', 'integer', 'exists:archive_folders,id'],
            'opd_id' => ['nullable', 'integer', 'exists:opds,id'],
            'nomor_dokumen' => ['required', 'string', 'max:150'],
            'nama_dokumen' => ['required', 'string', 'max:255'],
            'tahun_dokumen' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'metadata' => ['nullable', 'array'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'file' => ['nullable', 'file'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archive_type_id.required' => 'Jenis arsip wajib dipilih.',
            'medium.required' => 'Bentuk dokumen wajib dipilih.',
            'medium.in' => 'Bentuk dokumen harus fisik, elektronik, atau keduanya.',
            'nomor_dokumen.required' => 'Nomor dokumen wajib diisi.',
            'nama_dokumen.required' => 'Nama dokumen wajib diisi.',
        ];
    }
}
