<?php

namespace App\Services\Elabel;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class BpkbFileService
{
    public const PDF = 'elabel/bpkb';

    public const BA = 'elabel/loans/ba_pinjam';

    public const RETURN_BA = 'elabel/loans/ba_kembali';

    public const SUPPORT = 'elabel/bpkb_delete';

    private const PDF_DIRS = [
        self::PDF, 'elabel/bpkb_dipinjam', 'elabel/bpkb_penjualan',
        'elabel/bpkb_dihibahkan', 'elabel/bpkb_kendaraan_hilang',
        'elabel/bpkb_kendaraan_tidak_ditemukan', 'elabel/bpkb_lainnya',
        'elabel/bpkb-deletes',
    ];

    public const FIELDS = [
        'elabel_bpkb' => ['pdf_path' => self::PDF],
        'elabel_bpkb_deletes' => ['pdf_path' => self::PDF, 'support_doc_path' => self::SUPPORT],
        'elabel_loans' => ['ba_pinjam_path' => self::BA, 'ba_kembali_path' => self::RETURN_BA],
    ];

    public function resolvePdf(?string $path): ?string
    {
        return $this->auditPdf($path)['file'] ?? null;
    }

    public function resolveSupportDocument(?string $path): ?string
    {
        return $this->auditPdf($path, self::SUPPORT)['file'] ?? null;
    }

