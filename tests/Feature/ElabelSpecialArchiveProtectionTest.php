<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\ElabelSertifikat;
use App\Models\Elabel\ElabelSuratPenyerahan;
use App\Models\Elabel\ElabelSuratPenyerahanBox;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ElabelSpecialArchiveProtectionTest extends TestCase
{
    use DatabaseTransactions;

    protected const PDF_CONTENT = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_sertifikat_routes_are_protected_from_guest_opd_and_kpb(): void
    {
        $sertifikat = ElabelSertifikat::create([
            'no_sertipikat' => 'SHP-001/TEST',
            'nibar' => 'NIBAR-TEST-001',
            'nama_pemilik' => 'Pemerintah Kabupaten Donggala',
            'lokasi' => 'Banawa',
            'pdf_path' => 'elabel/sertifikat/test-sertifikat.pdf',
        ]);
        Storage::disk('local')->put($sertifikat->pdf_path, self::PDF_CONTENT);

        $this->get(route('elabel.sertifikat.index'))->assertRedirect(route('login'));
        $this->get(route('elabel.sertifikat.view-pdf', $sertifikat->id))->assertRedirect(route('login'));
        $this->get(route('elabel.sertifikat-boxes.index'))->assertRedirect(route('login'));

        foreach ([UserRole::OPD, UserRole::KPB] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('elabel.sertifikat.index'))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');

            $this->actingAs($user)
                ->get(route('elabel.sertifikat.view-pdf', $sertifikat->id))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');

            $this->actingAs($user)
                ->get(route('elabel.sertifikat-boxes.index'))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');
        }
    }

    public function test_admin_must_register_sertifikat_via_valid_certified_sipat_nibar(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $this->actingAs($admin)
            ->get(route('elabel.sertifikat.create'))
            ->assertRedirect(route('elabel.sertifikat.index'))
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->get(route('elabel.sertifikat.create', ['nibar' => 'NIBAR-TIDAK-ADA']))
            ->assertRedirect(route('elabel.sertifikat.index'))
            ->assertSessionHas('error');
    }

    public function test_superadmin_and_admin_can_access_sertifikat_catalog_and_private_pdf(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);

        $sertifikat = ElabelSertifikat::create([
            'no_sertipikat' => 'SHP-002/TEST',
            'nibar' => 'NIBAR-TEST-002',
            'nama_pemilik' => 'Pemerintah Kabupaten Donggala',
            'lokasi' => 'Banawa',
            'pdf_path' => 'elabel/sertifikat/private-sertifikat.pdf',
        ]);
        Storage::disk('local')->put($sertifikat->pdf_path, self::PDF_CONTENT);

        $this->assertTrue($sertifikat->hasPdfFile());

        foreach ([$superadmin, $admin] as $user) {
            $this->actingAs($user)
                ->get(route('elabel.sertifikat.index'))
                ->assertOk();

            $this->actingAs($user)
                ->get(route('elabel.sertifikat-boxes.index'))
                ->assertOk();

            $this->actingAs($user)
                ->get(route('elabel.sertifikat.view-pdf', $sertifikat->id))
                ->assertOk();
        }
    }

    public function test_surat_penyerahan_routes_are_protected_from_guest_opd_and_kpb(): void
    {
        $surat = ElabelSuratPenyerahan::create([
            'no_surat' => 'BA-001/TEST',
            'lokasi' => 'Banawa',
            'pdf_path' => 'elabel/surat_penyerahan/test-sp.pdf',
        ]);
        Storage::disk('local')->put($surat->pdf_path, self::PDF_CONTENT);

        $this->get(route('elabel.surat-penyerahan.index'))->assertRedirect(route('login'));
        $this->get(route('elabel.surat-penyerahan.pdf', $surat->id))->assertRedirect(route('login'));
        $this->get(route('elabel.surat-penyerahan-boxes.index'))->assertRedirect(route('login'));

        foreach ([UserRole::OPD, UserRole::KPB] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('elabel.surat-penyerahan.index'))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');

            $this->actingAs($user)
                ->get(route('elabel.surat-penyerahan.pdf', $surat->id))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');

            $this->actingAs($user)
                ->get(route('elabel.surat-penyerahan-boxes.index'))
                ->assertRedirect(route('home'))
                ->assertSessionHas('error');
        }
    }

    public function test_surat_penyerahan_crud_and_location_box_remain_independent_of_dynamic_archive_types(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);

        // Tambah jenis arsip dinamis tidak boleh mengubah alur Surat Penyerahan
        ArchiveType::create([
            'kode' => 'STG',
            'nama' => 'Surat Tugas',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan', 'type' => 'text', 'required' => true],
            ],
            'is_active' => true,
        ]);

        $pdf = UploadedFile::fake()->createWithContent('penyerahan.pdf', self::PDF_CONTENT);

        $storeResponse = $this->actingAs($superadmin)->post(route('elabel.surat-penyerahan.store'), [
            'no_surat' => 'BA-099/2026',
            'jenis_penyerahan' => 'Hibah Tanah',
            'lokasi' => 'Banawa Tengah',
            'dinas' => 'BPKAD',
            'pdf' => $pdf,
        ]);

        $storeResponse->assertRedirect(route('elabel.surat-penyerahan.index'));

        $surat = ElabelSuratPenyerahan::where('no_surat', 'BA-099/2026')->firstOrFail();
        $this->assertNotNull($surat->box_id);
        $this->assertNotNull($surat->pdf_path);
        $this->assertTrue(Storage::disk('local')->exists($surat->pdf_path));

        $box = ElabelSuratPenyerahanBox::find($surat->box_id);
        $this->assertNotNull($box);
        $this->assertSame('Banawa Tengah', $box->lokasi);

        $this->actingAs($superadmin)
            ->get(route('elabel.surat-penyerahan.pdf', $surat->id))
            ->assertOk();
    }
}
