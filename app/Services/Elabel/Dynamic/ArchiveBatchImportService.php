<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveBatchRow;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ArchiveBatchImportService
{
    private const MAX_ROWS_PER_BATCH = 500;

    private const CORE_COLUMNS = [
        'nomor_dokumen',
        'nama_dokumen',
        'tahun_dokumen',
        'medium',
        'access_level',
        'nomor_box',
        'kode_map',
        'keterangan',
    ];

    public function __construct(
        private ArchiveRegistrationService $registration,
        private ArchiveStorageService $storageSettings,
        private ArchiveBatchQuery $queries,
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

    public function downloadTemplate(ArchiveUnit $unit, int $typeId, string $format = 'csv'): StreamedResponse|BinaryFileResponse
    {
        $type = ArchiveType::with('latestVersion')->find($typeId);
        if (! $type || (int) $type->unit_id !== (int) $unit->id || ! $type->is_active) {
            throw ValidationException::withMessages([
                'archive_type_id' => ['Jenis arsip tidak ditemukan, nonaktif, atau bukan milik unit pengelola aktif.'],
            ]);
        }

        $version = $type->latestVersion;
        $versionNo = $version?->version ?? 1;
        $schemaFields = $version?->schema_fields ?? ($type->schema_fields ?? []);

        $headers = self::CORE_COLUMNS;
        $sampleRow = [
            $this->sanitizeSpreadsheetCell('DOC-001/2026'),
            $this->sanitizeSpreadsheetCell('Contoh Dokumen Arsip'),
            (string) now('Asia/Makassar')->year,
            'fisik',
            'internal',
            $this->sanitizeSpreadsheetCell('BOX-01'),
            '',
            $this->sanitizeSpreadsheetCell('Contoh pengisian impor massal'),
        ];

        foreach ($schemaFields as $field) {
            $key = (string) ($field['name'] ?? '');
            if ($key === '') {
                continue;
            }
            $headers[] = 'meta_'.$key;
            $sampleRow[] = $this->sanitizeSpreadsheetCell($this->sampleValueForField($field));
        }

        $safeKode = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $type->kode) ?: 'arsip';

        if (strtolower($format) === 'xlsx') {
            $export = new class($headers, [$sampleRow]) implements FromArray, WithHeadings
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

            return Excel::download($export, "template-impor-{$safeKode}-v{$versionNo}.xlsx");
        }

        return response()->streamDownload(function () use ($headers, $sampleRow): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            fputcsv($out, $sampleRow);
            fclose($out);
        }, "template-impor-{$safeKode}-v{$versionNo}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function previewImport(
        ArchiveUnit $unit,
        int $typeId,
        UploadedFile $file,
        User $actor,
        ?string $idempotencyKey = null
    ): ArchiveBatch {
        if (! $unit->active) {
            throw ValidationException::withMessages([
                'unit' => ['Unit pengelola arsip belum aktif.'],
            ]);
        }

        $type = ArchiveType::with('latestVersion')->find($typeId);
        if (! $type || (int) $type->unit_id !== (int) $unit->id || ! $type->is_active) {
            throw ValidationException::withMessages([
                'archive_type_id' => ['Jenis arsip tidak ditemukan, nonaktif, atau bukan milik unit pengelola aktif.'],
            ]);
        }

        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => ['Format berkas impor harus .csv atau .xlsx.'],
            ]);
        }

        $setting = $this->storageSettings->getSettingsForUnit($unit);
        $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);
        $unitMax = (int) ($setting->max_upload_bytes ?? $systemMax);
        $effectiveMax = $unitMax > 0 ? min($systemMax, $unitMax) : $systemMax;
        if ((int) $file->getSize() > $effectiveMax) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran berkas impor melebihi batas maksimal yang diizinkan pada unit/sistem.'],
            ]);
        }

        $version = $type->latestVersion;
        $schemaFields = $version?->schema_fields ?? ($type->schema_fields ?? []);
        $sourceChecksum = hash_file('sha256', (string) $file->getRealPath()) ?: hash('sha256', (string) $file->getClientOriginalName());

        $idemKey = trim((string) $idempotencyKey);
        if ($idemKey === '') {
            $idemKey = hash('sha256', implode('|', [
                $unit->id,
                $type->id,
                $version?->id ?? 0,
                $sourceChecksum,
            ]));
        }

        $existing = ArchiveBatch::query()
            ->where('unit_id', $unit->id)
            ->where('kind', ArchiveBatch::KIND_IMPORT_ITEMS)
            ->where('idempotency_key', $idemKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        $sheets = Excel::toArray(new class implements ToArray
        {
            public function array(array $array): array
            {
                return $array;
            }
        }, $file);

        $rawSheet = $sheets[0] ?? [];
        if (empty($rawSheet)) {
            throw ValidationException::withMessages([
                'file' => ['File impor kosong atau tidak dapat dibaca.'],
            ]);
        }

        $rawHeaders = array_shift($rawSheet);
        $headers = array_map(static function ($h): string {
            $s = (string) ($h ?? '');
            $s = preg_replace('/^\xEF\xBB\xBF/', '', $s) ?? $s;

            return trim(mb_strtolower($s));
        }, is_array($rawHeaders) ? $rawHeaders : []);

        $dataRows = [];
        foreach ($rawSheet as $row) {
            if (! is_array($row)) {
                continue;
            }
            $hasContent = false;
            foreach ($row as $cell) {
                if (trim((string) ($cell ?? '')) !== '') {
                    $hasContent = true;
                    break;
                }
            }
            if ($hasContent) {
                $dataRows[] = $row;
            }
        }

        if (empty($dataRows)) {
            throw ValidationException::withMessages([
                'file' => ['File impor tidak memiliki baris data untuk dipratinjau.'],
            ]);
        }

        if (count($dataRows) > self::MAX_ROWS_PER_BATCH) {
            throw ValidationException::withMessages([
                'file' => ['Jumlah baris data melebihi batas maksimal '.self::MAX_ROWS_PER_BATCH.' baris per batch.'],
            ]);
        }

        $allowedMetaKeys = [];
        foreach ($schemaFields as $field) {
            if (! empty($field['name'])) {
                $allowedMetaKeys[(string) $field['name']] = true;
            }
        }

        $foreignMetaKeys = [];
        foreach ($headers as $h) {
            if (str_starts_with($h, 'meta_')) {
                $metaKey = substr($h, 5);
                if ($metaKey === '' || ! isset($allowedMetaKeys[$metaKey])) {
                    $foreignMetaKeys[] = $metaKey;
                }
            }
        }

        $boxesByNomor = ArchiveBox::query()
            ->where('unit_id', $unit->id)
            ->get()
            ->keyBy(static fn (ArchiveBox $b): string => mb_strtolower(trim((string) $b->nomor_box)));

        $usedSlotsByBox = ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('lifecycle', '!=', 'keluar')
            ->whereNotNull('archive_box_id')
            ->selectRaw('archive_box_id, COUNT(*) as cnt')
            ->groupBy('archive_box_id')
            ->pluck('cnt', 'archive_box_id')
            ->map(static fn ($c): int => (int) $c)
            ->all();

        $foldersByBoxAndKode = [];
        if ($boxesByNomor->isNotEmpty()) {
            ArchiveFolder::query()
                ->whereIn('archive_box_id', $boxesByNomor->pluck('id'))
                ->get()
                ->each(static function (ArchiveFolder $f) use (&$foldersByBoxAndKode): void {
                    $key = $f->archive_box_id.'|'.mb_strtolower(trim((string) $f->kode));
                    $foldersByBoxAndKode[$key] = $f;
                });
        }

        $existingSignatures = [];
        ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('archive_type_id', $type->id)
            ->where('lifecycle', '!=', 'keluar')
            ->get(['nomor_dokumen', 'nama_dokumen', 'tahun_dokumen'])
            ->each(static function (ArchiveItem $it) use (&$existingSignatures): void {
                $sig = mb_strtolower(trim((string) $it->nomor_dokumen)).'|'.mb_strtolower(trim((string) $it->nama_dokumen)).'|'.(string) ($it->tahun_dokumen ?? '');
                $existingSignatures[$sig] = true;
            });

        $projectedBoxAdds = [];
        $seenSignatures = [];
        $preparedRows = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($dataRows as $idx => $rawCells) {
            $rowNo = $idx + 2;
            $assoc = [];
            $rowMeta = [];
            foreach ($headers as $colIdx => $colName) {
                if ($colName === '') {
                    continue;
                }
                $val = isset($rawCells[$colIdx]) ? trim((string) $rawCells[$colIdx]) : '';
                $assoc[$colName] = $val;
                if (str_starts_with($colName, 'meta_')) {
                    $metaKey = substr($colName, 5);
                    if ($metaKey !== '') {
                        $rowMeta[$metaKey] = $val;
                    }
                }
            }

            $errors = [];

            foreach ($foreignMetaKeys as $fk) {
                $errors[] = "Kolom metadata 'meta_{$fk}' tidak dikenal pada versi formulir dokumen ini.";
            }

            $nomorDokumen = trim((string) ($assoc['nomor_dokumen'] ?? ''));
            $namaDokumen = trim((string) ($assoc['nama_dokumen'] ?? ''));
            $tahunRaw = trim((string) ($assoc['tahun_dokumen'] ?? ''));
            $medium = mb_strtolower(trim((string) ($assoc['medium'] ?? '')));
            if ($medium === '') {
                $medium = 'fisik';
            }
            $accessLevel = mb_strtolower(trim((string) ($assoc['access_level'] ?? '')));
            if ($accessLevel === '') {
                $accessLevel = 'internal';
            }
            $nomorBox = trim((string) ($assoc['nomor_box'] ?? ''));
            $kodeMap = trim((string) ($assoc['kode_map'] ?? ''));
            $keterangan = trim((string) ($assoc['keterangan'] ?? ''));

            if ($nomorDokumen === '') {
                $errors[] = 'Nomor dokumen wajib diisi.';
            }
            if ($namaDokumen === '') {
                $errors[] = 'Nama dokumen wajib diisi.';
            }

            $tahunDokumen = null;
            if ($tahunRaw === '' || ! ctype_digit($tahunRaw)) {
                $errors[] = 'Tahun dokumen wajib berupa angka tahun yang valid (1900–2100).';
            } else {
                $tahunInt = (int) $tahunRaw;
                if ($tahunInt < 1900 || $tahunInt > 2100) {
                    $errors[] = 'Tahun dokumen harus berada pada rentang 1900–2100.';
                } else {
                    $tahunDokumen = $tahunInt;
                }
            }

            if ($medium !== 'fisik') {
                if (in_array($medium, ['elektronik', 'keduanya'], true)) {
                    $errors[] = "Bentuk dokumen '{$medium}' belum didukung pada impor metadata tanpa lampiran. Gunakan Tambah Arsip atau daftarkan fisik lalu unggah di Menu Upload Massal.";
                } else {
                    $errors[] = "Bentuk dokumen '{$medium}' tidak valid (wajib 'fisik').";
                }
            }

            if (! in_array($accessLevel, ArchiveItem::ACCESS_LEVELS, true)) {
                $errors[] = "Tingkat akses '{$accessLevel}' tidak valid.";
            }

            /** @var ArchiveBox|null $box */
            $box = null;
            if ($nomorBox === '') {
                $errors[] = 'Nomor box wajib diisi untuk dokumen fisik.';
            } else {
                $box = $boxesByNomor->get(mb_strtolower($nomorBox));
                if (! $box || ! $box->active) {
                    $errors[] = "Box '{$nomorBox}' tidak ditemukan atau nonaktif pada unit ini.";
                    $box = null;
                } elseif ($box->archive_type_id !== null && (int) $box->archive_type_id !== (int) $type->id) {
                    $errors[] = "Box '{$nomorBox}' terdaftar untuk jenis arsip lain.";
                    $box = null;
                } else {
                    $currentUsed = ($usedSlotsByBox[$box->id] ?? 0) + ($projectedBoxAdds[$box->id] ?? 0);
                    if ($currentUsed >= (int) $box->kapasitas_maksimal) {
                        $errors[] = "Kapasitas Box '{$box->nomor_box}' tidak mencukupi (tersisa 0 slot setelah baris sebelumnya).";
                    }
                }
            }

            $folderId = null;
            if ($kodeMap !== '') {
                if ($box === null) {
                    $errors[] = "Map '{$kodeMap}' tidak dapat divalidasi karena box tidak valid.";
                } else {
                    $folder = $foldersByBoxAndKode[$box->id.'|'.mb_strtolower($kodeMap)] ?? null;
                    if (! $folder || ! $folder->active) {
                        $errors[] = "Map '{$kodeMap}' tidak ditemukan atau nonaktif pada Box '{$box->nomor_box}'.";
                    } else {
                        $folderId = $folder->id;
                    }
                }
            }

            $validatedMeta = [];
            if (empty($foreignMetaKeys)) {
                try {
                    $validatedMeta = $this->registration->validateMetadataAgainstSchema($rowMeta, $schemaFields);
                } catch (ValidationException $ve) {
                    foreach ($ve->errors() as $msgs) {
                        foreach ($msgs as $m) {
                            $errors[] = $m;
                        }
                    }
                }
            }

            if ($nomorDokumen !== '' && $namaDokumen !== '' && $tahunDokumen !== null) {
                $sig = mb_strtolower($nomorDokumen).'|'.mb_strtolower($namaDokumen).'|'.(string) $tahunDokumen;
                if (isset($seenSignatures[$sig])) {
                    $errors[] = 'Duplikasi dokumen dalam file impor (nomor, nama, dan tahun dokumen sama).';
                } elseif (isset($existingSignatures[$sig])) {
                    $errors[] = 'Dokumen dengan nomor, nama, dan tahun yang sama sudah terdaftar aktif pada unit dan jenis ini.';
                } else {
                    $seenSignatures[$sig] = true;
                }
            }

            $isValid = empty($errors);
            if ($isValid && $box !== null) {
                $projectedBoxAdds[$box->id] = ($projectedBoxAdds[$box->id] ?? 0) + 1;
                $validCount++;
            } else {
                $invalidCount++;
            }

            $preparedRows[] = [
                'row_no' => $rowNo,
                'raw_payload' => $assoc,
                'normalized_payload' => $isValid ? [
                    'archive_type_id' => $type->id,
                    'nomor_dokumen' => $nomorDokumen,
                    'nama_dokumen' => $namaDokumen,
                    'tahun_dokumen' => $tahunDokumen,
                    'medium' => 'fisik',
                    'access_level' => $accessLevel,
                    'archive_box_id' => $box?->id,
                    'folder_id' => $folderId,
                    'keterangan' => $keterangan !== '' ? $keterangan : null,
                    'metadata' => $validatedMeta,
                ] : null,
                'errors' => $isValid ? null : array_values(array_unique($errors)),
                'state' => $isValid ? ArchiveBatchRow::STATE_VALID : ArchiveBatchRow::STATE_INVALID,
            ];
        }

        $disk = 'local';
        $relativePath = "dynamic/{$unit->id}/batches/".Str::uuid().'.'.$ext;
        Storage::disk($disk)->put($relativePath, (string) file_get_contents((string) $file->getRealPath()));

        try {
            return DB::transaction(function () use (
                $unit,
                $actor,
                $type,
                $version,
                $file,
                $relativePath,
                $sourceChecksum,
                $idemKey,
                $preparedRows,
                $validCount,
                $invalidCount
            ): ArchiveBatch {
                $kode = $this->generateBatchCode($unit);
                $batch = ArchiveBatch::create([
                    'unit_id' => $unit->id,
                    'actor_id' => $actor->id,
                    'archive_type_id' => $type->id,
                    'archive_type_version_id' => $version?->id,
                    'kind' => ArchiveBatch::KIND_IMPORT_ITEMS,
                    'kode' => $kode,
                    'source_filename' => Str::limit((string) $file->getClientOriginalName(), 255, ''),
                    'source_path' => $relativePath,
                    'source_checksum' => $sourceChecksum,
                    'idempotency_key' => $idemKey,
                    'payload_meta' => [
                        'type_kode' => $type->kode,
                        'type_version' => $version?->version ?? 1,
                    ],
                    'state' => ArchiveBatch::STATE_PREVIEWED,
                    'total_rows' => count($preparedRows),
                    'valid_rows' => $validCount,
                    'invalid_rows' => $invalidCount,
                    'processed_rows' => 0,
                    'expires_at' => now()->utc()->addDays(7),
                    'lock_version' => 1,
                ]);

                $now = now()->utc();
                $insertRows = array_map(static fn (array $r): array => [
                    'batch_id' => $batch->id,
                    'row_no' => $r['row_no'],
                    'raw_payload' => json_encode($r['raw_payload'], JSON_THROW_ON_ERROR),
                    'normalized_payload' => $r['normalized_payload'] !== null
                        ? json_encode($r['normalized_payload'], JSON_THROW_ON_ERROR)
                        : null,
                    'errors' => $r['errors'] !== null
                        ? json_encode($r['errors'], JSON_THROW_ON_ERROR)
                        : null,
                    'archive_item_id' => null,
                    'state' => $r['state'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $preparedRows);

                foreach (array_chunk($insertRows, 200) as $chunk) {
                    ArchiveBatchRow::insert($chunk);
                }

                $this->events->log(
                    action: 'batch_import_previewed',
                    subjectType: ArchiveBatch::class,
                    subjectId: $batch->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: [
                        'kode' => $batch->kode,
                        'archive_type_id' => $type->id,
                        'archive_type_version_id' => $version?->id,
                        'total_rows' => $batch->total_rows,
                        'valid_rows' => $batch->valid_rows,
                        'invalid_rows' => $batch->invalid_rows,
                    ],
                    actor: $actor
                );

                $fresh = $batch->fresh(['archiveType', 'typeVersion', 'actor']);
                if ($fresh) {
                    $fresh->wasRecentlyCreated = true;

                    return $fresh;
                }

                return $batch;
            });
            } catch (UniqueConstraintViolationException $e) {
                Storage::disk($disk)->delete($relativePath);

                $raceExisting = ArchiveBatch::query()
                    ->where('unit_id', $unit->id)
                    ->where('kind', ArchiveBatch::KIND_IMPORT_ITEMS)
                    ->where('idempotency_key', $idemKey)
                    ->first();

                if ($raceExisting) {
                    $raceExisting->wasRecentlyCreated = false;

                    return $raceExisting;
                }

                throw $e;
            } catch (\Throwable $e) {
                Storage::disk($disk)->delete($relativePath);
                throw $e;
            }
    }

    public function commitImport(ArchiveUnit $unit, ArchiveBatch $batch, int $lockVersion, User $actor): ArchiveBatch
    {
        if ($lockVersion < 1) {
            throw ValidationException::withMessages([
                'lock_version' => ['Versi kunci batch wajib berupa bilangan bulat positif.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $batch, $lockVersion, $actor): ArchiveBatch {
            $locked = ArchiveBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->unit_id !== (int) $unit->id) {
                abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
            }

            if ($locked->state !== ArchiveBatch::STATE_PREVIEWED) {
                throw new ConflictHttpException('Batch impor ini sudah diproses atau tidak lagi dalam status pratinjau.');
            }

            if ((int) $locked->lock_version !== $lockVersion) {
                throw new ConflictHttpException('Versi batch telah berubah oleh proses lain. Muat ulang halaman sebelum melakukan commit.');
            }

            $freshUnit = ArchiveUnit::findOrFail($unit->id);
            if (! $freshUnit->active) {
                throw new ConflictHttpException('Unit pengelola arsip sedang nonaktif.');
            }

            $type = ArchiveType::with('latestVersion')->find($locked->archive_type_id);
            if (! $type || (int) $type->unit_id !== (int) $unit->id || ! $type->is_active) {
                throw new ConflictHttpException('Jenis arsip pada batch ini sudah tidak aktif.');
            }

            $latestVersionId = $type->latestVersion?->id;
            if ((int) $latestVersionId !== (int) $locked->archive_type_version_id) {
                throw new ConflictHttpException('Versi formulir jenis arsip telah berubah sejak pratinjau dibuat. Buat pratinjau baru menggunakan templat versi terbaru.');
            }

            $validRows = $locked->rows()
                ->where('state', ArchiveBatchRow::STATE_VALID)
                ->orderBy('row_no')
                ->get();

            if ($validRows->isEmpty()) {
                throw ValidationException::withMessages([
                    'batch' => ['Tidak ada baris valid yang dapat disimpan pada batch ini.'],
                ]);
            }

            $this->processRows($freshUnit, $locked, $validRows, $actor);

            $committedCount = $locked->rows()->where('state', ArchiveBatchRow::STATE_COMMITTED)->count();
            $failedCount = $locked->rows()->where('state', ArchiveBatchRow::STATE_FAILED)->count();

            $finalState = $failedCount === 0
                ? ArchiveBatch::STATE_COMPLETED
                : ($committedCount > 0 ? ArchiveBatch::STATE_COMPLETED_WITH_ERRORS : ArchiveBatch::STATE_FAILED);

            $locked->update([
                'state' => $finalState,
                'processed_rows' => $committedCount,
                'committed_at' => now()->utc(),
                'lock_version' => $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'batch_import_committed',
                subjectType: ArchiveBatch::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['state' => ArchiveBatch::STATE_PREVIEWED],
                newData: [
                    'kode' => $locked->kode,
                    'state' => $finalState,
                    'committed_rows' => $committedCount,
                    'failed_rows' => $failedCount,
                    'lock_version' => $locked->lock_version,
                ],
                actor: $actor
            );

            return $locked->fresh(['archiveType', 'typeVersion', 'actor']);
        });
    }

    public function retryBatch(ArchiveUnit $unit, ArchiveBatch $batch, int $lockVersion, User $actor): ArchiveBatch
    {
        if ($lockVersion < 1) {
            throw ValidationException::withMessages([
                'lock_version' => ['Versi kunci batch wajib berupa bilangan bulat positif.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $batch, $lockVersion, $actor): ArchiveBatch {
            $locked = ArchiveBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->unit_id !== (int) $unit->id) {
                abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
            }

            if (! in_array($locked->state, [ArchiveBatch::STATE_COMPLETED_WITH_ERRORS, ArchiveBatch::STATE_FAILED], true)) {
                throw new ConflictHttpException('Hanya batch yang memiliki baris gagal yang dapat diulang.');
            }

            if ((int) $locked->lock_version !== $lockVersion) {
                throw new ConflictHttpException('Versi batch telah berubah oleh proses lain. Muat ulang halaman sebelum mengulang.');
            }

            $freshUnit = ArchiveUnit::findOrFail($unit->id);
            if (! $freshUnit->active) {
                throw new ConflictHttpException('Unit pengelola arsip sedang nonaktif.');
            }

            $type = ArchiveType::with('latestVersion')->find($locked->archive_type_id);
            if (! $type || (int) $type->unit_id !== (int) $unit->id || ! $type->is_active) {
                throw new ConflictHttpException('Jenis arsip pada batch ini sudah tidak aktif.');
            }

            if ((int) ($type->latestVersion?->id) !== (int) $locked->archive_type_version_id) {
                throw new ConflictHttpException('Versi formulir jenis arsip telah berubah sejak pratinjau dibuat. Ulangi dengan pratinjau baru.');
            }

            $failedRows = $locked->rows()
                ->where('state', ArchiveBatchRow::STATE_FAILED)
                ->orderBy('row_no')
                ->get();

            if ($failedRows->isEmpty()) {
                throw ValidationException::withMessages([
                    'batch' => ['Tidak ada baris gagal yang perlu diulang pada batch ini.'],
                ]);
            }

            $oldState = $locked->state;
            $this->processRows($freshUnit, $locked, $failedRows, $actor);

            $committedCount = $locked->rows()->where('state', ArchiveBatchRow::STATE_COMMITTED)->count();
            $failedCount = $locked->rows()->where('state', ArchiveBatchRow::STATE_FAILED)->count();

            $finalState = $failedCount === 0
                ? ArchiveBatch::STATE_COMPLETED
                : ($committedCount > 0 ? ArchiveBatch::STATE_COMPLETED_WITH_ERRORS : ArchiveBatch::STATE_FAILED);

            $locked->update([
                'state' => $finalState,
                'processed_rows' => $committedCount,
                'committed_at' => now()->utc(),
                'lock_version' => $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'batch_import_retried',
                subjectType: ArchiveBatch::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['state' => $oldState],
                newData: [
                    'kode' => $locked->kode,
                    'state' => $finalState,
                    'committed_rows' => $committedCount,
                    'failed_rows' => $failedCount,
                    'lock_version' => $locked->lock_version,
                ],
                actor: $actor
            );

            return $locked->fresh(['archiveType', 'typeVersion', 'actor']);
        });
    }

    public function exportErrorsCsv(ArchiveBatch $batch, User $actor): StreamedResponse
    {
        $rows = $this->queries->failedOrInvalidRows($batch)
            ->filter(fn (ArchiveBatchRow $row): bool => $this->queries->canViewRowDetails($batch, $row, $actor))
            ->values();

        $safeKode = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $batch->kode) ?: 'batch';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['row_no', 'state', 'nomor_dokumen', 'nama_dokumen', 'tahun_dokumen', 'nomor_box', 'errors']);
            foreach ($rows as $row) {
                $raw = is_array($row->raw_payload) ? $row->raw_payload : [];
                $errs = is_array($row->errors) ? implode(' | ', $row->errors) : '';
                fputcsv($out, [
                    (string) $row->row_no,
                    $this->sanitizeSpreadsheetCell($row->state),
                    $this->sanitizeSpreadsheetCell($raw['nomor_dokumen'] ?? ''),
                    $this->sanitizeSpreadsheetCell($raw['nama_dokumen'] ?? ''),
                    $this->sanitizeSpreadsheetCell($raw['tahun_dokumen'] ?? ''),
                    $this->sanitizeSpreadsheetCell($raw['nomor_box'] ?? ''),
                    $this->sanitizeSpreadsheetCell($errs),
                ]);
            }
            fclose($out);
        }, "error-impor-{$safeKode}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, ArchiveBatchRow>  $rows
     */
    private function processRows(ArchiveUnit $unit, ArchiveBatch $batch, $rows, User $actor): void
    {
        foreach ($rows as $row) {
            if ($row->state === ArchiveBatchRow::STATE_COMMITTED) {
                continue;
            }

            $payload = is_array($row->normalized_payload) ? $row->normalized_payload : [];
            if (empty($payload)) {
                $row->update([
                    'state' => ArchiveBatchRow::STATE_FAILED,
                    'errors' => ['Payload baris yang telah dinormalisasi tidak tersedia.'],
                ]);

                continue;
            }

            try {
                $item = DB::transaction(fn (): ArchiveItem => $this->registration->register($unit, $payload, $actor, null));
                $row->update([
                    'state' => ArchiveBatchRow::STATE_COMMITTED,
                    'archive_item_id' => $item->id,
                    'errors' => null,
                ]);
            } catch (ValidationException $ve) {
                $messages = [];
                foreach ($ve->errors() as $errs) {
                    foreach ($errs as $m) {
                        $messages[] = $m;
                    }
                }
                $row->update([
                    'state' => ArchiveBatchRow::STATE_FAILED,
                    'errors' => ! empty($messages) ? array_values(array_unique($messages)) : [$ve->getMessage()],
                ]);
            } catch (\Throwable $e) {
                $row->update([
                    'state' => ArchiveBatchRow::STATE_FAILED,
                    'errors' => [$e->getMessage()],
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $field
     */
    private function sampleValueForField(array $field): string
    {
        $type = (string) ($field['type'] ?? 'text');

        return match ($type) {
            'number' => '100',
            'date' => '2026-01-15',
            'checkbox' => '0',
            'select' => (string) ($field['options'][0] ?? ''),
            default => 'Contoh',
        };
    }

    private function generateBatchCode(ArchiveUnit $unit): string
    {
        $prefix = 'IMP-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $unit->kode) ?: 'UNIT');
        $date = now()->utc()->format('Ymd');

        return $prefix.'-'.$date.'-'.strtoupper(substr((string) Str::ulid(), -6));
    }
}
