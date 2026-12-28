<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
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

class ArchiveUxSimplificationP3RegistrationTest extends TestCase
{
    use DatabaseTransactions;

    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        Storage::fake('local');
    }

    private function seedContext(): array
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $officer = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD P3B', 'singkatan' => 'P3B']);

        $unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P3B-A',
            'nama' => 'Bidang Aset P3B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-P3B-B',
            'nama' => 'Bidang Lain P3B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        app(ArchiveUnitService::class)->syncMembers($unitA, [$officer->id], $superadmin);

        $typeSvc = app(ArchiveTypeVersionService::class);
        $typeA = $typeSvc->createType($unitA, [
            'kode' => 'STG-P3B',
            'nama' => 'Surat Tugas P3B',
            'schema_fields' => [
                ['name' => 'tujuan', 'label' => 'Tujuan Penugasan', 'type' => 'text', 'required' => true],
                ['name' => 'tanggal_tugas', 'label' => 'Tanggal Tugas', 'type' => 'date', 'required' => true],
            ],
        ], $officer);

        $typeB = $typeSvc->createType($unitA, [
            'kode' => 'SKP-P3B',
            'nama' => 'SK Penghapusan P3B',
            'schema_fields' => [
                ['name' => 'nomor_sk', 'label' => 'Nomor SK', 'type' => 'text', 'required' => true],
                ['name' => 'nilai', 'label' => 'Perkiraan Nilai', 'type' => 'number', 'required' => false],
            ],
        ], $officer);

        $boxA = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeA->id,
            'nomor_box' => 'BOX-P3B-STG-01',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);
        $folderA = ArchiveFolder::create([
            'archive_box_id' => $boxA->id,
            'kode' => 'MAP-01',
            'nama' => 'Map Latihan P3B',
            'active' => true,
        ]);
        $boxB = ArchiveBox::create([
            'unit_id' => $unitA->id,
            'archive_type_id' => $typeB->id,
            'nomor_box' => 'BOX-P3B-SKP-01',
            'kapasitas_maksimal' => 50,
            'active' => true,
        ]);

        return compact('superadmin', 'officer', 'unitA', 'unitB', 'typeA', 'typeB', 'boxA', 'folderA', 'boxB');
    }

    public function test_p3b_create_view_renders_single_form_with_nojs_full_visibility_and_safe_wizard_markup(): void
    {
        $ctx = $this->seedContext();
        $html = $this->actingAs($ctx['officer'])
            ->get(route('elabel.dynamic.register.create'))
            ->assertOk()
            ->getContent();

        $dom = new \DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($dom);

        // Hanya ada satu form registrasi aktif dengan multipart POST dan _archive_unit_id
        $forms = $xpath->query('//form[@id="archiveRegisterForm"]');
        $this->assertSame(1, $forms->length);
        /** @var \DOMElement $form */
        $form = $forms->item(0);
        $this->assertSame('POST', strtoupper($form->getAttribute('method')));
        $this->assertSame('multipart/form-data', $form->getAttribute('enctype'));
        $this->assertTrue($form->hasAttribute('novalidate'));
        $this->assertSame(1, $xpath->query('.//input[@name="_archive_unit_id"][@value="'.$ctx['unitA']->id.'"]', $form)->length);

        // Tidak menambah opd_id atau keterangan
        $this->assertSame(0, $xpath->query('.//*[@name="opd_id" or @name="keterangan"]', $form)->length);

        // Jalur tanpa JS: Tahap 1, Tahap 2, dan tombol submit akhir TIDAK disembunyikan oleh d-none
        $step1 = $xpath->query('.//section[@id="wizardStep1"]', $form)->item(0);
        $step2 = $xpath->query('.//section[@id="wizardStep2"]', $form)->item(0);
        $step3 = $xpath->query('.//section[@id="wizardStep3"]', $form)->item(0);
        $stepper = $xpath->query('.//nav[@id="archiveWizardStepper"]', $form)->item(0);
        $finalActions = $xpath->query('.//div[@id="wizardFinalActions"]', $form)->item(0);

        $this->assertNotNull($step1);
        $this->assertNotNull($step2);
        $this->assertNotNull($step3);
        $this->assertNotNull($stepper);
        $this->assertNotNull($finalActions);
        $this->assertStringNotContainsString('d-none', $step1->getAttribute('class'));
        $this->assertStringNotContainsString('d-none', $step2->getAttribute('class'));
        $this->assertStringNotContainsString('d-none', $finalActions->getAttribute('class'));
        $this->assertStringContainsString('d-none', $step3->getAttribute('class'));
        $this->assertStringContainsString('d-none', $stepper->getAttribute('class'));

        // Hanya ada 1 tombol type="submit" di dalam form (semua tombol navigasi wizard type="button")
        $submitButtons = $xpath->query('.//button[@type="submit"]', $form);
        $this->assertSame(1, $submitButtons->length);
        $this->assertSame('archiveRegisterSubmitBtn', $submitButtons->item(0)->getAttribute('id'));

        // Box & folder tidak disabled di HTML statis
        $this->assertFalse($xpath->query('.//select[@id="archiveBoxSelect"]', $form)->item(0)->hasAttribute('disabled'));
        $this->assertFalse($xpath->query('.//select[@id="archiveFolderSelect"]', $form)->item(0)->hasAttribute('disabled'));

        // P3B.1 R01: Status penyegaran lokasi berada di luar <details id="archiveLocationFilterDetails">
        $this->assertSame(1, $xpath->query('.//*[@id="archiveRefreshStatus"]', $form)->length);
        $this->assertSame(0, $xpath->query('.//details[@id="archiveLocationFilterDetails"]//*[@id="archiveRefreshStatus"]', $form)->length);

        // P3B.1 R02: Tidak mengulang "Unit Aktif:" di judul registrasi saat unit-header-bar sudah tampil
        $this->assertSame(1, $xpath->query('//*[@data-arsip-unit-header="1"]')->length);
        $this->assertStringNotContainsString('Unit Aktif:', $html);

        // P3B.1 R02: Stepper memiliki label pendek mobile & aria-label lengkap
        $this->assertSame('Langkah 1: Identitas Dokumen dan Informasi Khusus', $xpath->query('.//button[@id="wizardStepBtn1"]', $form)->item(0)->getAttribute('aria-label'));
        $this->assertSame('Langkah 2: Penyimpanan dan Akses', $xpath->query('.//button[@id="wizardStepBtn2"]', $form)->item(0)->getAttribute('aria-label'));
        $this->assertSame('Langkah 3: Periksa dan Simpan', $xpath->query('.//button[@id="wizardStepBtn3"]', $form)->item(0)->getAttribute('aria-label'));
        $this->assertStringContainsString('Lokasi &amp; Akses', $html);
    }

    public function test_p3b_server_validation_errors_report_first_failing_step_and_preserve_old_input(): void
    {
        $ctx = $this->seedContext();

        // 1. Kesalahan metadata (Tahap 1) -> data-initial-error-step="1" + ringkasan server + old input tetap
        $resStep1 = $this->actingAs($ctx['officer'])
            ->from(route('elabel.dynamic.register.create'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'medium' => 'fisik',
                'archive_box_id' => $ctx['boxA']->id,
                'nomor_dokumen' => 'P3B-ERR-STEP1',
                'nama_dokumen' => 'Dokumen Gagal Metadata',
                'metadata' => ['tujuan' => ''], // wajib tapi kosong
            ]);

        $resStep1->assertOk()
            ->assertSee('data-initial-error-step="1"', false)
            ->assertSee('id="archiveServerErrorSummary"', false)
            ->assertSee('P3B-ERR-STEP1')
            ->assertSee('pilih ulang berkas tersebut');

        // 2. Kesalahan berkas elektronik (Tahap 2) -> data-initial-error-step="2"
        $resStep2 = $this->actingAs($ctx['officer'])
            ->from(route('elabel.dynamic.register.create'))
            ->followingRedirects()
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeA']->id,
                'medium' => 'elektronik',
                'nomor_dokumen' => 'P3B-ERR-STEP2',
                'nama_dokumen' => 'Dokumen Elektronik Tanpa File',
                'metadata' => ['tujuan' => 'Palu', 'tanggal_tugas' => '2026-12-28'],
            ]);

        $resStep2->assertOk()
            ->assertSee('data-initial-error-step="2"', false)
            ->assertSee('id="archiveServerErrorSummary"', false)
            ->assertSee('P3B-ERR-STEP2');
    }

    public function test_p3b_five_consecutive_registrations_and_sensitive_document_protection(): void
    {
        $ctx = $this->seedContext();

        // Input 5 surat fisik berturut-turut pada unit yang sama
        $regNos = [];
        for ($i = 1; $i <= 5; $i++) {
            $resp = $this->actingAs($ctx['officer'])
                ->post(route('elabel.dynamic.register.store'), [
                    '_archive_unit_id' => $ctx['unitA']->id,
                    'archive_type_id' => $ctx['typeA']->id,
                    'medium' => 'fisik',
                    'archive_box_id' => $ctx['boxA']->id,
                    'folder_id' => $ctx['folderA']->id,
                    'nomor_dokumen' => "ST-REP-00{$i}",
                    'tahun_dokumen' => 2026,
                    'nama_dokumen' => "Surat Tugas Berulang {$i}",
                    'access_level' => 'internal',
                    'metadata' => [
                        'tujuan' => "Lokasi {$i}",
                        'tanggal_tugas' => '2026-12-28',
                    ],
                ]);

            $item = ArchiveItem::where('nomor_dokumen', "ST-REP-00{$i}")->firstOrFail();
            $resp->assertRedirect(route('elabel.dynamic.catalog.show', $item));
            $this->assertSame($ctx['boxA']->id, $item->archive_box_id);
            $this->assertSame($ctx['folderA']->id, $item->folder_id);
            $regNos[] = $item->register_no;
        }
        $this->assertCount(5, array_unique($regNos), 'Semua 5 registrasi harus memiliki nomor register unik');

        // Registrasi dokumen sensitif (rahasia, keduanya): tidak langsung membuka detail tanpa grant
        $sensResp = $this->actingAs($ctx['officer'])
            ->post(route('elabel.dynamic.register.store'), [
                '_archive_unit_id' => $ctx['unitA']->id,
                'archive_type_id' => $ctx['typeB']->id,
                'medium' => 'keduanya',
                'archive_box_id' => $ctx['boxB']->id,
                'nomor_dokumen' => 'SK-SENS-P3B',
                'tahun_dokumen' => 2026,
                'nama_dokumen' => 'SK Penghapusan Rahasia',
                'access_level' => 'rahasia',
                'metadata' => ['nomor_sk' => 'SK-999/2026', 'nilai' => 25000000],
                'file' => UploadedFile::fake()->createWithContent('sk-rahasia.pdf', self::PDF),
            ]);

        $sensItem = ArchiveItem::where('nomor_dokumen', 'SK-SENS-P3B')->firstOrFail();
        $sensResp->assertRedirect(route('elabel.dynamic.catalog.index'))
            ->assertSessionHas('success');
        $this->actingAs($ctx['officer'])
            ->get(route('elabel.dynamic.catalog.show', $sensItem))
            ->assertForbidden();
    }

    public function test_register_modal_uses_existing_unit_validation_upload_and_detail_permissions(): void
    {
        $ctx = $this->seedContext();
        $this->actingAs($ctx['officer']);
        $unitId = $ctx['unitA']->id;
        $url = route('elabel.dynamic.register.create', ['format' => 'modal']);

        $this->get(route('elabel.dynamic.catalog.index'))->assertOk()
            ->assertSee('id="openArchiveRegister"', false)
            ->assertSee('href="'.route('elabel.dynamic.register.create').'"', false)
            ->assertDontSee('id="archiveRegisterForm"', false);
        $form = $this->getJson($url)->assertOk()->assertJsonPath('unit_id', $unitId)
            ->assertHeader('Cache-Control', 'no-store, private')->json('html');
        $this->assertSame(1, substr_count($form, 'id="archiveRegisterForm"'));
        $this->assertStringContainsString('name="_token"', $form);
        $this->assertStringContainsString('data-register-options=', $form);
        $this->assertStringNotContainsString('<script', $form);
        $this->assertStringNotContainsString('<html', $form);

        $data = [
            '_archive_unit_id' => $unitId,
            'archive_type_id' => $ctx['typeB']->id,
            'medium' => 'fisik',
            'archive_box_id' => $ctx['boxB']->id,
            'nomor_dokumen' => 'MODAL-01',
            'nama_dokumen' => 'Dokumen pengujian',
            'tahun_dokumen' => 2026,
            'access_level' => 'internal',
            'metadata' => ['nomor_sk' => '01/2026'],
        ];
        $headers = ['Accept' => 'application/json', 'X-Archive-Unit-Id' => (string) $unitId];
        $this->post($url, array_replace($data, ['_archive_unit_id' => $ctx['unitB']->id]), $headers)
            ->assertConflict();
        $this->post($url, array_replace($data, ['archive_box_id' => $ctx['boxA']->id]), $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('archive_box_id');
        $this->assertDatabaseMissing('archive_items', ['nomor_dokumen' => 'MODAL-01']);

        $result = $this->post($url, $data, $headers)->assertCreated();
        $item = ArchiveItem::where('nomor_dokumen', 'MODAL-01')->sole();
        $result->assertExactJson([
            'unit_id' => $unitId,
            'register_no' => $item->register_no,
            'detail_url' => route('elabel.dynamic.catalog.show', $item),
        ]);

        $result = $this->post($url, array_replace($data, [
            'nomor_dokumen' => 'MODAL-02',
            'medium' => 'keduanya',
            'access_level' => 'rahasia',
            'file' => UploadedFile::fake()->createWithContent('uji.pdf', self::PDF),
        ]), $headers)->assertCreated();
        $secret = ArchiveItem::where('nomor_dokumen', 'MODAL-02')->sole();
        $result->assertExactJson([
            'unit_id' => $unitId,
            'register_no' => $secret->register_no,
            'detail_url' => null,
        ]);
        $this->get(route('elabel.dynamic.catalog.show', $secret))->assertForbidden();
    }
}
