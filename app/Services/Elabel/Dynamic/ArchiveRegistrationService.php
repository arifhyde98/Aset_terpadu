<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveTypeVersion;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan transaksi registrasi dan pembaruan metadata dokumen Arsip Bidang.
 *
 * Menegakkan aturan 3 bentuk dokumen (fisik/elektronik/keduanya), validasi metadata
 * terhadap versi formulir tersimpan (menolak kunci asing), kapasitas box dengan lock,
 * nomor register unik per unit buatan server, serta optimistic locking (lock_version).
 */
class ArchiveRegistrationService
{
    public function __construct(
        private ArchiveFileService $files,
        private ArchiveEventLogger $events
    ) {}

    /**
     * Daftarkan dokumen baru pada unit pengelola aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public function register(
        ArchiveUnit $unit,
        array $data,
        User $actor,
        ?UploadedFile $primaryFile = null
    ): ArchiveItem {
        $type = ArchiveType::with('latestVersion')->find((int) ($data['archive_type_id'] ?? 0));
        if (! $type || (int) $type->unit_id !== (int) $unit->id || ! $type->is_active) {
            throw ValidationException::withMessages([
                'archive_type_id' => ['Jenis arsip tidak ditemukan, nonaktif, atau bukan milik unit pengelola aktif.'],
            ]);
        }

        $medium = (string) ($data['medium'] ?? 'fisik');
        if (! in_array($medium, ArchiveItem::MEDIUMS, true)) {
            throw ValidationException::withMessages([
                'medium' => ['Bentuk dokumen tidak valid.'],
            ]);
        }

        $accessLevel = (string) ($data['access_level'] ?? 'internal');
        if (! in_array($accessLevel, ArchiveItem::ACCESS_LEVELS, true)) {
            throw ValidationException::withMessages([
                'access_level' => ['Tingkat akses dokumen tidak valid.'],
            ]);
        }

        // Validasi bentuk dokumen: fisik / elektronik / keduanya
        $boxId = ! empty($data['archive_box_id']) ? (int) $data['archive_box_id'] : null;
        $folderId = ! empty($data['folder_id']) ? (int) $data['folder_id'] : null;

        if ($medium === 'elektronik') {
            $boxId = null;
            $folderId = null;
            if (! $primaryFile) {
                throw ValidationException::withMessages([
                    'file' => ['Dokumen elektronik wajib mengunggah berkas digital utama.'],
                ]);
            }
        } elseif ($medium === 'fisik') {
            if (! $boxId) {
                throw ValidationException::withMessages([
                    'archive_box_id' => ['Dokumen fisik wajib ditempatkan pada box arsip.'],
                ]);
            }
        } elseif ($medium === 'keduanya') {
            if (! $boxId) {
                throw ValidationException::withMessages([
                    'archive_box_id' => ['Dokumen fisik dan digital wajib ditempatkan pada box arsip.'],
                ]);
            }
            if (! $primaryFile) {
                throw ValidationException::withMessages([
                    'file' => ['Dokumen fisik dan digital wajib mengunggah berkas digital utama.'],
                ]);
            }
        }

        // Validasi metadata terhadap versi skema terbaru jenis arsip
        $version = $type->latestVersion;
        $schemaFields = $version?->schema_fields ?? ($type->schema_fields ?? []);
        $validatedMetadata = $this->validateMetadataAgainstSchema($data['metadata'] ?? [], $schemaFields);

        // Tulis berkas privat terlebih dahulu bila ada; bersihkan hanya file baru jika DB rollback
        $writtenPaths = [];
        $writtenPrimary = null;
        if ($primaryFile) {
            $writtenPrimary = $this->files->writePrivateFile($primaryFile, $unit, 'file');
            $writtenPaths[] = [$writtenPrimary['disk'], $writtenPrimary['path']];
        }

        try {
            return DB::transaction(function () use (
                $unit,
                $type,
                $version,
                $data,
                $medium,
                $accessLevel,
                $boxId,
                $folderId,
                $validatedMetadata,
                $writtenPrimary,
                $actor
            ): ArchiveItem {
                if ($boxId !== null) {
                    $box = ArchiveBox::whereKey($boxId)->lockForUpdate()->first();
                    if (! $box || (int) $box->unit_id !== (int) $unit->id || (int) $box->archive_type_id !== (int) $type->id || ! $box->active) {
                        throw ValidationException::withMessages([
                            'archive_box_id' => ['Box tidak valid, nonaktif, berbeda jenis, atau bukan milik unit pengelola aktif.'],
                        ]);
                    }

                    $usedSlots = ArchiveItem::where('archive_box_id', $box->id)
                        ->where('lifecycle', '!=', 'keluar')
                        ->count();
                    if ($usedSlots >= (int) $box->kapasitas_maksimal) {
                        throw ValidationException::withMessages([
                            'archive_box_id' => ["Box {$box->nomor_box} sudah mencapai batas penyimpanan. Pilih box lain yang tersedia."],
                        ]);
                    }

                    if ($folderId !== null) {
                        $folder = ArchiveFolder::whereKey($folderId)->first();
                        if (! $folder || (int) $folder->archive_box_id !== (int) $box->id || ! $folder->active) {
                            throw ValidationException::withMessages([
                                'folder_id' => ['Map tidak ditemukan, nonaktif, atau bukan bagian dari box yang dipilih.'],
                            ]);
                        }
                    }
                }

                $registerNo = $this->generateRegisterNo($unit);

                $item = ArchiveItem::create([
                    'unit_id' => $unit->id,
                    'register_no' => $registerNo,
                    'archive_type_id' => $type->id,
                    'type_version_id' => $version?->id,
                    'archive_box_id' => $boxId,
                    'folder_id' => $folderId,
                    'opd_id' => ! empty($data['opd_id']) ? (int) $data['opd_id'] : null,
                    'nomor_dokumen' => trim((string) $data['nomor_dokumen']),
                    'nama_dokumen' => trim((string) $data['nama_dokumen']),
                    'tahun_dokumen' => ! empty($data['tahun_dokumen']) ? (int) $data['tahun_dokumen'] : null,
                    'medium' => $medium,
                    'access_level' => $accessLevel,
                    'lifecycle' => 'aktif',
                    'registered_at' => now()->utc(),
                    'lock_version' => 1,
                    'metadata' => $validatedMetadata,
                    'file_scan_pdf' => $writtenPrimary['path'] ?? null,
                    'status' => $medium === 'elektronik' ? 'Digital' : 'Tersedia',
                    'keterangan' => $data['keterangan'] ?? null,
                    'input_by' => $actor->id,
                ]);

                if ($writtenPrimary !== null) {
                    ArchiveAttachment::create([
                        'archive_item_id' => $item->id,
                        'kind' => 'primary',
                        'logical_key' => 'main',
                        'version' => 1,
                        'field_name' => 'file',
                        'file_title' => $writtenPrimary['original_name'],
                        'file_path' => $writtenPrimary['path'],
                        'disk' => $writtenPrimary['disk'],
                        'file_type' => $writtenPrimary['extension'],
                        'mime' => $writtenPrimary['mime'],
                        'file_size' => $writtenPrimary['size'],
                        'checksum' => $writtenPrimary['checksum'],
                        'uploaded_by' => $actor->id,
                        'verified_at' => now()->utc(),
                    ]);
                }

                $this->events->log(
                    action: 'item_registered',
                    subjectType: ArchiveItem::class,
                    subjectId: $item->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: [
                        'register_no' => $item->register_no,
                        'archive_type_id' => $item->archive_type_id,
                        'type_version_id' => $item->type_version_id,
                        'medium' => $item->medium,
                        'access_level' => $item->access_level,
                        'archive_box_id' => $item->archive_box_id,
                    ],
                    actor: $actor
                );

                return $item->load(['archiveType', 'typeVersion', 'box', 'folder', 'primaryVersions']);
            });
        } catch (\Throwable $e) {
            $this->files->cleanupPaths($writtenPaths);
            throw $e;
        }
    }

    /**
     * Perbarui metadata dokumen dengan pengecekan lock_version (optimistic locking)
     * dan validasi menggunakan versi skema ASAL dokumen (bukan versi terbaru).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateMetadata(ArchiveUnit $unit, ArchiveItem $item, array $data, User $actor): ArchiveItem
    {
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen bukan milik unit pengelola aktif Anda.');
        }

        $expectedLock = (int) ($data['lock_version'] ?? 0);
        if ($expectedLock !== (int) $item->lock_version) {
            throw new HttpException(409, 'Dokumen telah diperbarui oleh petugas lain. Muat ulang halaman sebelum menyimpan perubahan.');
        }

        // Validasi metadata terhadap versi skema asal dokumen (type_version_id)
        $version = $item->type_version_id ? ArchiveTypeVersion::find($item->type_version_id) : null;
        $schemaFields = $version?->schema_fields ?? ($item->archiveType?->schema_fields ?? []);
        $validatedMetadata = $this->validateMetadataAgainstSchema($data['metadata'] ?? ($item->metadata ?? []), $schemaFields);

        return DB::transaction(function () use ($unit, $item, $data, $expectedLock, $validatedMetadata, $actor): ArchiveItem {
            $locked = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ((int) $locked->lock_version !== $expectedLock) {
                throw new HttpException(409, 'Dokumen telah diperbarui oleh petugas lain. Muat ulang halaman sebelum menyimpan perubahan.');
            }

            $before = [
                'nomor_dokumen' => $locked->nomor_dokumen,
                'nama_dokumen' => $locked->nama_dokumen,
                'tahun_dokumen' => $locked->tahun_dokumen,
                'lock_version' => $locked->lock_version,
            ];

            $locked->update([
                'nomor_dokumen' => isset($data['nomor_dokumen']) ? trim((string) $data['nomor_dokumen']) : $locked->nomor_dokumen,
                'nama_dokumen' => isset($data['nama_dokumen']) ? trim((string) $data['nama_dokumen']) : $locked->nama_dokumen,
                'tahun_dokumen' => array_key_exists('tahun_dokumen', $data) ? ($data['tahun_dokumen'] ? (int) $data['tahun_dokumen'] : null) : $locked->tahun_dokumen,
                'metadata' => $validatedMetadata,
                'keterangan' => array_key_exists('keterangan', $data) ? $data['keterangan'] : $locked->keterangan,
                'lock_version' => $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'item_updated',
                subjectType: ArchiveItem::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: $before,
                newData: [
                    'nomor_dokumen' => $locked->nomor_dokumen,
                    'nama_dokumen' => $locked->nama_dokumen,
                    'tahun_dokumen' => $locked->tahun_dokumen,
                    'lock_version' => $locked->lock_version,
                ],
                actor: $actor
            );

            return $locked->fresh(['archiveType', 'typeVersion', 'box', 'folder']);
        });
    }

    /**
     * Validasi payload metadata terhadap definisi skema versi formulir; menolak kunci asing.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<int, array<string, mixed>>  $schemaFields
     * @return array<string, mixed>
     */
    public function validateMetadataAgainstSchema(array $metadata, array $schemaFields): array
    {
        $fieldMap = [];
        foreach ($schemaFields as $field) {
            if (! empty($field['name'])) {
                $fieldMap[(string) $field['name']] = $field;
            }
        }

        // Tolak kunci asing yang tidak ada di versi skema
        foreach (array_keys($metadata) as $key) {
            if (! array_key_exists((string) $key, $fieldMap)) {
                throw ValidationException::withMessages([
                    "metadata.{$key}" => ["Kolom metadata '{$key}' tidak dikenal pada versi formulir dokumen ini."],
                ]);
            }
        }

        $clean = [];
        foreach ($fieldMap as $key => $spec) {
            $type = (string) ($spec['type'] ?? 'text');
            $required = (bool) ($spec['required'] ?? false);
            $val = $metadata[$key] ?? null;

            $isEmpty = $val === null || (is_string($val) && trim($val) === '');
            if ($required && $isEmpty && $type !== 'checkbox') {
                throw ValidationException::withMessages([
                    "metadata.{$key}" => ["Kolom '{$spec['label']}' wajib diisi."],
                ]);
            }

            if ($isEmpty) {
                $clean[$key] = $type === 'checkbox' ? false : null;

                continue;
            }

            if ($type === 'number' && ! is_numeric($val)) {
                throw ValidationException::withMessages([
                    "metadata.{$key}" => ["Kolom '{$spec['label']}' harus berupa angka."],
                ]);
            }

            if ($type === 'date' && strtotime((string) $val) === false) {
                throw ValidationException::withMessages([
                    "metadata.{$key}" => ["Kolom '{$spec['label']}' harus berupa tanggal yang valid."],
                ]);
            }

            if ($type === 'select') {
                $options = $spec['options'] ?? [];
                if (! in_array((string) $val, $options, true)) {
                    throw ValidationException::withMessages([
                        "metadata.{$key}" => ["Nilai untuk '{$spec['label']}' tidak termasuk dalam pilihan yang sah."],
                    ]);
                }
            }

            if ($type === 'checkbox') {
                $clean[$key] = filter_var($val, FILTER_VALIDATE_BOOLEAN);
            } else {
                $strVal = trim((string) $val);
                if (mb_strlen($strVal) > 2000) {
                    throw ValidationException::withMessages([
                        "metadata.{$key}" => ["Panjang nilai '{$spec['label']}' melebihi 2000 karakter."],
                    ]);
                }
                $clean[$key] = $strVal;
            }
        }

        return $clean;
    }

    /**
     * Buat nomor register unik per unit buatan server (tanpa pola hitung jumlah baris).
     */
    private function generateRegisterNo(ArchiveUnit $unit): string
    {
        $prefix = 'REG-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $unit->kode) ?: 'UNIT');
        $date = now()->utc()->format('Ymd');

        return $prefix.'-'.$date.'-'.strtoupper(substr((string) Str::ulid(), -8));
    }
}
