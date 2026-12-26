<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveLoanConcurrencyTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF = "%PDF-1.4\nLOAN TEST\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    public function test_double_approval_double_return_last_box_slot_and_loan_history_preservation(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'LN-A5',
            'nama' => 'Surat Pinjam',
            'schema_fields' => [],
        ], $petugasA);

        // Box berkapasitas tepat 1 slot untuk uji rebutan slot terakhir
        $box = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-SLOT-1',
            'kapasitas_maksimal' => 1,
            'active' => true,
        ]);

        $unitHeader = ['X-Archive-Unit-Id' => (string) $unitA->id];

        // Registrasi dokumen pertama mengisi slot terakhir (1/1)
        $res1 = $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'fisik',
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'SLOT-001',
            'nama_dokumen' => 'Dokumen Slot Pertama',
        ])->assertCreated();

        // Registrasi dokumen kedua pada box penuh ditolak (tepat 1 yang mendapat slot terakhir)
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'fisik',
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'SLOT-002',
            'nama_dokumen' => 'Dokumen Slot Kedua Gagal',
        ])->assertStatus(422);

        $item = ArchiveItem::findOrFail((int) $res1->json('data.id'));

        // Dokumen elektronik tidak boleh dipinjam secara fisik
        $elecRes = $this->actingAs($petugasA)->post(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'elektronik',
            'nomor_dokumen' => 'ELEC-LN-1',
            'nama_dokumen' => 'Dokumen Digital',
            'file' => UploadedFile::fake()->createWithContent('elec.pdf', self::PDF),
        ], ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitA->id])->assertCreated();

        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $elecRes->json('data.id'),
            'jenis_layanan' => 'pinjam_fisik',
            'keperluan' => 'Coba pinjam fisik dokumen elektronik',
        ])->assertStatus(422);

        // Buat 2 permohonan pinjam fisik bersamaan pada dokumen fisik yang sama
        $loan1 = ArchiveLoan::findOrFail((int) $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'due_on' => now('Asia/Makassar')->subDay()->toDateString(),
            'keperluan' => 'Pemohon Pertama',
        ])->assertCreated()->json('data.id'));

        $loan2 = ArchiveLoan::findOrFail((int) $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'due_on' => now('Asia/Makassar')->addDays(3)->toDateString(),
            'keperluan' => 'Pemohon Kedua',
        ])->assertCreated()->json('data.id'));

        // Persetujuan pertama berhasil, slot box tetap terjaga, dan status overdue terdeteksi
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.approve', $loan1))->assertOk();
        $this->assertSame('Dipinjam', $item->fresh()->status);
        $this->assertSame($box->id, $item->fresh()->archive_box_id);
        $this->assertTrue($loan1->fresh()->isOverdue());

        // Persetujuan kedua pada dokumen yang sama WAJIB 409 Conflict
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.approve', $loan2))->assertStatus(409);

        // Pengembalian pertama berhasil
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.returned', $loan1), [
            'return_condition' => 'baik',
        ])->assertOk();
        $this->assertSame('returned', $loan1->fresh()->status_persetujuan);
        $this->assertSame('Tersedia', $item->fresh()->status);
        $this->assertFalse($loan1->fresh()->isOverdue());

        // Pengembalian kedua pada pinjaman yang sama WAJIB 409 Conflict
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.returned', $loan1), [
            'return_condition' => 'baik',
        ])->assertStatus(409);

        // Aksi DELETE lama tidak boleh menghapus riwayat pinjaman
        $this->actingAs($superadmin)
            ->delete(route('elabel.dynamic.loans.destroy', $loan1->id))
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertDatabaseHas('archive_loans', ['id' => $loan1->id]);
    }

    public function test_decision_validates_admin_note_saves_note_and_handles_web_conflict_gracefully(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Note', 'singkatan' => 'BNT']);
        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-NT', 'nama' => 'Bidang Note', 'active' => true, 'activated_at' => now()->utc()]);
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$petugasA->id], $superadmin);

        $type = app(ArchiveTypeVersionService::class)->createType($unitA, [
            'kode' => 'LN-NT',
            'nama' => 'Surat Catatan',
            'schema_fields' => [],
        ], $petugasA);
        $box = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $type->id,
            'nomor_box' => 'BOX-NT-1',
            'kapasitas_maksimal' => 10,
            'active' => true,
        ]);

        $unitHeader = ['X-Archive-Unit-Id' => (string) $unitA->id];
        $item = ArchiveItem::findOrFail((int) $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.register.store'), [
            'archive_type_id' => $type->id,
            'medium' => 'fisik',
            'archive_box_id' => $box->id,
            'nomor_dokumen' => 'NT-001',
            'nama_dokumen' => 'Dokumen Catatan Keputusan',
        ])->assertCreated()->json('data.id'));

        $loan = ArchiveLoan::findOrFail((int) $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.store'), [
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'pinjam_fisik',
            'keperluan' => 'Pemeriksaan fisik berkala',
        ])->assertCreated()->json('data.id'));

        // Catatan admin > 1000 karakter ditolak (422)
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.approve', $loan), [
            'catatan_admin' => str_repeat('A', 1001),
        ])->assertStatus(422);

        // Persetujuan sah menyimpan catatan_admin
        $this->actingAs($petugasA)->withHeaders($unitHeader)->post(route('elabel.dynamic.services.approve', $loan), [
            '_archive_unit_id' => $unitA->id,
            'catatan_admin' => 'Disetujui untuk audit internal',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('approved', $loan->fresh()->status_persetujuan);
        $this->assertSame('Disetujui untuk audit internal', $loan->fresh()->catatan_admin);

        // Percobaan keputusan kedua via web form tidak crash 500, melainkan redirect dengan pesan error + instruksi muat ulang
        $this->actingAs($petugasA)->withHeaders($unitHeader)->post(route('elabel.dynamic.services.reject', $loan), [
            '_archive_unit_id' => $unitA->id,
            'catatan_admin' => 'Tolak terlambat',
        ])->assertRedirect()->assertSessionHas('error');

        // Setelah penugasan dicabut, keputusan ditolak (403 pada API & redirect pada web)
        app(ArchiveUnitService::class)->syncMembers($unitA, [], $superadmin);
        $this->actingAs($petugasA)->withHeaders($unitHeader)->postJson(route('elabel.dynamic.services.approve', $loan), [
            '_archive_unit_id' => $unitA->id,
        ])->assertForbidden();
    }
}
