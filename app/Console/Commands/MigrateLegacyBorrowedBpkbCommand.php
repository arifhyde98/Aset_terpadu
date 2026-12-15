<?php

namespace App\Console\Commands;

use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Elabel\ElabelLoan;
use App\Models\Elabel\ElabelLoanHistory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MigrateLegacyBorrowedBpkbCommand extends Command
{
    protected $signature = 'elabel:migrate-borrowed-bpkb {--dry-run : Hanya tampilkan daftar BPKB yang akan disalin tanpa mengubah database}';

    protected $description = 'Menyalin/memigrasikan BPKB Keluar beralasan "Di pinjam" ke modul Peminjaman Fisik BPKB secara aman dan idempotent.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $legacyRows = ElabelBpkbDelete::with(['opd', 'deleter'])
            ->whereNull('restored_at')
            ->where(function ($q) {
                $q->whereRaw('LOWER(TRIM(reason)) = ?', ['di pinjam'])
                    ->orWhereRaw('LOWER(TRIM(reason)) = ?', ['dipinjam']);
            })
            ->orderBy('deleted_at', 'asc')
            ->get();

        if ($legacyRows->isEmpty()) {
            $this->info('Tidak ditemukan data BPKB Keluar aktif dengan alasan "Di pinjam". Tidak ada data yang perlu disalin.');
            return self::SUCCESS;
        }

        $this->info('Ditemukan ' . $legacyRows->count() . ' data BPKB Keluar beralasan "Di pinjam":');

        $tableData = $legacyRows->map(function (ElabelBpkbDelete $row) {
            return [
                'ID'       => $row->id,
                'No. Pol'  => $row->plate_number ?? '-',
                'No. BPKB' => $row->no_bpkb ?? '-',
                'Box'      => $row->box_code ?? ('#' . ($row->box_id ?? '-')),
                'Pengguna' => $row->opd->nama ?? ($row->pengguna ?: '-'),
                'Tgl Keluar' => $row->deleted_at ? $row->deleted_at->format('Y-m-d') : '-',
                'Detail'   => mb_strimwidth((string) ($row->reason_detail ?? '-'), 0, 35, '...'),
            ];
        })->all();

        $this->table(['ID', 'No. Pol', 'No. BPKB', 'Box', 'Pengguna', 'Tgl Keluar', 'Detail'], $tableData);

        if ($dryRun) {
            $this->warn('Mode --dry-run aktif. Tidak ada perubahan yang ditulis ke database.');
            $this->line('Jalankan tanpa --dry-run untuk menyalin data di atas ke modul Peminjaman Fisik BPKB.');
            return self::SUCCESS;
        }

        $fallbackBoxId = ElabelBox::orderBy('id', 'asc')->value('id');
        if (!$fallbackBoxId) {
            $this->error('Tidak ada Box BPKB aktif di tabel elabel_boxes. Migrasi dibatalkan.');
            return self::FAILURE;
        }

        $migrated = 0;
        $skipped = 0;

        foreach ($legacyRows as $row) {
            try {
                $result = DB::transaction(function () use ($row, $fallbackBoxId) {
                    $targetBoxId = ($row->box_id && ElabelBox::where('id', $row->box_id)->exists())
                        ? $row->box_id
                        : $fallbackBoxId;

                    // Cek apakah BPKB dengan nopol & tahun sama sudah ada di katalog aktif
                    $bpkb = ElabelBpkb::where('plate_number', $row->plate_number)
                        ->where('year', $row->year)
                        ->first();

                    if ($bpkb) {
                        $bpkb->update(['status' => 'Dipinjam']);
                    } else {
                        $pdfPath = $this->restorePdfIfLocal($row->pdf_path);
                        $bpkb = ElabelBpkb::create([
                            'box_id'       => $targetBoxId,
                            'year'         => $row->year,
                            'vehicle_type' => $row->vehicle_type ?: 'R4',
                            'plate_number' => $row->plate_number,
                            'no_bpkb'      => $row->no_bpkb,
                            'nibar'        => $row->nibar,
                            'no_rangka'    => $row->no_rangka,
                            'no_mesin'     => $row->no_mesin,
                            'merek'        => $row->merek,
                            'tipe'         => $row->tipe,
                            'isi_silinder' => $row->isi_silinder,
                            'warna'        => $row->warna,
                            'pengguna'     => $row->pengguna,
                            'status'       => 'Dipinjam',
                            'pdf_path'     => $pdfPath,
                            'sipat_opd_id' => $row->sipat_opd_id,
                            'input_by'     => $row->input_by ?: ($row->deleted_by ?: 1),
                        ]);
                    }

                    // Cegah duplikasi jika peminjaman fisik aktif untuk BPKB ini sudah tercatat
                    $existingLoan = ElabelLoan::where('bpkb_id', $bpkb->id)
                        ->where('loan_type', 'pinjam_fisik')
                        ->where('status', 'Dipinjam')
                        ->first();

                    if ($existingLoan) {
                        $row->update([
                            'restored_at'  => now(),
                            'restored_by'  => $row->deleted_by ?: 1,
                            'restore_note' => 'Sudah terhubung ke Peminjaman Fisik Loan #' . $existingLoan->id,
                        ]);
                        return 'skipped';
                    }

                    $requesterName = trim((string) $row->pengguna);
                    if ($requesterName === '' || $requesterName === '-') {
                        $detailName = trim((string) $row->reason_detail);
                        $requesterName = ($detailName !== '' && $detailName !== '-')
                            ? $detailName
                            : ($row->opd->nama ?? 'Peminjam (Migrasi BPKB Keluar)');
                    }

                    $baPinjamPath = $this->resolveSupportDocForLoan($row->support_doc_path);
                    $loanTimestamp = $row->deleted_at ?: now();

                    $loan = ElabelLoan::create([
                        'bpkb_id'          => $bpkb->id,
                        'loan_type'        => 'pinjam_fisik',
                        'requester_id'     => null,
                        'requester_name'   => mb_substr($requesterName, 0, 100),
                        'requester_org'    => $row->opd->nama ?? ($row->pengguna !== '-' ? $row->pengguna : null),
                        'sipat_opd_id'     => $row->sipat_opd_id,
                        'requested_at'     => $loanTimestamp,
                        'tanggal_pinjam'   => $loanTimestamp->toDateString(),
                        'approved_by'      => $row->deleted_by ?: 1,
                        'approved_at'      => $loanTimestamp,
                        'status'           => 'Dipinjam',
                        'note'             => $row->reason_detail ?: 'Disalin dari BPKB Keluar (alasan: Di pinjam).',
                        'ba_pinjam_path'   => $baPinjamPath,
                    ]);

                    ElabelLoanHistory::create([
                        'loan_id'    => $loan->id,
                        'status'     => 'Dipinjam',
                        'changed_by' => $row->deleted_by ?: 1,
                        'changed_at' => $loanTimestamp,
                        'note'       => 'Dimigrasikan dari BPKB Keluar #' . $row->id,
                    ]);

                    $row->update([
                        'restored_at'  => now(),
                        'restored_by'  => $row->deleted_by ?: 1,
                        'restore_note' => 'Disalin ke Peminjaman Fisik BPKB (Loan #' . $loan->id . ')',
                    ]);

                    ElabelActivityLog::create([
                        'user_id'        => $row->deleted_by ?: 1,
                        'action'         => 'migrate',
                        'module'         => 'Peminjaman Fisik BPKB',
                        'description'    => 'Menyalin BPKB Keluar (' . ($row->plate_number ?? '-') . ') ke Peminjaman Fisik BPKB (Loan #' . $loan->id . ').',
                        'reference_type' => 'elabel_loans',
                        'reference_id'   => $loan->id,
                        'created_at'     => now(),
                    ]);

                    return 'migrated';
                });

                if ($result === 'migrated') {
                    $migrated++;
                    $this->line("  [OK] {$row->plate_number} disalin ke Peminjaman Fisik.");
                } else {
                    $skipped++;
                    $this->line("  [SKIP] {$row->plate_number} sudah memiliki peminjaman fisik aktif.");
                }
            } catch (\Throwable $e) {
                $this->error("  [GAGAL] ID #{$row->id} ({$row->plate_number}): " . $e->getMessage());
            }
        }

        $this->newLine();
        $this->info("Selesai. Berhasil disalin: {$migrated}, Dilewati: {$skipped}.");
        return self::SUCCESS;
    }

    private function restorePdfIfLocal(?string $currentPath): ?string
    {
        if (empty($currentPath) || str_starts_with($currentPath, 'tg:') || str_starts_with($currentPath, 'elabel/bpkb/')) {
            return $currentPath;
        }

        $targetPath = 'elabel/bpkb/' . basename($currentPath);

        if (Storage::disk('local')->exists($currentPath) && !Storage::disk('local')->exists($targetPath)) {
            Storage::disk('local')->move($currentPath, $targetPath);
            return $targetPath;
        }

        if (Storage::disk('public')->exists($currentPath) && !Storage::disk('public')->exists($targetPath)) {
            Storage::disk('public')->move($currentPath, $targetPath);
            return $targetPath;
        }

        return $currentPath;
    }

    private function resolveSupportDocForLoan(?string $supportDocPath): ?string
    {
        if (empty($supportDocPath) || str_starts_with($supportDocPath, 'tg:')) {
            return null;
        }

        if (Storage::disk('local')->exists($supportDocPath) || Storage::disk('public')->exists($supportDocPath)) {
            return $supportDocPath;
        }

        return null;
    }
}
