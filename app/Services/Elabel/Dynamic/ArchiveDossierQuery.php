<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Layanan kueri dan evaluasi kelengkapan Berkas Kegiatan (A6.1) yang patuh
 * terhadap batas unit dan izin metadata per dokumen.
 *
 * Dokumen sensitif yang tidak memiliki grant view_metadata bagi pengguna
 * tidak pernah diungkapkan nama, nomor, keberadaan tautan, hitungan, persentase,
 * maupun riwayat aktivitasnya.
 */
class ArchiveDossierQuery
{
    public function __construct(
        private ArchiveCatalogQuery $catalogQuery
    ) {}

    /**
     * Kueri dasar Berkas Kegiatan dalam unit aktif (cakupan internal unit).
     */
    public function baseForUnit(ArchiveUnit $unit): Builder
    {
        return ArchiveDossier::query()
            ->where('unit_id', $unit->id)
            ->where('access_level', ArchiveDossier::ACCESS_INTERNAL);
    }

    /**
     * Daftar Berkas Kegiatan terpaginasi dengan filter pencarian, tahun,
     * status kegiatan, dan filter kelengkapan yang aman sesuai izin pengguna.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForUser(User $user, ArchiveUnit $unit, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->baseForUnit($unit)
            ->with([
                'responsibleUser:id,name,email',
                'creator:id,name',
                'closer:id,name',
                'entries' => static function ($q): void {
                    $q->orderBy('sort_order')->orderBy('id');
                },
                'entries.archiveItem' => static function ($q): void {
                    $q->select(['id', 'unit_id', 'access_level', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'tahun_dokumen', 'medium', 'lifecycle']);
                },
            ])
            ->orderByDesc('tahun')
            ->orderByDesc('id');

        if (! empty($filters['q'])) {
            $keyword = trim((string) $filters['q']);
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('kode', 'LIKE', "%{$keyword}%")
                    ->orWhere('nama', 'LIKE', "%{$keyword}%")
                    ->orWhere('keterangan', 'LIKE', "%{$keyword}%");
            });
        }

        if (! empty($filters['tahun']) && is_numeric($filters['tahun'])) {
            $query->where('tahun', (int) $filters['tahun']);
        }

        if (! empty($filters['status']) && in_array($filters['status'], ArchiveDossier::STATUSES, true)) {
            $query->where('status', (string) $filters['status']);
        }

        $completenessFilter = isset($filters['completeness']) && in_array($filters['completeness'], ArchiveDossier::COMPLETENESS_STATUSES, true)
            ? (string) $filters['completeness']
            : null;

        // Filter kelengkapan langsung di database menggunakan cakupan visibilitas izin pengguna
        if ($completenessFilter === ArchiveDossier::COMPLETENESS_BELUM_DINILAI) {
            $query->whereDoesntHave('entries', static function (Builder $entryQ): void {
                $entryQ->where('required', true);
            });
        } elseif ($completenessFilter === ArchiveDossier::COMPLETENESS_LENGKAP) {
            $query->whereHas('entries', static function (Builder $entryQ): void {
                $entryQ->where('required', true);
            })->whereDoesntHave('entries', function (Builder $entryQ) use ($user, $unit): void {
                $entryQ->where('required', true)
                    ->where(function (Builder $unfulfilledQ) use ($user, $unit): void {
                        $unfulfilledQ->whereNull('archive_item_id')
                            ->orWhereDoesntHave('archiveItem', function (Builder $itemQ) use ($user, $unit): void {
                                $this->catalogQuery->applyVisibilityScope($itemQ, $user, $unit);
                            });
                    });
            });
        } elseif ($completenessFilter === ArchiveDossier::COMPLETENESS_BELUM_LENGKAP) {
            $query->whereHas('entries', function (Builder $entryQ) use ($user, $unit): void {
                $entryQ->where('required', true)
                    ->where(function (Builder $unfulfilledQ) use ($user, $unit): void {
                        $unfulfilledQ->whereNull('archive_item_id')
                            ->orWhereDoesntHave('archiveItem', function (Builder $itemQ) use ($user, $unit): void {
                                $this->catalogQuery->applyVisibilityScope($itemQ, $user, $unit);
                            });
                    });
            });
        }

        $paginator = $query->paginate($perPage)->withQueryString();
        $visibleItemIds = $this->visibleItemIdMapForEntries($user, $unit, $paginator->getCollection()->flatMap->entries);

        $paginator->getCollection()->each(function (ArchiveDossier $dossier) use ($visibleItemIds): void {
            $dossier->setAttribute('progress_summary', $this->computeProgress($dossier->entries, $visibleItemIds));
        });

        return $paginator;
    }

    /**
     * Hitung ringkasan progres kelengkapan dan petakan daftar persyaratan
     * secara aman terhadap izin metadata pengguna.
     *
     * @return array{
     *     progress: array{
     *         status: string,
     *         label: string,
     *         percent: int|null,
     *         required_total: int,
     *         required_fulfilled: int,
     *         optional_total: int,
     *         optional_fulfilled: int,
     *         total_entries: int,
     *         fulfilled_entries: int
     *     },
     *     entries: Collection<int, array<string, mixed>>,
     *     can_close_full_scope: bool
     * }
     */
    public function presentDetail(User $user, ArchiveUnit $unit, ArchiveDossier $dossier): array
    {
        $dossier->loadMissing([
            'responsibleUser:id,name,email',
            'creator:id,name,email',
            'closer:id,name,email',
            'entries' => static function ($q): void {
                $q->orderBy('sort_order')->orderBy('id');
            },
            'entries.archiveItem' => static function ($q): void {
                $q->select(['id', 'unit_id', 'archive_type_id', 'access_level', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'tahun_dokumen', 'medium', 'lifecycle']);
            },
            'entries.archiveItem.archiveType:id,kode,nama',
            'entries.archiveItem.loans' => static function ($q): void {
                $q->select(['id', 'archive_item_id', 'jenis_layanan', 'status_persetujuan', 'returned_at'])
                    ->where('jenis_layanan', 'pinjam_fisik')
                    ->where('status_persetujuan', 'approved')
                    ->whereNull('returned_at');
            },
        ]);

        $visibleItemIds = $this->visibleItemIdMapForEntries($user, $unit, $dossier->entries);
        $progress = $this->computeProgress($dossier->entries, $visibleItemIds);

        $hasUnauthorizedLinkedItem = false;

        $presentedEntries = $dossier->entries->map(function (ArchiveDossierEntry $entry) use ($visibleItemIds, &$hasUnauthorizedLinkedItem): array {
            $item = $entry->archiveItem;
            $hasRawLink = $entry->archive_item_id !== null && $item !== null;
            $canSeeItem = $hasRawLink && isset($visibleItemIds[(int) $entry->archive_item_id]);

            if ($hasRawLink && ! $canSeeItem) {
                $hasUnauthorizedLinkedItem = true;
            }

            // Jangan ungkapkan tautan atau identitas dokumen sensitif yang tidak berhak dilihat pengguna
            return [
                'id' => $entry->id,
                'expected_label' => $entry->expected_label,
                'required' => (bool) $entry->required,
                'sort_order' => (int) $entry->sort_order,
                'is_linked' => $canSeeItem,
                'status_label' => $canSeeItem ? 'Terpenuhi' : 'Belum Terpenuhi',
                'item' => $canSeeItem ? [
                    'id' => $item->id,
                    'register_no' => $item->register_no,
                    'nomor_dokumen' => $item->nomor_dokumen,
                    'nama_dokumen' => $item->nama_dokumen,
                    'tahun_dokumen' => $item->tahun_dokumen,
                    'medium' => $item->medium,
                    'lifecycle' => $item->lifecycle,
                    'is_on_loan' => $item->relationLoaded('loans') && $item->loans->isNotEmpty(),
                    'access_level' => $item->access_level,
                    'type_name' => $item->archiveType?->nama,
                ] : null,
            ];
        })->values();

        return [
            'progress' => $progress,
            'entries' => $presentedEntries,
            'can_close_full_scope' => ! $dossier->isClosed()
                && ! $hasUnauthorizedLinkedItem
                && Gate::forUser($user)->allows('close', $dossier),
        ];
    }

