<?php

namespace Tests\Feature;

use App\Services\Elabel\BpkbFileService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ElabelBpkbFileTest extends TestCase
{
    private BpkbFileService $files;

    private const PDF = "%PDF-1.4\nexample\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->files = app(BpkbFileService::class);
    }

    public function test_recovery_keeps_source_and_is_repeatable(): void
    {
        $source = 'elabel/bpkb_dipinjam/a.pdf';
        $target = 'elabel/bpkb/a.pdf';
        Storage::disk('public')->put($source, self::PDF);
        $this->assertSame('LEGACY_FOUND', $this->files->auditPdf($target)['status']);
        $this->assertSame(Storage::disk('public')->path($source), $this->files->resolvePdf($target));
        Storage::disk('local')->assertMissing($target);
        foreach ([$source, $target] as $path) {
            $this->assertSame($target, $this->files->recoverPdf($path));
            $this->assertSame(self::PDF, Storage::disk('local')->get($target));
        }
        Storage::disk('public')->assertExists($source);
        $this->assertSame('VALID', $this->files->auditPdf($target)['status']);
    }

    public function test_conflicting_files_are_neither_served_nor_overwritten(): void
    {
        $path = 'elabel/bpkb/a.pdf';
        Storage::disk('public')->put('elabel/bpkb_penjualan/a.pdf', self::PDF);
        Storage::disk('local')->put('elabel/bpkb_dipinjam/a.pdf', self::PDF.'different');
        $this->assertSame('CONFLICT', $this->files->auditPdf($path)['status']);
        $this->assertNull($this->files->resolvePdf($path));
        Storage::disk('local')->put($path, self::PDF);
        try {
            $this->files->recoverPdf('elabel/bpkb_dipinjam/a.pdf');
            $this->fail('Konflik harus ditolak');
        } catch (\RuntimeException $e) {
            $this->assertSame(self::PDF, Storage::disk('local')->get($path));
        }
    }

    public function test_inaccessible_loan_parent_does_not_report_a_missing_attachment(): void
    {
        $path = 'elabel/loans/ba_pinjam/receipt.pdf';
        $disk = Storage::disk('local');
        $disk->put($path, self::PDF);
        $parent = $disk->path('elabel/loans');

        try {
            chmod($parent, 0000);
            clearstatcache();
            if (is_executable($parent)) {
                $this->markTestSkipped('Akun uji dapat melewati pembatasan izin direktori.');
            }
            $this->assertSame('PERMISSION_DENIED', $this->files->auditPdf($path, BpkbFileService::BA)['status']);
        } finally {
            chmod($parent, 0700);
            clearstatcache();
        }
        $this->assertSame('VALID', $this->files->auditPdf($path, BpkbFileService::BA)['status']);
        $disk->delete($path);
        $this->assertSame('MISSING', $this->files->auditPdf($path, BpkbFileService::BA)['status']);
    }

    public function test_invalid_missing_external_and_denied_paths(): void
    {
        $path = 'elabel/bpkb/a.pdf';
        $this->assertSame('MISSING', $this->files->auditPdf($path)['status']);
        $this->assertSame('EXTERNAL', $this->files->auditPdf('tg:123')['status']);
        $this->assertSame('NO_FILE', $this->files->auditPdf(null)['status']);
        $this->assertNull($this->files->resolvePdf('elabel/bpkb/../../.env'));
        Storage::disk('local')->put($path, 'bad');
        $this->assertSame('CORRUPT', $this->files->auditPdf($path)['status']);
        $file = Storage::disk('local')->path($path);
        chmod($file, 0000);
        try {
            if (! is_readable($file)) {
                $this->assertSame('PERMISSION_DENIED', $this->files->auditPdf($path)['status']);
            }
        } finally {
            chmod($file, 0600);
        }
    }
}
