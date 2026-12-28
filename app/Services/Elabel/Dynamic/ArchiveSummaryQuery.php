<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Query ringkasan Dashboard Arsip terbatas per unit pengelola dan visibilitas pengguna.
 *
 * Tidak pernah mengambil data dari katalog khusus (BPKB, Sertifikat, Surat Penyerahan),
 * data lintas unit pengelola, maupun dokumen sensitif tanpa grant view_metadata.
 */
class ArchiveSummaryQuery
{
    public function __construct(private ArchiveCatalogQuery $catalog) {}

    /**
     * Hitung ringkasan arsip untuk satu unit pengelola aktif sesuai hak lihat pengguna.
     *
     * @return array<string, int|bool>
     */
    public function forUnit(?ArchiveUnit $unit, ?User $user = null): array
    {
        $empty = [
            'has_unit' => false,
            'documents_count' => 0,
            'digital_complete_count' => 0,
            'digital_missing_count' => 0,
            'active_loans_count' => 0,
            'active_physical_loans_count' => 0,
            'pending_physical_loans_count' => 0,
            'pending_scan_requests_count' => 0,
            'box_count' => 0,
            'box_capacity_total' => 0,
            'overdue_loans_count' => 0,
            'exited_documents_count' => 0,
            'open_inventories_count' => 0,
        ];

        if (! $unit) {
            return $empty;
        }

        // Sebelum A3 menambahkan unit_id pada tabel dinamis, tahan agregasi agar data lama tidak bocor lintas unit
        if (! Schema::hasColumn('archive_items', 'unit_id') || ! Schema::hasColumn('archive_boxes', 'unit_id')) {
            return array_merge($empty, ['has_unit' => true]);
        }

        $itemsQuery = $user
            ? $this->catalog->visibleTo($user, $unit)
            : ArchiveItem::query()->where('unit_id', $unit->id)->where('access_level', 'internal');

        $documentsCount = (clone $itemsQuery)->count();
        $digitalCompleteCount = (clone $itemsQuery)
            ->whereNotNull('file_scan_pdf')
            ->where('file_scan_pdf', '!=', '')
            ->count();
        $digitalMissingCount = $this->catalog->applyMissingDigitalScope(clone $itemsQuery)->count();

        $loanItemFilter = $user
            ? fn ($query) => $this->catalog->applyVisibilityScope($query, $user, $unit)
            : static fn ($query) => $query->where('unit_id', $unit->id)->where('access_level', 'internal');

        $todayWita = now('Asia/Makassar')->toDateString();
        $loanStats = ArchiveLoan::query()
            ->whereHas('item', $loanItemFilter)
            ->selectRaw(
                "SUM(CASE WHEN jenis_layanan = 'pinjam_fisik' AND status_persetujuan = 'approved' THEN 1 ELSE 0 END) AS active_physical_loans_count, "
                ."SUM(CASE WHEN jenis_layanan = 'pinjam_fisik' AND status_persetujuan = 'pending' THEN 1 ELSE 0 END) AS pending_physical_loans_count, "
                ."SUM(CASE WHEN jenis_layanan = 'scan_digital' AND status_persetujuan = 'pending' THEN 1 ELSE 0 END) AS pending_scan_requests_count, "
                ."SUM(CASE WHEN jenis_layanan = 'pinjam_fisik' AND status_persetujuan = 'approved' AND returned_at IS NULL AND due_on IS NOT NULL AND due_on < ? THEN 1 ELSE 0 END) AS overdue_loans_count",
                [$todayWita]
            )
            ->first();

        $activePhysicalLoansCount = (int) ($loanStats->active_physical_loans_count ?? 0);
        $pendingPhysicalLoansCount = (int) ($loanStats->pending_physical_loans_count ?? 0);
        $pendingScanRequestsCount = (int) ($loanStats->pending_scan_requests_count ?? 0);
        $overdueLoansCount = (int) ($loanStats->overdue_loans_count ?? 0);

        $boxesQuery = ArchiveBox::query()->where('unit_id', $unit->id);
        $boxCount = (clone $boxesQuery)->count();
        $boxCapacityTotal = (int) (clone $boxesQuery)->sum('kapasitas_maksimal');

        $exitedDocumentsCount = (clone $itemsQuery)
            ->where('lifecycle', 'keluar')
            ->count();

        $openInventoriesCount = Schema::hasTable('archive_inventories')
            ? ArchiveInventory::query()
                ->where('unit_id', $unit->id)
                ->where('state', ArchiveInventory::STATE_OPEN)
                ->count()
            : 0;

        return [
            'has_unit' => true,
            'documents_count' => $documentsCount,
            'digital_complete_count' => $digitalCompleteCount,
            'digital_missing_count' => $digitalMissingCount,
            'active_loans_count' => $activePhysicalLoansCount,
            'active_physical_loans_count' => $activePhysicalLoansCount,
            'pending_physical_loans_count' => $pendingPhysicalLoansCount,
            'pending_scan_requests_count' => $pendingScanRequestsCount,
            'box_count' => $boxCount,
            'box_capacity_total' => $boxCapacityTotal,
            'overdue_loans_count' => $overdueLoansCount,
            'exited_documents_count' => $exitedDocumentsCount,
            'open_inventories_count' => $openInventoriesCount,
        ];
    }
}