    /**
     * Ambil riwayat aktivitas Berkas Kegiatan yang telah disaring dari jejak
     * dokumen sensitif yang tidak berhak dilihat pengguna.
     *
     * @return Collection<int, ArchiveEvent>
     */
    public function activityHistoryForUser(User $user, ArchiveUnit $unit, ArchiveDossier $dossier, int $limit = 30): Collection
    {
        $hiddenItemIds = ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('access_level', '!=', 'internal')
            ->whereDoesntHave('activeGrants', static function (Builder $g) use ($user): void {
                $g->where('user_id', $user->id)
                    ->where('ability', 'view_metadata');
            })
            ->pluck('id');

        $query = ArchiveEvent::query()
            ->where('unit_id', $unit->id)
            ->where('subject_type', ArchiveDossier::class)
            ->where('subject_id', $dossier->id)
            ->with('actor:id,name,email')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($hiddenItemIds->isNotEmpty()) {
            $query->where(static function (Builder $newQ) use ($hiddenItemIds): void {
                $newQ->whereNull('new_data->archive_item_id')
                    ->orWhereNotIn('new_data->archive_item_id', $hiddenItemIds);
            })->where(static function (Builder $oldQ) use ($hiddenItemIds): void {
                $oldQ->whereNull('old_data->archive_item_id')
                    ->orWhereNotIn('old_data->archive_item_id', $hiddenItemIds);
            });
        }

        return $query->limit($limit)->get();
    }

