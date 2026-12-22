<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveExitTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nEXIT TEST\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_exit_releases_slot_blocks_loan_and_restore_requires_available_box_without_duplicate_restore(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'EX-A5',
            'nama' => 'Arsip Keluar',
            'schema_fields' => [],
        ], $petugasA);

        $box1 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-EX-1', 'kapasitas_maksimal' => 1, 'active' => true]);
        $box2 = ArchiveBox::create(['unit_id' => $unitA->id, 'archive_type_id' => $type->id, 'nomor_box' => 'BOX-EX-2', 'kapasitas_maksimal' => 5, 'active' => true]);

        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'keduanya',
            'archive_box_id' => $box1->id,
            'nomor_dokumen' => 'EX-001',
            'nama_dokumen' => 'Dokumen Akan Keluar',
            'file' => UploadedFile::fake()->createWithContent('ex.pdf', self::PDF),
        ], ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id])->assertCreated()->json('data.id'));

        $storedFile = $item->file_scan_pdf;

        // Keluarkan dokumen dengan alasan wajib
        $exit = ArchiveExit::findOrFail((int) $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.items.exit', $item), [
                'reason' => 'Diserahkan ke Inspektorat',
            ])->assertCreated()->json('data.id'));

        $this->assertSame('keluar', $item->fresh()->lifecycle);
        $this->assertNull($item->fresh()->archive_box_id);
        $this->assertTrue(Storage::disk('local')->exists($storedFile)); // Berkas tetap utuh

        // Dokumen keluar tidak dapat dipinjam
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.services.store'), [
                'archive_item_id' => $item->id,
                'jenis_layanan' => 'pinjam_fisik',
                'keperluan' => 'Coba pinjam dokumen keluar',
            ])->assertStatus(422);

        // Karena slot box1 sudah dilepas, dokumen lain kini bisa masuk dan memenuhi box1 (1/1)
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $type->id,
                'medium' => 'fisik',
                'archive_box_id' => $box1->id,
                'nomor_dokumen' => 'EX-002',
                'nama_dokumen' => 'Pengisi Box Asal',
            ])->assertCreated();

        // Pemulihan ke box1 (asal yang kini penuh) wajib ditolak
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.exits.restore', $exit), [
                'archive_box_id' => $box1->id,
            ])->assertStatus(422);

        // Pemulihan ke box2 yang valid berhasil
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.exits.restore', $exit), [
                'archive_box_id' => $box2->id,
            ])->assertOk();

        $this->assertSame('aktif', $item->fresh()->lifecycle);
        $this->assertSame($box2->id, $item->fresh()->archive_box_id);
        $this->assertNotNull($exit->fresh()->restored_at);

        // Cegah pemulihan berulang -> 409 Conflict
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.exits.restore', $exit), [
                'archive_box_id' => $box2->id,
            ])->assertStatus(409);
    }
}
