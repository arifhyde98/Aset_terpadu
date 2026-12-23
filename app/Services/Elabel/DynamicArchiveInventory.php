<?php

namespace App\Services\Elabel;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Layanan inventarisasi baca-saja untuk tabel dan berkas Arsip Dinamis.
 *
 * Layanan ini tidak pernah memodifikasi database maupun berkas pada disk,
 * dan membatasi pemindaian disk secara ketat pada direktori arsip `dynamic`.
 */
class DynamicArchiveInventory
{
    public const ARCHIVE_DIRECTORY = 'dynamic';

    /**
     * Daftar lima tabel inti Arsip Dinamis.
     *
     * @var array<int, string>
     */
    public const TABLES = [
        'archive_types',
        'archive_boxes',
        'archive_items',
        'archive_attachments',
        'archive_loans',
    ];

    /**
     * Jalankan analisis inventarisasi baca-saja terhadap tabel dan berkas arsip dinamis.
     *
     * @return array<string, mixed>
     */
    public function analyze(): array
    {
        $tableCounts = [];
        foreach (self::TABLES as $table) {
            $tableCounts[$table] = Schema::hasTable($table)
                ? DB::table($table)->count()
                : null;
        }

        $references = $this->collectReferences();
        $localFiles = $this->scanArchiveDisk('local');
        $publicFiles = $this->scanArchiveDisk('public');

        $localSet = array_fill_keys(array_keys($localFiles), true);
        $publicSet = array_fill_keys(array_keys($publicFiles), true);

        $missingReferences = [];
        $ambiguousPaths = [];
        $publicOnlyReferenced = [];
        $groupedByNormalizedPath = [];
        $referencedValidPaths = [];

        foreach ($references as $ref) {
            $rawPath = $ref['path'];
            $ambiguityReason = $this->detectPathAmbiguity($rawPath);

            if ($ambiguityReason !== null) {
                $ambiguousPaths[] = [
                    'table' => $ref['table'],
                    'id' => $ref['id'],
                    'column' => $ref['column'],
                    'path' => $rawPath,
                    'reason' => $ambiguityReason,
                ];

                continue;
            }

            $normalized = $this->normalizePath($rawPath);
            $groupedByNormalizedPath[$normalized][] = $ref;
            $referencedValidPaths[$normalized] = true;

            $inLocal = isset($localSet[$normalized]);
            $inPublic = isset($publicSet[$normalized]);

            if (! $inLocal && ! $inPublic) {
                $missingReferences[] = [
                    'table' => $ref['table'],
                    'id' => $ref['id'],
                    'column' => $ref['column'],
                    'path' => $normalized,
                ];
            } elseif (! $inLocal && $inPublic) {
                $publicOnlyReferenced[] = [
                    'table' => $ref['table'],
                    'id' => $ref['id'],
                    'column' => $ref['column'],
                    'path' => $normalized,
                ];
            }
        }

        $sharedReferences = [];
        $compatibilityMirroredReferences = [];
        foreach ($groupedByNormalizedPath as $path => $refs) {
            if (count($refs) > 1) {
                $uniqueItemIds = array_values(array_unique(array_filter(array_column($refs, 'item_id'))));
                $uniqueTables = array_values(array_unique(array_column($refs, 'table')));

                $entry = [
                    'path' => $path,
                    'count' => count($refs),
                    'item_ids' => $uniqueItemIds,
                    'references' => array_map(static fn (array $r): array => [
                        'table' => $r['table'],
                        'id' => $r['id'],
                        'item_id' => $r['item_id'],
                        'column' => $r['column'],
                    ], $refs),
                ];

                // Pasangan sah kompatibilitas A4: 1 dokumen yang sama dirujuk oleh
                // archive_items.file_scan_pdf dan archive_attachments.file_path
                if (count($uniqueItemIds) === 1 && count($uniqueTables) === count($refs)) {
                    $compatibilityMirroredReferences[] = $entry;
                } else {
                    $sharedReferences[] = $entry;
                }
            }
        }

        $unreferencedFiles = [];
        foreach ($localFiles as $path => $size) {
            if (! isset($referencedValidPaths[$path])) {
                $unreferencedFiles[] = [
                    'disk' => 'local',
                    'path' => $path,
                    'size' => $size,
                ];
            }
        }
        foreach ($publicFiles as $path => $size) {
            if (! isset($referencedValidPaths[$path])) {
                $unreferencedFiles[] = [
                    'disk' => 'public',
                    'path' => $path,
                    'size' => $size,
                ];
            }
        }

        $bothDisks = [];
        foreach (array_keys($localFiles) as $path) {
            if (isset($publicSet[$path])) {
                $bothDisks[] = [
                    'path' => $path,
                    'local_size' => $localFiles[$path],
                    'public_size' => $publicFiles[$path],
                    'referenced' => isset($referencedValidPaths[$path]),
                ];
            }
        }

        $publicFileList = [];
        foreach ($publicFiles as $path => $size) {
            $publicFileList[] = [
                'path' => $path,
                'size' => $size,
                'referenced' => isset($referencedValidPaths[$path]),
            ];
        }

        $hasIssues = ! empty($missingReferences)
            || ! empty($sharedReferences)
            || ! empty($ambiguousPaths)
            || ! empty($unreferencedFiles)
            || ! empty($bothDisks)
            || ! empty($publicOnlyReferenced);

        return [
            'archive_directory' => self::ARCHIVE_DIRECTORY,
            'table_counts' => $tableCounts,
            'reference_count' => count($references),
            'local_file_count' => count($localFiles),
            'public_file_count' => count($publicFiles),
            'missing_references' => $missingReferences,
            'shared_references' => $sharedReferences,
            'compatibility_mirrored_references' => $compatibilityMirroredReferences,
            'ambiguous_paths' => $ambiguousPaths,
            'unreferenced_files' => $unreferencedFiles,
            'disk_conflicts' => [
                'both_disks' => $bothDisks,
                'public_only_referenced' => $publicOnlyReferenced,
                'public_files' => $publicFileList,
            ],
            'summary' => [
                'missing_references' => count($missingReferences),
                'shared_references' => count($sharedReferences),
                'compatibility_mirrored_references' => count($compatibilityMirroredReferences),
                'ambiguous_paths' => count($ambiguousPaths),
                'unreferenced_files' => count($unreferencedFiles),
                'both_disks_conflicts' => count($bothDisks),
                'public_only_referenced' => count($publicOnlyReferenced),
                'has_issues' => $hasIssues,
            ],
        ];
    }

