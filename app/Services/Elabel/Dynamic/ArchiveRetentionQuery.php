<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ArchiveRetentionQuery
{
    public function __construct(private ArchiveCatalogQuery $catalog) {}

    /**
     * @return Collection<int, ArchiveRetentionRule>
     */
    public function rulesForUnit(ArchiveUnit $unit): Collection
    {
        return ArchiveRetentionRule::query()
            ->forUnit($unit->id)
            ->with(['archiveType:id,kode,nama', 'approvedBy:id,name', 'createdBy:id,name'])
            ->orderBy('archive_type_id')
            ->orderByDesc('version')
            ->get();
    }

    /**
     * @return Collection<int, ArchiveType>
     */
    public function activeTypesForUnit(ArchiveUnit $unit): Collection
    {
        return ArchiveType::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->orderBy('nama')
            ->get(['id', 'kode', 'nama']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{counts: array<string, int>, rows: LengthAwarePaginator}
     */
    public function reviewsForUnit(User $user, ArchiveUnit $unit, array $filters = [], int $perPage = 20): array
    {
        $visibleItemIdsQuery = $this->catalog->visibleTo($user, $unit)->select('id');

        $baseQuery = ArchiveRetentionReview::query()
            ->forUnit($unit->id)
            ->whereIn('archive_item_id', $visibleItemIdsQuery);

        $rawCounts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->map(static fn ($c): int => (int) $c)
            ->all();

        $counts = [
            'aktif' => $rawCounts[ArchiveRetentionReview::STATUS_AKTIF] ?? 0,
            'inaktif' => $rawCounts[ArchiveRetentionReview::STATUS_INAKTIF] ?? 0,
            'ditahan' => $rawCounts[ArchiveRetentionReview::STATUS_DITAHAN] ?? 0,
            'usulan' => $rawCounts[ArchiveRetentionReview::STATUS_USULAN] ?? 0,
            'diputuskan' => $rawCounts[ArchiveRetentionReview::STATUS_DIPUTUSKAN] ?? 0,
        ];
        $counts['total'] = array_sum($counts);

        $query = (clone $baseQuery)->with([
            'item:id,unit_id,archive_type_id,register_no,nomor_dokumen,nama_dokumen,access_level,lifecycle',
            'item.archiveType:id,kode,nama',
            'rule:id,version,basis,final_disposition,approved_at',
            'heldBy:id,name',
            'decidedBy:id,name',
        ]);

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && in_array($status, ArchiveRetentionReview::STATUSES, true)) {
            $query->where('status', $status);
        }

        $typeId = ! empty($filters['archive_type_id']) ? (int) $filters['archive_type_id'] : 0;
        if ($typeId > 0) {
            $query->whereHas('item', static fn (Builder $q) => $q->where('archive_type_id', $typeId));
        }

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->whereHas('item', static function (Builder $q) use ($keyword): void {
                $q->where('register_no', 'LIKE', "%{$keyword}%")
                    ->orWhere('nomor_dokumen', 'LIKE', "%{$keyword}%")
                    ->orWhere('nama_dokumen', 'LIKE', "%{$keyword}%");
            });
        }

        $rows = $query
            ->orderByRaw("CASE WHEN status = 'usulan' THEN 0 WHEN status = 'ditahan' THEN 1 WHEN status = 'inaktif' THEN 2 WHEN status = 'aktif' THEN 3 ELSE 4 END")
            ->orderBy('due_on')
            ->orderBy('id')
            ->paginate($perPage, total: $typeId === 0 && $keyword === '' ? ($counts[$status] ?? $counts['total']) : null)
            ->withQueryString();

        return [
            'counts' => $counts,
            'rows' => $rows,
        ];
    }
}
