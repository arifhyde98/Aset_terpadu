<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\ActivityLogService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Validasi parameter rute detail Riwayat Aktivitas Terpadu (GET /activities/{source}/{id}).
 */
class ActivityDetailRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === UserRole::SUPERADMIN;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'source' => $this->route('source'),
            'id' => $this->route('id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(ActivityLogService::ALLOWED_SOURCES)],
            'id' => ['required', 'regex:/^[1-9][0-9]*$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'source.required' => 'Sumber log aktivitas wajib diisi.',
            'source.string' => 'Sumber log aktivitas tidak valid.',
            'source.in' => 'Sumber log aktivitas tidak diizinkan.',
            'id.required' => 'ID aktivitas wajib diisi.',
            'id.regex' => 'ID aktivitas harus berupa bilangan bulat positif.',
        ];
    }

    /**
     * Selalu kembalikan respons JSON 422 yang aman tanpa membocorkan detail internal.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'message' => 'Permintaan detail aktivitas tidak valid.',
                'errors' => $validator->errors(),
            ], 422, [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ])
        );
    }

    public function source(): string
    {
        return (string) $this->validated('source');
    }

    public function recordId(): int
    {
        return (int) $this->validated('id');
    }
}
