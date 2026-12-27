<?php

namespace App\Http\Requests\Pemanfaatan;

use App\Enums\UserRole;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMitraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && in_array(auth()->user()->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true);
    }

    public function rules(): array
    {
        return [
            'jenis_mitra' => ['required', 'string', Rule::in(array_keys(PemanfaatanMitra::JENIS_MITRA))],
            'nama_mitra' => ['required', 'string', 'max:255'],
            'npwp_nik' => ['nullable', 'string', 'max:50'],
            'nomor_akta_izin' => ['nullable', 'string', 'max:150'],
            'alamat' => ['nullable', 'string'],
            'nama_penanggung_jawab' => ['nullable', 'string', 'max:150'],
            'jabatan_pj' => ['nullable', 'string', 'max:150'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'aktif' => ['nullable', 'boolean'],
        ];
    }
}
