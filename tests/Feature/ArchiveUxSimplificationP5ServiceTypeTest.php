<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveUxSimplificationP5ServiceTypeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    private function createDomXPath(string $html): \DOMXPath
    {
        $withoutScripts = preg_replace('/<script\b[^>]*>[\s\S]*?<\/script>/i', '', $html) ?? $html;
        $dom = new \DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$withoutScripts);
        libxml_clear_errors();

        return new \DOMXPath($dom);
    }

    private function seedFixture(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P5.1', 'singkatan' => 'P51']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P51',
            'nama' => 'Bidang Aset P51',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);
        app(ArchiveUnitService::class)->syncMembers($unit, [$petugas->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'ST-P51',
            'nama' => 'Surat Tugas P51',
            'schema_fields' => [],
        ], $superadmin);

        $box = ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-P51-01',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        $physicalItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'archive_box_id' => $box->id,
            'register_no' => 'REG-P51-PHYS-01',
            'nomor_dokumen' => 'P51-PHYS-01',
            'nama_dokumen' => 'Dokumen Fisik P5.1',
            'tahun_dokumen' => 2026,
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        $electronicItem = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-P51-EL-01',
            'nomor_dokumen' => 'P51-EL-01',
            'nama_dokumen' => 'Dokumen Elektronik P5.1',
            'tahun_dokumen' => 2026,
            'medium' => 'elektronik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        return compact('superadmin', 'petugas', 'unit', 'type', 'box', 'physicalItem', 'electronicItem');
    }

    public function test_p5_1_service_form_follows_scan_context_preserves_valid_old_input_and_enforces_scan_for_electronic(): void
    {
        $fx = $this->seedFixture();
        $petugas = $fx['petugas'];
        $unit = $fx['unit'];
        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];

        // 1. Saat filter jenis_layanan=scan_digital aktif, formulir WAJIB memilih scan_digital (reproduksi bug baris 46)
        $scanContextHtml = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital']))
            ->assertOk()
            ->getContent();
        $xpScan = $this->createDomXPath($scanContextHtml);
        $this->assertSame(
            1,
            $xpScan->query('//select[@id="serviceJenisLayanan"]/option[@value="scan_digital" and @selected]')->length,
            'Service form must default to scan_digital when scan_digital filter context is active'
        );
        $this->assertSame(
            0,
            $xpScan->query('//select[@id="serviceJenisLayanan"]/option[@value="pinjam_fisik" and @selected]')->length
        );

        // 2. Tanpa konteks filter, nilai awal lama tetap pinjam_fisik
        $noContextHtml = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index'))
            ->assertOk()
            ->getContent();
        $xpNoCtx = $this->createDomXPath($noContextHtml);
        $this->assertSame(
            1,
            $xpNoCtx->query('//select[@id="serviceJenisLayanan"]/option[@value="pinjam_fisik" and @selected]')->length
        );

        // 3. Pilihan sah dari formulir yang gagal (old input) diprioritaskan di atas konteks filter
        $oldOverrideHtml = $this->actingAs($petugas)
            ->withSession([
                ArchiveUnitContext::SESSION_KEY => $unit->id,
                '_old_input' => [
                    'archive_item_id' => (string) $fx['physicalItem']->id,
                    'jenis_layanan' => 'pinjam_fisik',
                ],
            ])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital']))
            ->assertOk()
            ->getContent();
        $xpOld = $this->createDomXPath($oldOverrideHtml);
        $this->assertSame(
            1,
            $xpOld->query('//select[@id="serviceJenisLayanan"]/option[@value="pinjam_fisik" and @selected]')->length,
            'Valid old jenis_layanan must be preserved after validation failure'
        );

        // 4. Untuk dokumen elektronik (halaman penuh tanpa JS & modal detail), hanya scan_digital yang diizinkan
        $elecFullHtml = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id, '_old_input' => []])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.services.index', ['item_id' => $fx['electronicItem']->id]))
            ->assertOk()
            ->getContent();
        $xpElecFull = $this->createDomXPath($elecFullHtml);
        $this->assertSame(1, $xpElecFull->query('//select[@id="serviceJenisLayanan"]/option[@value="scan_digital" and @selected]')->length);
        $this->assertSame(1, $xpElecFull->query('//select[@id="serviceJenisLayanan"]/option[@value="pinjam_fisik" and @disabled]')->length);
        $this->assertSame(1, $xpElecFull->query('//input[@id="serviceDueOn" and @disabled]')->length);

        $elecDetailHtml = $this->actingAs($petugas)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unit->id])
            ->withHeaders($headers)
            ->get(route('elabel.dynamic.catalog.show', $fx['electronicItem']))
            ->assertOk()
            ->getContent();
        $xpElecDetail = $this->createDomXPath($elecDetailHtml);
        $this->assertSame(0, $xpElecDetail->query('//select[@id="showServiceJenis"]/option[@value="pinjam_fisik"]')->length);
        $this->assertSame(1, $xpElecDetail->query('//select[@id="showServiceJenis"]/option[@value="scan_digital" and @selected]')->length);
        $this->assertSame(1, $xpElecDetail->query('//input[@id="showServiceDueOn" and @disabled]')->length);
    }
}
