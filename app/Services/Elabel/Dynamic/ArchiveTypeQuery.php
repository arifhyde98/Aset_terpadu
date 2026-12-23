<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Query terpusat untuk mengambil daftar jenis arsip dinamis aktif bagi navigasi.
 *
 * Menggunakan cache terversi (tanpa Cache::flush global) dengan pemisahan
 * cakupan unit dan fallback aman ke daftar kosong saat terjadi kegagalan.
 */
class ArchiveTypeQuery
{
    private const VERSION_KEY = 'sidebar_dynamic_archive_version';

    /**
     * Ambil jenis arsip dinamis aktif yang diizinkan untuk ditampilkan pada navigasi.
     */
    public function activeForNavigation(?User $user = null, ?int $unitId = null): Collection
    {
        if (! $user) {
            return collect();
        }

        $allowed = in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)
            || ($user->role === UserRole::ADMIN_ARSIP && app(ArchiveFeatureFlag::class)->isEnabled());

        if (! $allowed) {
            return collect();
        }

        if ($user->role === UserRole::ADMIN_ARSIP && ($unitId === null || $unitId <= 0)) {
            return collect();
        }

        $scope = $unitId !== null && $unitId > 0 ? "unit_{$unitId}" : 'global';

        try {
            $version = Cache::get(self::VERSION_KEY, 1);
            $cacheKey = "archive:{$scope}:types:v{$version}";

            return Cache::remember($cacheKey, 3600, function () use ($unitId): Collection {
                return $this->fetchActiveTypes($unitId);
            });
        } catch (\Throwable $cacheException) {
            Log::warning('Gagal membaca cache kategori arsip dinamis, mencoba query langsung.', [
                'scope' => $scope,
                'error' => $cacheException->getMessage(),
            ]);

            try {
                return $this->fetchActiveTypes($unitId);
            } catch (\Throwable $queryException) {
                Log::warning('Gagal memuat kategori arsip dinamis untuk navigasi; menampilkan menu statis saja.', [
                    'scope' => $scope,
                    'error' => $queryException->getMessage(),
                ]);

                return collect();
            }
        }
    }

    /**
     * Invalidate cache daftar jenis arsip secara terarah via increment versi.
     */
    public function invalidateCache(): void
    {
        try {
            if (Cache::has(self::VERSION_KEY)) {
                Cache::increment(self::VERSION_KEY);
            } else {
                Cache::forever(self::VERSION_KEY, 2);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal memperbarui versi cache kategori arsip dinamis.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Query langsung jenis arsip aktif terurut berdasarkan nama.
     */
    protected function fetchActiveTypes(?int $unitId = null): Collection
    {
        $hasUnitColumn = \Illuminate\Support\Facades\Schema::hasColumn('archive_types', 'unit_id');
        $query = ArchiveType::active()->orderBy('nama', 'asc');

        if ($unitId !== null && $unitId > 0) {
            if (! $hasUnitColumn) {
                return collect();
            }
            $query->where('unit_id', $unitId);
        } elseif ($hasUnitColumn) {
            // Mode global lama: kecualikan jenis arsip yang sudah dialihkan ke unit pilot
            $query->whereNull('unit_id');
        }

        $columns = ['id', 'kode', 'nama', 'icon', 'warna_badge', 'is_active'];
        if ($hasUnitColumn) {
            $columns[] = 'unit_id';
        }

        return $query->get($columns);
    }
}
