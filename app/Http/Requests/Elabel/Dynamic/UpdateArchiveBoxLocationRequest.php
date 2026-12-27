<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateArchiveBoxLocationRequest extends FormRequest
{
    protected $errorBag = 'boxLocation';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $mode = $this->input('placement_mode');
        if ($mode === null || $mode === '') {
            $mode = 'rack';
        }

        $normalizeNullableInt = static function (mixed $value): mixed {
            if ($value === '' || $value === null) {
                return null;
            }

            return $value;
        };

        $merged = [
            'placement_mode' => (string) $mode,
            'room_id' => $normalizeNullableInt($this->input('room_id')),
            'rack_id' => $normalizeNullableInt($this->input('rack_id')),
            'shelf_no' => $normalizeNullableInt($this->input('shelf_no')),
        ];

        if ($this->exists('expected_rack_id')) {
            $merged['expected_rack_id'] = $normalizeNullableInt($this->input('expected_rack_id'));
        }
        if ($this->exists('expected_shelf_no')) {
            $merged['expected_shelf_no'] = $normalizeNullableInt($this->input('expected_shelf_no'));
        }
        if ($this->exists('expected_lokasi_rak')) {
            $merged['expected_lokasi_rak'] = $this->input('expected_lokasi_rak') === '' ? null : $this->input('expected_lokasi_rak');
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isDetach = $this->input('placement_mode') === 'detach';

        $hasToken = $this->filled('expected_location_token');

        return [
            'placement_mode' => ['required', 'string', Rule::in(['rack', 'detach'])],
            'room_id' => $isDetach ? ['nullable', 'integer'] : ['nullable', 'integer', 'exists:archive_rooms,id'],
            'rack_id' => $isDetach ? ['nullable', 'integer'] : ['required', 'integer', 'exists:archive_racks,id'],
            'shelf_no' => $isDetach ? ['nullable', 'integer'] : ['required', 'integer', 'min:1', 'max:20'],
            'confirm_detach' => $isDetach ? ['accepted'] : ['nullable'],
            'expected_location_token' => ['nullable', 'string', 'max:128'],
            'expected_rack_id' => $hasToken ? ['nullable', 'integer'] : ['present', 'nullable', 'integer'],
            'expected_shelf_no' => $hasToken ? ['nullable', 'integer'] : ['present', 'nullable', 'integer'],
            'expected_lokasi_rak' => $hasToken ? ['nullable', 'string', 'max:255'] : ['present', 'nullable', 'string', 'max:255'],

            // Tolak manipulasi field identitas/kapasitas box selain lokasi
            'unit_id' => ['prohibited'],
            'archive_type_id' => ['prohibited'],
            'nomor_box' => ['prohibited'],
            'barcode_code' => ['prohibited'],
            'kapasitas_maksimal' => ['prohibited'],
            'tahun' => ['prohibited'],
            'active' => ['prohibited'],
            'keterangan' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'placement_mode.required' => 'Mode penempatan lokasi box wajib dipilih.',
            'placement_mode.in' => 'Mode penempatan lokasi box tidak valid.',
            'room_id.exists' => 'Ruangan yang dipilih tidak ditemukan.',
            'rack_id.required' => 'Pilih rak / loker tujuan, atau pilih opsi Tanpa rak secara eksplisit.',
            'rack_id.exists' => 'Rak yang dipilih tidak ditemukan.',
            'shelf_no.required' => 'Tingkat rak wajib dipilih secara eksplisit.',
            'shelf_no.integer' => 'Tingkat rak harus berupa angka.',
            'shelf_no.min' => 'Tingkat rak minimal 1.',
            'shelf_no.max' => 'Tingkat rak melebihi batas maksimum sistem.',
            'confirm_detach.accepted' => 'Konfirmasi pelepasan penempatan rak wajib dicentang sebelum menyimpan.',
            'expected_rack_id.present' => 'Snapshot lokasi sebelumnya tidak lengkap. Muat ulang halaman Daftar Box.',
            'expected_shelf_no.present' => 'Snapshot tingkat sebelumnya tidak lengkap. Muat ulang halaman Daftar Box.',
            'expected_lokasi_rak.present' => 'Snapshot keterangan lokasi sebelumnya tidak lengkap. Muat ulang halaman Daftar Box.',
        ];
    }

    protected function failedValidation(Validator $validator): void
    {
        $boxParam = $this->route('box');
        $boxId = $boxParam instanceof ArchiveBox ? (int) $boxParam->id : (int) $boxParam;

        if ($boxId > 0 && ! $this->expectsJson() && $this->hasSession()) {
            $this->session()->flash('location_edit_box_id', $boxId);
        }

        parent::failedValidation($validator);
    }
}
