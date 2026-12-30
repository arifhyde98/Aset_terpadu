<?php

namespace Tests\Feature\Phase1bB3;

use App\DataTransferObjects\ActivityRecordData;
use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\ActivityRecordingService;
use App\Services\ActivitySanitizer;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

/**
 * Pengujian inti ActivityRecordingService, ActivitySanitizer, dan konsistensi transaksi (B3).
 */
class ActivityRecordingCoreTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->cleanupRows();
        $this->ensureMinimalSchema();
        ActivityRecordingService::resetColumnCache();
    }

    protected function tearDown(): void
    {
        try {
            IsolatedDatabaseGuard::assertCurrentConnectionSafe();
            $this->cleanupRows();
        } finally {
            parent::tearDown();
        }
    }

    private function cleanupRows(): void
    {
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        foreach (['activities', 'elabel_activity_logs', 'users', 'opds'] as $t) {
            if (Schema::hasTable($t)) {
                DB::table($t)->delete();
            }
        }
    }

    private function ensureMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            B2CandidateSchemaManager::install(['projections', 'journals']);
            return;
        }
        IsolatedDatabaseGuard::assertCurrentConnectionSafe(true);

        if (!Schema::hasTable('opds')) {
            Schema::create('opds', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
                $table->string('singkatan')->nullable();
                $table->text('alamat')->nullable();
                $table->boolean('aktif')->default(true);
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->string('role')->default('opd');
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->unsignedBigInteger('sub_opd_id')->nullable();
                $table->string('avatar')->nullable();
                $table->text('plain_password')->nullable();
                $table->string('admin_template')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('activities')) {
            Schema::create('activities', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedTinyInteger('module_id')->default(1);
                $table->string('module_key', 32)->default('erandis');
                $table->string('description');
                $table->string('type')->default('info');
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('elabel_activity_logs')) {
            Schema::create('elabel_activity_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action', 40);
                $table->string('module', 80);
                $table->string('description', 255);
                $table->longText('old_data')->nullable();
                $table->longText('new_data')->nullable();
                $table->string('reference_type', 80)->nullable();
                $table->unsignedInteger('reference_id')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }

        B2CandidateSchemaManager::install(['projections', 'journals']);
    }

    public function test_dto_requires_explicit_valid_module_and_action(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ActivityRecordData(
            moduleKey: 'modul_asal',
            actionKey: 'create',
            description: 'Tidak boleh diterima',
        );
    }

    public function test_sanitizer_matches_read_service_and_truncates_description_safely(): void
    {
        $recorder = app(ActivityRecordingService::class);
        $reader = app(ActivityLogService::class);

        $longDesc = str_repeat('A', 240) . ' token=SECRET_WRITE_999 Bearer abcdefghij ' . str_repeat('Z', 50);
        $res = $recorder->record(new ActivityRecordData(
            moduleKey: 'sipat',
            actionKey: 'update',
            description: $longDesc,
            type: 'warning',
            oldData: ['api_key' => 'RAHASIA_KEY_1', 'nama' => 'Tanah A'],
            newData: ['nested' => ['password' => 'RAHASIA_PWD_2'], 'nama' => 'Tanah B'],
        ));

        $row = DB::table('activities')->where('id', $res['source_id'])->first();
        $this->assertLessThanOrEqual(255, mb_strlen($row->description, 'UTF-8'));
        $this->assertStringNotContainsString('SECRET_WRITE_999', $row->description);
        $this->assertStringNotContainsString('RAHASIA_KEY_1', (string) $row->old_data);
        $this->assertStringNotContainsString('RAHASIA_PWD_2', (string) $row->new_data);
        $this->assertStringContainsString(ActivitySanitizer::REDACTED_VALUE, (string) $row->old_data);

        // Pastikan pembacaan R2.1 menghasilkan output identik
        $this->assertSame(
            ActivitySanitizer::sanitizeInlineText('Verifikasi: token=UJI_B3'),
            $reader->sanitizeInlineText('Verifikasi: token=UJI_B3')
        );
    }

    public function test_actor_snapshot_captured_and_distinguished_from_correlation_id_when_b2_enabled(): void
    {
        config()->set('activity_b2.enabled', true);

        $opd = Opd::create(['nama' => 'Dinas Bina Marga Uji', 'singkatan' => 'DBM', 'aktif' => true]);
        $user = User::factory()->create([
            'name' => 'Operator Historis B3',
            'email' => 'op.hist@test.local',
            'role' => UserRole::OPD,
            'opd_id' => $opd->id,
        ]);

        $this->actingAs($user);
        $correlationId = (string) Str::uuid();
        $recorder = app(ActivityRecordingService::class);

        $res = $recorder->record(new ActivityRecordData(
            moduleKey: 'sipat',
            actionKey: 'update',
            description: 'Perbarui bidang tanah uji',
            type: 'warning',
            subjectType: 'aset_tanah',
            subjectId: 99,
            correlationId: $correlationId,
        ));

        $this->assertTrue($res['recorded']);
        $this->assertNotNull($res['event_uuid']);
        $this->assertSame($correlationId, $res['correlation_id']);
        $this->assertNotSame($res['event_uuid'], $res['correlation_id']);

        $proj = DB::table('activity_event_projections')
            ->where('source_table', 'activities')
            ->where('source_id', $res['source_id'])
            ->first();

        $this->assertNotNull($proj);
        $this->assertSame('captured', $proj->actor_identity_status);
        $this->assertSame('Operator Historis B3', $proj->actor_name);
        $this->assertSame('opd', $proj->actor_role);
        $this->assertSame((int) $opd->id, (int) $proj->actor_opd_id);
        $this->assertSame('Dinas Bina Marga Uji', $proj->actor_opd_name);

        // Mutasi profil user saat ini tidak boleh mengubah snapshot historis
        $user->update(['name' => 'Nama Berubah Setelah Kejadian']);
        $projAfter = DB::table('activity_event_projections')->where('id', $proj->id)->first();
        $this->assertSame('Operator Historis B3', $projAfter->actor_name);
    }

    public function test_compatible_when_b2_disabled_and_recovers_safely_if_projection_fails_after_commit(): void
    {
        // 1. Saat B2 non-aktif (default production), penulisan sukses hanya ke tabel sumber
        config()->set('activity_b2.enabled', false);
        $recorder = app(ActivityRecordingService::class);

        $r1 = $recorder->record(new ActivityRecordData(
            moduleKey: 'erandis',
            actionKey: 'create',
            description: 'Aktivitas saat B2 non-aktif',
            type: 'success',
        ));
        $this->assertTrue($r1['recorded']);
        $this->assertNull($r1['journal_id']);
        $this->assertSame(0, DB::table('activity_event_projections')->count());

        // 2. Saat B2 aktif tetapi proyeksi gagal di afterCommit(), transaksi bisnis tetap bertahan & fallback tersanitasi ditulis
        $tmpLog = sys_get_temp_dir() . '/sipat_b3_fallback_' . uniqid() . '.log';
        config()->set('logging.channels.audit_fallback_b3_test', [
            'driver' => 'single',
            'path' => $tmpLog,
            'level' => 'warning',
        ]);
        config()->set('activity_b2.enabled', true);
        config()->set('activity_b2.fallback_channel', 'audit_fallback_b3_test');

        $mockProj = $this->createMock(\App\Services\Phase1bB2\ActivityProjectionService::class);
        $mockProj->method('projectRecord')->willThrowException(new RuntimeException('Simulasi gagal proyeksi token=RAHASIA_LOG_ERROR'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityProjectionService::class, $mockProj);

        $recorderWithFail = app(ActivityRecordingService::class);
        $r2 = $recorderWithFail->record(new ActivityRecordData(
            moduleKey: 'sipat',
            actionKey: 'update',
            description: 'Transaksi bisnis tetap commit meski proyeksi gagal',
            type: 'info',
        ));

        $this->assertTrue($r2['recorded']);
        $this->assertDatabaseHas('activities', ['id' => $r2['source_id']]);
        $this->assertFileExists($tmpLog);
        $logContent = (string) file_get_contents($tmpLog);
        $this->assertStringContainsString('PROJECTION_WRITE_FAILED', $logContent);
        $this->assertStringNotContainsString('RAHASIA_LOG_ERROR', $logContent);
        @unlink($tmpLog);
    }

    public function test_mandatory_audit_rolls_back_business_transaction_if_journal_fails(): void
    {
        config()->set('activity_b2.enabled', true);

        $mockJournal = $this->createMock(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $mockJournal->method('append')->willThrowException(new RuntimeException('Simulasi kegagalan jurnal wajib'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityAdminJournalService::class, $mockJournal);

        $recorder = app(ActivityRecordingService::class);
        $rolledBack = false;

        try {
            DB::transaction(function () use ($recorder): void {
                Opd::withoutEvents(function (): void {
                    Opd::create(['nama' => 'OPD Harus Rollback', 'singkatan' => 'OHR', 'aktif' => true]);
                });

                $recorder->record(new ActivityRecordData(
                    moduleKey: 'system',
                    actionKey: 'delete',
                    description: 'Aksi administratif wajib audit',
                    type: 'danger',
                    isMandatoryAudit: true,
                ));
            });
        } catch (RuntimeException) {
            $rolledBack = true;
        }

        $this->assertTrue($rolledBack);
        $this->assertSame(0, DB::table('opds')->where('nama', 'OPD Harus Rollback')->count());
        $this->assertSame(0, DB::table('activities')->count());
    }

    public function test_director_missing_mandatory_journal_blocks_commit(): void
    {
        config()->set('activity_b2.enabled', true);
        Schema::drop('activity_admin_journals');
        $blocked = false;
        try {
            DB::transaction(function (): void {
                app(ActivityRecordingService::class)->record(new ActivityRecordData(
                    moduleKey: 'system', actionKey: 'delete', description: 'Wajib audit',
                    isMandatoryAudit: true,
                ));
            });
        } catch (\Throwable $e) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Jurnal wajib tidak tersedia tetapi transaksi lolos.');
        $this->assertSame(0, DB::table('activities')->count());
    }

    public function test_director_failed_journal_preserves_backup_file(): void
    {
        config()->set('activity_b2.enabled', true);
        $disk = \Illuminate\Support\Facades\Storage::fake('backups');
        $disk->put('director-test.zip', 'synthetic');
        $journal = $this->createMock(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $journal->method('append')->willThrowException(new RuntimeException('Journal unavailable'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityAdminJournalService::class, $journal);
        try {
            app(\App\Http\Controllers\Admin\BackupController::class)->destroy('director-test.zip');
        } catch (RuntimeException $e) {
            $this->assertSame('Journal unavailable', $e->getMessage());
        }
        $this->assertSame(0, DB::table('activities')->count());
        $disk->assertExists('director-test.zip');
    }

    public function test_director_projection_keeps_event_uuid(): void
    {
        config()->set('activity_b2.enabled', true);
        $result = app(ActivityRecordingService::class)->record(new ActivityRecordData(
            moduleKey: 'erandis', actionKey: 'update', description: 'Uji kendaraan',
            subjectType: 'vehicle', subjectId: 12, correlationId: (string) Str::uuid(),
        ));
        $projection = DB::table('activity_event_projections')
            ->where('source_table', $result['source_table'])->where('source_id', $result['source_id'])->first();
        $this->assertNotNull($projection);
        $this->assertSame($result['correlation_id'], $projection->correlation_id);
        $this->assertSame($result['event_uuid'], $projection->event_uuid);
    }

    public function test_director_failed_journal_rolls_back_role_change_through_controller(): void
    {
        config()->set('activity_b2.enabled', true);
        $user = User::withoutEvents(fn () => User::factory()->create(['role' => UserRole::OPD]));
        $journal = $this->createMock(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $journal->expects($this->once())->method('append')->willThrowException(new RuntimeException('Journal unavailable'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityAdminJournalService::class, $journal);
        $request = new \App\Http\Requests\Admin\UpdateUserRequest();
        $request->setValidator(validator(["role" => UserRole::ADMIN->value], ["role" => "required"]));
        try {
            app(\App\Http\Controllers\Admin\UserController::class)->update($request, $user);
        } catch (RuntimeException $e) {
            $this->assertSame('Journal unavailable', $e->getMessage());
        }
        $this->assertSame(UserRole::OPD, $user->fresh()->role);
        $this->assertSame(0, DB::table('activities')->count());
    }

    public function test_two_legitimate_events_with_same_correlation_keep_distinct_event_uuids(): void
    {
        config()->set('activity_b2.enabled', true);
        $cid = (string) Str::uuid();
        $recorder = app(ActivityRecordingService::class);

        $r1 = $recorder->record(new ActivityRecordData(
            moduleKey: 'sipat', actionKey: 'update', description: 'Peristiwa 1 korelasi sama',
            subjectType: 'aset_tanah', subjectId: 1, correlationId: $cid,
        ));
        $r2 = $recorder->record(new ActivityRecordData(
            moduleKey: 'erandis', actionKey: 'update', description: 'Peristiwa 2 korelasi sama',
            subjectType: 'vehicle', subjectId: 2, correlationId: $cid,
        ));

        $this->assertNotSame($r1['event_uuid'], $r2['event_uuid']);
        $p1 = DB::table('activity_event_projections')->where('source_id', $r1['source_id'])->first();
        $p2 = DB::table('activity_event_projections')->where('source_id', $r2['source_id'])->first();
        $this->assertSame($r1['event_uuid'], $p1->event_uuid);
        $this->assertSame($r2['event_uuid'], $p2->event_uuid);
        $this->assertSame($cid, $p1->correlation_id);
        $this->assertSame($cid, $p2->correlation_id);
    }
}
