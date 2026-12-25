<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveBatchRow;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ArchiveBatchQuery
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateImportBatchesForUnit(ArchiveUnit $unit, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ArchiveBatch::query()
            ->forUnit($unit->id)
            ->where('kind', ArchiveBatch::KIND_IMPORT_ITEMS)
            ->with([
                'actor:id,name',
                'archiveType:id,kode,nama',
                'typeVersion:id,version',
            ])
            ->orderByDesc('id');

        $state = (string) ($filters['state'] ?? '');
        if ($state !== '' && in_array($state, ArchiveBatch::STATES, true)) {
            $query->where('state', $state);
        }

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('kode', 'LIKE', "%{$keyword}%")
                    ->orWhere('source_filename', 'LIKE', "%{$keyword}%");
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateUploadAndExportBatchesForUnit(ArchiveUnit $unit, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ArchiveBatch::query()
            ->forUnit($unit->id)
            ->whereIn('kind', [ArchiveBatch::KIND_UPLOAD_FILES, ArchiveBatch::KIND_EXPORT_CATALOG])
            ->with([
                'actor:id,name',
                'archiveType:id,kode,nama',
            ])
            ->orderByDesc('id');

        $kind = (string) ($filters['kind'] ?? '');
        if ($kind !== '' && in_array($kind, [ArchiveBatch::KIND_UPLOAD_FILES, ArchiveBatch::KIND_EXPORT_CATALOG], true)) {
            $query->where('kind', $kind);
        }

        $state = (string) ($filters['state'] ?? '');
        if ($state !== '' && in_array($state, ArchiveBatch::STATES, true)) {
            $query->where('state', $state);
        }

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('kode', 'LIKE', "%{$keyword}%")
                    ->orWhere('source_filename', 'LIKE', "%{$keyword}%");
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return Collection<int, ArchiveType>
     */
    public function activeTypesForUnit(ArchiveUnit $unit): Collection
    {
        return ArchiveType::query()
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->with('latestVersion')
            ->orderBy('nama')
            ->get();
    }

    public function batchRows(ArchiveBatch $batch, ?string $stateFilter = null, int $perPage = 50): LengthAwarePaginator
    {
        $query = ArchiveBatchRow::query()
            ->where('batch_id', $batch->id)
            ->with(['item', 'item.unit'])
            ->orderBy('row_no');

        if ($stateFilter !== null && in_array($stateFilter, ArchiveBatchRow::STATES, true)) {
            $query->where('state', $stateFilter);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @return Collection<int, ArchiveBatchRow>
     */
    public function failedOrInvalidRows(ArchiveBatch $batch): Collection
    {
        return ArchiveBatchRow::query()
            ->where('batch_id', $batch->id)
            ->whereIn('state', [ArchiveBatchRow::STATE_INVALID, ArchiveBatchRow::STATE_FAILED])
            ->with(['item', 'item.unit'])
            ->orderBy('row_no')
            ->get();
    }

    public function canViewRowDetails(ArchiveBatch $batch, ArchiveBatchRow $row, User $user): bool
    {
        $normalized = is_array($row->normalized_payload) ? $row->normalized_payload : [];
        $raw = is_array($row->raw_payload) ? $row->raw_payload : [];
        $accessLevel = mb_strtolower(trim((string) ($normalized['access_level'] ?? ($raw['access_level'] ?? 'internal'))));
        if ($accessLevel === '') {
            $accessLevel = 'internal';
        }

        if ($accessLevel === 'internal') {
            return true;
        }

        if ($row->item !== null) {
            return Gate::forUser($user)->allows('viewMetadata', $row->item);
        }

        return (int) $batch->actor_id === (int) $user->id;
    }
}
