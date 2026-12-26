<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveInventoryLine;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Query Stock Opname Arsip Bidang dengan perlindungan ketat batas unit,
 * visibilitas dokumen sensitif (view_metadata + grant aktif), serta
 * deteksi perubahan live (drift) sejak snapshot maupun sejak tinjauan terakhir.
 */
class ArchiveInventoryQuery
{
    public function __construct(private ArchiveCatalogQuery $catalog) {}

    /**
     * Daftar sesi Stock Opname pada unit aktif dengan filter dan paginasi server.
     * Sengaja TIDAK mencari pada kolom notes / closing_notes agar catatan bebas
     * tidak dapat dijadikan celah pencarian dokumen sensitif tersembunyi.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForUnit(User $user, ArchiveUnit $unit, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ArchiveInventory::query()
            ->forUnit($unit->id)
            ->with([
                'box:id,unit_id,archive_type_id,rack_id,shelf_no,nomor_box,barcode_code,lokasi_rak,active',
                'box.rack:id,room_id,kode',
                'box.rack.room:id,kode,nama',
                'starter:id,name',
                'closer:id,name',
            ])
            ->orderByRaw("CASE WHEN state = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('started_at')
            ->orderByDesc('id');

        $state = (string) ($filters['state'] ?? '');
        if (in_array($state, ArchiveInventory::STATES, true)) {
            $query->where('state', $state);
        }

        $boxId = (int) ($filters['box_id'] ?? 0);
        if ($boxId > 0) {
            $query->where('archive_box_id', $boxId);
        }

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('kode', 'LIKE', "%{$keyword}%")
                    ->orWhereHas('box', static function (Builder $b) use ($keyword): void {
                        $b->where('nomor_box', 'LIKE', "%{$keyword}%")
                            ->orWhere('barcode_code', 'LIKE', "%{$keyword}%")
                            ->orWhere('lokasi_rak', 'LIKE', "%{$keyword}%");
                    })
                    ->orWhereHas('starter', static function (Builder $u) use ($keyword): void {
                        $u->where('name', 'LIKE', "%{$keyword}%");
                    });
            });
        }

        $paginator = $query->paginate($perPage)->withQueryString();
        $inventories = collect($paginator->items());

        if ($inventories->isNotEmpty()) {
            $summaries = $this->summarizeManyForUser($inventories, $user, $unit);
            foreach ($inventories as $inv) {
                $inv->setAttribute('summary', $summaries[$inv->id] ?? $this->emptySummary());
            }
        }

        return $paginator;
    }

    /**
     * Ambil seluruh baris pemeriksaan yang sah dilihat oleh pengguna pada satu sesi,
     * lengkap dengan status peminjaman fisik aktif dan deteksi perubahan live (drift).
     *
     * @return Collection<int, ArchiveInventoryLine>
     */
    public function visibleLines(ArchiveInventory $inventory, User $user, ArchiveUnit $unit, ?string $resultFilter = null): Collection
    {
        $query = ArchiveInventoryLine::query()
            ->where('inventory_id', $inventory->id)
            ->whereHas('item', function (Builder $q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit);
            })
            ->with([
                'item:id,unit_id,archive_type_id,archive_box_id,folder_id,register_no,nomor_dokumen,nama_dokumen,tahun_dokumen,medium,access_level,lifecycle,lock_version',
                'item.archiveType:id,kode,nama',
                'item.box:id,nomor_box,barcode_code,lokasi_rak,rack_id,shelf_no',
                'item.box.rack:id,room_id,kode',
                'item.box.rack.room:id,kode,nama',
                'item.folder:id,kode,nama',
                'actualBox:id,nomor_box,barcode_code,lokasi_rak',
                'activeLoan:id,archive_item_id,requester_name,requester_org,tanggal_pinjam,due_on,status_persetujuan,returned_at',
                'actor:id,name',
            ])
            ->orderByRaw("CASE WHEN line_type = 'expected' THEN 0 ELSE 1 END")
            ->orderBy('id');

