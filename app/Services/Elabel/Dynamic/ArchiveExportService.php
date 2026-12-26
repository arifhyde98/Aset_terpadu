<?php

namespace App\Services\Elabel\Dynamic;

use App\Jobs\Elabel\Dynamic\ProcessArchiveExportJob;
use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ArchiveExportService
{
    public function __construct(
        private ArchiveCatalogQuery $catalog,
        private ArchiveFeatureFlag $features,
        private ArchiveUnitContext $unitContext,
        private ArchiveEventLogger $events
    ) {}

    public function sanitizeSpreadsheetCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $first = $str[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function requestCatalogExport(
        ArchiveUnit $unit,
        User $actor,
        array $filters = [],
        string $format = 'csv',
        ?string $idempotencyKey = null
    ): ArchiveBatch {
        $format = strtolower(trim($format));
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'format' => ['Format ekspor harus csv atau xlsx.'],
            ]);
        }

        $sanitizedFilters = [
            'type_id' => ! empty($filters['type_id']) ? (int) $filters['type_id'] : (! empty($filters['archive_type_id']) ? (int) $filters['archive_type_id'] : null),
            'tahun' => ! empty($filters['tahun']) ? (int) $filters['tahun'] : null,
            'medium' => (string) ($filters['medium'] ?? ''),
            'access_level' => (string) ($filters['access_level'] ?? ''),
            'q' => trim((string) ($filters['q'] ?? '')),
            'digital' => ($filters['digital'] ?? null) === 'missing' ? 'missing' : null,
        ];

        $idemKey = trim((string) $idempotencyKey);
        if ($idemKey === '') {
            $idemKey = hash('sha256', json_encode([
                $unit->id,
                $actor->id,
                $format,
                $sanitizedFilters,
                now()->utc()->format('YmdHis'),
                (string) Str::uuid(),
            ], JSON_THROW_ON_ERROR));
        }

        $existing = ArchiveBatch::query()
            ->where('unit_id', $unit->id)
            ->where('kind', ArchiveBatch::KIND_EXPORT_CATALOG)
            ->where('idempotency_key', $idemKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        try {
            $batch = ArchiveBatch::create([
                'unit_id' => $unit->id,
                'actor_id' => $actor->id,
                'archive_type_id' => $sanitizedFilters['type_id'],
                'kind' => ArchiveBatch::KIND_EXPORT_CATALOG,
                'kode' => $this->generateBatchCode($unit),
                'idempotency_key' => $idemKey,
                'payload_meta' => [
                    'format' => $format,
                    'filters' => $sanitizedFilters,
                ],
                'state' => ArchiveBatch::STATE_QUEUED,
                'lock_version' => 1,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            $raceExisting = ArchiveBatch::query()
                ->where('unit_id', $unit->id)
                ->where('kind', ArchiveBatch::KIND_EXPORT_CATALOG)
                ->where('idempotency_key', $idemKey)
                ->first();

            if ($raceExisting) {
                $raceExisting->wasRecentlyCreated = false;

                return $raceExisting;
            }

            throw $e;
        }

        ProcessArchiveExportJob::dispatch($batch->id);

        $fresh = $batch->fresh(['actor']);
        if ($fresh) {
            $fresh->wasRecentlyCreated = true;

            return $fresh;
        }

        return $batch;
    }

    public function executeExportBatch(int $batchId): ArchiveBatch
    {
        $batch = ArchiveBatch::findOrFail($batchId);

        if ($batch->state === ArchiveBatch::STATE_COMPLETED && ! empty($batch->result_path)) {
            return $batch;
        }

        if (! $this->features->isBatchUnitEnabled((int) $batch->unit_id)) {
            $meta = is_array($batch->payload_meta) ? $batch->payload_meta : [];
            $meta['failure_reason'] = 'Fitur batch dinonaktifkan saat pekerjaan dijalankan.';
            $batch->update([
                'state' => ArchiveBatch::STATE_FAILED,
                'payload_meta' => $meta,
                'lock_version' => $batch->lock_version + 1,
            ]);

            $this->events->log(
                action: 'batch_export_blocked',
                subjectType: ArchiveBatch::class,
                subjectId: $batch->id,
                unitId: $batch->unit_id,
                oldData: null,
                newData: ['kode' => $batch->kode, 'reason' => 'feature_disabled'],
                actor: null
            );

            return $batch->fresh();
        }

        $actor = $batch->actor_id ? User::find($batch->actor_id) : null;
        $unit = ArchiveUnit::find($batch->unit_id);

        if (! $actor || ! $unit || ! $unit->active || ! $this->unitContext->hasAccessToUnit($actor, (int) $unit->id)) {
            $meta = is_array($batch->payload_meta) ? $batch->payload_meta : [];
            $meta['failure_reason'] = 'Akses unit pengguna telah dicabut.';
            $batch->update([
                'state' => ArchiveBatch::STATE_FAILED,
                'payload_meta' => $meta,
                'lock_version' => $batch->lock_version + 1,
            ]);

            $this->events->log(
                action: 'batch_export_blocked',
                subjectType: ArchiveBatch::class,
                subjectId: $batch->id,
                unitId: $batch->unit_id,
                oldData: null,
                newData: ['kode' => $batch->kode, 'reason' => 'unit_access_revoked'],
                actor: $actor
            );

            return $batch->fresh();
        }

        $meta = is_array($batch->payload_meta) ? $batch->payload_meta : [];
        $format = in_array(($meta['format'] ?? 'csv'), ['csv', 'xlsx'], true) ? (string) $meta['format'] : 'csv';
        $filters = is_array($meta['filters'] ?? null) ? $meta['filters'] : [];

        $items = $this->catalog->filtered($actor, $unit, $filters)
            ->with(['archiveType:id,kode,nama', 'box:id,nomor_box', 'folder:id,kode'])
            ->orderBy('id')
            ->get();

        $headers = [
            'register_no',
            'jenis_arsip',
            'nomor_dokumen',
            'nama_dokumen',
            'tahun_dokumen',
            'medium',
            'access_level',
            'lifecycle',
            'nomor_box',
            'kode_map',
            'keterangan',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                $this->sanitizeSpreadsheetCell($item->register_no),
                $this->sanitizeSpreadsheetCell($item->archiveType?->nama ?? ''),
                $this->sanitizeSpreadsheetCell($item->nomor_dokumen),
                $this->sanitizeSpreadsheetCell($item->nama_dokumen),
                (string) ($item->tahun_dokumen ?? ''),
                $this->sanitizeSpreadsheetCell($item->medium),
                $this->sanitizeSpreadsheetCell($item->access_level),
                $this->sanitizeSpreadsheetCell($item->lifecycle),
                $this->sanitizeSpreadsheetCell($item->box?->nomor_box ?? ''),
                $this->sanitizeSpreadsheetCell($item->folder?->kode ?? ''),
                $this->sanitizeSpreadsheetCell($item->keterangan ?? ''),
            ];
        }

        $relativePath = "dynamic/{$unit->id}/exports/".Str::uuid().'.'.$format;
        $disk = 'local';

        if ($format === 'xlsx') {
            $export = new class($headers, $rows) implements FromArray, WithHeadings
            {
                /**
                 * @param  array<int, string>  $headings
                 * @param  array<int, array<int, string>>  $rows
                 */
                public function __construct(private array $headings, private array $rows) {}

                public function headings(): array
                {
                    return $this->headings;
                }

                public function array(): array
                {
                    return $this->rows;
                }
            };

            $binary = Excel::raw($export, ExcelWriter::XLSX);
            Storage::disk($disk)->put($relativePath, $binary);
        } else {
            $stream = fopen('php://temp', 'r+');
            if ($stream === false) {
                throw new \RuntimeException('Gagal membuka stream sementara untuk ekspor CSV.');
            }
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers);
            foreach ($rows as $r) {
                fputcsv($stream, $r);
            }
            rewind($stream);
            $csvContent = (string) stream_get_contents($stream);
            fclose($stream);
            Storage::disk($disk)->put($relativePath, $csvContent);
        }

        $checksum = hash('sha256', (string) Storage::disk($disk)->get($relativePath));

        $batch->update([
            'payload_meta' => array_merge($meta, ['exported_item_ids' => $items->modelKeys()]),
            'result_path' => $relativePath,
            'result_checksum' => $checksum,
            'total_rows' => count($rows),
            'processed_rows' => count($rows),
            'state' => ArchiveBatch::STATE_COMPLETED,
            'committed_at' => now()->utc(),
            'expires_at' => now()->utc()->addHours(24),
            'lock_version' => $batch->lock_version + 1,
        ]);

        $this->events->log(
            action: 'batch_export_completed',
            subjectType: ArchiveBatch::class,
            subjectId: $batch->id,
            unitId: $unit->id,
            oldData: ['state' => ArchiveBatch::STATE_QUEUED],
            newData: [
                'kode' => $batch->kode,
                'format' => $format,
                'total_rows' => count($rows),
            ],
            actor: $actor
        );

        return $batch->fresh();
    }

    public function downloadExport(ArchiveUnit $unit, ArchiveBatch $batch, User $actor): StreamedResponse|BinaryFileResponse
    {
        if ((int) $batch->unit_id !== (int) $unit->id || $batch->kind !== ArchiveBatch::KIND_EXPORT_CATALOG) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        if ((int) $batch->actor_id !== (int) $actor->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        if (! $this->unitContext->hasAccessToUnit($actor, (int) $unit->id)) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        if ($batch->expires_at !== null && $batch->expires_at->isPast()) {
            if ($batch->state !== ArchiveBatch::STATE_EXPIRED) {
                $batch->update(['state' => ArchiveBatch::STATE_EXPIRED]);
            }
            abort(410, 'Tautan unduh hasil ekspor telah kedaluwarsa.');
        }

        if ($batch->state !== ArchiveBatch::STATE_COMPLETED || ! $batch->result_path) {
            throw new ConflictHttpException('Berkas hasil ekspor belum selesai atau tidak tersedia.');
        }

        // Periksa seluruh cakupan berkas, termasuk jika izin dicabut setelah antrean selesai.
        $ids = $batch->payload_meta['exported_item_ids'] ?? null;
        if (! is_array($ids) || count($ids) !== (int) $batch->total_rows) {
            throw new ConflictHttpException('Cakupan ekspor tidak tersedia. Buat ekspor baru.');
        }
        foreach (array_chunk($ids, 500) as $chunk) {
            if ($this->catalog->visibleTo($actor, $unit)->whereKey($chunk)->count() !== count($chunk)) {
                abort(403, 'Cakupan akses berubah. Buat ekspor baru.');
            }
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($batch->result_path)) {
            throw new ConflictHttpException('Berkas hasil ekspor tidak ditemukan di penyimpanan privat.');
        }

        $actualChecksum = hash('sha256', (string) $disk->get($batch->result_path));
        if ($batch->result_checksum !== null && ! hash_equals($batch->result_checksum, $actualChecksum)) {
            throw new ConflictHttpException('Integritas berkas hasil ekspor tidak valid.');
        }

        $meta = is_array($batch->payload_meta) ? $batch->payload_meta : [];
        $format = in_array(($meta['format'] ?? 'csv'), ['csv', 'xlsx'], true) ? (string) $meta['format'] : 'csv';
        $safeKode = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $batch->kode) ?: 'ekspor';

        $this->events->log(
            action: 'batch_export_downloaded',
            subjectType: ArchiveBatch::class,
            subjectId: $batch->id,
            unitId: $unit->id,
            oldData: null,
            newData: ['kode' => $batch->kode, 'format' => $format],
            actor: $actor
        );

        return $disk->download($batch->result_path, "ekspor-katalog-{$safeKode}.{$format}");
    }

    private function generateBatchCode(ArchiveUnit $unit): string
    {
        $prefix = 'EXP-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $unit->kode) ?: 'UNIT');
        $date = now()->utc()->format('Ymd');

        return $prefix.'-'.$date.'-'.strtoupper(substr((string) Str::ulid(), -6));
    }
}
