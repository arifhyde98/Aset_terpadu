<?php

namespace App\Console\Commands;

use App\Services\Elabel\BpkbFileInventory;
use Illuminate\Console\Command;

class RepairBpkbFilesCommand extends Command
{
    protected $signature = 'elabel:repair-bpkb-files {--dry-run} {--execute} {--id= : ID induk BPKB}';

    protected $description = 'Simulasi atau salin berkas BPKB terverifikasi ke disk privat';

    public function handle(BpkbFileInventory $inventory): int
    {
        $execute = $this->option('execute');
        $id = $this->option('id');
        if (($execute && $this->option('dry-run')) || ($id !== null && ! filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]))) {
            $this->error('Periksa ID dan mode eksekusi.');

            return self::INVALID;
        }
        $log = $inventory->reportPath('repair');
        $this->info($execute ? "Jurnal privat: $log" : 'Simulasi tanpa perubahan');
        $failed = $count = 0;
        foreach ($inventory->scan($id) as $entry) {
            $label = $entry['table'].' #'.$entry['id'].' '.$entry['field'];
            if ($entry['status'] !== 'LEGACY_FOUND' && ! ($entry['status'] === 'VALID' && $entry['shared'] && $entry['table'] === 'elabel_loans')) {
                if (! in_array($entry['status'], ['VALID', 'NO_FILE'], true)) {
                    $this->warn("$label dilewati: ".$entry['status']);
                }

                continue;
            }
            try {
                if ($execute) {
                    $inventory->repair($entry, $log);
                }
                $this->line($label);
                $count++;
            } catch (\Throwable $e) {
                $this->error("$label gagal: ".$e->getMessage());
                $failed++;
            }
        }
        $this->info("Kandidat berhasil: $count, gagal: $failed");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
