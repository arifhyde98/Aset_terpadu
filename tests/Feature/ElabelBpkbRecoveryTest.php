<?php

namespace Tests\Feature;

use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Elabel\ElabelLoan;
use App\Services\Elabel\BpkbFileService;
use Illuminate\Support\Facades\Storage;

class ElabelBpkbRecoveryTest extends ElabelBpkbTestCase
{
    public function test_audit_and_simulation_then_repair_selected_files_only(): void
    {
        $path = 'elabel/bpkb_delete/old.pdf';
        $loan = ElabelLoan::create(['bpkb_id' => $this->bpkb->id, 'loan_type' => 'pinjam_fisik',
            'status' => 'Dikembalikan', 'ba_pinjam_path' => $path]);
        $source = 'elabel/bpkb_dipinjam/test.pdf';
        foreach ([$source, $path] as $file) {
            Storage::disk('public')->put($file, self::PDF);
        }
        $this->artisan('elabel:audit-bpkb-files --csv')->assertSuccessful();
        $cmd = 'elabel:repair-bpkb-files --id='.$this->bpkb->id;
        $this->artisan($cmd)->assertSuccessful();
        $this->artisan($cmd.' --dry-run --execute')->assertExitCode(2);
        Storage::disk('local')->assertMissing($this->bpkb->pdf_path);
        $this->assertSame($path, $loan->fresh()->ba_pinjam_path);
        foreach ([1, 2] as $attempt) {
            $this->artisan($cmd.' --execute')->assertSuccessful();
            $this->assertSame(self::PDF, Storage::disk('local')->get($this->bpkb->pdf_path));
            $this->assertSame('elabel/loans/ba_pinjam/loan-'.$loan->id.'-old.pdf', $loan->fresh()->ba_pinjam_path);
            Storage::disk('public')->assertExists([$source, $path]);
        }
    }

    public function test_same_filename_for_different_vehicles_is_not_automatically_matched(): void
    {
        $other = $this->bpkb->replicate();
        $other->plate_number = 'TEST CONFLICT';
        $other->pdf_path = 'elabel/bpkb_dipinjam/test.pdf';
        $other->save();
        Storage::disk('public')->put($other->pdf_path, self::PDF);
        $this->assertNull(app(BpkbFileService::class)->resolvePdf($this->bpkb->pdf_path));
    }

    public function test_failed_copy_preserves_database_reference(): void
    {
        $old = 'elabel/bpkb_dipinjam/test.pdf';
        Storage::disk('public')->put($old, self::PDF);
        Storage::disk('local')->put($this->bpkb->pdf_path, self::PDF.'different');
        $this->bpkb->update(['pdf_path' => $old]);
        $this->artisan('elabel:repair-bpkb-files --execute --id='.$this->bpkb->id)->assertFailed();
        $this->assertSame($old, $this->bpkb->fresh()->pdf_path);
    }

    public function test_old_borrowed_archive_migrates_once_with_independent_attachment(): void
    {
        $pdf = 'elabel/bpkb_dipinjam/legacy.pdf';
        $ba = 'elabel/bpkb_delete/support.pdf';
        foreach ([$pdf, $ba] as $path) {
            Storage::disk('public')->put($path, self::PDF);
        }
        $archive = ElabelBpkbDelete::create([
            'bpkb_id' => 888888, 'box_id' => $this->bpkb->box_id, 'year' => 2025, 'vehicle_type' => 'R4',
            'plate_number' => 'TEST MIGRATION', 'reason' => 'Di pinjam', 'deleted_by' => $this->admin->id,
            'deleted_at' => now(), 'pdf_path' => $pdf, 'support_doc_path' => $ba,
        ]);
        $this->artisan('elabel:migrate-borrowed-bpkb --dry-run')->assertSuccessful();
        $this->assertFalse($archive->fresh()->isRestored());
        $this->artisan('elabel:migrate-borrowed-bpkb')->assertSuccessful();
        $this->artisan('elabel:migrate-borrowed-bpkb')->assertSuccessful();
        $item = ElabelBpkb::samePlateYear('TEST MIGRATION', 2025)->sole();
        $loan = $item->loans()->sole();
        $this->assertStringStartsWith('elabel/loans/ba_pinjam/', $loan->ba_pinjam_path);
        Storage::disk('local')->assertExists([$loan->ba_pinjam_path, $item->pdf_path]);
        Storage::disk('public')->assertExists([$pdf, $ba]);
    }
}
