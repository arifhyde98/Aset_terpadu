<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Services\ActivityLogService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi parameter daftar dan pencarian Riwayat Aktivitas Terpadu.
 */
class ActivityIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check() && auth()->user()->role === UserRole::SUPERADMIN;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'module' => ['nullable', 'string', Rule::in(array_keys(ActivityLogService::MODULES))],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'module.string' => 'Parameter modul tidak valid.',
            'module.in' => 'Modul yang dipilih tidak dikenali.',
            'search.string' => 'Kata kunci pencarian harus berupa teks.',
            'search.max' => 'Kata kunci pencarian maksimal 200 karakter.',
            'page.integer' => 'Nomor halaman harus berupa angka bulat.',
            'page.min' => 'Nomor halaman minimal adalah 1.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'module' => 'modul',
            'search' => 'kata kunci pencarian',
            'page' => 'halaman',
        ];
    }

    public function selectedModule(): string
    {
        $module = $this->validated('module');
        return is_string($module) && $module !== '' ? $module : 'all';
    }

    public function searchTerm(): string
    {
        $search = $this->validated('search');
        return is_string($search) ? trim($search) : '';
    }

    public function currentPage(): int
    {
        $page = $this->validated('page');
        return $page !== null ? max(1, (int) $page) : 1;
    }
}
