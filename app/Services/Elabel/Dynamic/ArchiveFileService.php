<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Layanan penyimpanan dan pemversian berkas privat Arsip Bidang.
 *
 * Seluruh berkas disimpan di disk `local` pada `dynamic/{unit_id}/{uuid}.{ext}`,
 * divalidasi ekstensi + magic bytes + batas ukuran, dan diberi checksum SHA-256.
 * Kegagalan transaksi hanya menghapus berkas percobaan baru tanpa mengganggu versi lama.
 */
class ArchiveFileService
{
    /**
     * Peta ekstensi diizinkan => MIME yang sah pada A4.
     *
     * @var array<string, array<int, string>>
     */
    private const ALLOWED_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
    ];

    public function __construct(
        private ArchiveStorageService $storageSettings,
        private ArchiveEventLogger $events
    ) {}

    /**
     * Validasi berkas unggahan (ekstensi, ukuran terhadap batas unit & sistem, serta magic bytes).
     *
     * @return array{extension: string, mime: string, size: int, original_name: string}
     */
    public function validateUpload(UploadedFile $file, ArchiveUnit $unit, string $fieldKey = 'file'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $fieldKey => ['Berkas gagal diunggah atau tidak valid.'],
            ]);
        }

        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! array_key_exists($extension, self::ALLOWED_TYPES)) {
            throw ValidationException::withMessages([
                $fieldKey => ['Format berkas tidak diizinkan. Hanya PDF, JPG, JPEG, dan PNG yang diperbolehkan.'],
            ]);
        }

        $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);
        $unitSetting = $this->storageSettings->getSettingsForUnit($unit);
        $effectiveMax = min($systemMax, (int) $unitSetting->max_upload_bytes);

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > $effectiveMax) {
            throw ValidationException::withMessages([
                $fieldKey => ["Ukuran berkas tidak valid atau melebihi batas maksimal ({$effectiveMax} byte)."],
            ]);
        }

        $realPath = $file->getRealPath();
        $header = ($realPath && is_readable($realPath)) ? (string) file_get_contents($realPath, false, null, 0, 16) : '';

        if (! $this->matchesMagicBytes($extension, $header)) {
            throw ValidationException::withMessages([
                $fieldKey => ['Isi berkas tidak cocok dengan format ekstensi yang dinyatakan.'],
            ]);
        }

        $detectedMime = $file->getMimeType() ?: self::ALLOWED_TYPES[$extension][0];

        return [
            'extension' => $extension,
            'mime' => $detectedMime,
            'size' => $size,
            'original_name' => mb_substr((string) $file->getClientOriginalName(), 0, 255),
        ];
    }

    /**
     * Tulis berkas tervalidasi ke disk privat `local` pada `dynamic/{unit_id}/{uuid}.{ext}` dan verifikasi checksum.
     *
     * @return array{disk: string, path: string, size: int, checksum: string, mime: string, extension: string, original_name: string}
     */
    public function writePrivateFile(UploadedFile $file, ArchiveUnit $unit, string $fieldKey = 'file'): array
    {
        $meta = $this->validateUpload($file, $unit, $fieldKey);
        $diskName = (string) config('archives.storage.disk', 'local');
        $baseDir = trim((string) config('archives.storage.directory', 'dynamic'), '/');
        $relativePath = "{$baseDir}/{$unit->id}/".(string) Str::uuid().'.'.$meta['extension'];
        $reader = $diskName === 'local' ? config('archives.storage.backup_reader') : null;
        $newDirectory = $reader && ! Storage::disk($diskName)->directoryExists(dirname($relativePath));

        $stream = fopen($file->getRealPath(), 'rb');
        if ($stream === false) {
            throw new RuntimeException('Gagal membaca berkas sumber unggahan.');
        }

        try {
            $written = Storage::disk($diskName)->put($relativePath, $stream, 'private');
        } finally {
            fclose($stream);
        }

        if (! $written || ! Storage::disk($diskName)->exists($relativePath)) {
            throw new RuntimeException('Gagal menulis berkas ke penyimpanan privat.');
        }

        $storedSize = (int) Storage::disk($diskName)->size($relativePath);
        if ($storedSize <= 0) {
            Storage::disk($diskName)->delete($relativePath);
            throw new RuntimeException('Berkas tersimpan berukuran nol byte.');
        }

        $fullPath = Storage::disk($diskName)->path($relativePath);
        // Mode privat 0600 menutup akses baca cron meski direktori mewarisi ACL.
        if ($reader) {
            try {
                if ($newDirectory) {
                    (new Process(['setfacl', '-m', "u:{$reader}:r-x,g::---,m::r-x", '--', dirname($fullPath)]))->mustRun();
                }
                (new Process(['setfacl', '-m', "u:{$reader}:r--,g::---,m::r--", '--', $fullPath]))->mustRun();
            } catch (\Throwable $e) {
                Storage::disk($diskName)->delete($relativePath);
                throw new RuntimeException('Gagal memberi akses baca untuk backup arsip.', 0, $e);
            }
        }

        $checksum = hash_file('sha256', $fullPath);
        if ($checksum === false || strlen($checksum) !== 64) {
            Storage::disk($diskName)->delete($relativePath);
            throw new RuntimeException('Gagal menghitung checksum SHA-256 berkas.');
        }

        return [
            'disk' => $diskName,
            'path' => $relativePath,
            'size' => $storedSize,
            'checksum' => $checksum,
            'mime' => $meta['mime'],
            'extension' => $meta['extension'],
            'original_name' => $meta['original_name'],
        ];
    }

    /**
     * Unggah versi baru berkas untuk dokumen yang sudah terdaftar secara transaksional.
     * Versi lama tetap dipertahankan; kegagalan hanya menghapus file baru percobaan ini.
     */
    public function uploadVersion(
        ArchiveItem $item,
        ArchiveUnit $unit,
        UploadedFile $file,
        User $actor,
        string $kind = 'primary',
        string $logicalKey = 'main',
        ?string $fieldName = null,
        bool $requireNoExistingPrimary = false
    ): ArchiveAttachment {
        $written = $this->writePrivateFile($file, $unit, 'file');

        try {
            return DB::transaction(function () use ($item, $unit, $written, $actor, $kind, $logicalKey, $fieldName, $requireNoExistingPrimary): ArchiveAttachment {
                $lockedItem = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

                if ($requireNoExistingPrimary) {
                    if (($lockedItem->lifecycle ?? 'aktif') === 'keluar') {
                        abort(409, 'Dokumen sudah berstatus keluar sehingga unggah cepat dibatalkan.');
                    }

                    $hasVerifiedPrimary = ArchiveAttachment::where('archive_item_id', $lockedItem->id)
                        ->where('kind', 'primary')
                        ->where('logical_key', 'main')
                        ->whereNotNull('verified_at')
                        ->exists();
                    $hasLegacyPath = ! empty($lockedItem->file_scan_pdf);

                    if ($hasVerifiedPrimary && $hasLegacyPath) {
                        abort(409, 'Berkas digital utama sudah diunggah oleh petugas lain. Gunakan halaman detail untuk menambah versi baru secara sengaja.');
                    }

                    if ($hasLegacyPath && ! $hasVerifiedPrimary) {
                        abort(409, 'Dokumen sudah memiliki referensi berkas lama tanpa catatan versi. Tinjau dokumen di halaman detail sebelum mengunggah versi baru.');
                    }

                    if ($hasVerifiedPrimary && ! $hasLegacyPath) {
                        abort(409, 'Dokumen sudah memiliki versi berkas utama yang perlu diselaraskan. Tinjau dokumen di halaman detail sebelum mengunggah versi baru.');
                    }
                }

                $nextVersion = (int) ArchiveAttachment::where('archive_item_id', $lockedItem->id)
                    ->where('logical_key', $logicalKey)
                    ->max('version') + 1;

                $attachment = ArchiveAttachment::create([
                    'archive_item_id' => $lockedItem->id,
                    'kind' => $kind,
                    'logical_key' => $logicalKey,
                    'version' => $nextVersion,
                    'field_name' => $fieldName,
                    'file_title' => $written['original_name'],
                    'file_path' => $written['path'],
                    'disk' => $written['disk'],
                    'file_type' => $written['extension'],
                    'mime' => $written['mime'],
                    'file_size' => $written['size'],
                    'checksum' => $written['checksum'],
                    'uploaded_by' => $actor->id,
                    'verified_at' => now()->utc(),
                ]);

                if ($kind === 'primary' && $logicalKey === 'main') {
                    $lockedItem->update(['file_scan_pdf' => $written['path']]);
                }

                $this->events->log(
                    action: 'file_version_uploaded',
                    subjectType: ArchiveAttachment::class,
                    subjectId: $attachment->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: [
                        'archive_item_id' => $lockedItem->id,
                        'kind' => $kind,
                        'logical_key' => $logicalKey,
                        'version' => $nextVersion,
                        'checksum' => $written['checksum'],
                        'file_size' => $written['size'],
                    ],
                    actor: $actor
                );

                return $attachment;
            });
        } catch (\Throwable $e) {
            $this->cleanupPaths([[$written['disk'], $written['path']]]);
            throw $e;
        }
    }

    /**
     * Verifikasi dan kembalikan lokasi fisik berkas untuk diunduh melalui controller terotorisasi.
     *
     * @return array{disk: string, path: string, full_path: string, filename: string, mime: string}
     */
    public function resolveDownloadTarget(ArchiveItem $item, ArchiveAttachment $attachment): array
    {
        if ((int) $attachment->archive_item_id !== (int) $item->id) {
            abort(404, 'Versi berkas tidak ditemukan pada dokumen ini.');
        }

        if ($attachment->verified_at === null) {
            abort(404, 'Versi berkas belum terverifikasi.');
        }

        $diskName = $attachment->disk ?: 'local';
        if (! Storage::disk($diskName)->exists($attachment->file_path)) {
            abort(404, 'Berkas fisik tidak ditemukan di penyimpanan privat.');
        }

        return [
            'disk' => $diskName,
            'path' => $attachment->file_path,
            'full_path' => Storage::disk($diskName)->path($attachment->file_path),
            'filename' => $attachment->file_title ?: basename($attachment->file_path),
            'mime' => $attachment->mime ?: 'application/octet-stream',
        ];
    }

    /**
     * Hapus berkas fisik HANYA apabila tidak ada satu pun baris pada archive_items
     * maupun archive_attachments yang masih mereferensikan path tersebut.
     * Bila pemeriksaan referensi atau penghapusan gagal, berkas dipertahankan dan kegagalan dicatat.
     */
    public function safeDeleteUnreferencedFile(string $disk, ?string $path): bool
    {
        $normalized = ltrim(trim((string) $path), '/');
        if ($normalized === '') {
            return false;
        }

        $candidates = array_values(array_unique([$normalized, '/'.$normalized, (string) $path]));

        try {
            $referencedByItem = ArchiveItem::whereIn('file_scan_pdf', $candidates)->exists();
            if ($referencedByItem) {
                return false;
            }

            $referencedByAttachment = ArchiveAttachment::whereIn('file_path', $candidates)->exists();
            if ($referencedByAttachment) {
                return false;
            }

            if (Storage::disk($disk)->exists($normalized)) {
                return Storage::disk($disk)->delete($normalized);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal memeriksa referensi atau menghapus berkas lama pascacommit; berkas dipertahankan untuk percobaan ulang.', [
                'disk' => $disk,
                'path' => $normalized,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        return false;
    }

    /**
     * Bersihkan hanya daftar berkas baru hasil percobaan yang gagal.
     *
     * @param  array<int, array{0: string, 1: string}>  $files
     */
    public function cleanupPaths(array $files): void
    {
        foreach ($files as [$disk, $path]) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
            } catch (\Throwable) {
                // Abaikan error pembersihan sekunder
            }
        }
    }

    private function matchesMagicBytes(string $extension, string $header): bool
    {
        return match ($extension) {
            'pdf' => str_starts_with($header, '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($header, "\xFF\xD8\xFF"),
            'png' => str_starts_with($header, "\x89PNG\r\n\x1A\n"),
            default => false,
        };
    }
}
