<?php

namespace Tests\Feature;

use App\Console\Commands\ImportElabelDataCommand;
use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class Phase1bB1ElabelProtectionTest extends TestCase
{
    use DatabaseTransactions;

    private User $superadmin;
    private User $admin;
    private User $adminArsip;
    private User $opdUser;
    private User $kpbUser;

    protected function setUpTraits()
    {
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureSqliteSchema();
        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();

        foreach (['activities', 'elabel_activity_logs', 'elabel_loan_histories', 'elabel_loans', 'elabel_surat_penyerahan', 'elabel_surat_penyerahan_boxes', 'elabel_sertifikat_tanah', 'elabel_sertifikat_boxes', 'elabel_bpkb_deletes', 'elabel_bpkb', 'elabel_box_years', 'elabel_boxes'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                DB::table($tbl)->delete();
            }
        }

        $opd = Opd::create(['nama' => 'OPD Elabel Uji', 'singkatan' => 'OEU', 'aktif' => true]);

        $this->superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN, 'email' => 'sa.b1elabel@test.local']);
        $this->admin = User::factory()->create(['role' => UserRole::ADMIN, 'email' => 'adm.b1elabel@test.local']);
        $this->adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'email' => 'aa.b1elabel@test.local']);
        $this->opdUser = User::factory()->create(['role' => UserRole::OPD, 'opd_id' => $opd->id, 'email' => 'opd.b1elabel@test.local']);
        $this->kpbUser = User::factory()->create(['role' => UserRole::KPB, 'opd_id' => $opd->id, 'email' => 'kpb.b1elabel@test.local']);

        DB::table('activities')->delete();
    }

    private function ensureSqliteSchema(): void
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

        if (!Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->string('type')->default('text');
                $table->string('group')->default('general');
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

        if (!Schema::hasTable('elabel_boxes')) {
            Schema::create('elabel_boxes', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->string('box_code', 100)->nullable();
                $table->string('location', 100)->nullable();
                $table->string('vehicle_type', 20)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_box_years')) {
            Schema::create('elabel_box_years', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('box_id');
                $table->integer('year')->nullable();
            });
        }

        if (!Schema::hasTable('elabel_bpkb')) {
            Schema::create('elabel_bpkb', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('box_id')->nullable();
                $table->string('vehicle_type', 20)->nullable();
                $table->string('plate_number', 50)->nullable();
                $table->string('no_bpkb', 100)->nullable();
                $table->string('nibar', 100)->nullable();
                $table->string('status', 50)->default('Tersedia');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_bpkb_deletes')) {
            Schema::create('elabel_bpkb_deletes', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('bpkb_id')->nullable();
                $table->unsignedBigInteger('deleted_by')->nullable();
                $table->string('reason', 50)->nullable();
                $table->timestamp('restored_at')->nullable();
            });
        }

        if (!Schema::hasTable('elabel_sertifikat_boxes')) {
            Schema::create('elabel_sertifikat_boxes', function (Blueprint $table) {
                $table->increments('id');
                $table->string('box_code', 100)->nullable();
                $table->string('lokasi', 100)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_sertifikat_tanah')) {
            Schema::create('elabel_sertifikat_tanah', function (Blueprint $table) {
                $table->increments('id');
                $table->string('no_sertipikat', 100)->nullable();
                $table->string('nibar', 100)->nullable();
                $table->decimal('luas', 15, 2)->nullable();
                $table->unsignedBigInteger('sipat_opd_id')->nullable();
                $table->string('dinas', 150)->nullable();
                $table->unsignedInteger('box_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_surat_penyerahan_boxes')) {
            Schema::create('elabel_surat_penyerahan_boxes', function (Blueprint $table) {
                $table->increments('id');
                $table->string('box_code', 100)->nullable();
                $table->string('lokasi', 255)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_surat_penyerahan')) {
            Schema::create('elabel_surat_penyerahan', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nibar', 100)->nullable();
                $table->string('no_surat', 100)->nullable();
                $table->unsignedInteger('box_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_loans')) {
            Schema::create('elabel_loans', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('bpkb_id')->nullable();
                $table->string('status', 50)->default('Pending');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('elabel_loan_histories')) {
            Schema::create('elabel_loan_histories', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('loan_id')->nullable();
                $table->string('status', 50)->nullable();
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

        if (!Schema::hasTable('archive_boxes')) {
            Schema::create('archive_boxes', function (Blueprint $table) {
                $table->id();
                $table->string('box_code', 100)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('archive_types')) {
            Schema::create('archive_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('archive_items')) {
            Schema::create('archive_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('archive_type_id')->nullable();
                $table->unsignedBigInteger('box_id')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('archive_loans')) {
            Schema::create('archive_loans', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('archive_item_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_cleanup_logs_is_disabled_for_all_roles_and_preserves_old_and_new_logs(): void
    {
        $veryOldId = DB::table('elabel_activity_logs')->insertGetId([
            'user_id' => $this->superadmin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Log berusia 400 hari harus utuh',
            'created_at' => now()->subDays(400)->format('Y-m-d H:i:s'),
        ]);
        $oldId = DB::table('elabel_activity_logs')->insertGetId([
            'user_id' => $this->admin->id,
            'action' => 'update',
            'module' => 'Sertifikat',
            'description' => 'Log berusia 200 hari harus utuh',
            'created_at' => now()->subDays(200)->format('Y-m-d H:i:s'),
        ]);
        $newId = DB::table('elabel_activity_logs')->insertGetId([
            'user_id' => $this->admin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Log berusia 5 hari harus utuh',
            'created_at' => now()->subDays(5)->format('Y-m-d H:i:s'),
        ]);

        $snapshotBefore = DB::table('elabel_activity_logs')
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        // Guest
        $this->post(route('elabel.dashboard.cleanup-logs'))->assertRedirect(route('login'));
        $this->postJson(route('elabel.dashboard.cleanup-logs'))->assertUnauthorized();

        // OPD & KPB ditolak oleh CheckRole (redirect ke home)
        foreach ([$this->opdUser, $this->kpbUser] as $nonAdmin) {
            $this->actingAs($nonAdmin)->post(route('elabel.dashboard.cleanup-logs'))->assertRedirect(route('home'));
            $this->actingAs($nonAdmin)->postJson(route('elabel.dashboard.cleanup-logs'))->assertRedirect(route('home'));
        }

        // Admin Arsip ditolak 403
        $this->actingAs($this->adminArsip)->post(route('elabel.dashboard.cleanup-logs'))->assertForbidden();
        $this->actingAs($this->adminArsip)->postJson(route('elabel.dashboard.cleanup-logs'))->assertForbidden();

        // Admin & Superadmin WAJIB ditolak 403 (web & JSON) dengan header no-store pada JSON
        foreach ([$this->admin, $this->superadmin] as $privileged) {
            $this->actingAs($privileged)->post(route('elabel.dashboard.cleanup-logs'))->assertForbidden();

            $jsonRes = $this->actingAs($privileged)->postJson(route('elabel.dashboard.cleanup-logs'));
            $jsonRes->assertForbidden();
            $cacheControl = strtolower((string) $jsonRes->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);
        }

        // Tahap 1A clear endpoint tetap 403
        $this->actingAs($this->superadmin)->deleteJson(route('activities.clear'))->assertForbidden();

        $snapshotAfter = DB::table('elabel_activity_logs')
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $this->assertSame($snapshotBefore, $snapshotAfter);
        $this->assertSame([$veryOldId, $oldId, $newId], array_column($snapshotAfter, 'id'));
    }

    public function test_elabel_dashboard_removes_cleanup_button_and_keeps_route_named(): void
    {
        DB::table('elabel_activity_logs')->insert([
            'user_id' => $this->superadmin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Log lama 300 hari',
            'created_at' => now()->subDays(300)->format('Y-m-d H:i:s'),
        ]);

        $this->assertTrue(\Illuminate\Support\Facades\Route::has('elabel.dashboard.cleanup-logs'));

        $response = $this->actingAs($this->superadmin)->get(route('elabel.dashboard'));
        $response->assertOk();
        $response->assertDontSee('cleanup-logs', false);
        $response->assertDontSee('Bersihkan Log Lama', false);
        $response->assertDontSee('oldActivity180Count', false);
    }

    public function test_import_elabel_command_aborts_before_any_query_and_preserves_all_11_tables(): void
    {
        $tables = [
            'elabel_boxes' => ['id' => 1, 'created_by' => $this->superadmin->id, 'box_code' => 'BX-KEEP'],
            'elabel_box_years' => ['id' => 1, 'box_id' => 1, 'year' => 2025],
            'elabel_bpkb' => ['id' => 1, 'box_id' => 1, 'plate_number' => 'DN 1 KEEP', 'status' => 'Tersedia'],
            'elabel_bpkb_deletes' => ['id' => 1, 'bpkb_id' => 1, 'deleted_by' => $this->superadmin->id, 'reason' => 'hapus_uji'],
            'elabel_sertifikat_boxes' => ['id' => 1, 'box_code' => 'SB-KEEP', 'lokasi' => 'Rak Sertifikat Uji'],
            'elabel_sertifikat_tanah' => ['id' => 1, 'no_sertipikat' => 'SHP-KEEP', 'box_id' => 1],
            'elabel_surat_penyerahan_boxes' => ['id' => 1, 'box_code' => 'SPB-KEEP', 'lokasi' => 'Rak Surat Uji'],
            'elabel_surat_penyerahan' => ['id' => 1, 'no_surat' => 'SP-KEEP', 'box_id' => 1],
            'elabel_loans' => ['id' => 1, 'bpkb_id' => 1, 'status' => 'Pending'],
            'elabel_loan_histories' => ['id' => 1, 'loan_id' => 1, 'status' => 'Pending'],
            'elabel_activity_logs' => ['id' => 1, 'user_id' => $this->superadmin->id, 'action' => 'create', 'module' => 'BPKB', 'description' => 'LOG-KEEP'],
        ];

        foreach ($tables as $table => $row) {
            DB::table($table)->insert($row);
        }

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $exitCode = Artisan::call('elabel:import-data');

        $this->assertSame(1, $exitCode);
        $this->assertSame([], $queries, 'Command wajib berhenti sebelum query database pertama.');

        foreach ($tables as $table => $row) {
            $this->assertSame(1, DB::table($table)->count(), "Tabel {$table} tidak boleh berubah.");
        }
    }

    public function test_import_elabel_command_guard_rejects_unsafe_contexts(): void
    {
        $valid = [
            'app_env' => 'testing',
            'config_cached' => false,
            'allow_isolated_flag' => true,
            'cache_default' => 'array',
            'session_driver' => 'array',
            'queue_default' => 'sync',
            'env_db_url' => '',
            'target_connection' => 'mysql',
            'target_driver' => 'mysql',
            'target_url' => '',
            'target_has_rw_split' => false,
            'target_socket' => '/tmp/sipat_1a_mysql/mysqld.sock',
            'target_db' => 'sipat_1a_isolated_test',
            'source_connection' => 'mysql_src',
            'source_driver' => 'mysql',
            'source_url' => '',
            'source_has_rw_split' => false,
            'source_socket' => '/tmp/sipat_1a_mysql/mysqld.sock',
            'source_db' => 'sipat_elabel_src_isolated_test',
            'target_probe' => [
                'actual_db' => 'sipat_1a_isolated_test',
                'actual_socket' => '/tmp/sipat_1a_mysql/mysqld.sock',
                'skip_networking' => 1,
                'datadir' => '/tmp/sipat_1a_mysql/data/',
            ],
            'source_probe' => [
                'actual_db' => 'sipat_elabel_src_isolated_test',
                'actual_socket' => '/tmp/sipat_1a_mysql/mysqld.sock',
                'skip_networking' => 1,
                'datadir' => '/tmp/sipat_1a_mysql/data/',
            ],
        ];

        // Context valid lolos
        ImportElabelDataCommand::assertIsolatedContext($valid);

        $invalidCases = [
            'production' => ['app_env' => 'production'],
            'staging' => ['app_env' => 'staging'],
            'local' => ['app_env' => 'local'],
            'unknown_env' => ['app_env' => 'custom_env'],
            'config_cached' => ['config_cached' => true],
            'missing_flag' => ['allow_isolated_flag' => false],
            'db_url_env' => ['env_db_url' => 'mysql://root@127.0.0.1/db_sipat_terpadu'],
            'target_url' => ['target_url' => 'mysql://root@127.0.0.1/db_sipat_terpadu'],
            'target_rw_split' => ['target_has_rw_split' => true],
            'sqlite_driver' => ['target_driver' => 'sqlite'],
            'target_prod_db' => ['target_db' => 'db_sipat_terpadu'],
            'source_default_elabel' => ['source_db' => 'elabel'],
            'same_source_and_target' => ['source_db' => 'sipat_1a_isolated_test'],
            'bad_socket' => ['target_socket' => '/var/run/mysqld/mysqld.sock'],
            'networking_enabled' => ['target_probe' => ['actual_db' => 'sipat_1a_isolated_test', 'actual_socket' => '/tmp/sipat_1a_mysql/mysqld.sock', 'skip_networking' => 0, 'datadir' => '/tmp/sipat_1a_mysql/data/']],
        ];

        foreach ($invalidCases as $label => $override) {
            $case = array_replace_recursive($valid, $override);
            try {
                ImportElabelDataCommand::assertIsolatedContext($case);
                $this->fail("Kasus '{$label}' seharusnya ditolak oleh guard ImportElabelDataCommand.");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('IMPORT ABORT', $e->getMessage(), "Pesan abort tidak konsisten untuk kasus {$label}.");
            }
        }
    }
}
