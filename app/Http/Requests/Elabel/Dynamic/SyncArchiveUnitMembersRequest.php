<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Illuminate\Foundation\Http\FormRequest;

class SyncArchiveUnitMembersRequest extends FormRequest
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
            'user_ids' => ['present', 'array'],
            'user_ids.*' => ['integer', 'distinct', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_ids.present' => 'Daftar anggota unit wajib dikirimkan.',
            'user_ids.array' => 'Format daftar anggota unit tidak valid.',
            'user_ids.*.exists' => 'Salah satu pengguna yang dipilih tidak ditemukan.',
        ];
    }
}
