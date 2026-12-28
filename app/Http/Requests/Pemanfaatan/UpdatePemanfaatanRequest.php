<?php

namespace App\Http\Requests\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\Pemanfaatan\StatusPenguasaan;
use App\Enums\UserRole;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\SubOpd;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdatePemanfaatanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        /** @var PemanfaatanBmd|null $pemanfaatan */
        $pemanfaatan = $this->route('pemanfaatan');

        // P1-02: OPD/KPB hanya boleh mengubah usulan pada tahap awal (draft / diusulkan)
        if ($pemanfaatan && in_array($user->role, [UserRole::OPD, UserRole::KPB], true)) {
            return $pemanfaatan->isEditableByTenant();
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $user = auth()->user();
        /** @var PemanfaatanBmd|null $pemanfaatan */
        $pemanfaatan = $this->route('pemanfaatan');

        if ($user && $user->role === UserRole::OPD) {
            $this->merge([
                'opd_id' => $user->opd_id,
                'status' => $pemanfaatan?->status?->value ?? StatusPemanfaatan::DIUSULKAN->value,
                'status_penguasaan' => StatusPenguasaan::PENGGUNA_BARANG->value,
            ]);
        } elseif ($user && $user->role === UserRole::KPB) {
            $this->merge([
                'opd_id' => $user->opd_id,
                'sub_opd_id' => $user->sub_opd_id,
                'status' => $pemanfaatan?->status?->value ?? StatusPemanfaatan::DIUSULKAN->value,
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
            'alasan_koreksi' => ['nullable', 'string', 'min:5', 'max:500'],
            'keterangan' => ['nullable', 'string'],

            'objek' => ['sometimes', 'array', 'min:1'],
            'objek.*.jenis_aset' => ['required_with:objek', 'string', 'in:tanah,bangunan,kendaraan,lainnya'],
            'objek.*.aset_tanah_id' => ['nullable', 'integer'],
            'objek.*.aset_bangunan_id' => ['nullable', 'integer'],
            'objek.*.vehicle_id' => ['nullable', 'integer'],
            'objek.*.kode_aset_snapshot' => ['nullable', 'string', 'max:100'],
            'objek.*.nama_objek_snapshot' => ['nullable', 'string', 'max:255'],
            'objek.*.lokasi_snapshot' => ['nullable', 'string', 'max:255'],
            'objek.*.lingkup_pemanfaatan' => ['required_with:objek', 'string', 'in:seluruhnya,sebagian'],
            'objek.*.luas_dimanfaatkan_m2' => ['nullable', 'numeric', 'min:0'],
            'objek.*.keterangan_objek' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            /** @var PemanfaatanBmd|null $pemanfaatan */
            $pemanfaatan = $this->route('pemanfaatan');

            // R5-01: Kontrak yang sudah dibatalkan (status atau cancelled_at) tidak dapat diubah atau diaktifkan kembali
            if ($pemanfaatan && $pemanfaatan->isCancelled()) {
                $v->errors()->add('status', 'Kontrak yang sudah dibatalkan tidak dapat diubah atau diaktifkan kembali.');

                return;
            }

            // R5-02: Status dibatalkan hanya boleh melalui aksi pembatalan resmi (pemanfaatan.cancel)
            if ($this->input('status') === StatusPemanfaatan::DIBATALKAN->value) {
                $v->errors()->add('status', 'Status Dibatalkan hanya dapat ditetapkan melalui aksi Pembatalan Kontrak resmi dengan alasan, pelaku, waktu, dan histori audit.');
            }

            // P1-02: Koreksi kontrak aktif oleh Admin/Superadmin wajib menyertakan alasan koreksi
            if ($pemanfaatan && $pemanfaatan->status === StatusPemanfaatan::AKTIF && !$this->filled('alasan_koreksi')) {
                $v->errors()->add('alasan_koreksi', 'Koreksi pada kontrak berstatus Aktif wajib menyertakan alasan koreksi untuk jejak audit.');
            }

            // P1-01: Pastikan sub_opd_id milik opd_id induk
            if ($this->filled('sub_opd_id') && Schema::hasTable('sub_opds')) {
                $validSub = SubOpd::where('id', $this->integer('sub_opd_id'))
                    ->where('opd_id', $this->integer('opd_id'))
                    ->exists();
                if (!$validSub) {
                    $v->errors()->add('sub_opd_id', 'Sub-OPD yang dipilih tidak termasuk dalam OPD induk yang dipilih.');
                }
            }

            // P1-03: Validasi objek sebelum mengganti daftar eksisting
            if ($this->has('objek')) {
                $objeks = collect($this->input('objek', []));
                $validCount = 0;
                foreach ($objeks as $idx => $obj) {
                    $jenis = $obj['jenis_aset'] ?? 'lainnya';
                    $hasMasterId = ($jenis === 'tanah' && !empty($obj['aset_tanah_id']))
                        || ($jenis === 'bangunan' && !empty($obj['aset_bangunan_id']))
                        || ($jenis === 'kendaraan' && !empty($obj['vehicle_id']));
                    $hasManualName = trim((string) ($obj['nama_objek_snapshot'] ?? '')) !== '';
                    if (!$hasMasterId && !$hasManualName) {
                        $v->errors()->add("objek.{$idx}.nama_objek_snapshot", 'Setiap baris objek wajib memilih aset master atau mengisi nama objek.');
                    } else {
                        $validCount++;
                    }
                }
                if ($validCount === 0) {
                    $v->errors()->add('objek', 'Minimal satu objek aset BMD yang valid wajib disertakan.');
                }
            } else {
                $objeks = $pemanfaatan ? $pemanfaatan->objek->map(fn ($o) => $o->toArray()) : collect();
            }

            $bentukVal = $this->input('bentuk_pemanfaatan');
            if (!$bentukVal || !BentukPemanfaatan::tryFrom($bentukVal)) {
                return;
            }

            $bentuk = BentukPemanfaatan::from($bentukVal);
            $statusVal = $this->input('status');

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
                    $v->errors()->add('nomor_perjanjian', 'Nomor perjanjian wajib diisi untuk status Aktif.');
                }
                if (!$this->filled('tanggal_perjanjian')) {
                    $v->errors()->add('tanggal_perjanjian', 'Tanggal perjanjian wajib diisi untuk status Aktif.');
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

            // P1-03 R2: Validasi ulang BGS/BSG wajib Tanah KIB A valid saat edit (status disetujui/aktif wajib aset_tanah_id)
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

            // P1-06: Cek batas durasi kalender eksak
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
        });
    }
}
