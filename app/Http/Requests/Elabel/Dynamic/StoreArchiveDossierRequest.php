<?php

namespace App\Http\Requests\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveDossier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi penambahan Berkas Kegiatan (A6.1 & A6.2).
 */
class StoreArchiveDossierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('creation_mode') && is_string($this->input('creation_mode')) && trim($this->input('creation_mode')) === '') {
            $merge['creation_mode'] = null;
        }
        if ($this->has('template_id') && is_string($this->input('template_id')) && trim($this->input('template_id')) === '') {
            $merge['template_id'] = null;
        }
        if ($this->has('template_lock_version') && is_string($this->input('template_lock_version')) && trim($this->input('template_lock_version')) === '') {
            $merge['template_lock_version'] = null;
        }

        if (! empty($merge)) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'nama' => ['bail', 'required', 'string', 'max:255'],
            'tahun' => ['bail', 'required', 'integer', 'min:1900', 'max:2100'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'responsible_user_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(ArchiveDossier::EDITABLE_STATUSES)],
            'creation_mode' => ['nullable', 'string', Rule::in(['manual', 'template'])],
            'template_id' => ['nullable', 'integer', 'min:1', 'required_if:creation_mode,template'],
            'template_lock_version' => ['nullable', 'integer', 'min:1', 'required_if:creation_mode,template'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $mode = $this->input('creation_mode');
            $isTemplateMode = $mode === 'template';

            if (! $isTemplateMode) {
                if ($this->input('template_id') !== null) {
                    $v->errors()->add('template_id', 'Mode pembuatan manual tidak boleh menyertakan templat.');
                }
                if ($this->input('template_lock_version') !== null) {
                    $v->errors()->add('template_lock_version', 'Mode pembuatan manual tidak boleh menyertakan versi templat.');
                }
            } else {
                $rawVer = $this->input('template_lock_version');
                $isValidPosInt = (is_int($rawVer) && $rawVer >= 1)
                    || (is_string($rawVer) && preg_match('/^[1-9][0-9]*$/', $rawVer) === 1);
                if (! $isValidPosInt && ! $v->errors()->has('template_lock_version')) {
                    $v->errors()->add('template_lock_version', 'Versi pratinjau templat wajib berupa bilangan bulat positif.');
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama.required' => 'Nama kegiatan wajib diisi.',
            'nama.max' => 'Nama kegiatan maksimal 255 karakter.',
            'tahun.required' => 'Tahun kegiatan wajib diisi.',
            'tahun.integer' => 'Tahun kegiatan harus berupa angka.',
            'tahun.min' => 'Tahun kegiatan minimal 1900.',
            'tahun.max' => 'Tahun kegiatan maksimal 2100.',
            'keterangan.max' => 'Keterangan maksimal 2000 karakter.',
            'status.in' => 'Status awal kegiatan hanya boleh Draf atau Aktif.',
            'creation_mode.in' => 'Mode pembuatan berkas hanya boleh manual atau template.',
            'template_id.required_if' => 'Pilih templat berkas kegiatan yang akan digunakan.',
            'template_id.integer' => 'Templat berkas kegiatan tidak valid.',
            'template_lock_version.required_if' => 'Versi pratinjau templat wajib disertakan. Pilih ulang templat untuk memuat pratinjau terbaru.',
            'template_lock_version.integer' => 'Versi pratinjau templat wajib berupa bilangan bulat positif.',
            'template_lock_version.min' => 'Versi pratinjau templat wajib berupa bilangan bulat positif.',
        ];
    }
}
