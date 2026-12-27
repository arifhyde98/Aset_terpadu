<?php

namespace App\Http\Requests\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\Pemanfaatan\StatusPenguasaan;
use App\Enums\UserRole;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePemanfaatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    protected function prepareForValidation(): void
    {
        $user = auth()->user();

        if ($user && $user->role === UserRole::OPD) {
            $this->merge([
                'opd_id' => $user->opd_id,
                'status' => StatusPemanfaatan::DIUSULKAN->value,
                'status_penguasaan' => StatusPenguasaan::PENGGUNA_BARANG->value,
            ]);
        } elseif ($user && $user->role === UserRole::KPB) {
            $this->merge([
                'opd_id' => $user->opd_id,
                'sub_opd_id' => $user->sub_opd_id,
                'status' => StatusPemanfaatan::DIUSULKAN->value,
                'status_penguasaan' => StatusPenguasaan::PENGGUNA_BARANG->value,
            ]);
        }

        if ($this->input('bentuk_pemanfaatan') === BentukPemanfaatan::PINJAM_PAKAI->value) {
            $this->merge([
                'nilai_sewa_atau_kontribusi' => 0,
                'pola_pembayaran' => 'tanpa_imbalan',
                'persentase_bagi_hasil' => null,
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'opd_id' => ['required', 'integer', 'exists:opds,id'],
            'sub_opd_id' => ['nullable', 'integer', 'exists:sub_opds,id'],
            'status_penguasaan' => ['required', Rule::enum(StatusPenguasaan::class)],
            'bentuk_pemanfaatan' => ['required', Rule::enum(BentukPemanfaatan::class)],
            'mitra_id' => ['required', 'integer', 'exists:pemanfaatan_mitra,id'],
            'judul_peruntukan' => ['required', 'string', 'max:255'],
            'uraian_kegiatan' => ['nullable', 'string'],

            'nomor_laporan_penilaian' => ['nullable', 'string', 'max:150'],
            'tanggal_penilaian' => ['nullable', 'date'],
            'penilai_instansi' => ['nullable', 'string', 'max:200'],
            'nilai_wajar_penilaian' => ['nullable', 'numeric', 'min:0'],

            'nomor_sk_persetujuan' => ['nullable', 'string', 'max:150'],
            'tanggal_sk_persetujuan' => ['nullable', 'date'],
            'pejabat_pemberi_persetujuan' => ['nullable', 'string', 'max:150'],

            'nomor_perjanjian' => ['nullable', 'string', 'max:150'],
            'tanggal_perjanjian' => ['nullable', 'date'],
            'nomor_bast_serah' => ['nullable', 'string', 'max:150'],
            'tanggal_bast_serah' => ['nullable', 'date'],

            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'jangka_waktu_bulan' => ['nullable', 'integer', 'min:1'],

            'nilai_sewa_atau_kontribusi' => ['nullable', 'numeric', 'min:0'],
            'pola_pembayaran' => ['required', 'string', 'in:sekaligus,tahunan,bulanan,bagi_hasil,tanpa_imbalan'],
            'persentase_bagi_hasil' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'porsi_hasil_bangunan' => ['nullable', 'string', 'max:150'],

            'status' => ['required', Rule::enum(StatusPemanfaatan::class)],
            'keterangan' => ['nullable', 'string'],

            'objek' => ['required', 'array', 'min:1'],
            'objek.*.jenis_aset' => ['required', 'string', 'in:tanah,bangunan,kendaraan,lainnya'],
            'objek.*.aset_tanah_id' => ['nullable', 'integer'],
            'objek.*.aset_bangunan_id' => ['nullable', 'integer'],
            'objek.*.vehicle_id' => ['nullable', 'integer'],
            'objek.*.kode_aset_snapshot' => ['nullable', 'string', 'max:100'],
            'objek.*.nama_objek_snapshot' => ['nullable', 'string', 'max:255'],
            'objek.*.lokasi_snapshot' => ['nullable', 'string', 'max:255'],
            'objek.*.lingkup_pemanfaatan' => ['required', 'string', 'in:seluruhnya,sebagian'],
            'objek.*.luas_dimanfaatkan_m2' => ['nullable', 'numeric', 'min:0'],
            'objek.*.keterangan_objek' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $bentukVal = $this->input('bentuk_pemanfaatan');
            if (!$bentukVal || !BentukPemanfaatan::tryFrom($bentukVal)) {
                return;
            }

            $bentuk = BentukPemanfaatan::from($bentukVal);

            // Validasi batas jangka waktu sesuai Permendagri 19/2016 jo. 7/2024
            if ($this->filled('tanggal_mulai') && $this->filled('tanggal_selesai')) {
                $mulai = Carbon::parse($this->input('tanggal_mulai'));
                $selesai = Carbon::parse($this->input('tanggal_selesai'));
                $bulan = max(1, (int) round($mulai->diffInMonths($selesai, false)));
                $maxBulan = $bentuk->maxTahunAbsolut() * 12;

                if ($bulan > $maxBulan) {
                    $v->errors()->add(
                        'tanggal_selesai',
                        "Jangka waktu untuk {$bentuk->label()} maksimal {$bentuk->maxTahunAbsolut()} tahun ({$maxBulan} bulan) sesuai Permendagri 19/2016 jo. 7/2024."
                    );
                }
            }

            // Validasi BGS/BSG harus menyertakan objek Tanah (KIB A)
            if (in_array($bentuk, [BentukPemanfaatan::BGS, BentukPemanfaatan::BSG], true)) {
                $objeks = collect($this->input('objek', []));
                $hasTanah = $objeks->contains(fn ($o) => ($o['jenis_aset'] ?? null) === 'tanah');
                if (!$hasTanah) {
                    $v->errors()->add(
                        'objek',
                        "Sesuai Permendagri 19/2016 jo. 7/2024, pemanfaatan bentuk {$bentuk->shortLabel()} wajib menyertakan objek Tanah (KIB A)."
                    );
                }
            }
        });
    }
}
