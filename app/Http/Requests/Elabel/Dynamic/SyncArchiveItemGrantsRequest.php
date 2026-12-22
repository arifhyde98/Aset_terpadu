<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncArchiveItemGrantsRequest extends FormRequest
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
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'abilities' => ['present', 'array'],
            'abilities.*' => ['string', Rule::in(ArchiveItemGrant::ABILITIES)],
            'expires_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pengguna penerima izin wajib dipilih.',
            'abilities.present' => 'Daftar kemampuan izin wajib dikirimkan.',
        ];
    }
}
