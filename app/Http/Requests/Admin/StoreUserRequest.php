<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Form Request untuk validasi penambahan pengguna.
 */
class StoreUserRequest extends FormRequest
{
    /**
     * Menentukan apakah pengguna diizinkan menjalankan request ini.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Mendapatkan aturan validasi untuk penambahan pengguna.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $allowedRoles = array_map(
            static fn (UserRole $r): string => $r->value,
            array_filter(
                UserRole::cases(),
                static fn (UserRole $r): bool => $r !== UserRole::ADMIN_ARSIP
                    || app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isEnabled()
            )
        );

        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => ['required', Rule::in($allowedRoles)],
            'opd_id' => 'nullable|required_if:role,opd,kpb|exists:opds,id',
            'sub_opd_id' => 'nullable|required_if:role,kpb|exists:sub_opds,id',
        ];
    }

    public function messages(): array
    {
        return [
            'role.in' => 'Peran yang dipilih tidak tersedia atau fitur Manajemen Arsip Bidang belum diaktifkan.',
        ];
    }
}
