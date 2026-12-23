<?php

namespace App\Console\Commands;

use App\Services\Elabel\DynamicArchiveInventory;
use Illuminate\Console\Command;

/**
 * Perintah baca-saja untuk menginventarisasi tabel dan berkas Arsip Dinamis.
 */
class ArchiveInventoryCommand extends Command
{
    protected $signature = 'archive:inventory {--json : Tampilkan hasil inventarisasi dalam format JSON}';

    protected $description = 'Inventarisasi baca-saja tabel dan berkas Arsip Dinamis tanpa mengubah data atau file';

    public function handle(DynamicArchiveInventory $inventory): int
    {
        $report = $inventory->analyze();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info('=== INVENTARISASI ARSIP DINAMIS (BACA-SAJA) ===');

        $tableRows = [];
        foreach ($report['table_counts'] as $table => $count) {
            $tableRows[] = [$table, $count === null ? 'TIDAK ADA' : (string) $count];
        }
        $this->table(['Tabel', 'Jumlah Baris'], $tableRows);

        $summary = $report['summary'];
        $this->table(['Metrik Berkas & Referensi', 'Jumlah'], [
            ['Total referensi berkas di database', (string) $report['reference_count']],
            ['Total berkas di disk local (dynamic/)', (string) $report['local_file_count']],
            ['Total berkas di disk public (dynamic/)', (string) $report['public_file_count']],
            ['Referensi hilang (missing)', (string) $summary['missing_references']],
            ['Referensi bersama lintas dokumen (shared)', (string) $summary['shared_references']],
            ['Referensi salinan kompatibilitas satu dokumen (aman)', (string) ($summary['compatibility_mirrored_references'] ?? 0)],
            ['Path ambigu / di luar lokasi arsip', (string) $summary['ambiguous_paths']],
            ['Berkas tanpa referensi (orphan)', (string) $summary['unreferenced_files']],
            ['Konflik ada di kedua disk (local & public)', (string) $summary['both_disks_conflicts']],
            ['Referensi hanya di disk public', (string) $summary['public_only_referenced']],
        ]);

        if (! empty($report['missing_references'])) {
            $this->warn('Referensi Hilang:');
            $this->table(
                ['Tabel', 'ID', 'Kolom', 'Path'],
                array_map(static fn (array $r): array => [$r['table'], (string) $r['id'], $r['column'], $r['path']], $report['missing_references'])
            );
        }

        if (! empty($report['shared_references'])) {
            $this->warn('Referensi Bersama:');
            $this->table(
                ['Path', 'Jumlah Referensi'],
                array_map(static fn (array $r): array => [$r['path'], (string) $r['count']], $report['shared_references'])
            );
        }

        if (! empty($report['ambiguous_paths'])) {
            $this->warn('Path Ambigu / Di Luar Lokasi Arsip:');
            $this->table(
                ['Tabel', 'ID', 'Kolom', 'Path', 'Alasan'],
                array_map(static fn (array $r): array => [$r['table'], (string) $r['id'], $r['column'], $r['path'], $r['reason']], $report['ambiguous_paths'])
            );
        }

        if (! empty($report['unreferenced_files'])) {
            $this->warn('Berkas Tanpa Referensi:');
            $this->table(
                ['Disk', 'Path', 'Ukuran (byte)'],
                array_map(static fn (array $r): array => [$r['disk'], $r['path'], (string) $r['size']], $report['unreferenced_files'])
            );
        }

        if (! empty($report['disk_conflicts']['both_disks']) || ! empty($report['disk_conflicts']['public_only_referenced'])) {
            $this->warn('Konflik Disk Lokal/Publik:');
            foreach ($report['disk_conflicts']['both_disks'] as $c) {
                $this->line("- [BOTH] {$c['path']} (local={$c['local_size']}B, public={$c['public_size']}B)");
            }
            foreach ($report['disk_conflicts']['public_only_referenced'] as $c) {
                $this->line("- [PUBLIC_ONLY] {$c['table']}#{$c['id']} ({$c['column']}): {$c['path']}");
            }
        }

        return self::SUCCESS;
    }
}
