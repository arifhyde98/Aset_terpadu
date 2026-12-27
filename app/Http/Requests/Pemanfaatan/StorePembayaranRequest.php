<?php

namespace App\Http\Requests\Pemanfaatan;

use App\Models\Pemanfaatan\PemanfaatanPembayaran;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'pemanfaatan_id' => ['required', 'integer', 'exists:pemanfaatan_bmd,id'],
            'jenis_setoran' => ['required', 'string', Rule::in(array_keys(PemanfaatanPembayaran::JENIS_SETORAN))],
            'periode_tahun' => ['required', 'integer', 'min:2000', 'max:2100'],
            'keterangan_periode' => ['nullable', 'string', 'max:100'],
            'tanggal_jatuh_tempo' => ['nullable', 'date'],
            'nominal_tagihan' => ['required', 'numeric', 'min:0'],
            'tanggal_bayar' => ['nullable', 'date'],
            'nominal_terbayar' => ['nullable', 'numeric', 'min:0'],
            'nomor_sts_ntpd' => ['nullable', 'string', 'max:150'],
            // P1-04: Status bayar tidak lagi dipercayakan ke input klien; dihitung otomatis & hanya lunas setelah verifikasi
            'file_bukti' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'keterangan' => ['nullable', 'string'],
        ];
    }
}