    /**
     * Ambil peta metadata aman [archive_item_id => [...]] khusus dokumen yang
     * dirujuk pada daftar riwayat aktivitas dan sah dilihat oleh pengguna saat ini.
     *
     * @param  Collection<int, ArchiveEvent>  $events
     * @return array<int, array{id: int, register_no: string|null, nomor_dokumen: string, nama_dokumen: string}>
     */
    public function visibleActivityItemsForUser(User $user, ArchiveUnit $unit, Collection $events): array
    {
        $itemIds = [];
        foreach ($events as $event) {
            foreach (['old_data', 'new_data'] as $field) {
                $payload = $event->{$field};
                if (is_array($payload) && isset($payload['archive_item_id']) && is_numeric($payload['archive_item_id'])) {
                    $id = (int) $payload['archive_item_id'];
                    if ($id > 0) {
                        $itemIds[$id] = $id;
                    }
                }
            }
        }

        if (empty($itemIds)) {
            return [];
        }

        return $this->catalogQuery->visibleTo($user, $unit)
            ->whereIn('id', array_values($itemIds))
            ->get(['id', 'register_no', 'nomor_dokumen', 'nama_dokumen'])
            ->keyBy('id')
            ->map(static fn (ArchiveItem $it): array => [
                'id' => $it->id,
                'register_no' => $it->register_no,
                'nomor_dokumen' => $it->nomor_dokumen,
                'nama_dokumen' => $it->nama_dokumen,
            ])
            ->all();
    }

