<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Query katalog dokumen Arsip Bidang yang selalu mematuhi batas unit
 * dan aturan visibilitas dokumen sensitif (terbatas/rahasia/sangat rahasia).
 */
class ArchiveCatalogQuery
{
    /**
     * Terapkan penyaringan batas unit dan visibilitas dokumen sensitif pada Builder ArchiveItem.
     */
    public function applyVisibilityScope(Builder $query, User $user, ArchiveUnit $unit): Builder
    {
        return $query
            ->where('unit_id', $unit->id)
            ->where(function (Builder $q) use ($user): void {
                $q->where('access_level', 'internal')
                    ->orWhereHas('activeGrants', static function (Builder $g) use ($user): void {
                        $g->where('user_id', $user->id)
                            ->where('ability', 'view_metadata');
                    });
            });
    }

    /**
     * Kueri dasar dokumen yang sah dilihat oleh pengguna pada unit aktif.
     */
    public function visibleTo(User $user, ArchiveUnit $unit): Builder
    {
        return $this->applyVisibilityScope(ArchiveItem::query(), $user, $unit);
    }

    /**
     * Terapkan filter pencarian katalog (Menu 04) dan filter belum digitalisasi (Menu 24).
     *
     * @param  array<string, mixed>  $filters
     */
    public function filtered(User $user, ArchiveUnit $unit, array $filters = []): Builder
    {
        $query = $this->visibleTo($user, $unit);

        if (! empty($filters['type_id'])) {
            $query->where('archive_type_id', (int) $filters['type_id']);
        }

        if (! empty($filters['tahun'])) {
            $query->where('tahun_dokumen', (int) $filters['tahun']);
        }

        if (! empty($filters['medium']) && in_array($filters['medium'], ArchiveItem::MEDIUMS, true)) {
            $query->where('medium', $filters['medium']);
        }

        if (! empty($filters['access_level']) && in_array($filters['access_level'], ArchiveItem::ACCESS_LEVELS, true)) {
            $query->where('access_level', $filters['access_level']);
        }

        if (! empty($filters['q'])) {
            $keyword = trim((string) $filters['q']);
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('register_no', 'LIKE', "%{$keyword}%")
                    ->orWhere('nomor_dokumen', 'LIKE', "%{$keyword}%")
                    ->orWhere('nama_dokumen', 'LIKE', "%{$keyword}%");
            });
        }

        // Menu 24 · Belum Digitalisasi: dokumen fisik/keduanya yang belum punya berkas digital valid
        if (($filters['digital'] ?? null) === 'missing') {
            $this->applyMissingDigitalScope($query);
        }

        return $query;
    }

    /**
     * Predikat bersama untuk dokumen belum digitalisasi (digunakan oleh Katalog, CSV, & Dashboard).
     * Mengecualikan arsip berstatus keluar sambil mempertahankan arsip aktif dan inaktif.
     */
    public function applyMissingDigitalScope(Builder $query): Builder
    {
        return $query
            ->where(function (Builder $q): void {
                $q->whereNull('lifecycle')
                    ->orWhere('lifecycle', '!=', 'keluar');
            })
            ->whereIn('medium', ['fisik', 'keduanya'])
            ->where(function (Builder $q): void {
                $q->whereDoesntHave('primaryVersions')
                    ->orWhereNull('file_scan_pdf')
                    ->orWhere('file_scan_pdf', '');
            });
    }

    /**
     * Pemetaan tunggal label lokasi fisik/elektronik untuk desktop, seluler, dan detail.
     */
    public function locationLabel(ArchiveItem $item): string
    {
        if (($item->lifecycle ?? 'aktif') === 'keluar') {
            return 'Keluar dari penyimpanan';
        }

        if ($item->box?->nomor_box) {
            return $item->box->nomor_box;
        }

        if ($item->medium === 'elektronik') {
            return 'Elektronik';
        }

        return 'Lokasi belum tercatat';
    }

    /**
     * Pemetaan tunggal status siklus hidup dokumen untuk tampilan desktop dan seluler.
     *
     * @return array{label: string, badge: string}
     */
    public function lifecycleMeta(ArchiveItem $item): array
    {
        return match ($item->lifecycle ?? 'aktif') {
            'keluar' => ['label' => 'Keluar', 'badge' => 'bg-danger-subtle text-danger-emphasis'],
            'inaktif' => ['label' => 'Inaktif', 'badge' => 'bg-secondary-subtle text-secondary-emphasis'],
            default => ['label' => 'Aktif', 'badge' => 'bg-primary-subtle text-primary-emphasis'],
        };
    }

    /**
     * Pencarian dokumen terotorisasi untuk operasi spesifik (layanan, pemindahan, unggah).
     * Seluruh pembatasan izin, unit, siklus, dan bentuk diterapkan SEBELUM paginasi.
     *
     * @param  array<string, mixed>  $filters
     */
    public function searchForOperation(User $user, ArchiveUnit $unit, string $operation, array $filters = []): Builder
    {
        $query = $this->visibleTo($user, $unit)
            ->where('lifecycle', '!=', 'keluar');

        if ($operation === 'movement') {
            $query->where('medium', '!=', 'elektronik');
        }

        $requiredAbility = match ($operation) {
            'service' => 'loan',
            'movement', 'upload' => 'edit',
            default => null,
        };

        if ($requiredAbility !== null) {
            $query->where(function (Builder $q) use ($user, $requiredAbility): void {
                $q->where('access_level', 'internal')
                    ->orWhereHas('activeGrants', static function (Builder $g) use ($user, $requiredAbility): void {
                        $g->where('user_id', $user->id)
                            ->where('ability', $requiredAbility);
                    });
            });
        }

        if (! empty($filters['tahun'])) {
            $query->where('tahun_dokumen', (int) $filters['tahun']);
        }

        if (! empty($filters['box_id'])) {
            $query->where('archive_box_id', (int) $filters['box_id']);
        }

        if (! empty($filters['q'])) {
            $keyword = trim((string) $filters['q']);
            $query->where(function (Builder $q) use ($keyword): void {
                $q->where('register_no', 'LIKE', "%{$keyword}%")
                    ->orWhere('nomor_dokumen', 'LIKE', "%{$keyword}%")
                    ->orWhere('nama_dokumen', 'LIKE', "%{$keyword}%");
            });
        }

        return $query;
    }

    /**
     * Tentukan kelayakan unggah scan cepat pertama pada antrean Belum Digitalisasi.
     *
     * - 'eligible': dokumen fisik/keduanya aktif/inaktif tanpa versi utama & tanpa path lama (sah untuk unggah cepat pertama).
     * - 'needs_review': hanya salah satu dari versi utama atau path lama yang terisi (perlu ditinjau di detail, bukan konflik serentak).
     * - 'complete': versi utama dan path sama-sama terisi.
     * - 'ineligible': dokumen keluar atau elektronik.
     */
    public function quickScanState(ArchiveItem $item): string
    {
        if (($item->lifecycle ?? 'aktif') === 'keluar' || ! in_array($item->medium, ['fisik', 'keduanya'], true)) {
            return 'ineligible';
        }

        $hasPrimaryVersion = $item->primaryVersions->isNotEmpty();
        $hasLegacyPath = ! empty($item->file_scan_pdf);

        if (! $hasPrimaryVersion && ! $hasLegacyPath) {
            return 'eligible';
        }

        if ($hasPrimaryVersion && $hasLegacyPath) {
            return 'complete';
        }

        return 'needs_review';
    }

    /**
     * Bedakan kondisi digital dokumen: 'lengkap', 'belum_dipindai', atau 'berkas_rusak'.
     */
    public function digitalCondition(ArchiveItem $item): string
    {
        $latestPrimary = $item->primaryVersions->first();

        if ($latestPrimary) {
            $disk = $latestPrimary->disk ?: 'local';

            return Storage::disk($disk)->exists($latestPrimary->file_path)
                ? 'lengkap'
                : 'berkas_rusak';
        }

        if (! empty($item->file_scan_pdf)) {
            return Storage::disk('local')->exists($item->file_scan_pdf)
                ? 'lengkap'
                : 'berkas_rusak';
        }

        return 'belum_dipindai';
    }
}
