<?php

namespace App\Services\Elabel\Dynamic;

/**
 * Pembaca terpusat konfigurasi sakelar fitur dan unit pilot Arsip Bidang.
 *
 * Seluruh pemeriksaan fitur wajib membaca melalui kelas ini (via config)
 * agar aman saat konfigurasi di-cache dan terpisah dari pemeriksaan izin role.
 */
class ArchiveFeatureFlag
{
    /**
     * Apakah fitur Manajemen Arsip Bidang diaktifkan secara global.
     */
    public function isEnabled(): bool
    {
        return (bool) config('archives.enabled', false);
    }

    /**
     * Daftar ID unit pengelola arsip yang termasuk dalam pilot aktif.
     *
     * @return array<int, int>
     */
    public function pilotUnitIds(): array
    {
        $raw = config('archives.pilot_unit_ids', []);

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) trim((string) $id), $raw),
            static fn (int $id): bool => $id > 0
        )));
    }

    /**
     * Apakah fitur aktif untuk unit pengelola tertentu.
     * Daftar pilot kosong menutup akses baru sesuai aturan aktivasi per unit.
     */
    public function isUnitEnabled(?int $unitId): bool
    {
        if (! $this->isEnabled() || $unitId === null || $unitId <= 0) {
            return false;
        }

        $pilotUnits = $this->pilotUnitIds();
        if (empty($pilotUnits)) {
            return false;
        }

        return in_array($unitId, $pilotUnits, true);
    }

    /**
     * Apakah fitur aktif dan memiliki minimal satu unit pilot terdaftar.
     */
    public function hasActivePilot(): bool
    {
        return $this->isEnabled() && ! empty($this->pilotUnitIds());
    }

    /**
     * Apakah sub-fitur Berkas Kegiatan (A6.1) diaktifkan secara global.
     * Independen dari pilot A0-A5 dan secara bawaan nonaktif.
     */
    public function isDossierEnabled(): bool
    {
        return $this->isEnabled() && (bool) config('archives.features.dossier', false);
    }

    /**
     * Apakah sub-fitur Berkas Kegiatan (A6.1) aktif untuk unit pengelola tertentu.
     */
    public function isDossierUnitEnabled(?int $unitId): bool
    {
        return $this->isDossierEnabled() && $this->isUnitEnabled($unitId);
    }

    /**
     * Apakah sub-fitur Templat Berkas Kegiatan (A6.2) diaktifkan secara global.
     * Memerlukan A6.1 aktif dan secara bawaan nonaktif.
     */
    public function isDossierTemplateEnabled(): bool
    {
        return $this->isDossierEnabled() && (bool) config('archives.features.dossier_template', false);
    }

    /**
     * Apakah sub-fitur Templat Berkas Kegiatan (A6.2) aktif untuk unit pengelola tertentu.
     */
    public function isDossierTemplateUnitEnabled(?int $unitId): bool
    {
        return $this->isDossierTemplateEnabled() && $this->isUnitEnabled($unitId);
    }

    /**
     * Apakah sub-fitur Stock Opname (A6.3) diaktifkan secara global.
     * Independen dari Berkas Kegiatan dan secara bawaan nonaktif.
     */
    public function isInventoryEnabled(): bool
    {
        return $this->isEnabled() && (bool) config('archives.features.inventory', false);
    }

    /**
     * Apakah sub-fitur Stock Opname (A6.3) aktif untuk unit pengelola tertentu.
     */
    public function isInventoryUnitEnabled(?int $unitId): bool
    {
        return $this->isInventoryEnabled() && $this->isUnitEnabled($unitId);
    }

    /**
     * Apakah sub-fitur Batch & Impor Massal (A7.1) diaktifkan secara global.
     * Independen dari Berkas Kegiatan & Stock Opname dan secara bawaan nonaktif.
     */
    public function isBatchEnabled(): bool
    {
        return $this->isEnabled() && (bool) config('archives.features.batch', false);
    }

    /**
     * Apakah sub-fitur Batch & Impor Massal (A7.1) aktif untuk unit pengelola tertentu.
     */
    public function isBatchUnitEnabled(?int $unitId): bool
    {
        return $this->isBatchEnabled() && $this->isUnitEnabled($unitId);
    }

    /**
     * Apakah sub-fitur Laporan Terpadu (A7.3) diaktifkan secara global.
     */
    public function isReportsEnabled(): bool
    {
        return $this->isEnabled() && (bool) config('archives.features.reports', false);
    }

    /**
     * Apakah sub-fitur Laporan Terpadu (A7.3) aktif untuk unit pengelola tertentu.
     */
    public function isReportsUnitEnabled(?int $unitId): bool
    {
        return $this->isReportsEnabled() && $this->isUnitEnabled($unitId);
    }

    /**
     * Apakah sub-fitur Retensi & Tinjauan Penyusutan JRA (A8) diaktifkan secara global.
     */
    public function isRetentionEnabled(): bool
    {
        return $this->isEnabled() && (bool) config('archives.features.retention', false);
    }

    /**
     * Apakah sub-fitur Retensi & Tinjauan Penyusutan JRA (A8) aktif untuk unit pengelola tertentu.
     */
    public function isRetentionUnitEnabled(?int $unitId): bool
    {
        return $this->isRetentionEnabled() && $this->isUnitEnabled($unitId);
    }
}