    /**
     * Cari dokumen terdaftar di unit aktif yang berhak dilihat pengguna untuk ditautkan.
     *
     * @return Collection<int, ArchiveItem>
     */
    public function searchLinkableItems(User $user, ArchiveUnit $unit, ArchiveDossier $dossier, ?string $keyword = null, int $limit = 20): Collection
    {
        $alreadyLinkedIds = $dossier->entries()
            ->whereNotNull('archive_item_id')
            ->pluck('archive_item_id')
            ->all();

        $query = $this->catalogQuery->visibleTo($user, $unit)
            ->with('archiveType:id,kode,nama')
            ->orderByDesc('id');

        if (! empty($alreadyLinkedIds)) {
            $query->whereNotIn('id', $alreadyLinkedIds);
        }

        $trimmed = trim((string) $keyword);
        if ($trimmed !== '') {
            $query->where(static function (Builder $q) use ($trimmed): void {
                $q->where('register_no', 'LIKE', "%{$trimmed}%")
                    ->orWhere('nomor_dokumen', 'LIKE', "%{$trimmed}%")
                    ->orWhere('nama_dokumen', 'LIKE', "%{$trimmed}%");
            });
        }

        return $query->limit($limit)->get([
            'id',
            'unit_id',
            'archive_type_id',
            'register_no',
            'nomor_dokumen',
            'nama_dokumen',
            'tahun_dokumen',
            'medium',
            'access_level',
            'lifecycle',
        ]);
    }

    /**
     * Hitung progres kelengkapan berdasarkan persyaratan wajib yang terpenuhi
     * dalam cakupan dokumen yang sah dilihat pengguna.
     *
     * @param  Collection<int, ArchiveDossierEntry>  $entries
     * @param  array<int, int>  $visibleItemIds
     * @return array{
     *     status: string,
     *     label: string,
     *     percent: int|null,
     *     required_total: int,
     *     required_fulfilled: int,
     *     optional_total: int,
     *     optional_fulfilled: int,
     *     total_entries: int,
     *     fulfilled_entries: int
     * }
     */
    public function computeProgress(Collection $entries, array $visibleItemIds): array
    {
        $requiredTotal = 0;
        $requiredFulfilled = 0;
        $optionalTotal = 0;
        $optionalFulfilled = 0;

        foreach ($entries as $entry) {
            $isFulfilled = $entry->archive_item_id !== null && isset($visibleItemIds[(int) $entry->archive_item_id]);

            if ($entry->required) {
                $requiredTotal++;
                if ($isFulfilled) {
                    $requiredFulfilled++;
                }
            } else {
                $optionalTotal++;
                if ($isFulfilled) {
                    $optionalFulfilled++;
                }
            }
        }

        if ($requiredTotal === 0) {
            $status = ArchiveDossier::COMPLETENESS_BELUM_DINILAI;
            $label = 'Belum Dinilai';
            $percent = null;
        } elseif ($requiredFulfilled === $requiredTotal) {
            $status = ArchiveDossier::COMPLETENESS_LENGKAP;
            $label = 'Lengkap';
            $percent = 100;
        } else {
            $status = ArchiveDossier::COMPLETENESS_BELUM_LENGKAP;
            $label = 'Belum Lengkap';
            $percent = (int) floor(($requiredFulfilled / $requiredTotal) * 100);
        }

        return [
            'status' => $status,
            'label' => $label,
            'percent' => $percent,
            'required_total' => $requiredTotal,
            'required_fulfilled' => $requiredFulfilled,
            'optional_total' => $optionalTotal,
            'optional_fulfilled' => $optionalFulfilled,
            'total_entries' => $requiredTotal + $optionalTotal,
            'fulfilled_entries' => $requiredFulfilled + $optionalFulfilled,
        ];
    }

    /**
     * Kembalikan peta [archive_item_id => index] yang sah dilihat (view_metadata) oleh pengguna pada unit aktif.
     *
     * @param  Collection<int, ArchiveDossierEntry>  $entries
     * @return array<int, int>
     */
    private function visibleItemIdMapForEntries(User $user, ArchiveUnit $unit, Collection $entries): array
    {
        $itemIds = $entries
            ->pluck('archive_item_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($itemIds)) {
            return [];
        }

        return $this->catalogQuery->visibleTo($user, $unit)
            ->whereIn('id', $itemIds)
            ->pluck('id')
            ->flip()
            ->all();
    }
}
