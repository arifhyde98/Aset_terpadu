<?php

namespace App\Services\Elabel;

use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\Dynamic\ArchiveLegacyGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DynamicArchiveService
{
    /**
     * Simpan Dokumen Arsip Dinamis Baru (jalur lama non-unit)
     */
    public function createItem(ArchiveType $type, array $data, ?UploadedFile $pdfFile = null, array $attachments = []): ArchiveItem
    {
        app(ArchiveLegacyGuard::class)->abortIfManagedByUnit($type);

        $newlyStoredPaths = [];

        try {
            return DB::transaction(function () use ($type, $data, $pdfFile, $attachments, &$newlyStoredPaths) {
                $metadata = $data['metadata'] ?? [];

                $pdfPath = null;
                if ($pdfFile && $pdfFile->isValid()) {
                    $pdfPath = $this->storeUploadedFile($pdfFile, 'dynamic/' . strtolower($type->kode), $data['nomor_dokumen'] ?? 'arsip');
                    $newlyStoredPaths[] = ['local', $pdfPath];
                }

                $item = ArchiveItem::create([
                    'archive_type_id' => $type->id,
                    'archive_box_id'  => !empty($data['archive_box_id']) ? (int) $data['archive_box_id'] : null,
                    'opd_id'          => !empty($data['opd_id']) ? (int) $data['opd_id'] : null,
                    'nomor_dokumen'   => trim($data['nomor_dokumen']),
                    'nama_dokumen'    => trim($data['nama_dokumen']),
                    'tahun_dokumen'   => !empty($data['tahun_dokumen']) ? (int) $data['tahun_dokumen'] : null,
                    'metadata'        => $metadata,
                    'file_scan_pdf'   => $pdfPath,
                    'status'          => $data['status'] ?? 'Tersedia',
                    'keterangan'      => $data['keterangan'] ?? null,
                    'input_by'        => Auth::id(),
                ]);

                if (!empty($attachments)) {
                    foreach ($attachments as $key => $file) {
                        if ($file instanceof UploadedFile && $file->isValid()) {
                            $storedPath = $this->storeUploadedFile($file, 'dynamic/' . strtolower($type->kode) . '/attachments', 'att_' . $key);
                            $newlyStoredPaths[] = ['local', $storedPath];

                            ArchiveAttachment::create([
                                'archive_item_id' => $item->id,
                                'field_name'      => is_string($key) ? $key : null,
                                'file_title'      => $file->getClientOriginalName(),
                                'file_path'       => $storedPath,
                                'file_type'       => strtolower($file->getClientOriginalExtension()),
                                'file_size'       => $file->getSize(),
                            ]);
                        }
                    }
                }

                $this->logActivity('create', 'Arsip ' . $type->nama, "Menambahkan arsip {$type->kode}: {$item->nomor_dokumen} - {$item->nama_dokumen}", 'archive_item', $item->id);

                return $item;
            });
        } catch (\Throwable $e) {
            app(ArchiveFileService::class)->cleanupPaths($newlyStoredPaths);
            throw $e;
        }
    }

    /**
     * Perbarui Dokumen Arsip Dinamis (jalur lama non-unit).
     * Berkas lama hanya dihapus via DB::afterCommit() setelah diverifikasi tidak direferensikan baris lain.
     */
    public function updateItem(ArchiveItem $item, array $data, ?UploadedFile $pdfFile = null, array $attachments = []): ArchiveItem
    {
        app(ArchiveLegacyGuard::class)->abortIfManagedByUnit($item);

        $newlyStoredPaths = [];
        $committed = false;

        try {
            $updatedItem = DB::transaction(function () use ($item, $data, $pdfFile, $attachments, &$newlyStoredPaths, &$committed) {
                $type = $item->archiveType;
                $metadata = $data['metadata'] ?? ($item->metadata ?? []);
                $oldPathsToCleanup = [];

                $updatePayload = [
                    'archive_box_id' => !empty($data['archive_box_id']) ? (int) $data['archive_box_id'] : null,
                    'opd_id'         => !empty($data['opd_id']) ? (int) $data['opd_id'] : null,
                    'nomor_dokumen'  => trim($data['nomor_dokumen']),
                    'nama_dokumen'   => trim($data['nama_dokumen']),
                    'tahun_dokumen'  => !empty($data['tahun_dokumen']) ? (int) $data['tahun_dokumen'] : null,
                    'metadata'       => $metadata,
                    'status'         => $data['status'] ?? $item->status,
                    'keterangan'     => $data['keterangan'] ?? null,
                ];

                if ($pdfFile && $pdfFile->isValid()) {
                    if ($item->file_scan_pdf) {
                        $oldPathsToCleanup[] = $item->file_scan_pdf;
                    }
                    $newPdfPath = $this->storeUploadedFile($pdfFile, 'dynamic/' . strtolower($type->kode), $data['nomor_dokumen'] ?? 'arsip');
                    $newlyStoredPaths[] = ['local', $newPdfPath];
                    $updatePayload['file_scan_pdf'] = $newPdfPath;
                }

                $item->update($updatePayload);

                if (!empty($attachments)) {
                    foreach ($attachments as $key => $file) {
                        if ($file instanceof UploadedFile && $file->isValid()) {
                            // Jangan pernah menyentuh versi berkas baru A4 (verified_at !== null)
                            if (is_string($key)) {
                                $oldAtt = ArchiveAttachment::where('archive_item_id', $item->id)
                                    ->where('field_name', $key)
                                    ->whereNull('verified_at')
                                    ->first();
                                if ($oldAtt) {
                                    if ($oldAtt->file_path) {
                                        $oldPathsToCleanup[] = $oldAtt->file_path;
                                    }
                                    $oldAtt->delete();
                                }
                            }

                            $storedPath = $this->storeUploadedFile($file, 'dynamic/' . strtolower($type->kode) . '/attachments', 'att_' . $key);
                            $newlyStoredPaths[] = ['local', $storedPath];

                            ArchiveAttachment::create([
                                'archive_item_id' => $item->id,
                                'field_name'      => is_string($key) ? $key : null,
                                'file_title'      => $file->getClientOriginalName(),
                                'file_path'       => $storedPath,
                                'file_type'       => strtolower($file->getClientOriginalExtension()),
                                'file_size'       => $file->getSize(),
                            ]);
                        }
                    }
                }

                $this->logActivity('update', 'Arsip ' . $type->nama, "Memperbarui arsip {$type->kode}: {$item->nomor_dokumen}", 'archive_item', $item->id);

                if (!empty($oldPathsToCleanup)) {
                    $candidates = array_values(array_unique($oldPathsToCleanup));
                    DB::afterCommit(static function () use ($candidates, &$committed): void {
                        $committed = true;
                        try {
                            $fileService = app(ArchiveFileService::class);
                            foreach ($candidates as $oldPath) {
                                $fileService->safeDeleteUnreferencedFile('local', $oldPath);
                                $fileService->safeDeleteUnreferencedFile('public', $oldPath);
                            }
                        } catch (\Throwable $e) {
                            Log::warning('Pembersihan berkas lama pascacommit gagal; seluruh berkas dipertahankan untuk percobaan ulang.', [
                                'paths' => $candidates,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    });
                }

                return $item;
            });

            $committed = true;

            return $updatedItem;
        } catch (\Throwable $e) {
            if (! $committed) {
                app(ArchiveFileService::class)->cleanupPaths($newlyStoredPaths);
            }
            throw $e;
        }
    }

    /**
     * Hapus Dokumen Arsip Dinamis (jalur lama non-unit).
     * Berkas fisik hanya dihapus setelah commit dan diverifikasi tidak direferensikan baris lain.
     */
    public function deleteItem(ArchiveItem $item): bool
    {
        app(ArchiveLegacyGuard::class)->abortIfManagedByUnit($item);

        return DB::transaction(function () use ($item) {
            $type = $item->archiveType;
            $docNo = $item->nomor_dokumen;
            $itemId = $item->id;
            $pathsToCleanup = [];

            if ($item->file_scan_pdf) {
                $pathsToCleanup[] = $item->file_scan_pdf;
            }

            foreach ($item->attachments as $att) {
                // Lindungi baris versi berkas A4 (verified_at !== null)
                if ($att->verified_at !== null) {
                    continue;
                }
                if ($att->file_path) {
                    $pathsToCleanup[] = $att->file_path;
                }
                $att->delete();
            }

            $item->delete();

            $this->logActivity('delete', 'Arsip ' . ($type->nama ?? 'Dinamis'), "Menghapus arsip: {$docNo}", 'archive_item', $itemId);

            if (!empty($pathsToCleanup)) {
                $candidates = array_values(array_unique($pathsToCleanup));
                DB::afterCommit(static function () use ($candidates): void {
                    try {
                        $fileService = app(ArchiveFileService::class);
                        foreach ($candidates as $path) {
                            $fileService->safeDeleteUnreferencedFile('local', $path);
                            $fileService->safeDeleteUnreferencedFile('public', $path);
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Pembersihan berkas pascahapus gagal; berkas dipertahankan untuk percobaan ulang.', [
                            'paths' => $candidates,
                            'error' => $e->getMessage(),
                        ]);
                    }
                });
            }

            return true;
        });
    }

    /**
     * Generate Kode Box Otomatis
     */
    public function generateNextBoxCode(ArchiveType $type): string
    {
        $count = ArchiveBox::where('archive_type_id', $type->id)->count() + 1;
        $prefix = 'BOX-' . strtoupper($type->kode);
        $padded = str_pad($count, 3, '0', STR_PAD_LEFT);
        
        $candidate = "{$prefix}-{$padded}";
        $attempt = 1;
        while (ArchiveBox::where('nomor_box', $candidate)->exists()) {
            $attempt++;
            $padded = str_pad($count + $attempt - 1, 3, '0', STR_PAD_LEFT);
            $candidate = "{$prefix}-{$padded}";
        }

        return $candidate;
    }

    /**
     * Helper simpan file ke storage public
     */
    public function storeUploadedFile(UploadedFile $file, string $subfolder, string $prefix = 'doc'): string
    {
        $cleanPrefix = preg_replace('/[^A-Za-z0-9]+/', '-', $prefix) ?: 'file';
        $cleanPrefix = substr(trim($cleanPrefix, '-'), 0, 50);
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'dat';
        
        $filename = $cleanPrefix . '_' . time() . '_' . substr(uniqid(), -4) . '.' . $extension;
        $path = $subfolder . '/' . $filename;

        $file->storeAs($subfolder, $filename, 'local');

        return $path;
    }

    /**
     * Helper log aktivitas
     */
    public function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null): void
    {
        ElabelActivityLog::create([
            'user_id'        => Auth::id() ?: 1,
            'action'         => $action,
            'module'         => $module,
            'description'    => $description,
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'created_at'     => now(),
        ]);
    }

    /**
     * Ambil jenis arsip dinamis yang aktif untuk navigasi sidebar (dengan cache terversi & fallback aman)
     */
    public function getActiveTypesForSidebar(?User $user = null, ?int $unitId = null): Collection
    {
        return app(\App\Services\Elabel\Dynamic\ArchiveTypeQuery::class)->activeForNavigation($user, $unitId);
    }

    /**
     * Invalidate cache sidebar arsip dinamis secara instan dan aman
     */
    public function invalidateSidebarCache(): void
    {
        app(\App\Services\Elabel\Dynamic\ArchiveTypeQuery::class)->invalidateCache();
    }
}
