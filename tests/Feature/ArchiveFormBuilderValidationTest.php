<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveFormBuilderValidationTest extends TestCase
{
    use DatabaseTransactions;

    private User $superadmin;

    private User $petugasA;

    private User $petugasB;

    private ArchiveUnit $unitA;

    private ArchiveUnit $unitB;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('archives.enabled', true);

        $this->superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $this->petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $this->petugasB = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);

        $opd = Opd::create(['nama' => 'BPKAD Form Builder Test', 'singkatan' => 'BFBT']);
        $this->unitA = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'FB-UNIT-A',
            'nama' => 'Unit FB A',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        $this->unitB = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'FB-UNIT-B',
            'nama' => 'Unit FB B',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);

        config()->set('archives.pilot_unit_ids', [$this->unitA->id, $this->unitB->id]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($this->unitA, [$this->petugasA->id], $this->superadmin);
        $unitService->syncMembers($this->unitB, [$this->petugasB->id], $this->superadmin);
    }

    public function test_kode_normalization_and_uniqueness_across_legacy_same_unit_and_other_unit(): void
    {
        // 1. Bentrok dengan kode arsip dinamis lama (unit_id = NULL)
        ArchiveType::create([
            'kode' => 'LEGACY-FB',
            'nama' => 'Arsip Lama',
            'is_active' => true,
        ]);

        $createUrl = route('elabel.dynamic.forms.types.store');
        $indexUrl = route('elabel.dynamic.forms.index');

        $this->actingAs($this->petugasA)
            ->postJson($createUrl, [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => ' legacy-fb ',
                'nama' => 'Bentrok Lama',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kode');

        $this->assertSame(1, ArchiveType::where('kode', 'LEGACY-FB')->count());

        // 2. Normalisasi spasi & huruf kecil -> tersimpan uppercase
        $this->actingAs($this->petugasA)
            ->postJson($createUrl, [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => ' ab-test ',
                'nama' => 'Jenis Normalized',
            ])
            ->assertCreated();

        $this->assertSame(1, ArchiveType::where('kode', 'AB-TEST')->where('unit_id', $this->unitA->id)->count());

        // 3. Bentrok pada unit yang sama
        $this->actingAs($this->petugasA)
            ->postJson($createUrl, [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => ' ab-test ',
                'nama' => 'Bentrok Unit Sama',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kode');

        // 4. Bentrok dengan unit lain (unique global)
        $this->actingAs($this->petugasB)
            ->from($indexUrl)
            ->post($createUrl, [
                '_archive_unit_id' => $this->unitB->id,
                'kode' => 'ab-test',
                'nama' => 'Bentrok Unit Lain',
            ])
            ->assertRedirect($indexUrl)
            ->assertSessionHasErrors('kode');

        $this->assertSame(1, ArchiveType::where('kode', 'AB-TEST')->count());
    }

    public function test_array_kode_input_returns_422_without_500(): void
    {
        $createUrl = route('elabel.dynamic.forms.types.store');
        $indexUrl = route('elabel.dynamic.forms.index');

        $this->actingAs($this->petugasA)
            ->postJson($createUrl, [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => ['AB'],
                'nama' => 'Kode Array',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('kode');

        $this->actingAs($this->petugasA)
            ->from($indexUrl)
            ->post($createUrl, [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => ['AB'],
                'nama' => 'Kode Array Web',
            ])
            ->assertRedirect($indexUrl)
            ->assertSessionHasErrors('kode');
    }

    public function test_concurrent_duplicate_kode_insert_returns_same_validation_error_for_json_and_web(): void
    {
        $createUrl = route('elabel.dynamic.forms.types.store');
        $indexUrl = route('elabel.dynamic.forms.index');

        // Simulasikan bentrok insert tepat setelah validasi Rule::unique lolos
        $injected = false;
        ArchiveType::creating(static function (ArchiveType $row) use (&$injected): void {
            if (! $injected && in_array($row->kode, ['RACE-JSON', 'RACE-WEB'], true)) {
                $injected = true;
                \Illuminate\Support\Facades\DB::table('archive_types')->insert([
                    'kode' => $row->kode,
                    'nama' => 'Simulated Concurrent Insert',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        try {
            $jsonRes = $this->actingAs($this->petugasA)
                ->postJson($createUrl, [
                    '_archive_unit_id' => $this->unitA->id,
                    'kode' => 'race-json',
                    'nama' => 'Race JSON',
                ]);

            $jsonRes->assertStatus(422)
                ->assertJsonValidationErrors('kode');

            $expectedJsonMessage = 'Kode jenis "RACE-JSON" sudah digunakan (termasuk oleh arsip lama atau unit lain). Silakan gunakan kode unik lain, misalnya SK-HAPUS.';
            $this->assertSame($expectedJsonMessage, $jsonRes->json('errors.kode.0'));

            $injected = false;

            $webRes = $this->actingAs($this->petugasA)
                ->from($indexUrl)
                ->post($createUrl, [
                    '_archive_unit_id' => $this->unitA->id,
                    'kode' => 'race-web',
                    'nama' => 'Race Web',
                ]);

            $webRes->assertRedirect($indexUrl)
                ->assertSessionHasErrors([
                    'kode' => 'Kode jenis "RACE-WEB" sudah digunakan (termasuk oleh arsip lama atau unit lain). Silakan gunakan kode unik lain, misalnya SK-HAPUS.',
                ]);
        } finally {
            ArchiveType::flushEventListeners();
        }
    }

    public function test_non_kode_unique_constraint_exception_is_not_masked_as_kode_error(): void
    {
        $mock = $this->mock(ArchiveTypeVersionService::class);
        $mock->shouldReceive('createType')
            ->once()
            ->andThrow(new UniqueConstraintViolationException(
                'mysql',
                'insert into archive_type_versions ...',
                [],
                new \PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry for key \'archive_type_versions_type_version_unique\'')
            ));

        $response = $this->actingAs($this->petugasA)
            ->postJson(route('elabel.dynamic.forms.types.store'), [
                '_archive_unit_id' => $this->unitA->id,
                'kode' => 'OTHER-UNIQUE',
                'nama' => 'Constraint Lain',
            ]);

        $response->assertStatus(500);
    }

    public function test_create_type_validation_failure_retains_multiple_metadata_rows_options_zero_order_required_next_index_and_row_errors(): void
    {
        ArchiveType::create([
            'kode' => 'LEGACY-RET',
            'nama' => 'Lama Retensi',
            'is_active' => true,
        ]);

        $createUrl = route('elabel.dynamic.forms.types.store');
        $indexUrl = route('elabel.dynamic.forms.index');

        $payload = [
            '_archive_unit_id' => $this->unitA->id,
            '_form_context' => 'create_type',
            'kode' => ' legacy-ret ',
            'nama' => 'NamaUjiZ',
            'schema_fields' => [
                [
                    'name' => 'opsiuji',
                    'label' => 'OpsiUjiZ',
                    'type' => 'select',
                    'options' => '0, 1',
                ],
                [
                    'name' => 'nol_saja',
                    'label' => 'NolSajaZ',
                    'type' => 'select',
                    'options' => '0',
                    'required' => '1',
                ],
                [
                    'name' => 'tgluji',
                    'label' => '', // Sengaja kosong untuk menguji error per baris
                    'type' => 'date',
                    'required' => '1',
                ],
            ],
        ];

        $this->actingAs($this->petugasA)
            ->from($indexUrl)
            ->post($createUrl, $payload)
            ->assertRedirect($indexUrl)
            ->assertSessionHasErrors(['kode', 'schema_fields.2.label']);

        $html = $this->actingAs($this->petugasA)
            ->get($indexUrl)
            ->assertOk()
            ->assertSee('sudah digunakan')
            ->assertSee('NamaUjiZ')
            ->assertSee('Label tampilan wajib diisi.')
            ->getContent();

        // Pastikan seluruh 3 baris dipertahankan dengan urutan, opsi "0", status wajib, dan data-next-index="3"
        $this->assertStringContainsString('data-next-index="3"', $html);
        $this->assertStringContainsString('name="schema_fields[0][name]" value="opsiuji"', $html);
        $this->assertStringContainsString('name="schema_fields[0][label]" value="OpsiUjiZ"', $html);
        $this->assertStringContainsString('name="schema_fields[0][options]" value="0, 1"', $html);
        $this->assertStringContainsString('name="schema_fields[1][name]" value="nol_saja"', $html);
        $this->assertStringContainsString('name="schema_fields[1][options]" value="0"', $html);
        $this->assertStringContainsString('name="schema_fields[2][name]" value="tgluji"', $html);

        // Pastikan urutan baris tidak tertukar
        $pos0 = strpos($html, 'value="OpsiUjiZ"');
        $pos1 = strpos($html, 'value="NolSajaZ"');
        $pos2 = strpos($html, 'value="tgluji"');
        $this->assertNotFalse($pos0);
        $this->assertNotFalse($pos1);
        $this->assertNotFalse($pos2);
        $this->assertLessThan($pos1, $pos0);
        $this->assertLessThan($pos2, $pos1);

        // Pastikan baris 0 tetap TIDAK tercentang wajib, sedangkan baris 1 tercentang wajib
        $this->assertMatchesRegularExpression('/name="schema_fields\[0\]\[required\]"\s+value="1"(?!\s+checked)/', $html);
        $this->assertMatchesRegularExpression('/name="schema_fields\[1\]\[required\]"\s+value="1"\s+checked/', $html);
    }

    public function test_publish_version_old_input_does_not_bleed_into_create_type_form(): void
    {
        $type = app(ArchiveTypeVersionService::class)->createType($this->unitA, [
            'kode' => 'ISO-PUB',
            'nama' => 'Jenis Isolasi Form',
            'schema_fields' => [
                ['name' => 'kolom_awal', 'label' => 'Kolom Awal', 'type' => 'text', 'required' => true],
            ],
        ], $this->petugasA);

        $indexUrl = route('elabel.dynamic.forms.index');
        $publishUrl = route('elabel.dynamic.types.versions.store', $type);

        // Kirim publikasi versi yang gagal validasi (label kosong pada baris 0)
        $this->actingAs($this->petugasA)
            ->from($indexUrl)
            ->post($publishUrl, [
                '_archive_unit_id' => $this->unitA->id,
                '_form_context' => 'publish_version_' . $type->id,
                'schema_fields' => [
                    [
                        'name' => 'kolom_publish_gagal',
                        'label' => '',
                        'type' => 'select',
                        'options' => '0',
                    ],
                ],
            ])
            ->assertRedirect($indexUrl)
            ->assertSessionHasErrors('schema_fields.0.label');

        $html = $this->actingAs($this->petugasA)
            ->get($indexUrl)
            ->assertOk()
            ->getContent();

        // Form publikasi versi milik $type otomatis terbuka dan mempertahankan input gagalnya
        $this->assertStringContainsString('class="collapse show" id="publishVersion-' . $type->id . '"', $html);
        $this->assertStringContainsString('value="kolom_publish_gagal"', $html);

        // Pisahkan bagian HTML form create vs publish untuk memastikan tidak tercampur
        $publishPos = strpos($html, 'id="publishVersion-' . $type->id . '"');
        $this->assertNotFalse($publishPos);
        $createSection = substr($html, 0, $publishPos);

        $this->assertStringNotContainsString('kolom_publish_gagal', $createSection);
        $this->assertStringContainsString('data-next-index="1"', $createSection);
    }

    public function test_form_builder_guide_modal_permanent_info_and_responsive_layout_markup(): void
    {
        $html = $this->actingAs($this->petugasA)
            ->get(route('elabel.dynamic.forms.index'))
            ->assertOk()
            ->getContent();

        // Tombol & modal panduan responsif (desktop & mobile)
        $this->assertStringContainsString('data-bs-toggle="modal" data-bs-target="#formBuilderGuideModal"', $html);
        $this->assertStringContainsString('id="formBuilderGuideModal"', $html);
        $this->assertStringContainsString('modal-dialog modal-lg modal-dialog-scrollable', $html);
        $this->assertStringContainsString('Panduan Pengisian Formulir Jenis Arsip', $html);
        $this->assertStringContainsString('SK Penghapusan BMD', $html);

        // Kotak info permanen 8 kolom standar tidak memakai kelas .alert agar tidak hilang otomatis
        $this->assertStringContainsString('8 kolom standar sudah otomatis ada secara default', $html);
        $this->assertStringNotContainsString('alert alert-info', $html);

        // Struktur responsif desktop/mobile (col-12 + breakpoint + table-responsive)
        $this->assertStringContainsString('col-12 col-xl-5', $html);
        $this->assertStringContainsString('col-12 col-xl-7', $html);
        $this->assertStringContainsString('table-responsive', $html);
        $this->assertStringContainsString('Daftar Jenis Arsip Unit Ini', $html);
    }
}
