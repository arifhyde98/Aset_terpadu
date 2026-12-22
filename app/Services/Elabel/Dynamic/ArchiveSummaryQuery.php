<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use Illuminate\Support\Facades\Schema;

/**
 * Query ringkasan Dashboard Arsip terbatas per unit pengelola.
 *
 * Tidak pernah mengambil data dari katalog khusus (BPKB, Sertifikat, Surat Penyerahan)
 * maupun data lintas unit pengelola.
 */
class ArchiveSummaryQuery
{
    /**
     * Hitung ringkasan arsip untuk satu unit pengelola aktif.
     *
     * @return array<string, int|bool>
     */
    public function forUnit(?ArchiveUnit $unit): array
    {
        $empty = [
            'has_unit' => false,
            'documents_count' => 0,
            'digital_complete_count' => 0,
            'digital_missing_count' => 0,
            'active_loans_count' => 0,
            'box_count' => 0,
            'box_capacity_total' => 0,
        ];

        if (! $unit) {
            return $empty;
        }

        // Sebelum A3 menambahkan unit_id pada tabel dinamis, tahan agregasi agar data lama tidak bocor lintas unit
        if (! Schema::hasColumn('archive_items', 'unit_id') || ! Schema::hasColumn('archive_boxes', 'unit_id')) {
            return array_merge($empty, ['has_unit' => true]);
        }

        $itemsQuery = ArchiveItem::query()->where('unit_id', $unit->id);
        $documentsCount = (clone $itemsQuery)->count();
        $digitalCompleteCount = (clone $itemsQuery)
            ->whereNotNull('file_scan_pdf')
            ->where('file_scan_pdf', '!=', '')
            ->count();

        $activeLoansCount = ArchiveLoan::query()
            ->where('status_persetujuan', 'approved')
            ->whereHas('item', static function ($query) use ($unit): void {
                $query->where('unit_id', $unit->id);
            })
            ->count();

        $boxesQuery = ArchiveBox::query()->where('unit_id', $unit->id);
        $boxCount = (clone $boxesQuery)->count();
        $boxCapacityTotal = (int) (clone $boxesQuery)->sum('kapasitas_maksimal');

        return [
            'has_unit' => true,
            'documents_count' => $documentsCount,
            'digital_complete_count' => $digitalCompleteCount,
            'digital_missing_count' => max(0, $documentsCount - $digitalCompleteCount),
            'active_loans_count' => $activeLoansCount,
            'box_count' => $boxCount,
            'box_capacity_total' => $boxCapacityTotal,
        ];
    }
}
