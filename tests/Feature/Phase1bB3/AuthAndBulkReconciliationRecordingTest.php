<?php

namespace Tests\Feature\Phase1bB3;

use App\Enums\UserRole;
use App\Models\Bangunan;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\User;
use App\Services\ActivityRecordingService;
use App\Services\Elabel\DynamicArchiveService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

/**
 * Pengujian listener autentikasi, observer modul prioritas (OPD, Bangunan, Pemanfaatan),
 * dan perbaikan DynamicArchiveService (tanpa Auth::id() ?: 1).
 */
class AuthAndBulkReconciliationRecordingTest extends TestCase
{
    private Opd $opd;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureSchema();
        $this->cleanupRows();
        ActivityRecordingService::resetColumnCache();

        $this->opd = Opd::withoutEvents(fn () => Opd::create(['nama' => 'Dinas Pendidikan Uji', 'singkatan' => 'DISDIK', 'aktif' => true]));
        $this->user = User::withoutEvents(fn () => User::factory()->create([
            'name' => 'Pegawai Auth Uji',
            'email' => 'auth.b3@test.local',
            'role' => UserRole::OPD,
            'opd_id' => $this->opd->id,
        ]));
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
        foreach (['activities', 'elabel_activity_logs', 'pemanfaatan_bmd', 'aset_bangunan', 'users', 'opds'] as $t) {
            if (Schema::hasTable($t)) {
                DB::table($t)->delete();
            }
        }
    }

    private function ensureSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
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
        if (!Schema::hasTable('sub_opds')) {
            Schema::create('sub_opds', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->string('nama');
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
        if (!Schema::hasTable('aset_bangunan')) {
            Schema::create('aset_bangunan', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->string('kode_bangunan')->nullable();
                $table->string('nama_bangunan')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('pemanfaatan_bmd')) {
            Schema::create('pemanfaatan_bmd', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->unsignedBigInteger('sub_opd_id')->nullable();
                $table->string('kode_pemanfaatan')->nullable();
                $table->string('judul_peruntukan')->nullable();
                $table->string('bentuk_pemanfaatan')->default('sewa');
                $table->string('status')->default('draft');
                $table->timestamps();
            });
        }
    }

    public function test_auth_events_are_recorded_without_leaking_passwords_or_tokens(): void
    {
        Event::dispatch(new Login('web', $this->user, false));
        Event::dispatch(new Logout('web', $this->user));
        Event::dispatch(new Failed('web', $this->user, [
            'email' => 'auth.b3@test.local',
            'password' => 'PASSWORD_MENTAH_JANGAN_BOCOR_99',
        ]));
        Event::dispatch(new Lockout(Request::create('/login', 'POST', ['email' => 'auth.b3@test.local'])));
        Event::dispatch(new PasswordReset($this->user));

        $rows = DB::table('activities')->orderBy('id')->get();
        $this->assertCount(5, $rows);

        foreach ($rows as $row) {
            $this->assertSame('system', $row->module_key);
            $this->assertStringNotContainsString('PASSWORD_MENTAH_JANGAN_BOCOR_99', (string) $row->description);
            $this->assertStringNotContainsString('PASSWORD_MENTAH_JANGAN_BOCOR_99', (string) $row->new_data);
        }
    }

    public function test_dynamic_archive_service_does_not_fabricate_user_1_when_unauthenticated(): void
    {
        $service = app(DynamicArchiveService::class);
        $service->logActivity('create', 'ARSIP_BIDANG', 'Registrasi arsip token=SECRET_ELABEL_99', 'archive_item', 12);

        $row = DB::table('elabel_activity_logs')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->user_id, 'Pelaku tidak boleh dikarang menjadi user_id=1 saat tidak login.');
        $this->assertStringNotContainsString('SECRET_ELABEL_99', $row->description);
        $this->assertStringContainsString('[DISAMARKAN]', $row->description);
    }

    public function test_bangunan_and_pemanfaatan_observers_record_explicit_modules(): void
    {
        $this->actingAs($this->user);

        Bangunan::create([
            'opd_id' => $this->opd->id,
            'kode_bangunan' => 'KIBC-001',
            'nama_bangunan' => 'Gedung Arsip Uji',
        ]);

        PemanfaatanBmd::create([
            'opd_id' => $this->opd->id,
            'kode_pemanfaatan' => 'PBMD-001',
            'judul_peruntukan' => 'Sewa Kantin Uji',
            'bentuk_pemanfaatan' => 'sewa',
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('activities', [
            'module_key' => 'bangunan',
            'description' => 'Menambahkan data bangunan baru: Gedung Arsip Uji (KIBC-001)',
        ]);
        $this->assertDatabaseHas('activities', [
            'module_key' => 'pemanfaatan',
            'description' => 'Menambahkan data Pemanfaatan BMD [PBMD-001] - Sewa Kantin Uji',
        ]);
    }

    public function test_backup_destroy_handles_disk_failure_safely_and_records_outcome(): void
    {
        $mockDisk = $this->createMock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $mockDisk->method('exists')->with('fail-disk.zip')->willReturn(true);
        $mockDisk->method('delete')->with('fail-disk.zip')->willReturn(false);

        \Illuminate\Support\Facades\Storage::shouldReceive('disk')->with('backups')->andReturn($mockDisk);

        $response = app(\App\Http\Controllers\Admin\BackupController::class)->destroy('fail-disk.zip');
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(2, DB::table('activities')->count());
        $this->assertDatabaseHas('activities', [
            'module_key' => 'system',
            'type' => 'danger',
            'description' => 'Penghapusan berkas backup ditolak storage: fail-disk.zip',
        ]);
    }

    public function test_reconciliation_category_maps_to_explicit_module_key(): void
    {
        $controller = new class extends \App\Http\Controllers\EbmdReconciliationController {
            public function __construct() {}
            public function mapCategory(string $cat): string
            {
                return $this->resolveActivityModuleForCategory($cat);
            }
        };

        $this->assertSame('sipat', $controller->mapCategory('tanah'));
        $this->assertSame('bangunan', $controller->mapCategory('bangunan'));
        $this->assertSame('erandis', $controller->mapCategory('vehicle'));
        $this->assertSame('erandis', $controller->mapCategory('ebmd_vehicle'));
        $this->assertSame('other', $controller->mapCategory('unknown'));
    }

    public function test_director_r1_failed_login_does_not_identify_target_as_actor(): void
    {
        config()->set('activity_b2.enabled', false);
        Event::dispatch(new Failed('web', $this->user, ['email' => $this->user->email]));
        $row = DB::table('activities')->sole();
        $this->assertNull($row->user_id, 'Akun yang dituju belum membuktikan identitas pelaku.');
    }

    public function test_director_r1_repeated_delivery_of_one_reconciliation_summary(): void
    {
        config()->set('activity_b2.enabled', false);
        $recorder = app(ActivityRecordingService::class);
        $operation = 'RC-20261230-TEST01';
        for ($i = 0; $i < 2; $i++) {
            $recorder->recordBatch(
                moduleKey: 'sipat', actionKey: 'reconcile', description: 'Rekonsiliasi tanah uji',
                summaryPayload: ['category' => 'tanah', 'updated_count' => 3, 'correlation_id' => $operation],
                correlationId: $operation, subjectType: 'tanah',
            );
        }
        $this->assertSame(1, DB::table('activities')->count());
    }

    public function test_failed_login_keeps_unknown_actor_in_projection_while_login_success_identifies_user(): void
    {
        \App\Support\Phase1bB2\B2CandidateSchemaManager::install(['projections']);
        config()->set('activity_b2.enabled', true);

        Event::dispatch(new Failed('web', $this->user, ['email' => $this->user->email]));
        Event::dispatch(new Login('web', $this->user, false));

        $rows = DB::table('activities')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]->user_id);
        $this->assertSame((int) $this->user->id, (int) $rows[1]->user_id);

        $pFail = DB::table('activity_event_projections')->where('source_id', $rows[0]->id)->first();
        $pLogin = DB::table('activity_event_projections')->where('source_id', $rows[1]->id)->first();
        $this->assertNull($pFail->actor_id);
        $this->assertNull($pFail->actor_name);
        $this->assertSame((int) $this->user->id, (int) $pLogin->actor_id);
        $this->assertSame($this->user->name, $pLogin->actor_name);

        \App\Support\Phase1bB2\B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
    }

    public function test_idempotency_table_prevents_duplicate_batch_while_allowing_distinct_events(): void
    {
        $migration = require base_path('database/migrations_candidates/phase1b_b3/2026_12_30_000005_create_activity_idempotency_keys_table.php');
        $migration->up();

        $recorder = app(ActivityRecordingService::class);
        $cid = 'OP-SHARED-2026';

        // Dua pengiriman ulang ringkasan batch yang sama -> tetap 1 baris
        $r1 = $recorder->recordBatch('sipat', 'reconcile', 'Ringkasan 1', ['n' => 2], 'success', $cid, 'tanah');
        $r2 = $recorder->recordBatch('sipat', 'reconcile', 'Ringkasan 1', ['n' => 2], 'success', $cid, 'tanah');
        $this->assertTrue($r1['recorded']);
        $this->assertFalse($r2['recorded']);
        $this->assertTrue($r2['deduplicated'] ?? false);

        // Dua peristiwa bisnis sah dengan correlation_id sama -> keduanya tetap tercatat
        $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
            moduleKey: 'sipat', actionKey: 'update', description: 'Aset 1', subjectType: 'aset_tanah', subjectId: 1, correlationId: $cid,
        ));
        $recorder->record(new \App\DataTransferObjects\ActivityRecordData(
            moduleKey: 'erandis', actionKey: 'update', description: 'Kendaraan 2', subjectType: 'vehicle', subjectId: 2, correlationId: $cid,
        ));

        $this->assertSame(3, DB::table('activities')->count());
        Schema::dropIfExists('activity_idempotency_keys');
    }

    public function test_simulated_sync_and_restore_record_mandatory_request_before_execution_and_abort_on_journal_failure(): void
    {
        \App\Support\Phase1bB2\B2CandidateSchemaManager::install(['journals']);
        config()->set('activity_b2.enabled', true);

        // 1. Kegagalan jurnal wajib membatalkan syncDb sebelum memicu proses background
        $mockJournal = $this->createMock(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $mockJournal->method('append')->willThrowException(new \RuntimeException('Journal unavailable'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityAdminJournalService::class, $mockJournal);

        $controller = new class extends \App\Http\Controllers\Admin\BackupController {
            public bool $dispatched = false;
            public bool $restored = false;
            protected function dispatchBackgroundSyncCommand(string $command): void { $this->dispatched = true; }
            protected function executeRestoreCommand(string $command, array &$output, int &$returnCode): void { $this->restored = true; $returnCode = 0; }
        };

        $syncRes = $controller->syncDb(Request::create('/settings/backups/sync-db', 'POST'));
        $this->assertSame(302, $syncRes->getStatusCode());
        $this->assertFalse($controller->dispatched, 'syncDb tidak boleh memicu proses background jika jurnal wajib gagal.');
        $this->assertSame(0, DB::table('activities')->count());

        // 2. Restore gagal pada simulasi eksekusi: mencatat requested lalu failed
        $this->app->forgetInstance(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $failRestoreController = new class extends \App\Http\Controllers\Admin\BackupController {
            protected function executeRestoreCommand(string $command, array &$output, int &$returnCode): void
            {
                $output = ['Simulated mysql error'];
                $returnCode = 1;
            }
        };

        \Illuminate\Support\Facades\Storage::fake('local');
        $sqlFile = \Illuminate\Http\UploadedFile::fake()->createWithContent('dump.sql', 'SELECT 1;');
        $req = Request::create('/settings/backups/restore', 'POST', [], [], ['sql_file' => $sqlFile]);
        $res = $failRestoreController->restoreSql($req);
        $this->assertSame(302, $res->getStatusCode());
        $this->assertSame(2, DB::table('activities')->count());
        $this->assertSame(2, DB::table('activity_admin_journals')->count());
        $this->assertDatabaseHas('activity_admin_journals', ['event_type' => 'database.restore_requested']);
        $this->assertDatabaseHas('activity_admin_journals', ['event_type' => 'database.restore_failed']);

        \App\Support\Phase1bB2\B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
    }
}
