<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveDossierService;
use App\Services\Elabel\Dynamic\ArchiveDossierTemplateService;
use App\Services\Elabel\Dynamic\ArchiveRegistrationService;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Database\Seeders\ArchiveBmdSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

class ArchiveBmdSeederTest extends TestCase
{
    use DatabaseTransactions;

    private ArchiveUnit $unit;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'archives.enabled' => true,
            'archives.pilot_unit_ids' => [1],
            'archives.features.dossier' => true,
            'archives.features.dossier_template' => true,
        ]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $this->unit = ArchiveUnit::forceCreate([
            'id' => 1, 'opd_id' => $opd->id, 'kode' => 'BPKAD-BIDANG-ASET',
            'nama' => 'Bidang Aset', 'active' => true, 'activated_at' => now()->utc(),
        ]);
        $this->actor = User::factory()->create(['role' => UserRole::SUPERADMIN]);
    }

    public function test_cli_defaults_to_preview_and_requires_explicit_apply(): void
    {
        $actor = getenv('ARSIP_BMD_ACTOR_ID');
        $apply = getenv('ARSIP_BMD_APPLY');
        try {
            putenv('ARSIP_BMD_ACTOR_ID='.$this->actor->id);
            putenv('ARSIP_BMD_APPLY');
            $args = ['--class' => ArchiveBmdSeeder::class, '--force' => true];
            $this->artisan('db:seed', $args)->expectsOutputToContain('Pratinjau')->assertSuccessful();
            $this->assertDatabaseCount('archive_types', 0);
            $this->assertDatabaseCount('archive_dossier_templates', 0);
            $this->assertDatabaseCount('archive_events', 0);

            putenv('ARSIP_BMD_APPLY=1');
            $this->artisan('db:seed', $args)->expectsOutputToContain('Tambah 47, lewati 0')->assertSuccessful();
            $this->artisan('db:seed', $args)->expectsOutputToContain('Tambah 0, lewati 47')->assertSuccessful();
        } finally {
            putenv($actor === false ? 'ARSIP_BMD_ACTOR_ID' : 'ARSIP_BMD_ACTOR_ID='.$actor);
            putenv($apply === false ? 'ARSIP_BMD_APPLY' : 'ARSIP_BMD_APPLY='.$apply);
        }

        $this->assertDatabaseCount('archive_types', 25);
        $this->assertDatabaseCount('archive_type_versions', 25);
        $this->assertDatabaseCount('archive_dossier_templates', 22);
        $this->assertDatabaseCount('archive_events', 47);
        $this->assertSame(47, ArchiveEvent::where('actor_id', $this->actor->id)->where('unit_id', 1)->count());
        foreach (['archive_items', 'archive_boxes', 'archive_dossiers', 'archive_retention_rules', 'archive_unit_users'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_form_versions_and_construction_checklist_are_usable(): void
    {
        (new ArchiveBmdSeeder)->install($this->actor->id, true);
        $types = ArchiveType::with('latestVersion')->get()->keyBy('kode');
        foreach ($types as $type) {
            $this->assertSame(1, (int) $type->latestVersion->version);
            $this->assertSame($type->schema_fields, $type->latestVersion->schema_fields);
            $this->assertSame([], array_intersect(['nomor_dokumen', 'nama_dokumen', 'tahun_dokumen'], array_column($type->schema_fields, 'name')));
        }
        $fields = $types['BMD-RKBMD']->schema_fields;
        $this->assertSame(['Pengadaan', 'Pemeliharaan', 'Pemanfaatan', 'Pemindahtanganan', 'Penghapusan'],
            collect($fields)->firstWhere('name', 'jenis_rkbmd')['options']);
        $data = app(ArchiveRegistrationService::class)->validateMetadataAgainstSchema(['jenis_rkbmd' => 'Pemanfaatan'], $fields);
        $this->assertSame('Pemanfaatan', $data['jenis_rkbmd']);

        $plain = ArchiveDossierTemplate::where('kode', 'TMP-BMD-APBD')->firstOrFail();
        $construction = ArchiveDossierTemplate::where('kode', 'TMP-BMD-KONSTRUKSI')->firstOrFail();
        $this->assertCount(3, $plain->items->where('required', true));
        $this->assertSame(['Salinan serah terima pertama pekerjaan (PHO)', 'Gambar terlaksana (as-built drawing)'],
            $construction->items->pluck('expected_label')->diff($plain->items->pluck('expected_label'))->values()->all());
        $dossier = app(ArchiveDossierService::class)->create($this->unit, [
            'nama' => 'Pengadaan gedung', 'tahun' => 2026, 'creation_mode' => 'template',
            'template_id' => $construction->id, 'template_lock_version' => $construction->lock_version,
        ], $this->actor);
        $this->assertSame([true, true, true, true, true, false], $dossier->entries->sortBy('sort_order')->pluck('required')->all());
        $this->assertTrue($dossier->entries->every(fn ($entry) => $entry->archive_item_id === null));
    }

    public function test_rerun_preserves_edits_inactive_records_and_published_versions(): void
    {
        $seeder = new ArchiveBmdSeeder;
        $seeder->install($this->actor->id, true);
        $type = ArchiveType::where('kode', 'BMD-BAST')->firstOrFail();
        $type->update(['nama' => 'BAST lokal', 'is_active' => false]);
        app(ArchiveTypeVersionService::class)->publishVersion($type, [['name' => 'lokal', 'label' => 'Lokal']], $this->actor);
        $template = ArchiveDossierTemplate::where('kode', 'TMP-BMD-REKON')->firstOrFail();
        $template->update(['nama' => 'Rekon lokal', 'active' => false, 'lock_version' => 3]);
        $template->items->first()->update(['expected_label' => 'Bukti lokal']);
        $events = ArchiveEvent::count();

        $rows = $seeder->install($this->actor->id, true);
        $this->assertNotContains('Tambah', array_column($rows, 2));
        $this->assertSame($events, ArchiveEvent::count());
        $this->assertSame('lokal', $type->fresh()->schema_fields[0]['name']);
        $this->assertFalse($type->fresh()->is_active);
        $this->assertSame('Rekon lokal', $template->fresh()->nama);
        $this->assertFalse($template->fresh()->active);
        $this->assertSame(3, $template->fresh()->lock_version);
        $this->assertSame('Bukti lokal', $template->fresh()->items->first()->expected_label);
    }

    public function test_skips_existing_names_local_codes_and_global_code_conflicts(): void
    {
        $other = ArchiveUnit::create(['opd_id' => $this->unit->opd_id, 'kode' => 'LAIN', 'nama' => 'Unit lain']);
        $foreign = ArchiveType::create(['unit_id' => $other->id, 'kode' => 'BMD-PBG', 'nama' => 'Nama privat']);
        $before = $foreign->fresh()->getRawOriginal();
        ArchiveType::create(['unit_id' => 1, 'kode' => 'BAST', 'nama' => 'Nama lokal']);
        ArchiveType::create(['unit_id' => 1, 'kode' => 'LOKAL', 'nama' => 'sk  penghapusan BMD']);
        $manual = app(ArchiveDossierTemplateService::class)->create($this->unit, [
            'nama' => 'Rekonsiliasi BMD', 'items' => [['expected_label' => 'Khusus']],
        ], $this->actor);

        $rows = (new ArchiveBmdSeeder)->install($this->actor->id, true);
        $this->assertCount(4, array_filter($rows, fn ($row) => $row[2] !== 'Tambah'));
        $this->assertSame($before, $foreign->fresh()->getRawOriginal());
        $this->assertDatabaseMissing('archive_types', ['kode' => 'BMD-BAST']);
        $this->assertDatabaseMissing('archive_types', ['kode' => 'BMD-SK-HAPUS']);
        $this->assertDatabaseMissing('archive_dossier_templates', ['kode' => 'TMP-BMD-REKON']);
        $this->assertSame('Khusus', $manual->fresh()->items->first()->expected_label);
        $this->assertDatabaseMissing('archive_events', ['unit_id' => $other->id]);
    }

    public function test_assigned_officer_can_use_the_catalog_through_existing_pages(): void
    {
        $officer = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        app(ArchiveUnitService::class)->syncMembers($this->unit, [$officer->id], $this->actor);
        (new ArchiveBmdSeeder)->install($officer->id, true);

        $this->actingAs($officer)->get(route('elabel.dynamic.forms.index'))
            ->assertOk()->assertSee('Rencana Kebutuhan Barang Milik Daerah (RKBMD)');
        $this->get(route('elabel.dynamic.dossier-templates.index', ['q' => 'Rekonsiliasi']))
            ->assertOk()->assertSee('Rekonsiliasi BMD');
        $this->assertDatabaseHas('archive_dossier_templates', ['kode' => 'TMP-BMD-REKON', 'created_by' => $officer->id]);
        $this->assertDatabaseHas('archive_type_versions', ['published_by' => $officer->id]);
    }

    public function test_officer_without_assignment_is_refused(): void
    {
        $officer = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $this->expectException(AuthorizationException::class);
        (new ArchiveBmdSeeder)->install($officer->id, true);
    }

    public function test_wrong_unit_code_is_refused_even_for_superadmin(): void
    {
        $this->unit->update(['kode' => 'UNIT-LAIN']);
        $this->expectExceptionMessage('Unit 1 Bidang Aset');
        (new ArchiveBmdSeeder)->install($this->actor->id, true);
    }

    public function test_disabled_template_feature_is_refused(): void
    {
        config(['archives.features.dossier_template' => false]);
        $this->expectExceptionMessage('fitur templat belum siap');
        (new ArchiveBmdSeeder)->install($this->actor->id, true);
    }

    public function test_template_failure_rolls_back_types_versions_and_audit_events(): void
    {
        $this->mock(ArchiveDossierTemplateService::class)->shouldReceive('create')->once()->andThrow(new RuntimeException('Simulasi gagal'));
        try {
            (new ArchiveBmdSeeder)->install($this->actor->id, true);
            $this->fail('Kegagalan templat harus membatalkan seluruh paket.');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulasi gagal', $error->getMessage());
        }
        foreach (['archive_types', 'archive_type_versions', 'archive_events', 'archive_dossier_templates'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
