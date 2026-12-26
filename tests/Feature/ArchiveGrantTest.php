<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Policies\Elabel\Dynamic\ArchiveItemPolicy;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveGrantTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nRAHASIA\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_archive_item_policy_is_explicitly_registered(): void
    {
        $this->assertInstanceOf(ArchiveItemPolicy::class, Gate::getPolicyFor(ArchiveItem::class));
    }

    public function test_sensitive_document_requires_explicit_grants_even_for_superadmin_and_hides_from_catalog_and_export(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Bidang Lain', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugasA->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugasB->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'RHS-A4',
            'nama' => 'Nota Rahasia',
            'schema_fields' => [],
        ], $petugasA);

        $res = $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'access_level' => 'rahasia',
            'nomor_dokumen' => 'RHS-001',
            'nama_dokumen' => 'Dokumen Rahasia Negara',
            'file' => UploadedFile::fake()->createWithContent('rahasia.pdf', self::PDF),
        ], ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id])->assertCreated();

        $item = ArchiveItem::findOrFail((int) $res->json('data.id'));
        $version = ArchiveAttachment::where('archive_item_id', $item->id)->firstOrFail();

        // 1. Tanpa grant: Petugas A maupun Superadmin tidak bisa baca metadata, unduh, katalog, atau ekspor
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.show', $item))->assertForbidden();
        $this->actingAs($petugasA)->get(route('elabel.dynamic.items.versions.download', [$item, $version]))->assertForbidden();
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.index'))->assertOk()->assertJsonPath('total', 0);

        $csvBefore = $this->actingAs($petugasA)->get(route('elabel.dynamic.catalog.export'))->streamedContent();
        $this->assertStringNotContainsString('Dokumen Rahasia Negara', $csvBefore);

        // Superadmin juga tunduk pada aturan dokumen sensitif
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->getJson(route('elabel.dynamic.catalog.show', $item))
            ->assertForbidden();

        // 2. Non-Superadmin tidak boleh mengatur grant dokumen rahasia
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->putJson(route('elabel.dynamic.items.grants.sync', $item), [
                'user_id' => $petugasA->id,
                'abilities' => ['view_metadata'],
            ])
            ->assertForbidden();

        // 3. Grant tidak boleh melampaui batas unit (Petugas B di Unit B ditolak 422)
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->putJson(route('elabel.dynamic.items.grants.sync', $item), [
                'user_id' => $petugasB->id,
                'abilities' => ['view_metadata'],
            ])
            ->assertStatus(422);

        // 4. Superadmin memberi hanya view_metadata kepada Petugas A
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->putJson(route('elabel.dynamic.items.grants.sync', $item), [
                'user_id' => $petugasA->id,
                'abilities' => ['view_metadata'],
            ])
            ->assertOk();

        // Petugas A kini melihat metadata di katalog & ekspor, tapi tetap ditolak saat unduh & edit
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.show', $item))->assertOk();
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.index'))->assertOk()->assertJsonPath('total', 1);
        $csvAfter = $this->actingAs($petugasA)->get(route('elabel.dynamic.catalog.export'))->streamedContent();
        $this->assertStringContainsString('Dokumen Rahasia Negara', $csvAfter);

        $this->actingAs($petugasA)->get(route('elabel.dynamic.items.versions.download', [$item, $version]))->assertForbidden();
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->patchJson(route('elabel.dynamic.catalog.update', $item), [
                'lock_version' => 1,
                'nama_dokumen' => 'Tidak Boleh Edit',
            ])->assertForbidden();

        // 5. Cabut grant -> akses langsung tertutup kembali
        $this->actingAs($superadmin)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->putJson(route('elabel.dynamic.items.grants.sync', $item), [
                'user_id' => $petugasA->id,
                'abilities' => [],
            ])
            ->assertOk();

        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.show', $item))->assertForbidden();
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.index'))->assertOk()->assertJsonPath('total', 0);
        // Pencarian operasi (service/movement/upload) juga tidak membocorkan dokumen sensitif setelah grant dicabut
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.search', ['context' => 'service', 'q' => 'Rahasia']))->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.search', ['context' => 'upload', 'q' => 'Rahasia']))->assertOk()->assertJsonPath('meta.total', 0);
    }
}
