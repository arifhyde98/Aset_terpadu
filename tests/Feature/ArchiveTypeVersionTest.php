<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveTypeVersion;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Policies\Elabel\Dynamic\ArchiveTypePolicy;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ArchiveTypeVersionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_archive_type_policy_is_explicitly_registered(): void
    {
        $this->assertInstanceOf(ArchiveTypePolicy::class, Gate::getPolicyFor(ArchiveType::class));
    }

    public function test_publishing_v2_keeps_v1_immutable_and_updates_compatibility_schema(): void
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

        // Buat jenis Surat Tugas v1 pada Unit A
        $versionService = app(ArchiveTypeVersionService::class);
        $type = $versionService->createType($unitA, [
            'kode' => 'STG-A3',
            'nama' => 'Surat Tugas',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan Tugas', 'type' => 'text', 'required' => true],
                ['name' => 'petugas', 'label' => 'Nama Petugas', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        $v1 = ArchiveTypeVersion::where('archive_type_id', $type->id)->where('version', 1)->firstOrFail();
        $this->assertCount(2, $v1->schema_fields);

        // Terbitkan v2 lewat endpoint Form Builder oleh petugas Unit A
        $this->actingAs($petugasA)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.types.versions.store', $type), [
                'schema_fields' => [
                    ['name' => 'tujuan', 'label' => 'Tujuan Perjalanan', 'type' => 'text', 'required' => true],
                    ['name' => 'petugas', 'label' => 'Nama Petugas', 'type' => 'text', 'required' => true],
                    ['name' => 'tanggal_mulai', 'label' => 'Tanggal Mulai', 'type' => 'date', 'required' => true],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.version', 2);

        // Pastikan v1 TIDAK berubah (immutable)
        $v1Fresh = $v1->fresh();
        $this->assertCount(2, $v1Fresh->schema_fields);
        $this->assertSame('Tujuan Tugas', $v1Fresh->schema_fields[0]['label']);

        // Pastikan v2 tersimpan dan salinan kompatibilitas archive_types.schema_fields diperbarui
        $v2 = ArchiveTypeVersion::where('archive_type_id', $type->id)->where('version', 2)->firstOrFail();
        $this->assertCount(3, $v2->schema_fields);
        $this->assertCount(3, $type->fresh()->schema_fields);

        // Petugas Unit B tidak boleh menerbitkan versi untuk jenis milik Unit A
        $this->actingAs($petugasB)
            ->withHeader('X-Archive-Unit-Id', (string) $unitB->id)
            ->postJson(route('elabel.dynamic.types.versions.store', $type), [
                'schema_fields' => [
                    ['name' => 'tujuan', 'label' => 'Dibajak', 'type' => 'text', 'required' => true],
                ],
            ])
            ->assertForbidden();
    }

    public function test_used_type_cannot_be_deleted_and_deactivation_hides_from_categories(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $versionService = app(ArchiveTypeVersionService::class);
        $usedType = $versionService->createType($unitA, [
            'kode' => 'USED-A3',
            'nama' => 'Jenis Terpakai',
            'schema_fields' => [
                ['name' => 'perihal', 'label' => 'Perihal', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        $unusedType = $versionService->createType($unitA, [
            'kode' => 'FREE-A3',
            'nama' => 'Jenis Kosong',
            'schema_fields' => [
                ['name' => 'perihal', 'label' => 'Perihal', 'type' => 'text', 'required' => true],
            ],
        ], $petugasA);

        // Buat 1 box pada usedType
        ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $usedType->id,
            'nomor_box' => 'BOX-USED-001',
            'kapasitas_maksimal' => 50,
        ]);

        // Jenis terpakai wajib ditolak saat dihapus
        $this->expectException(ValidationException::class);
        try {
            $versionService->deleteUnusedType($usedType, $petugasA);
        } finally {
            $this->assertDatabaseHas('archive_types', ['id' => $usedType->id]);

            // Nonaktifkan jenis terpakai -> tetap ada di DB, tapi tersembunyi di Menu 08 Kategori Dinamis
            $versionService->deactivateType($usedType, $petugasA);
            $this->assertFalse($usedType->fresh()->is_active);

            $this->actingAs($petugasA)
                ->get(route('elabel.dynamic.categories.index'))
                ->assertOk()
                ->assertDontSee('Jenis Terpakai')
                ->assertSee('Jenis Kosong');

            // Jenis yang belum dipakai dapat dihapus bersih
            $versionService->deleteUnusedType($unusedType, $petugasA);
            $this->assertDatabaseMissing('archive_types', ['id' => $unusedType->id]);
        }
    }
}