    /** @return array{status:string,file?:string,sha256?:string} */
    public function auditPdf(?string $path, string $target = self::PDF): array
    {
        if (! $path) {
            return ['status' => 'NO_FILE'];
        }
        if (str_starts_with($path, 'tg:')) {
            return ['status' => 'EXTERNAL'];
        }
        $pdf = $target === self::PDF;
        $dirs = $pdf ? self::PDF_DIRS : [self::SUPPORT, self::BA, self::RETURN_BA];
        if (! $this->allowed($path, $dirs)) {
            return ['status' => 'CONFLICT'];
        }

        $found = [];
        $denied = false;
        $corrupt = false;
        // Never guess an attachment by looking in another loan's directory.
        $locations = $pdf ? array_unique([dirname($path), ...$dirs]) : [dirname($path)];
        foreach ($locations as $dir) {
            foreach (['local', 'public'] as $disk) {
                $relative = $dir.'/'.basename($path);
                $storage = Storage::disk($disk);
                $directory = $storage->path('');
                // A protected ancestor can make is_dir() on its children return false.
                foreach (explode('/', $dir) as $segment) {
                    if (is_dir($directory) && ! $this->isTraversable($directory)) {
                        $denied = true;
                        continue 2;
                    }
                    $directory = rtrim($directory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$segment;
                    if (is_link($directory)) {
                        return ['status' => 'CONFLICT'];
                    }
                }
                if (is_dir($directory) && ! $this->isTraversable($directory)) {
                    $denied = true;
                    continue;
                }
                $file = $storage->path($relative);
                if (is_link($file)) {
                    return ['status' => 'CONFLICT'];
                }
                if (! is_file($file)) {
                    continue;
                }
                if (! is_readable($file)) {
                    $denied = true;

                    continue;
                }
                if (! $this->valid($file, $pdf)) {
                    $corrupt = true;

                    continue;
                }
                $hash = hash_file('sha256', $file);
                if (! $hash) {
                    return ['status' => 'PERMISSION_DENIED'];
                }
                $found[$hash] ??= [
                    'status' => $disk === 'local' && $relative === $path && $dir === $target ? 'VALID' : 'LEGACY_FOUND',
                    'file' => $file, 'sha256' => $hash,
                ];
            }
            // A direct reference is authoritative. Only search other directories if missing.
            if ($dir === dirname($path) && ($found || $corrupt)) {
                break;
            }
        }
        if (count($found) > 1 || ($found && $corrupt)) {
            return ['status' => 'CONFLICT'];
        }
        if ($found) {
            $match = reset($found);
            if ($pdf && $dir !== dirname($path) && $this->hasIdentityConflict(basename($path))) {
                return ['status' => 'CONFLICT'];
            }

            return $match;
        }

        return ['status' => $corrupt ? 'CORRUPT' : ($denied ? 'PERMISSION_DENIED' : 'MISSING')];
    }

    private function hasIdentityConflict(string $name): bool
    {
        $paths = array_map(fn ($dir) => $dir.'/'.$name, self::PDF_DIRS);
        $rows = DB::table('elabel_bpkb')->whereIn('pdf_path', $paths)
            ->select('plate_number', 'year', 'no_bpkb', 'no_rangka', 'no_mesin', 'sipat_opd_id')
            ->unionAll(DB::table('elabel_bpkb_deletes')->whereIn('pdf_path', $paths)
                ->select('plate_number', 'year', 'no_bpkb', 'no_rangka', 'no_mesin', 'sipat_opd_id'))->get();
        foreach (['plate_number', 'year', 'no_bpkb', 'no_rangka', 'no_mesin', 'sipat_opd_id'] as $key) {
            if ($rows->pluck($key)->filter()->map(fn ($v) => strtoupper(trim($v)))->unique()->count() > 1) {
                return true;
            }
        }

        return false;
    }

    private function isTraversable(string $directory): bool
    {
        return PHP_OS_FAMILY === 'Windows' ? is_readable($directory) : is_executable($directory);
    }

    private function allowed(string $path, array $dirs): bool
    {
        return in_array(dirname($path), $dirs, true)
            && $path === dirname($path).'/'.basename($path)
            && ! preg_match('/[\\\\\x00-\x1f]/', $path)
            && ! in_array(basename($path), ['.', '..', ''], true);
    }

    private function valid(string $file, bool $pdf): bool
    {
        if (! $pdf && in_array(mime_content_type($file), ['image/jpeg', 'image/png'], true)) {
            return (bool) @getimagesize($file);
        }

        return str_contains((string) file_get_contents($file, false, null, 0, 1024), '%PDF-')
            && str_contains((string) file_get_contents($file, false, null, max(0, filesize($file) - 4096)), '%%EOF');
    }

    public function storePdf(string $source, string $name): string
    {
        if (! $this->valid($source, true)) {
            throw new RuntimeException('PDF tidak valid.');
        }
        $path = self::PDF.'/'.pathinfo(basename($name), PATHINFO_FILENAME).'_'.Str::uuid().'.pdf';

        return $this->copyVerified($source, $path, hash_file('sha256', $source));
    }

    public function recoverPdf(?string $path, string $target = self::PDF, string $prefix = ''): ?string
    {
        if (! $path || str_starts_with($path, 'tg:')) {
            return $path;
        }
        $result = $this->auditPdf($path, $target);
        if (! isset($result['file'])) {
            throw new RuntimeException('Berkas tidak dapat dipulihkan: '.$result['status']);
        }
        if ($result['status'] === 'VALID' && ! $prefix) {
            return $path;
        }

        return $this->copyVerified($result['file'], $target.'/'.$prefix.basename($path), $result['sha256']);
    }

    public function copyVerified(string $source, string $path, string $sha256): string
    {
        if (! $this->allowed($path, [self::PDF, self::BA, self::RETURN_BA, self::SUPPORT])) {
            throw new RuntimeException('Tujuan berkas tidak valid.');
        }
        $disk = Storage::disk('local');
        $dest = $disk->path($path);
        if (is_link(dirname($dest)) || is_link($dest)) {
            throw new RuntimeException('Tujuan bukan berkas biasa.');
        }
        if (! is_dir(dirname($dest))) {
            $disk->makeDirectory(dirname($path));
        }
        foreach ([$dest, Storage::disk('public')->path($path)] as $existing) {
            if (is_file($existing) && hash_file('sha256', $existing) !== $sha256) {
                throw new RuntimeException('Checksum tujuan berbeda.');
            }
        }
        if (is_file($dest)) {
            return $path;
        }
        // Publish atomically without replacing a concurrent writer.
        $tmp = $dest.'.'.Str::uuid().'.part';
        try {
            if (! copy($source, $tmp) || filesize($source) !== filesize($tmp)
                || hash_file('sha256', $tmp) !== $sha256 || ! link($tmp, $dest)) {
                throw new RuntimeException('Penyalinan atau verifikasi gagal.');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }

        return $path;
    }

    public function isFileReferenced(string $path): bool
    {
        foreach (self::FIELDS as $table => $fields) {
            foreach ($fields as $field => $target) {
                $paths = [$path];
                if ($target === self::PDF && in_array(dirname($path), self::PDF_DIRS, true)) {
                    // A legacy reference may still resolve to this copy by filename.
                    $paths = array_map(fn ($dir) => $dir.'/'.basename($path), self::PDF_DIRS);
                }
                if (DB::table($table)->whereIn($field, $paths)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function cleanupAfterCommit(?string $path): void
    {
        if (! $path || ! $this->allowed($path, [self::PDF, self::SUPPORT, self::BA, self::RETURN_BA])) {
            return;
        }
        DB::afterCommit(function () use ($path) {
            try {
                if ($this->isFileReferenced($path)) {
                    return;
                }
                $disk = Storage::disk('local');
                if (! is_link(dirname($disk->path($path))) && $disk->exists($path) && ! $disk->delete($path)) {
                    throw new RuntimeException('Penghapusan gagal.');
                }
            } catch (\Throwable $e) {
                Log::warning('Periksa ulang pembersihan berkas BPKB', ['path' => $path, 'error' => $e->getMessage()]);
            }
        });
    }
}
