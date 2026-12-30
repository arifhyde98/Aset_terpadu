<?php

namespace Tests\Feature\Phase1bB2;

use App\Services\ActivityLogService;
use App\Services\Phase1bB2\ActivityAdminJournalService;
use App\Services\Phase1bB2\ActivityProjectionSearchService;
use App\Services\Phase1bB2\ActivityProjectionService;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class B2CompatibilityAndRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        $this->ensureMinimalSourceSchema();
    }

    private function ensureMinimalSourceSchema(): void
    {
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password')->default('hashed');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('activities')) {
            Schema::create('activities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedTinyInteger('module_id')->default(1);
                $table->string('module_key', 32)->default('erandis');
                $table->string('type')->default('info');
                $table->text('description')->nullable();
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('action', 50);
                $table->string('entity', 50);
                $table->integer('entity_id')->nullable();
                $table->text('old_data')->nullable();
                $table->text('new_data')->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }
        if (!Schema::hasTable('elabel_activity_logs')) {
            Schema::create('elabel_activity_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 40);
                $table->string('module', 80)->default('bpkb');
                $table->string('description', 255);
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }
    }

    public function test_idempotent_install_partial_schema_detection_and_midstep_recovery(): void
    {
        // 1. Awal bersih -> absent
        $this->assertSame('absent', B2CandidateSchemaManager::inspectStructure()['status']);

        // 2. Simulasi kegagalan di tengah instalasi (berhenti sebelum 'retention')
        $failed = false;
        try {
            B2CandidateSchemaManager::install(['projections', 'journals', 'retention'], static function (string $step): void {
                if ($step === 'retention') {
                    throw new RuntimeException('Simulasi gangguan tengah instalasi');
                }
            });
        } catch (RuntimeException) {
            $failed = true;
        }
        $this->assertTrue($failed);

        $partial = B2CandidateSchemaManager::inspectStructure();
        $this->assertSame('partial', $partial['status']);
        $this->assertTrue($partial['tables']['activity_event_projections']['exists']);
        $this->assertTrue($partial['tables']['activity_admin_journals']['exists']);
        $this->assertFalse($partial['tables']['activity_retention_policies']['exists']);

        // Isi data bukti sebelum melanjutkan instalasi ulang
        $journal = app(ActivityAdminJournalService::class)->append([
            'event_type' => 'install.interrupted',
            'summary' => 'Bukti jurnal harus tetap utuh saat reinstall',
        ]);
        $proj = app(ActivityProjectionService::class)->projectRecord('activities', (object) [
            'id' => 1, 'module_key' => 'erandis', 'module_id' => 1, 'type' => 'info', 'description' => 'Data sebelum reinstall',
        ], ['actor_id' => 1, 'actor_name' => 'Operator Uji', 'actor_type' => 'user']);

        // 3. Reinstall penuh bersifat idempotent dan tidak menghapus data bukti
        B2CandidateSchemaManager::install(['projections', 'journals', 'retention']);
        B2CandidateSchemaManager::install(['projections', 'journals', 'retention']);

        $complete = B2CandidateSchemaManager::inspectStructure();
        $this->assertSame('complete', $complete['status']);
        $this->assertEmpty($complete['missing_triggers']);
        $this->assertSame($journal->entry_hash, DB::table('activity_admin_journals')->where('id', $journal->id)->value('entry_hash'));
        $this->assertSame($proj->event_uuid, DB::table('activity_event_projections')->where('id', $proj->id)->value('event_uuid'));
    }

    public function test_disable_first_operational_recovery_preserves_journal_and_identity(): void
    {
        B2CandidateSchemaManager::install(['projections', 'journals', 'retention']);

        DB::table('activities')->insert([
            'id' => 10,
            'user_id' => null,
            'module_key' => 'sipat',
            'module_id' => 2,
            'type' => 'create',
            'description' => 'Catatan untuk uji disable-first',
            'created_at' => '2026-12-20 10:00:00',
            'updated_at' => '2026-12-20 10:00:00',
        ]);

        app(ActivityProjectionService::class)->projectRecord('activities', (object) [
            'id' => 10, 'module_key' => 'sipat', 'module_id' => 2, 'type' => 'create',
            'description' => 'Catatan untuk uji disable-first', 'created_at' => '2026-12-20 10:00:00',
        ], ['actor_id' => 77, 'actor_name' => 'Pejabat Historis', 'actor_type' => 'user']);

        app(ActivityAdminJournalService::class)->append([
            'event_type' => 'b2.activated_test',
            'summary' => 'Jurnal tetap utuh setelah B2 dinonaktifkan',
        ]);

        // Matikan fitur B2 (pemulihan operasional disable-first, tanpa DROP TABLE!)
        config()->set('activity_b2.enabled', false);
        $b1 = app(ActivityLogService::class);
        $b1->resetSchemaCache();
        $res = app(ActivityProjectionSearchService::class)->search('sipat', 'disable-first');

        $this->assertArrayNotHasKey('engine', $res);
        $this->assertSame(1, $res['counts']['sipat']);
        $this->assertSame('Pejabat Historis', DB::table('activity_event_projections')->where('source_id', 10)->value('actor_name'));
        $this->assertSame(1, DB::table('activity_admin_journals')->count());
    }

    public function test_director_missing_source_unique_index_is_partial(): void
    {
        B2CandidateSchemaManager::install(['projections', 'journals', 'retention']);
        $this->assertSame('complete', B2CandidateSchemaManager::inspectStructure()['status']);
        Schema::table('activity_event_projections', function (Blueprint $table) {
            $table->dropUnique('uq_aep_source');
        });
        $this->assertSame('partial', B2CandidateSchemaManager::inspectStructure()['status']);
    }

    public function test_missing_unique_index_recovers_safely_and_aborts_when_duplicates_exist(): void
    {
        B2CandidateSchemaManager::install(['projections', 'journals', 'retention']);

        $journal = app(ActivityAdminJournalService::class)->append([
            'event_type' => 'schema.repair_guard_test',
            'summary' => 'Jurnal tidak boleh hilang saat perbaikan indeks',
        ]);
        $proj = app(ActivityProjectionService::class)->projectRecord('activities', (object) [
            'id' => 55, 'module_key' => 'sipat', 'module_id' => 2, 'type' => 'create', 'description' => 'Data identitas terjaga',
        ], ['actor_id' => 5, 'actor_name' => 'Pejabat Uji', 'actor_type' => 'user']);

        // Skenario A: indeks unik dilepas, TIDAK ada duplikat -> reinstall memulihkan ke 'complete'
        Schema::table('activity_event_projections', function (Blueprint $table) {
            $table->dropUnique('uq_aep_source');
        });
        $partial = B2CandidateSchemaManager::inspectStructure();
        $this->assertSame('partial', $partial['status']);
        $this->assertContains('uq_aep_source', $partial['tables']['activity_event_projections']['missing_indexes']);

        B2CandidateSchemaManager::install(['projections']);
        $this->assertSame('complete', B2CandidateSchemaManager::inspectStructure()['status']);
        $this->assertSame($proj->event_uuid, DB::table('activity_event_projections')->where('id', $proj->id)->value('event_uuid'));
        $this->assertSame($journal->entry_hash, DB::table('activity_admin_journals')->where('id', $journal->id)->value('entry_hash'));

        // Skenario B: indeks unik dilepas, ADA duplikat -> reinstall berhenti aman tanpa menghapus data
        Schema::table('activity_event_projections', function (Blueprint $table) {
            $table->dropUnique('uq_aep_source');
        });
        DB::table('activity_event_projections')->insert([
            'event_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'source_table' => 'activities',
            'source_id' => 55,
            'module_key' => 'sipat',
            'projected_at' => now(),
        ]);

        $aborted = false;
        try {
            B2CandidateSchemaManager::install(['projections']);
        } catch (RuntimeException $e) {
            $aborted = str_contains($e->getMessage(), 'duplikat');
        }
        $this->assertTrue($aborted, 'Pemulihan indeks unik wajib berhenti aman saat ditemukan duplikat.');
        $this->assertSame(2, DB::table('activity_event_projections')->where('source_table', 'activities')->where('source_id', 55)->count());
        $this->assertSame(1, DB::table('activity_admin_journals')->count());
        $this->assertSame('partial', B2CandidateSchemaManager::inspectStructure()['status']);
    }
}
