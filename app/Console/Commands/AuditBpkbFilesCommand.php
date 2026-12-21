<?php

namespace App\Console\Commands;

use App\Services\Elabel\BpkbFileInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class AuditBpkbFilesCommand extends Command
{
    protected $signature = 'elabel:audit-bpkb-files {--csv : Simpan laporan privat}';

    protected $description = 'Periksa PDF BPKB dan dokumen pendukung tanpa mengubah referensi';

    public function handle(BpkbFileInventory $inventory): int
    {
        $counts = [];
        $stream = $this->option('csv') ? fopen('php://temp', 'w+') : null;
        foreach ($inventory->scan() as $entry) {
            if ($stream && ! $counts) {
                fputcsv($stream, array_keys($entry), ',', '"', '');
            }
            $status = $entry['status'];
            $counts[$status] = ($counts[$status] ?? 0) + 1;
            if ($entry['shared']) {
                $counts['SHARED_REFERENCE'] = ($counts['SHARED_REFERENCE'] ?? 0) + 1;
            }
            if ($stream) {
                if (preg_match('/^\s*[=+@\x2d]/', (string) $entry['path'])) {
                    $entry['path'] = "'".$entry['path'];
                }
                fputcsv($stream, $entry, ',', '"', '');
            }
        }
        foreach ($counts as $status => $count) {
            $this->line("$status $count");
        }
        if ($stream) {
            rewind($stream);
            $path = $inventory->reportPath('audit');
            if (! Storage::disk('local')->put($path, $stream, 'private')) {
                return self::FAILURE;
            }
            fclose($stream);
            $this->info($path);
        }

        return self::SUCCESS;
    }
}
