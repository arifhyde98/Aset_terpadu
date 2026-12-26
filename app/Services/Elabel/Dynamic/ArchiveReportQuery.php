<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Single Source of Truth Query untuk Laporan Terpadu Arsip Bidang (Menu 25-27).
 *
 * Dipakai bersama oleh Layar (HTML/JSON), ekspor CSV/XLSX, dan cetak PDF
 * agar angka rekonsiliasi 100% identik dan patuh privasi dokumen sensitif.
 */
class ArchiveReportQuery
{
    public function __construct(
        private ArchiveCatalogQuery $catalog,
        private ArchiveBoxQuery $boxes,
        private ArchiveInventoryQuery $inventories,
        private ArchiveSchemaReadiness $readiness
    ) {}

    /**
     * Menu 25 — Rekapitulasi Arsip.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function itemsReport(User $user, ArchiveUnit $unit, array $filters = []): array
    {
        $query = $this->catalog->visibleTo($user, $unit)
            ->with(['archiveType:id,kode,nama', 'box:id,nomor_box', 'folder:id,kode']);

        $typeId = ! empty($filters['archive_type_id']) ? (int) $filters['archive_type_id'] : 0;
        if ($typeId > 0) {
            $query->where('archive_type_id', $typeId);
        }

        $tahun = ! empty($filters['tahun']) ? (int) $filters['tahun'] : 0;
        if ($tahun > 0) {
            $query->where('tahun_dokumen', $tahun);
        }

        $medium = (string) ($filters['medium'] ?? '');
        if (in_array($medium, ArchiveItem::MEDIUMS, true)) {
            $query->where('medium', $medium);
        }

        $lifecycle = (string) ($filters['lifecycle'] ?? '');
        if ($lifecycle !== '' && in_array($lifecycle, ['aktif', 'inaktif', 'keluar'], true)) {
            $query->where('lifecycle', $lifecycle);
        }

        $accessLevel = (string) ($filters['access_level'] ?? '');
        if (in_array($accessLevel, ArchiveItem::ACCESS_LEVELS, true)) {
            $query->where('access_level', $accessLevel);
        }

        $rows = $query->orderByDesc('id')->get();

        $fisik = $rows->where('medium', 'fisik')->count();
        $elektronik = $rows->where('medium', 'elektronik')->count();
        $keduanya = $rows->where('medium', 'keduanya')->count();
        $keluar = $rows->where('lifecycle', 'keluar')->count();
        $tersimpan = $rows->count() - $keluar;
        $digitalLengkap = $rows->filter(static fn (ArchiveItem $i): bool => ! empty($i->file_scan_pdf))->count();

        $byType = $rows->groupBy('archive_type_id')->map(static function (Collection $group): array {
            /** @var ArchiveItem $first */
            $first = $group->first();