    /**
     * Kumpulkan seluruh referensi berkas dari archive_items dan archive_attachments.
     *
     * @return array<int, array{table: string, id: int, column: string, path: string}>
     */
    private function collectReferences(): array
    {
        $references = [];

        if (Schema::hasTable('archive_items')) {
            $rows = DB::table('archive_items')
                ->select(['id', 'file_scan_pdf'])
                ->whereNotNull('file_scan_pdf')
                ->where('file_scan_pdf', '!=', '')
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $path = trim((string) $row->file_scan_pdf);
                if ($path !== '') {
                    $references[] = [
                        'table' => 'archive_items',
                        'id' => (int) $row->id,
                        'item_id' => (int) $row->id,
                        'column' => 'file_scan_pdf',
                        'path' => $path,
                    ];
                }
            }
        }

        if (Schema::hasTable('archive_attachments')) {
            $rows = DB::table('archive_attachments')
                ->select(['id', 'archive_item_id', 'file_path'])
                ->whereNotNull('file_path')
                ->where('file_path', '!=', '')
                ->orderBy('id')
                ->get();

            foreach ($rows as $row) {
                $path = trim((string) $row->file_path);
                if ($path !== '') {
                    $references[] = [
                        'table' => 'archive_attachments',
                        'id' => (int) $row->id,
                        'item_id' => (int) $row->archive_item_id,
                        'column' => 'file_path',
                        'path' => $path,
                    ];
                }
            }
        }

        return $references;
    }

    /**
     * Pindai berkas pada direktori arsip `dynamic` di disk yang ditentukan.
     *
     * @return array<string, int> Peta path ternormalisasi => ukuran berkas (byte)
     */
    private function scanArchiveDisk(string $diskName): array
    {
        $disk = Storage::disk($diskName);
        if (! $disk->exists(self::ARCHIVE_DIRECTORY)) {
            return [];
        }

        $files = [];
        foreach ($disk->allFiles(self::ARCHIVE_DIRECTORY) as $file) {
            $normalized = $this->normalizePath($file);
            if ($normalized === '' || ! str_starts_with($normalized, self::ARCHIVE_DIRECTORY.'/')) {
                continue;
            }
            $files[$normalized] = (int) $disk->size($file);
        }

        ksort($files);

        return $files;
    }

    /**
     * Deteksi path yang ambigu, melintasi direktori, atau berada di luar lokasi arsip `dynamic/`.
     */
    private function detectPathAmbiguity(string $rawPath): ?string
    {
        if (str_contains($rawPath, "\0")) {
            return 'contains_null_byte';
        }

        if (str_contains($rawPath, '\\')) {
            return 'contains_backslash';
        }

        if (str_starts_with($rawPath, '/') || preg_match('/^[A-Za-z]:\//', $rawPath) === 1) {
            return 'absolute_path';
        }

        if (str_contains($rawPath, '//')) {
            return 'duplicate_slash';
        }

        $segments = explode('/', $rawPath);
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..') {
                return 'path_traversal';
            }
        }

        if (! str_starts_with($rawPath, self::ARCHIVE_DIRECTORY.'/') || $rawPath === self::ARCHIVE_DIRECTORY.'/') {
            return 'outside_archive_directory';
        }

        return null;
    }

    private function normalizePath(string $path): string
    {
        return ltrim(str_replace('\\', '/', trim($path)), '/');
    }
}