        if ($resultFilter !== null && in_array($resultFilter, ArchiveInventoryLine::RESULTS, true)) {
            $query->where('result', $resultFilter);
        }

        $lines = $query->get();

        $itemIds = $lines->pluck('archive_item_id')->filter()->unique()->values();
        $liveLoansByItem = $this->activePhysicalLoansByItemIds($itemIds);
        $isOpen = $inventory->isOpen();

        foreach ($lines as $line) {
            /** @var ArchiveLoan|null $liveLoan */
            $liveLoan = $liveLoansByItem->get($line->archive_item_id);
            $drift = $this->detectLineDrift($line, $liveLoan, $isOpen);
            $line->setAttribute('live_active_loan', $isOpen ? $liveLoan : null);
            $line->setAttribute('review_token', $isOpen && $line->item
                ? $this->reviewToken($inventory, $line->item, $liveLoan, $user)
                : null);
            $line->setAttribute('has_snapshot_drift', $drift['has_snapshot_drift']);
            $line->setAttribute('needs_review', $drift['needs_review']);
            $line->setAttribute('has_drift', $drift['has_drift']);
            $line->setAttribute('drift_reasons', $drift['reasons']);
            $line->setAttribute('review_reasons', $drift['review_reasons']);
        }

        return $lines;
    }

    /** Ikat formulir pada kondisi yang terlihat saat petugas membuka halaman. */
    public function reviewToken(ArchiveInventory $inventory, ArchiveItem $item, ?ArchiveLoan $loan, User $actor): string
    {
        $payload = [
            'inventory-line-v3', $inventory->id, $inventory->lock_version, $actor->id,
            $item->id, $item->lock_version, $item->medium, $this->buildLiveState($item, $loan),
        ];

        return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), app('encrypter')->getKey());
    }

    /**
     * Hitung ringkasan progres, selisih, dan status tinjauan untuk satu sesi (hanya baris terlihat).
     *
     * @return array<string, int|bool>
     */
    public function summarizeForUser(ArchiveInventory $inventory, User $user, ArchiveUnit $unit): array
    {
        $lines = $this->visibleLines($inventory, $user, $unit);
        $boxDrift = $this->detectBoxScopeDrift($inventory, $user, $unit);

        return $this->computeSummaryFromLines($lines, (int) $boxDrift['unreviewed_visible_count']);
    }

    /**
     * Hitung ringkasan progres & selisih secara batch untuk halaman daftar sesi
     * dalam jumlah query konstan O(1) terhadap jumlah sesi.
     *
     * @param  Collection<int, ArchiveInventory>  $inventories
     * @return array<int, array<string, int|bool>>
     */
    public function summarizeManyForUser(Collection $inventories, User $user, ArchiveUnit $unit): array
    {
        if ($inventories->isEmpty()) {
            return [];
        }

        $inventoryIds = $inventories->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values();

        $visibleLinesByInv = ArchiveInventoryLine::query()
            ->whereIn('inventory_id', $inventoryIds)
            ->whereHas('item', function (Builder $q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit);
            })
            ->select([
                'id',
                'inventory_id',
                'archive_item_id',
                'line_type',
                'expected_location',
                'result',
                'active_loan_id',
                'reviewed_state',
            ])
            ->with(['item:id,unit_id,archive_box_id,folder_id,medium,lifecycle,lock_version'])
            ->get()
            ->groupBy('inventory_id');

        $openInventories = $inventories->filter(static fn (ArchiveInventory $inv): bool => $inv->isOpen());
        $expectedIdsByInv = collect();
        $visibleCandidatesByBox = collect();
        $liveLoansByItem = collect();

        if ($openInventories->isNotEmpty()) {
            $openIds = $openInventories->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values();
            $openBoxIds = $openInventories->pluck('archive_box_id')
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $expectedIdsByInv = ArchiveInventoryLine::query()
                ->whereIn('inventory_id', $openIds)
                ->where('line_type', ArchiveInventoryLine::TYPE_EXPECTED)
                ->get(['inventory_id', 'archive_item_id'])
                ->groupBy('inventory_id')
                ->map(static fn (Collection $rows): array => $rows->pluck('archive_item_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all());

            if ($openBoxIds->isNotEmpty()) {
                $visibleCandidatesByBox = $this->catalog->visibleTo($user, $unit)
                    ->whereIn('archive_box_id', $openBoxIds)
                    ->whereIn('medium', ['fisik', 'keduanya'])
                    ->where('lifecycle', '!=', 'keluar')
                    ->select(['id', 'unit_id', 'archive_box_id', 'folder_id', 'medium', 'lifecycle', 'lock_version'])
                    ->get()
                    ->groupBy('archive_box_id');
            }

            $openLineItemIds = $openIds->flatMap(
                static fn (int $invId): Collection => $visibleLinesByInv->get($invId, collect())->pluck('archive_item_id')
            );
            $candidateItemIds = $visibleCandidatesByBox->flatten(1)->pluck('id');
            $allOpenItemIds = $openLineItemIds->merge($candidateItemIds)
                ->filter()
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->values();

            $liveLoansByItem = $this->activePhysicalLoansByItemIds($allOpenItemIds);
        }

        $out = [];
        foreach ($inventories as $inv) {
            $invLines = $visibleLinesByInv->get($inv->id, collect());
            $unreviewedVisibleCount = 0;

            if ($inv->isOpen()) {
                foreach ($invLines as $line) {
                    $drift = $this->detectLineDrift($line, $liveLoansByItem->get($line->archive_item_id), true);
                    $line->setAttribute('needs_review', $drift['needs_review']);
                }

                $expectedSet = array_flip($expectedIdsByInv->get($inv->id, []));
                $reviewedIds = collect($inv->box_drift_reviewed_item_ids ?? [])
                    ->map(static fn ($id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();
                $previous = collect($inv->scope_reviews ?? [])->last();
                $candidates = $visibleCandidatesByBox->get($inv->archive_box_id, collect());

                foreach ($candidates as $candidate) {
                    if (isset($expectedSet[(int) $candidate->id])) {
                        continue;
                    }
                    $liveState = $this->buildLiveState($candidate, $liveLoansByItem->get($candidate->id));
                    $isReviewed = in_array((int) $candidate->id, $reviewedIds, true)
                        && ($previous['states'][$candidate->id] ?? null) == $liveState;
                    if (! $isReviewed) {
                        $unreviewedVisibleCount++;
                    }
                }
            } else {
                foreach ($invLines as $line) {
                    $line->setAttribute('needs_review', false);
                }
            }

            $out[(int) $inv->id] = $this->computeSummaryFromLines($invLines, $unreviewedVisibleCount);
        }

        return $out;
    }

    /**
     * Periksa apakah pengguna memiliki kewenangan penuh atas seluruh dokumen pada sesi ini,
     * termasuk dokumen fisik baru yang masuk ke box selama sesi berjalan.
     * Tidak pernah mengungkap jumlah atau nama dokumen tersembunyi.
     */
    public function hasFullCoverage(ArchiveInventory $inventory, User $user, ArchiveUnit $unit): bool
    {
        $hasHiddenLine = ArchiveInventoryLine::query()
            ->where('inventory_id', $inventory->id)
            ->whereDoesntHave('item', function (Builder $q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit);
            })
            ->exists();

        // Cakupan catatan tetap mencakup dokumen yang pernah ditinjau walau sudah pindah.
        $reviewed = collect($inventory->scope_reviews ?? [])->pluck('item_ids')->flatten()->unique();
        if ($reviewed->isNotEmpty() && $this->catalog->visibleTo($user, $unit)
            ->whereIn('id', $reviewed)->count() !== $reviewed->count()) {
            return false;
        }

        if ($hasHiddenLine) {
            return false;
        }

        if ($inventory->isOpen()) {
            $expectedItemIds = ArchiveInventoryLine::query()
                ->where('inventory_id', $inventory->id)
                ->where('line_type', ArchiveInventoryLine::TYPE_EXPECTED)
                ->pluck('archive_item_id');

            $liveNewQuery = ArchiveItem::query()
                ->where('unit_id', $unit->id)
                ->where('archive_box_id', $inventory->archive_box_id)
                ->whereIn('medium', ['fisik', 'keduanya'])
                ->where('lifecycle', '!=', 'keluar');

            if ($expectedItemIds->isNotEmpty()) {
                $liveNewQuery->whereNotIn('id', $expectedItemIds);
            }

            $visibleSubIds = $this->catalog->visibleTo($user, $unit)
                ->where('archive_box_id', $inventory->archive_box_id)
                ->pluck('id');

            if ($visibleSubIds->isNotEmpty()) {
                $liveNewQuery->whereNotIn('id', $visibleSubIds);
            }

            if ($liveNewQuery->exists()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Deteksi dokumen fisik/hybrid baru yang masuk ke box setelah snapshot awal sesi dibuat.
     * Tidak menimpa snapshot awal. Memisahkan hasil terlihat pengguna dari status internal server.
     *
     * @return array{
     *   visible_new_items: Collection<int, ArchiveItem>,
     *   unreviewed_visible_count: int,
     *   all_new_item_ids: array<int, int>,
     *   has_unreviewed_all: bool
     * }
     */
    public function detectBoxScopeDrift(ArchiveInventory $inventory, User $user, ArchiveUnit $unit): array
    {
        if (! $inventory->isOpen()) {
            return [
                'visible_new_items' => collect(),
                'unreviewed_visible_count' => 0,
                'all_new_item_ids' => [],
                'has_unreviewed_all' => false,
            ];
        }

        $expectedItemIds = ArchiveInventoryLine::query()
            ->where('inventory_id', $inventory->id)
            ->where('line_type', ArchiveInventoryLine::TYPE_EXPECTED)
            ->pluck('archive_item_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $allNewIdsQuery = ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('archive_box_id', $inventory->archive_box_id)
            ->whereIn('medium', ['fisik', 'keduanya'])
            ->where('lifecycle', '!=', 'keluar');

        if (! empty($expectedItemIds)) {
            $allNewIdsQuery->whereNotIn('id', $expectedItemIds);
        }

        $allNewIds = $allNewIdsQuery->orderBy('id')->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $reviewedIds = collect($inventory->box_drift_reviewed_item_ids ?? [])
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $unreviewedAll = array_values(array_diff($allNewIds, $reviewedIds));

        if (empty($allNewIds)) {
            return [
                'visible_new_items' => collect(),
                'unreviewed_visible_count' => 0,
                'all_new_item_ids' => [],
                'has_unreviewed_all' => false,
            ];
        }

        $visibleNewItems = $this->catalog->visibleTo($user, $unit)
            ->whereIn('id', $allNewIds)
            ->with(['archiveType:id,kode,nama', 'folder:id,kode,nama'])
            ->orderBy('id')
            ->get();

        $unreviewedVisibleCount = 0;
        $loans = $this->activePhysicalLoansByItemIds($visibleNewItems->pluck('id'));
        $previous = collect($inventory->scope_reviews ?? [])->last();
        $states = [];
        foreach ($visibleNewItems as $item) {
            $states[$item->id] = $this->buildLiveState($item, $loans->get($item->id));
            $isReviewed = in_array((int) $item->id, $reviewedIds, true)
                && ($previous['states'][$item->id] ?? null) == $states[$item->id];
            $item->setAttribute('is_drift_reviewed', $isReviewed);
            if (! $isReviewed) {
                $unreviewedVisibleCount++;
            }
        }

        return [
            'visible_new_items' => $visibleNewItems,
            'unreviewed_visible_count' => $unreviewedVisibleCount,
            'all_new_item_ids' => $allNewIds,
            'has_unreviewed_all' => ! empty($unreviewedAll) || $unreviewedVisibleCount > 0,
            'states' => $states,
            'scope_token' => hash('sha256', json_encode([$inventory->id, $inventory->lock_version, $states], JSON_THROW_ON_ERROR)),
        ];
    }

    /**
     * Bentuk representasi keadaan live dokumen yang relevan untuk tinjauan pemeriksaan.
     *
     * @return array<string, mixed>
     */
    public function buildLiveState(ArchiveItem $item, ?ArchiveLoan $liveActiveLoan): array
    {
        return [
            'archive_box_id' => $item->archive_box_id !== null ? (int) $item->archive_box_id : null,
            'folder_id' => $item->folder_id !== null ? (int) $item->folder_id : null,
            'item_version' => (int) $item->lock_version,
            'medium' => (string) $item->medium,
            'lifecycle' => (string) $item->lifecycle,
            'active_loan_id' => $liveActiveLoan ? (int) $liveActiveLoan->id : null,
        ];
    }

    /**
     * Bedakan perubahan setelah snapshot awal (`has_snapshot_drift`) dari
     * perubahan yang belum ditinjau ulang sejak pemeriksaan terakhir (`needs_review`).
     * Pada sesi tertutup, riwayat tetap utuh tanpa menandai drift pascapenutupan.
     *
     * @return array{
     *   has_snapshot_drift: bool,
     *   needs_review: bool,
     *   has_drift: bool,
     *   reasons: array<int, string>,
     *   review_reasons: array<int, string>
     * }
     */
    public function detectLineDrift(ArchiveInventoryLine $line, ?ArchiveLoan $liveActiveLoan, bool $sessionIsOpen = true): array
    {
        if (! $sessionIsOpen) {
            return [
                'has_snapshot_drift' => false,
                'needs_review' => false,
                'has_drift' => false,
                'reasons' => [],
                'review_reasons' => [],
            ];
        }

        $item = $line->item;
        if (! $item) {
            return [
                'has_snapshot_drift' => false,
                'needs_review' => false,
                'has_drift' => false,
                'reasons' => [],
                'review_reasons' => [],
            ];
        }

        $liveState = $this->buildLiveState($item, $liveActiveLoan);
        $expected = is_array($line->expected_location) ? $line->expected_location : [];
        $snapshotReasons = $this->compareStateReasons($expected, $liveState, 'setelah sesi dimulai');

        $reviewReasons = [];
        if ($line->result !== ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA) {
            $baselineForReview = is_array($line->reviewed_state) && ! empty($line->reviewed_state)
                ? $line->reviewed_state
                : $expected;
            $reviewReasons = $this->compareStateReasons($baselineForReview, $liveState, 'setelah pemeriksaan terakhir');

            if (($baselineForReview['item_version'] ?? null) !== $liveState['item_version'] && empty($reviewReasons)) {
                $reviewReasons[] = 'Versi dokumen berubah atau belum tercatat. Periksa kembali kondisi fisiknya.';
            }

            if ($line->result === ArchiveInventoryLine::RESULT_DIPINJAM) {
                $recordedLoanId = $line->active_loan_id !== null ? (int) $line->active_loan_id : null;
                $liveLoanId = $liveState['active_loan_id'];
                if ($liveLoanId === null || ($recordedLoanId !== null && $recordedLoanId !== $liveLoanId)) {
                    $reviewReasons[] = 'Status Dipinjam tidak lagi sesuai dengan peminjaman fisik aktif saat ini.';
                }
            }
        }

        $reviewReasons = array_values(array_unique($reviewReasons));
        $allReasons = array_values(array_unique(array_merge($snapshotReasons, $reviewReasons)));

        return [
            'has_snapshot_drift' => ! empty($snapshotReasons),
            'needs_review' => ! empty($reviewReasons),
            'has_drift' => ! empty($allReasons),
            'reasons' => $allReasons,
            'review_reasons' => $reviewReasons,
        ];
    }

    /**
     * Ambil transaksi peminjaman fisik aktif terbaru per archive_item_id.
     *
     * @param  Collection<int, int>  $itemIds
     * @return Collection<int, ArchiveLoan>
     */
    public function activePhysicalLoansByItemIds(Collection $itemIds): Collection
    {
        if ($itemIds->isEmpty()) {
            return collect();
        }

        return ArchiveLoan::query()
            ->whereIn('archive_item_id', $itemIds)
            ->where('jenis_layanan', 'pinjam_fisik')
            ->where('status_persetujuan', 'approved')
            ->whereNull('returned_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('archive_item_id')
            ->map(static fn (Collection $group) => $group->first());
    }

    /**
     * Cari dokumen fisik/keduanya pada unit aktif yang berada di luar box sesi
     * untuk dicatat sebagai temuan salah lokasi (hanya yang sah dilihat pengguna).
     *
     * @return Collection<int, ArchiveItem>
     */
    public function searchMisplacedCandidates(ArchiveInventory $inventory, User $user, ArchiveUnit $unit, string $keyword = '', int $limit = 15): Collection
    {
        $existingIds = ArchiveInventoryLine::query()
            ->where('inventory_id', $inventory->id)
            ->pluck('archive_item_id');

        $query = $this->catalog->visibleTo($user, $unit)
            ->whereIn('medium', ['fisik', 'keduanya'])
            ->where('lifecycle', '!=', 'keluar')
            ->where(static function (Builder $q) use ($inventory): void {
                $q->whereNull('archive_box_id')
                    ->orWhere('archive_box_id', '!=', $inventory->archive_box_id);
            })
            ->with(['box:id,nomor_box,lokasi_rak', 'folder:id,kode,nama', 'archiveType:id,kode,nama'])
            ->orderByDesc('id');

        if ($existingIds->isNotEmpty()) {
            $query->whereNotIn('id', $existingIds);
        }

        $trimmed = trim($keyword);
        if ($trimmed !== '') {
            $query->where(static function (Builder $q) use ($trimmed): void {
                $q->where('register_no', 'LIKE', "%{$trimmed}%")
                    ->orWhere('nomor_dokumen', 'LIKE', "%{$trimmed}%")
                    ->orWhere('nama_dokumen', 'LIKE', "%{$trimmed}%");
            });
        }

        return $query->limit($limit)->get();
    }

    /**
     * Daftar box aktif pada unit untuk pilihan manual dan lokasi aktual salah tempat.
     *
     * @return Collection<int, ArchiveBox>
     */
    public function activeBoxesForUnit(ArchiveUnit $unit): Collection
    {
        return ArchiveBox::query()
            ->forUnit($unit->id)
            ->where('active', true)
            ->with(['rack:id,room_id,kode', 'rack.room:id,kode,nama', 'archiveType:id,kode,nama'])
            ->orderBy('nomor_box')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $baseState
     * @param  array<string, mixed>  $liveState
     * @return array<int, string>
     */
    private function compareStateReasons(array $baseState, array $liveState, string $whenLabel): array
    {
        $reasons = [];

        $baseBoxId = isset($baseState['archive_box_id']) ? (int) $baseState['archive_box_id'] : null;
        if ($baseBoxId !== $liveState['archive_box_id']) {
            $reasons[] = "Lokasi box dokumen di sistem berubah {$whenLabel}.";
        }

        $baseFolderId = isset($baseState['folder_id']) ? (int) $baseState['folder_id'] : null;
        if ($baseFolderId !== $liveState['folder_id']) {
            $reasons[] = "Map penyimpanan dokumen berubah {$whenLabel}.";
        }

        $baseLifecycle = (string) ($baseState['lifecycle'] ?? '');
        if ($baseLifecycle !== '' && $baseLifecycle !== (string) $liveState['lifecycle']) {
            if ($liveState['lifecycle'] === 'keluar') {
                $reasons[] = "Dokumen dicatat keluar dari penyimpanan {$whenLabel}.";
            } else {
                $reasons[] = "Status siklus dokumen berubah dari {$baseLifecycle} menjadi {$liveState['lifecycle']} {$whenLabel}.";
            }
        }

        $baseMedium = (string) ($baseState['medium'] ?? '');
        if ($baseMedium !== '' && $baseMedium !== (string) ($liveState['medium'] ?? '')) {
            $reasons[] = "Bentuk dokumen berubah dari {$baseMedium} menjadi {$liveState['medium']} {$whenLabel}.";
        }

        $baseLoanId = isset($baseState['active_loan_id']) ? (int) $baseState['active_loan_id'] : null;
        $liveLoanId = $liveState['active_loan_id'];
        if ($baseLoanId !== $liveLoanId) {
            if ($liveLoanId !== null && $baseLoanId === null) {
                $reasons[] = "Dokumen sedang dipinjam secara fisik {$whenLabel}.";
            } elseif ($liveLoanId === null && $baseLoanId !== null) {
                $reasons[] = "Peminjaman fisik sebelumnya telah dikembalikan {$whenLabel}.";
            } else {
                $reasons[] = "Transaksi peminjaman fisik aktif dokumen berubah {$whenLabel}.";
            }
        }

        return $reasons;
    }

    /**
     * @param  Collection<int, ArchiveInventoryLine>  $lines
     * @return array<string, int|bool>
     */
    private function computeSummaryFromLines(Collection $lines, int $unreviewedNewVisibleCount = 0): array
    {
        $total = $lines->count();
        $expected = $lines->where('line_type', ArchiveInventoryLine::TYPE_EXPECTED)->count();
        $unexpected = $lines->where('line_type', ArchiveInventoryLine::TYPE_UNEXPECTED_FOUND)->count();
        $unchecked = $lines->where('result', ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA)->count();
        $checked = $total - $unchecked;
        $lengkap = $lines->where('result', ArchiveInventoryLine::RESULT_LENGKAP)->count();
        $dipinjam = $lines->where('result', ArchiveInventoryLine::RESULT_DIPINJAM)->count();
        $salahLokasi = $lines->where('result', ArchiveInventoryLine::RESULT_SALAH_LOKASI)->count();
        $rusak = $lines->where('result', ArchiveInventoryLine::RESULT_RUSAK)->count();
        $tidakDitemukan = $lines->where('result', ArchiveInventoryLine::RESULT_TIDAK_DITEMUKAN)->count();
        $discrepancies = $dipinjam + $salahLokasi + $rusak + $tidakDitemukan;
        $needsReview = $lines->filter(static fn (ArchiveInventoryLine $l): bool => (bool) $l->getAttribute('needs_review'))->count();
        $hasUnreviewedDrift = ($needsReview > 0) || ($unreviewedNewVisibleCount > 0);

        $progressPercent = $total === 0
            ? 0
            : (int) floor(($checked / $total) * 100);

        return [
            'total_visible' => $total,
            'expected_visible' => $expected,
            'unexpected_visible' => $unexpected,
            'checked' => $checked,
            'unchecked' => $unchecked,
            'progress_percent' => $progressPercent,
            'lengkap' => $lengkap,
            'dipinjam' => $dipinjam,
            'salah_lokasi' => $salahLokasi,
            'rusak' => $rusak,
            'tidak_ditemukan' => $tidakDitemukan,
            'discrepancy_count' => $discrepancies,
            'needs_review_count' => $needsReview,
            'unreviewed_new_items_count' => $unreviewedNewVisibleCount,
            'has_unreviewed_drift' => $hasUnreviewedDrift,
            'all_checked' => $unchecked === 0,
            'has_discrepancies' => $discrepancies > 0,
            'all_complete' => $total > 0 && $unchecked === 0 && $discrepancies === 0 && ! $hasUnreviewedDrift,
            'has_no_visible_items' => $total === 0,
        ];
    }

    /**
     * @return array<string, int|bool>
     */
    private function emptySummary(): array
    {
        return $this->computeSummaryFromLines(collect(), 0);
    }
}
