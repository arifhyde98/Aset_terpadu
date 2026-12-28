<?php

namespace App\Console\Commands;

use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Throwable;

/**
 * R3-02: Perintah Artisan terjadwal untuk mengaktifkan kontrak penerus Pemanfaatan BMD
 * yang telah memasuki tanggal efektif secara aman, atomik, dan idempoten.
 */
class ActivateDuePemanfaatanSuccessorsCommand extends Command
{
    protected $signature = 'pemanfaatan:activate-due-successors
        {--date= : Tanggal bisnis acuan (format YYYY-MM-DD, default hari ini sesuai timezone aplikasi)}';

    protected $description = 'Mengaktifkan kontrak penerus Pemanfaatan BMD yang memasuki tanggal efektif dengan validasi induk ketat';

    public function handle(PemanfaatanService $service): int
    {
        $timezone = (string) config('app.timezone', 'Asia/Makassar');
        $dateOption = $this->option('date');

        if ($dateOption !== null && $dateOption !== '') {
            try {
                $asOfDate = Carbon::createFromFormat('Y-m-d', (string) $dateOption, $timezone)->startOfDay();
                if ($asOfDate->format('Y-m-d') !== (string) $dateOption) {
                    throw new \InvalidArgumentException('Format tanggal tidak valid.');
                }
            } catch (Throwable) {
                $this->error("Parameter --date tidak valid ({$dateOption}). Gunakan format YYYY-MM-DD.");

                return self::INVALID;
            }
        } else {
            $asOfDate = Carbon::now($timezone)->startOfDay();
        }

        $report = $service->activateDueSuccessorsWithReport($asOfDate);

        $this->info("Aktivasi penerus Pemanfaatan BMD selesai (tanggal bisnis: {$report['as_of_date']}, timezone: {$timezone}).");
        $this->line("Diaktifkan : {$report['activated']}");
        $this->line("Ditahan    : {$report['held']}");

        foreach ($report['held_items'] as $item) {
            $this->warn(sprintf(
                'Ditahan [%s] (induk #%s): %s - %s',
                $item['successor_kode'],
                $item['parent_id'] ?? '-',
                $item['reason_code'],
                $item['reason']
            ));
        }

        return self::SUCCESS;
    }
}
