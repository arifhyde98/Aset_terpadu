<?php

namespace App\Http\Requests\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\Pemanfaatan\StatusPenguasaan;
use App\Enums\UserRole;
use App\Models\SubOpd;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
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
            'sub_opd_id' => ['nullable', 'integer'],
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
            // P1-01: Pastikan sub_opd_id milik opd_id induk
            if ($this->filled('sub_opd_id') && Schema::hasTable('sub_opds')) {
                $validSub = SubOpd::where('id', $this->integer('sub_opd_id'))
                    ->where('opd_id', $this->integer('opd_id'))
                    ->exists();
                if (!$validSub) {
                    $v->errors()->add('sub_opd_id', 'Sub-OPD yang dipilih tidak termasuk dalam OPD induk yang dipilih.');
                }
            }

            // P1-03: Pastikan setiap baris objek memiliki aset master atau nama objek yang tidak kosong
            $objeks = collect($this->input('objek', []));
            $validObjekCount = 0;
            foreach ($objeks as $idx => $obj) {
                $jenis = $obj['jenis_aset'] ?? 'lainnya';
                $hasMasterId = ($jenis === 'tanah' && !empty($obj['aset_tanah_id']))
                    || ($jenis === 'bangunan' && !empty($obj['aset_bangunan_id']))
                    || ($jenis === 'kendaraan' && !empty($obj['vehicle_id']));
                $hasManualName = trim((string) ($obj['nama_objek_snapshot'] ?? '')) !== '';

                if (!$hasMasterId && !$hasManualName) {
                    $v->errors()->add("objek.{$idx}.nama_objek_snapshot", 'Setiap baris objek wajib memilih aset master atau mengisi nama objek.');
                } else {
                    $validObjekCount++;
                }
            }

            if ($validObjekCount === 0) {
                $v->errors()->add('objek', 'Minimal satu objek aset BMD yang valid wajib diisi.');
            }

            $bentukVal = $this->input('bentuk_pemanfaatan');
            if (!$bentukVal || !BentukPemanfaatan::tryFrom($bentukVal)) {
                return;
            }

            $bentuk = BentukPemanfaatan::from($bentukVal);
            $statusVal = $this->input('status');

            // R5-02: Status dibatalkan tidak boleh ditetapkan melalui CRUD tambah biasa
            if ($statusVal === StatusPemanfaatan::DIBATALKAN->value) {
                $v->errors()->add('status', 'Status Dibatalkan hanya dapat ditetapkan melalui aksi Pembatalan Kontrak resmi dengan alasan, pelaku, waktu, dan histori audit.');
            }

            // P1-03: Syarat kelengkapan bukti untuk status disetujui / aktif
            if (in_array($statusVal, [StatusPemanfaatan::DISETUJUI->value, StatusPemanfaatan::AKTIF->value], true)) {
                if (!$this->filled('tanggal_mulai')) {
                    $v->errors()->add('tanggal_mulai', 'Tanggal mulai wajib diisi untuk status Disetujui/Aktif.');
                }
                if (!$this->filled('tanggal_selesai')) {
                    $v->errors()->add('tanggal_selesai', 'Tanggal selesai wajib diisi untuk status Disetujui/Aktif.');
                }
            }

            if ($statusVal === StatusPemanfaatan::AKTIF->value) {
                if (!$this->filled('nomor_perjanjian')) {
                    $v->errors()->add('nomor_perjanjian', 'Nomor perjanjian wajib diisi untuk mengaktifkan kontrak Pemanfaatan BMD.');
                }
                if (!$this->filled('tanggal_perjanjian')) {
                    $v->errors()->add('tanggal_perjanjian', 'Tanggal perjanjian wajib diisi untuk mengaktifkan kontrak Pemanfaatan BMD.');
                }
            }

            // R3-03: Pada status Disetujui/Aktif, pemanfaatan sebagian tanah/bangunan wajib mengisi luas eksplisit positif (> 0)
            if (in_array($statusVal, [StatusPemanfaatan::DISETUJUI->value, StatusPemanfaatan::AKTIF->value], true)) {
                foreach ($objeks as $idx => $obj) {
                    $jenis = $obj['jenis_aset'] ?? 'lainnya';
                    $lingkup = $obj['lingkup_pemanfaatan'] ?? 'seluruhnya';
                    if (in_array($jenis, ['tanah', 'bangunan'], true) && $lingkup === 'sebagian') {
                        $rawLuas = $obj['luas_dimanfaatkan_m2'] ?? null;
                        if ($rawLuas === null || $rawLuas === '' || !is_numeric($rawLuas) || (float) $rawLuas <= 0) {
                            $v->errors()->add(
                                'objek',
                                'Pemanfaatan sebagian pada objek tanah/bangunan wajib mengisi luas dimanfaatkan secara eksplisit (> 0 m²).'
                            );
                            $v->errors()->add(
                                "objek.{$idx}.luas_dimanfaatkan_m2",
                                'Luas dimanfaatkan wajib diisi secara eksplisit dan lebih besar dari 0 m².'
                            );
                        }
                    }
                }
            }

            // P1-06: Cek batas durasi kalender eksak (tanpa pembulatan bulan)
            if ($this->filled('tanggal_mulai') && $this->filled('tanggal_selesai')) {
                $mulai = Carbon::parse($this->input('tanggal_mulai'));
                $selesai = Carbon::parse($this->input('tanggal_selesai'));
                $maxTahun = $bentuk->maxTahunAbsolut();
                $batasMaks = $mulai->copy()->addYearsNoOverflow($maxTahun);

                if ($selesai->gt($batasMaks)) {
                    $v->errors()->add(
                        'tanggal_selesai',
                        "Jangka waktu untuk {$bentuk->label()} maksimal {$maxTahun} tahun kalender (maksimal {$batasMaks->format('d/m/Y')}) sesuai Permendagri 19/2016 jo. 7/2024."
                    );
                }
            }

            // P1-03 R2: BGS/BSG wajib menyertakan objek Tanah (KIB A); pada status disetujui/aktif wajib tautan aset_tanah_id valid
            if (in_array($bentuk, [BentukPemanfaatan::BGS, BentukPemanfaatan::BSG], true)) {
                $requiresMasterKibA = in_array($statusVal, [StatusPemanfaatan::DISETUJUI->value, StatusPemanfaatan::AKTIF->value], true);

                $hasValidTanah = $objeks->contains(function ($o) use ($requiresMasterKibA) {
                    if (($o['jenis_aset'] ?? null) !== 'tanah') {
                        return false;
                    }
                    if ($requiresMasterKibA) {
                        return !empty($o['aset_tanah_id']);
                    }
                    return !empty($o['aset_tanah_id']) || trim((string) ($o['nama_objek_snapshot'] ?? '')) !== '';
                });

                if (!$hasValidTanah) {
                    $v->errors()->add(
                        'objek',
                        $requiresMasterKibA
                            ? "Sesuai Permendagri 19/2016 jo. 7/2024, aktivasi/persetujuan {$bentuk->shortLabel()} wajib menautkan referensi Tanah KIB A yang valid (bukan nama manual)."
                            : "Sesuai Permendagri 19/2016 jo. 7/2024, pemanfaatan bentuk {$bentuk->shortLabel()} wajib menyertakan objek Tanah (KIB A) yang valid."
                    );
                }
            }
        });
    }
}
