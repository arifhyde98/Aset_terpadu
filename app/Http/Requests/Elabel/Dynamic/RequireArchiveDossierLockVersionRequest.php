<?php

namespace App\Http\Requests\Elabel\Dynamic;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi wajib lock_version berupa bilangan bulat positif ketat
 * untuk aksi mutasi Berkas Kegiatan (lepas tautan, hapus slot kosong, tutup berkas).
 */
class RequireArchiveDossierLockVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Pemeriksaan tunggal apakah nilai merupakan bilangan bulat positif yang sah
     * (menolak null, kosong, boolean, array, objek, pecahan, nol/negatif, dan string nonnumerik).
     */
    public static function isValidPositiveInteger(mixed $value): bool
    {
        if (is_bool($value) || is_array($value) || is_object($value)) {
            return false;
        }

        if (is_int($value)) {
            return $value >= 1;
        }

        return is_string($value) && preg_match('/^[1-9][0-9]*$/', $value) === 1;
    }

    /**
     * Aturan validasi lock_version ketat yang menolak null, kosong, array, pecahan, dan nonnumerik.
     *
     * @return array<int, mixed>
     */
    public static function lockVersionRules(): array
    {
        return [
            'bail',
            'required',
            static function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::isValidPositiveInteger($value)) {
                    $fail('Versi data berkas kegiatan harus berupa bilangan bulat positif.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lock_version' => self::lockVersionRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lock_version.required' => 'Versi data berkas kegiatan wajib disertakan.',
        ];
    }
}