            return [
                'kode' => $first->archiveType?->kode ?? '-',
                'nama' => $first->archiveType?->nama ?? 'Tanpa Jenis',
                'count' => $group->count(),
            ];
        })->values()->all();

        $byYear = $rows->groupBy(static fn (ArchiveItem $i): string => (string) ($i->tahun_dokumen ?? '-'))
            ->map(static fn (Collection $group, string $year): array => [
                'tahun' => $year,
                'count' => $group->count(),
            ])
            ->sortByDesc('tahun')
            ->values()
            ->all();

        return [
            'totals' => [
                'total' => $rows->count(),
                'fisik' => $fisik,
                'elektronik' => $elektronik,
                'keduanya' => $keduanya,
                'tersimpan' => $tersimpan,
                'keluar' => $keluar,
                'digital_lengkap' => $digitalLengkap,
                'belum_digital' => $rows->count() - $digitalLengkap,
            ],
            'by_type' => $byType,
            'by_year' => $byYear,
            'rows' => $rows,
            'printed_at_wita' => now('Asia/Makassar')->format('d/m/Y H:i').' WITA',
        ];
    }

    /**
     * Menu 26 — Laporan Penyimpanan & Hasil Stock Opname Terakhir.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function storageReport(User $user, ArchiveUnit $unit, array $filters = []): array
    {
        $allBoxes = $this->boxes->forUnitWithVisibleCount($user, $unit, [
            'q' => $filters['q'] ?? null,
        ], 'nomor_asc');

        $roomId = ! empty($filters['room_id']) ? (int) $filters['room_id'] : 0;
        $rackId = ! empty($filters['rack_id']) ? (int) $filters['rack_id'] : 0;
        $typeId = ! empty($filters['archive_type_id']) ? (int) $filters['archive_type_id'] : 0;
        $activeFilter = (string) ($filters['active'] ?? '');

        $filtered = $allBoxes->filter(static function ($box) use ($roomId, $rackId, $typeId, $activeFilter): bool {
            if ($roomId > 0 && (int) ($box->rack?->room_id ?? 0) !== $roomId) {
                return false;
            }
            if ($rackId > 0 && (int) ($box->rack_id ?? 0) !== $rackId) {
                return false;
            }
            if ($typeId > 0 && (int) ($box->archive_type_id ?? 0) !== $typeId) {
                return false;
            }
            if ($activeFilter === '1' && ! $box->active) {
                return false;
            }
            if ($activeFilter === '0' && $box->active) {
                return false;
            }

            return true;
        })->values();

        $latestInvByBox = collect();
        $invSummaries = [];
        if ($filtered->isNotEmpty() && $this->readiness->isInventoryReady()) {
            $boxIds = $filtered->pluck('id')->all();
            $latestInvIds = ArchiveInventory::query()
                ->forUnit($unit->id)
                ->whereIn('archive_box_id', $boxIds)
                ->selectRaw('MAX(id) as latest_id')
                ->groupBy('archive_box_id')
                ->pluck('latest_id');

            if ($latestInvIds->isNotEmpty()) {
                $latestInventories = ArchiveInventory::query()
                    ->whereIn('id', $latestInvIds)
                    ->get();
                $invSummaries = $this->inventories->summarizeManyForUser($latestInventories, $user, $unit);
                $latestInvByBox = $latestInventories->keyBy('archive_box_id');
            }
        }

        $boxesWithDiscrepancy = 0;
        $rows = $filtered->map(static function ($box) use ($latestInvByBox, $invSummaries, &$boxesWithDiscrepancy): array {
            $visibleCount = (int) ($box->getAttribute('visible_items_count') ?? 0);
            $capacity = (int) $box->kapasitas_maksimal;
            $statusKapasitas = ($capacity > 0 && $visibleCount >= $capacity) ? 'Penuh' : 'Perlu cek kapasitas fisik';

            /** @var ArchiveInventory|null $lastInv */
            $lastInv = $latestInvByBox->get($box->id);
            $invSummary = $lastInv ? ($invSummaries[$lastInv->id] ?? null) : null;
            $discrepancyCount = (int) ($invSummary['discrepancy_count'] ?? 0);
            if ($discrepancyCount > 0) {
                $boxesWithDiscrepancy++;
            }

            $lokasi = $box->rack
                ? trim(($box->rack->room?->nama ?? '').' / '.$box->rack->kode.($box->shelf_no ? ' Tkt '.$box->shelf_no : ''), ' /')
                : ($box->lokasi_rak ?: '-');

            return [
                'id' => $box->id,
                'nomor_box' => $box->nomor_box,
                'jenis_arsip' => $box->archiveType?->nama ?? '-',
                'lokasi' => $lokasi,
                'active' => (bool) $box->active,
                'kapasitas_maksimal' => $capacity,
                'visible_items_count' => $visibleCount,
                'status_kapasitas' => $statusKapasitas,
                'last_inventory' => $lastInv ? [
                    'kode' => $lastInv->kode,
                    'state' => $lastInv->stateLabel(),
                    'discrepancy_count' => $discrepancyCount,
                    'started_at_wita' => $lastInv->started_at?->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA',
                ] : null,
            ];
        })->values();

        return [
            'totals' => [
                'total_boxes' => $rows->count(),
                'active_boxes' => $rows->where('active', true)->count(),
                'total_capacity' => (int) $rows->sum('kapasitas_maksimal'),
                'visible_items_total' => (int) $rows->sum('visible_items_count'),
                'boxes_with_discrepancy' => $boxesWithDiscrepancy,
            ],
            'rows' => $rows,
            'printed_at_wita' => now('Asia/Makassar')->format('d/m/Y H:i').' WITA',
        ];
    }

    /**
     * Menu 27 — Laporan Peminjaman & Keterlambatan (WITA).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function loansReport(User $user, ArchiveUnit $unit, array $filters = []): array
    {
        $todayWita = now('Asia/Makassar')->toDateString();

        $query = ArchiveLoan::query()
            ->whereHas('item', function (Builder $q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit);
            })
            ->with([
                'item:id,register_no,nomor_dokumen,nama_dokumen,access_level',
                'approver:id,name',
                'returner:id,name',
            ])
            ->orderByDesc('id');

        $jenis = (string) ($filters['jenis_layanan'] ?? '');
        if (in_array($jenis, ['pinjam_fisik', 'scan_digital'], true)) {
            $query->where('jenis_layanan', $jenis);
        }

        $status = (string) ($filters['status_persetujuan'] ?? '');
        if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status_persetujuan', $status);
        }

        $state = (string) ($filters['state'] ?? '');
        if ($state === 'active') {
            $query->where('status_persetujuan', 'approved')->whereNull('returned_at');
        } elseif ($state === 'overdue') {
            $query->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->whereNull('returned_at')
                ->whereNotNull('due_on')
                ->where('due_on', '<', $todayWita);
        } elseif ($state === 'returned') {
            $query->whereNotNull('returned_at');
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '') {
            $query->whereDate('tanggal_pinjam', '>=', $dateFrom);
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '') {
            $query->whereDate('tanggal_pinjam', '<=', $dateTo);
        }

        $loans = $query->get();

        $overdueCount = 0;
        $approvedActive = 0;
        $returnedCount = 0;

        $rows = $loans->map(static function (ArchiveLoan $loan) use ($todayWita, &$overdueCount, &$approvedActive, &$returnedCount): array {
            $dueStr = $loan->due_on ? $loan->due_on->format('Y-m-d') : null;
            $isReturned = $loan->returned_at !== null;
            $isActive = $loan->status_persetujuan === 'approved' && ! $isReturned;
            $isOverdue = $loan->jenis_layanan === 'pinjam_fisik'
                && $isActive
                && $dueStr !== null
                && $dueStr < $todayWita;

            if ($isReturned) {
                $returnedCount++;
            } elseif ($isActive) {
                $approvedActive++;
            }
            if ($isOverdue) {
                $overdueCount++;
            }

            return [
                'id' => $loan->id,
                'register_no' => $loan->item?->register_no ?? '-',
                'nomor_dokumen' => $loan->item?->nomor_dokumen ?? '-',
                'nama_dokumen' => $loan->item?->nama_dokumen ?? '-',
                'jenis_layanan' => $loan->jenis_layanan,
                'requester_name' => $loan->requester_name,
                'requester_org' => $loan->requester_org,
                'tanggal_pinjam' => $loan->tanggal_pinjam?->format('Y-m-d') ?? '-',
                'due_on' => $dueStr ?? '-',
                'status_persetujuan' => $loan->status_persetujuan,
                'returned_at_wita' => $loan->returned_at?->timezone('Asia/Makassar')->format('d/m/Y H:i').($loan->returned_at ? ' WITA' : ''),
                'is_overdue' => $isOverdue,
            ];
        })->values();

        return [
            'totals' => [
                'total' => $rows->count(),
                'pending' => $rows->where('status_persetujuan', 'pending')->count(),
                'approved_active' => $approvedActive,
                'overdue' => $overdueCount,
                'returned' => $returnedCount,
                'rejected' => $rows->where('status_persetujuan', 'rejected')->count(),
                'pinjam_fisik' => $rows->where('jenis_layanan', 'pinjam_fisik')->count(),
                'scan_digital' => $rows->where('jenis_layanan', 'scan_digital')->count(),
            ],
            'rows' => $rows,
            'printed_at_wita' => now('Asia/Makassar')->format('d/m/Y H:i').' WITA',
        ];
    }
}
