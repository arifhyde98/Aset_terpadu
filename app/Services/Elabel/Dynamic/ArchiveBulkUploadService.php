<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveBatchRow;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArchiveBulkUploadService
{
    private const MAX_FILES_PER_BATCH = 50;

    public function __construct(
        private ArchiveFileService $files,
        private ArchiveEventLogger $events
    ) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, string|null>|null  $registerNos
     */
    public function processBulkUpload(
        ArchiveUnit $unit,
        array $files,
        User $actor,
        ?array $registerNos = null,
        ?string $idempotencyKey = null
    ): ArchiveBatch {
        if (! $unit->active) {
            throw ValidationException::withMessages([
                'unit' => ['Unit pengelola arsip belum aktif.'],
            ]);
        }

        $files = array_values(array_filter($files, static fn ($f): bool => $f instanceof UploadedFile));
        if (empty($files)) {
            throw ValidationException::withMessages([
                'files' => ['Minimal satu berkas wajib diunggah.'],
            ]);
        }

        if (count($files) > self::MAX_FILES_PER_BATCH) {
            throw ValidationException::withMessages([
                'files' => ['Jumlah berkas dalam satu unggahan massal maksimal '.self::MAX_FILES_PER_BATCH.' berkas.'],
            ]);
        }

        $idemKey = trim((string) $idempotencyKey);
        if ($idemKey === '') {
            $sigParts = [$unit->id, $actor->id];
            foreach ($files as $idx => $f) {
                $sigParts[] = $idx.':'.$f->getClientOriginalName().':'.(hash_file('sha256', (string) $f->getRealPath()) ?: $f->getSize());
            }
            $idemKey = hash('sha256', implode('|', $sigParts));
        }

        $existing = ArchiveBatch::query()
            ->where('unit_id', $unit->id)
            ->where('kind', ArchiveBatch::KIND_UPLOAD_FILES)
            ->where('idempotency_key', $idemKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        // Resolusi nomor register per file & deteksi konflik dalam 1 batch
        $resolvedRegs = [];
        $regCounts = [];
        foreach ($files as $idx => $file) {
            $manual = is_array($registerNos) && isset($registerNos[$idx]) ? trim((string) $registerNos[$idx]) : '';
            $regNo = $manual !== '' ? $manual : trim((string) pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
            $resolvedRegs[$idx] = $regNo;
            if ($regNo !== '') {
                $key = mb_strtolower($regNo);
                $regCounts[$key] = ($regCounts[$key] ?? 0) + 1;
            }
        }

        try {
            $batch = DB::transaction(function () use ($unit, $actor, $files, $idemKey): ArchiveBatch {
                return ArchiveBatch::create([
                    'unit_id' => $unit->id,
                    'actor_id' => $actor->id,
                    'kind' => ArchiveBatch::KIND_UPLOAD_FILES,
                    'kode' => $this->generateBatchCode($unit),
                    'source_filename' => count($files).' berkas',
                    'idempotency_key' => $idemKey,
                    'payload_meta' => ['file_count' => count($files)],
                    'state' => ArchiveBatch::STATE_PROCESSING,
                    'total_rows' => count($files),
                    'valid_rows' => 0,
                    'invalid_rows' => 0,
                    'processed_rows' => 0,
                    'expires_at' => now()->utc()->addDays(7),
                    'lock_version' => 1,
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            $raceExisting = ArchiveBatch::query()
                ->where('unit_id', $unit->id)
                ->where('kind', ArchiveBatch::KIND_UPLOAD_FILES)
                ->where('idempotency_key', $idemKey)
                ->first();

            if ($raceExisting) {
                $raceExisting->wasRecentlyCreated = false;

                return $raceExisting;
            }

            throw $e;
        }

        $committedCount = 0;
        $failedCount = 0;

        foreach ($files as $idx => $file) {
            $rowNo = $idx + 1;
            $regNo = $resolvedRegs[$idx];
            $filename = $file->getClientOriginalName();
            $rawPayload = [
                'filename' => $filename,
                'register_no' => $regNo,
                'nomor_dokumen' => $regNo,
                'nama_dokumen' => $filename,
            ];

            if ($regNo === '') {
                $failedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'errors' => ['Nomor register tidak dapat ditentukan dari nama berkas.'],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);

                continue;
            }

            if (($regCounts[mb_strtolower($regNo)] ?? 0) > 1) {
                $failedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'errors' => ['Konflik: lebih dari satu berkas menunjuk nomor register yang sama dalam satu unggahan massal.'],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);

                continue;
            }

            $item = ArchiveItem::query()
                ->where('unit_id', $unit->id)
                ->where('register_no', $regNo)
                ->with('unit')
                ->first();

            if (! $item) {
                $failedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'errors' => ['Nomor register tidak ditemukan pada unit aktif.'],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);

                continue;
            }

            if (! Gate::forUser($actor)->allows('edit', $item)) {
                $failedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'normalized_payload' => [
                        'access_level' => $item->access_level,
                    ],
                    'errors' => ['Anda tidak memiliki izin untuk mengunggah berkas pada dokumen ini.'],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);

                continue;
            }

            try {
                $attachment = $this->files->uploadVersion($item, $unit, $file, $actor, 'primary', 'main');
                $committedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'normalized_payload' => [
                        'access_level' => $item->access_level,
                        'version' => (int) $attachment->version,
                        'checksum' => $attachment->checksum,
                        'file_title' => $attachment->file_title,
                    ],
                    'archive_item_id' => $item->id,
                    'state' => ArchiveBatchRow::STATE_COMMITTED,
                ]);
            } catch (ValidationException $ve) {
                $failedCount++;
                $msgs = [];
                foreach ($ve->errors() as $errGroup) {
                    foreach ($errGroup as $m) {
                        $msgs[] = $m;
                    }
                }
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'normalized_payload' => ['access_level' => $item->access_level],
                    'errors' => ! empty($msgs) ? array_values(array_unique($msgs)) : [$ve->getMessage()],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);
            } catch (\Throwable $e) {
                $failedCount++;
                ArchiveBatchRow::create([
                    'batch_id' => $batch->id,
                    'row_no' => $rowNo,
                    'raw_payload' => $rawPayload,
                    'normalized_payload' => ['access_level' => $item->access_level],
                    'errors' => [$e->getMessage()],
                    'state' => ArchiveBatchRow::STATE_FAILED,
                ]);
            }
        }

        $finalState = $failedCount === 0
            ? ArchiveBatch::STATE_COMPLETED
            : ($committedCount > 0 ? ArchiveBatch::STATE_COMPLETED_WITH_ERRORS : ArchiveBatch::STATE_FAILED);

        $batch->update([
            'state' => $finalState,
            'valid_rows' => $committedCount,
            'invalid_rows' => $failedCount,
            'processed_rows' => $committedCount,
            'committed_at' => now()->utc(),
            'lock_version' => $batch->lock_version + 1,
        ]);

        $this->events->log(
            action: 'batch_bulk_upload_processed',
            subjectType: ArchiveBatch::class,
            subjectId: $batch->id,
            unitId: $unit->id,
            oldData: null,
            newData: [
                'kode' => $batch->kode,
                'state' => $finalState,
                'total_files' => count($files),
                'committed_rows' => $committedCount,
                'failed_rows' => $failedCount,
            ],
            actor: $actor
        );

        $fresh = $batch->fresh(['actor']);
        if ($fresh) {
            $fresh->wasRecentlyCreated = true;

            return $fresh;
        }

        return $batch;
    }

    private function generateBatchCode(ArchiveUnit $unit): string
    {
        $prefix = 'UPL-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $unit->kode) ?: 'UNIT');
        $date = now()->utc()->format('Ymd');

        return $prefix.'-'.$date.'-'.strtoupper(substr((string) Str::ulid(), -6));
    }
}
