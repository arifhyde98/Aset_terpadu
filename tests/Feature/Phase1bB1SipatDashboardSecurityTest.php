<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\SubOpd;
use App\Models\User;
use App\Services\Sipat\SipatService;
use App\Services\UnifiedAssetSearchService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class Phase1bB1SipatDashboardSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private Opd $opdA;
    private Opd $opdB;
    private SubOpd $kpbA1;
    private SubOpd $kpbA2;
    private User $superadmin;
    private User $admin;
    private User $userOpdA;
    private User $userOpdB;
    private User $userOpdNull;
    private User $userKpbA1;
    private User $userKpbA2;
    private User $userKpbNull;
    private int $asetA1Id;
    private int $asetA2Id;
    private int $asetB1Id;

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

        Cache::flush();

        foreach (['activities', 'audit_logs', 'dokumen_aset', 'pengamanan_fisik', 'proses_aset', 'sipat_target_sertifikat', 'aset_tanah', 'status_proses', 'kecamatan', 'elabel_sertifikat_tanah', 'elabel_surat_penyerahan', 'elabel_bpkb', 'vehicles'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                DB::table($tbl)->delete();
            }
        }

        $this->opdA = Opd::create(['nama' => 'Dinas Alpha', 'singkatan' => 'DA', 'aktif' => true]);
        $this->opdB = Opd::create(['nama' => 'Dinas Beta', 'singkatan' => 'DB', 'aktif' => true]);

        $this->kpbA1 = SubOpd::create(['opd_id' => $this->opdA->id, 'nama' => 'UPTD Alpha 1', 'aktif' => true]);
        $this->kpbA2 = SubOpd::create(['opd_id' => $this->opdA->id, 'nama' => 'UPTD Alpha 2', 'aktif' => true]);

        $this->superadmin = User::factory()->create(['name' => 'SA SIPAT', 'role' => UserRole::SUPERADMIN, 'email' => 'sa.sipat@test.local']);
        $this->admin = User::factory()->create(['name' => 'Admin SIPAT', 'role' => UserRole::ADMIN, 'email' => 'adm.sipat@test.local']);
        $this->userOpdA = User::factory()->create(['name' => 'Op OPD A', 'role' => UserRole::OPD, 'opd_id' => $this->opdA->id, 'email' => 'opda.sipat@test.local']);
        $this->userOpdB = User::factory()->create(['name' => 'Op OPD B', 'role' => UserRole::OPD, 'opd_id' => $this->opdB->id, 'email' => 'opdb.sipat@test.local']);
        $this->userOpdNull = User::factory()->create(['name' => 'Op OPD Null', 'role' => UserRole::OPD, 'opd_id' => null, 'email' => 'opdnull.sipat@test.local']);
        $this->userKpbA1 = User::factory()->create(['name' => 'Op KPB A1', 'role' => UserRole::KPB, 'opd_id' => $this->opdA->id, 'sub_opd_id' => $this->kpbA1->id, 'email' => 'kpba1.sipat@test.local']);
        $this->userKpbA2 = User::factory()->create(['name' => 'Op KPB A2', 'role' => UserRole::KPB, 'opd_id' => $this->opdA->id, 'sub_opd_id' => $this->kpbA2->id, 'email' => 'kpba2.sipat@test.local']);
        $this->userKpbNull = User::factory()->create(['name' => 'Op KPB Null', 'role' => UserRole::KPB, 'opd_id' => $this->opdA->id, 'sub_opd_id' => null, 'email' => 'kpbnull.sipat@test.local']);

        DB::table('status_proses')->insert([
            ['id_status' => 1, 'nama_status' => 'Pengukuran BPN', 'urutan' => 1, 'warna' => 'warning', 'kategori' => 'proses'],
            ['id_status' => 2, 'nama_status' => 'Terbit Sertifikat', 'urutan' => 2, 'warna' => 'success', 'kategori' => 'bersertifikat'],
        ]);

        $this->asetA1Id = DB::table('aset_tanah')->insertGetId([
            'kode_aset' => 'NIB-A1',
            'nama_aset' => 'Tanah Alpha Unit 1',
            'opd' => 'Dinas Alpha',
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $this->kpbA1->id,
            'luas' => 1000,
            'status_pencatatan' => 'TERCATAT_KIB_A',
            'created_at' => '2026-12-01 08:00:00',
        ]);
        $this->asetA2Id = DB::table('aset_tanah')->insertGetId([
            'kode_aset' => 'NIB-A2',
            'nama_aset' => 'Tanah Alpha Unit 2',
            'opd' => 'Dinas Alpha',
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $this->kpbA2->id,
            'luas' => 2000,
            'status_pencatatan' => 'TERCATAT_KIB_A',
            'created_at' => '2026-12-01 08:00:00',
        ]);
        $this->asetB1Id = DB::table('aset_tanah')->insertGetId([
            'kode_aset' => 'NIB-B1',
            'nama_aset' => 'Tanah Beta Unit 1',
            'opd' => 'Dinas Beta',
            'opd_id' => $this->opdB->id,
            'sub_opd_id' => null,
            'luas' => 3000,
            'status_pencatatan' => 'TERCATAT_KIB_A',
            'created_at' => '2026-12-01 08:00:00',
        ]);

        DB::table('proses_aset')->insert([
            ['id_proses' => 101, 'id_aset' => $this->asetA1Id, 'id_status' => 1, 'tanggal_proses' => '2026-12-10', 'tgl_mulai' => '2026-12-10', 'created_at' => '2026-12-10 09:00:00'],
            ['id_proses' => 102, 'id_aset' => $this->asetA2Id, 'id_status' => 1, 'tanggal_proses' => '2026-12-11', 'tgl_mulai' => '2026-12-11', 'created_at' => '2026-12-11 09:00:00'],
            ['id_proses' => 103, 'id_aset' => $this->asetB1Id, 'id_status' => 2, 'tanggal_proses' => '2026-12-12', 'tgl_mulai' => '2026-12-12', 'created_at' => '2026-12-12 09:00:00'],
        ]);

        DB::table('dokumen_aset')->insert([
            ['id_dokumen' => 201, 'id_aset' => $this->asetA1Id, 'jenis_dokumen' => 'SKPT Uji token=DOC_SECRET_A1', 'uploaded_at' => '2026-12-10 10:00:00'],
        ]);
        DB::table('pengamanan_fisik')->insert([
            ['id_pengamanan' => 301, 'id_aset' => $this->asetB1Id, 'catatan' => 'Pengamanan B1', 'tgl_cek' => '2026-12-12'],
        ]);

        // Seed audit_logs termasuk user yang berpindah OPD, entity users, unmappable entity, & kredensial rahasia
        $movedActor = User::factory()->create([
            'name' => 'Pelaku Pindah OPD',
            'role' => UserRole::OPD,
            'opd_id' => $this->opdB->id, // Saat ini sudah pindah ke OPD B!
            'email' => 'moved.actor@test.local',
        ]);

        DB::table('audit_logs')->insert([
            [
                'id' => 1,
                'user_id' => $movedActor->id,
                'action' => 'update',
                'entity' => 'aset_tanah',
                'entity_id' => $this->asetA1Id, // Milik OPD A (KPB A1)!
                'old_data' => json_encode(['nama_aset' => 'Tanah Alpha Unit 1', 'password' => 'RAHASIA_OLD_A1']),
                'new_data' => json_encode(['nama_aset' => 'Tanah Alpha Unit 1 token=RAHASIA_NEW_A1']),
                'ip_address' => '10.99.88.77',
                'user_agent' => 'SecretAgent/9.9',
                'created_at' => '2026-12-15 10:00:00',
            ],
            [
                'id' => 2,
                'user_id' => $this->userOpdA->id,
                'action' => 'update',
                'entity' => 'users',
                'entity_id' => $this->userOpdA->id,
                'old_data' => json_encode(['password' => 'SUPER_SECRET_USER_PWD']),
                'new_data' => json_encode(['email' => 'leaked.email@test.local']),
                'ip_address' => '10.11.22.33',
                'user_agent' => 'BrowserRahasia/1.0',
                'created_at' => '2026-12-16 10:00:00',
            ],
            [
                'id' => 3,
                'user_id' => $this->userOpdA->id,
                'action' => 'update',
                'entity' => 'proses_aset',
                'entity_id' => 99999, // Tidak terpetakan ke aset manapun!
                'old_data' => json_encode(['id_aset' => 99999]),
                'new_data' => json_encode(['id_aset' => 99999]),
                'ip_address' => '10.22.33.44',
                'user_agent' => 'OrphanAgent',
                'created_at' => '2026-12-17 10:00:00',
            ],
            [
                'id' => 4,
                'user_id' => $this->userKpbA2->id,
                'action' => 'update',
                'entity' => 'proses_aset',
                'entity_id' => 102, // Milik OPD A, KPB A2
                'old_data' => json_encode(['keterangan' => 'lama']),
                'new_data' => json_encode(['keterangan' => 'baru']),
                'ip_address' => '10.33.44.55',
                'user_agent' => 'AgentA2',
                'created_at' => '2026-12-18 10:00:00',
            ],
            [
                'id' => 5,
                'user_id' => $this->userOpdB->id,
                'action' => 'create',
                'entity' => 'pengamanan_fisik',
                'entity_id' => 301, // Milik OPD B
                'old_data' => null,
                'new_data' => json_encode(['catatan' => 'Pagar B1']),
                'ip_address' => '10.44.55.66',
                'user_agent' => 'AgentB1',
                'created_at' => '2026-12-19 10:00:00',
            ],
            [
                'id' => 6,
                'user_id' => $this->userKpbA1->id,
                'action' => 'create',
                'entity' => 'dokumen_aset',
                'entity_id' => 201, // Milik OPD A, KPB A1
                'old_data' => null,
                'new_data' => json_encode(['jenis_dokumen' => 'SKPT token=RAHASIA_DOK']),
                'ip_address' => '10.55.66.77',
                'user_agent' => 'AgentDok',
                'created_at' => '2026-12-20 10:00:00',
            ],
        ]);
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
        if (!Schema::hasTable('status_proses')) {
            Schema::create('status_proses', function (Blueprint $table) {
                $table->increments('id_status');
                $table->string('nama_status', 100);
                $table->integer('urutan');
                $table->string('warna', 30)->nullable();
                $table->string('kategori', 255)->nullable();
            });
        }
        if (!Schema::hasTable('kecamatan')) {
            Schema::create('kecamatan', function (Blueprint $table) {
                $table->id();
                $table->string('nama');
            });
        }
        if (!Schema::hasTable('aset_tanah')) {
            Schema::create('aset_tanah', function (Blueprint $table) {
                $table->increments('id_aset');
                $table->string('kode_aset', 50)->nullable();
                $table->string('nama_aset', 150)->nullable();
                $table->string('opd', 150)->nullable();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->unsignedBigInteger('sub_opd_id')->nullable();
                $table->unsignedBigInteger('kecamatan_id')->nullable();
                $table->decimal('luas', 15, 2)->nullable();
                $table->text('alamat')->nullable();
                $table->string('status_pencatatan', 50)->default('TERCATAT_KIB_A');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('proses_aset')) {
            Schema::create('proses_aset', function (Blueprint $table) {
                $table->increments('id_proses');
                $table->unsignedInteger('id_aset');
                $table->unsignedInteger('id_status');
                $table->date('tanggal_proses')->nullable();
                $table->date('tgl_mulai')->nullable();
                $table->date('tgl_selesai')->nullable();
                $table->text('keterangan')->nullable();
                $table->integer('durasi_hari')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('dokumen_aset')) {
            Schema::create('dokumen_aset', function (Blueprint $table) {
                $table->increments('id_dokumen');
                $table->unsignedInteger('id_aset');
                $table->string('jenis_dokumen', 120);
                $table->dateTime('uploaded_at')->nullable();
            });
        }
        if (!Schema::hasTable('pengamanan_fisik')) {
            Schema::create('pengamanan_fisik', function (Blueprint $table) {
                $table->increments('id_pengamanan');
                $table->unsignedInteger('id_aset');
                $table->text('catatan')->nullable();
                $table->date('tgl_cek')->nullable();
            });
        }
        if (!Schema::hasTable('sipat_target_sertifikat')) {
            Schema::create('sipat_target_sertifikat', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('aset_tanah_id')->nullable();
                $table->integer('tahun')->nullable();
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
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->dateTime('created_at')->nullable();
            });
        }
        if (!Schema::hasTable('vehicles')) {
            Schema::create('vehicles', function (Blueprint $table) {
                $table->id();
                $table->string('no_polisi', 50)->nullable();
                $table->string('opd', 150)->nullable();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->unsignedBigInteger('sub_opd_id')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('elabel_bpkb')) {
            Schema::create('elabel_bpkb', function (Blueprint $table) {
                $table->increments('id');
                $table->string('status', 50)->default('Tersedia');
            });
        }
        if (!Schema::hasTable('elabel_sertifikat_tanah')) {
            Schema::create('elabel_sertifikat_tanah', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nibar', 100)->nullable();
            });
        }
        if (!Schema::hasTable('elabel_surat_penyerahan')) {
            Schema::create('elabel_surat_penyerahan', function (Blueprint $table) {
                $table->increments('id');
                $table->string('nibar', 100)->nullable();
            });
        }
    }

    private function assertNoSensitiveFieldsInLogs(array $recentLogs, string $context): void
    {
        $encoded = json_encode($recentLogs);
        $forbiddenKeys = ['old_data', 'new_data', 'ip_address', 'user_agent', 'email'];
        $forbiddenValues = [
            'RAHASIA_OLD_A1',
            'RAHASIA_NEW_A1',
            'SUPER_SECRET_USER_PWD',
            'RAHASIA_DOK',
            'DOC_SECRET_A1',
            '10.99.88.77',
            '10.11.22.33',
            'SecretAgent/9.9',
            'BrowserRahasia/1.0',
            'leaked.email@test.local',
        ];

        foreach ($recentLogs as $row) {
            $arr = (array) $row;
            foreach ($forbiddenKeys as $key) {
                $this->assertArrayNotHasKey($key, $arr, "Key sensitif '{$key}' bocor pada {$context}.");
            }
            $this->assertNotSame('users', $arr['entity'] ?? null, "Entity 'users' tidak boleh muncul pada {$context}.");
        }

        foreach ($forbiddenValues as $secret) {
            $this->assertStringNotContainsString($secret, (string) $encoded, "Nilai sensitif '{$secret}' bocor pada {$context}.");
        }
    }

    public function test_sipat_dashboard_strips_sensitive_columns_and_sets_private_no_store(): void
    {
        foreach ([$this->superadmin, $this->admin, $this->userOpdA, $this->userOpdB, $this->userKpbA1, $this->userKpbA2] as $actor) {
            $res = $this->actingAs($actor)->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest']);
            $res->assertOk();

            $cacheControl = strtolower((string) $res->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);

            $data = $res->json();
            $this->assertNoSensitiveFieldsInLogs($data['recentLogs'] ?? [], $actor->email);
        }

        // HTML juga aman
        $html = $this->actingAs($this->userOpdA)->get(route('sipat.dashboard'));
        $html->assertOk();
        $html->assertDontSee('RAHASIA_OLD_A1');
        $html->assertDontSee('10.99.88.77');
        $html->assertDontSee('SUPER_SECRET_USER_PWD');
    }

    public function test_object_ownership_scoping_handles_moved_actor_and_unmappable_logs(): void
    {
        // Pelaku pindah dari OPD A ke OPD B -> OPD B TIDAK boleh melihat log ID 1 (milik aset OPD A)
        $opdBLogs = $this->actingAs($this->userOpdB)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('recentLogs');

        $opdBIds = array_column($opdBLogs, 'id');
        $this->assertContains(5, $opdBIds); // pengamanan_fisik milik aset B1
        $this->assertNotContains(1, $opdBIds); // aset A1 meski pelaku kini di OPD B
        $this->assertNotContains(2, $opdBIds); // entity users
        $this->assertNotContains(3, $opdBIds); // unmappable
        $this->assertNotContains(4, $opdBIds); // milik KPB A2 (OPD A)
        $this->assertNotContains(6, $opdBIds); // dokumen milik aset A1

        // OPD A melihat ID 1, 4, 6 (milik OPD A), TIDAK melihat ID 2 (users), 3 (unmappable), 5 (OPD B)
        $opdALogs = $this->actingAs($this->userOpdA)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('recentLogs');
        $opdAIds = array_column($opdALogs, 'id');
        sort($opdAIds);
        $this->assertSame([1, 4, 6], $opdAIds);

        // KPB A1 hanya melihat ID 1 dan 6; KPB A2 hanya melihat ID 4
        $kpbA1Ids = array_column(
            $this->actingAs($this->userKpbA1)->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])->json('recentLogs'),
            'id'
        );
        sort($kpbA1Ids);
        $this->assertSame([1, 6], $kpbA1Ids);

        $kpbA2Ids = array_column(
            $this->actingAs($this->userKpbA2)->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])->json('recentLogs'),
            'id'
        );
        $this->assertSame([4], $kpbA2Ids);
    }

    public function test_null_unit_users_never_read_or_poison_global_cache_and_legacy_cache_is_ignored(): void
    {
        // Legacy poisoned cache wajib diabaikan oleh versi kunci v2
        Cache::put('sipat_dashboard_stats_global', ['totalAset' => 999999, 'recentLogs' => [['id' => 999, 'old_data' => 'POISON']]], 600);
        Cache::put("sipat_dashboard_stats_opd_{$this->opdA->id}", ['totalAset' => 888888], 600);

        // 1. Cache dingin: user null mengakses lebih dulu
        $nullOpdRes = $this->actingAs($this->userOpdNull)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertSame(0, $nullOpdRes['totalAset']);
        $this->assertSame([], $nullOpdRes['recentLogs']);

        $nullKpbRes = $this->actingAs($this->userKpbNull)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertSame(0, $nullKpbRes['totalAset']);
        $this->assertSame([], $nullKpbRes['recentLogs']);

        // 2. Superadmin sesudahnya tetap melihat 3 aset (bukan 0 dan bukan 999999)
        $saRes = $this->actingAs($this->superadmin)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertSame(3, $saRes['totalAset']);

        // 3. Cache hangat: user null tetap 0
        $nullOpdWarm = $this->actingAs($this->userOpdNull)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertSame(0, $nullOpdWarm['totalAset']);
        $this->assertSame([], $nullOpdWarm['recentLogs']);

        // 4. OPD A tidak teracuni legacy cache 888888
        $opdARes = $this->actingAs($this->userOpdA)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json();
        $this->assertSame(2, $opdARes['totalAset']);
    }

    public function test_fallback_proses_aset_is_strictly_scoped_and_sanitized(): void
    {
        DB::table('audit_logs')->delete();

        $opdALogs = $this->actingAs($this->userOpdA)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('recentLogs');
        $this->assertSame([102, 101], array_column($opdALogs, 'id'));
        $this->assertNoSensitiveFieldsInLogs($opdALogs, 'fallback opdA');

        $kpbA1Logs = $this->actingAs($this->userKpbA1)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('recentLogs');
        $this->assertSame([101], array_column($kpbA1Logs, 'id'));

        $nullLogs = $this->actingAs($this->userOpdNull)
            ->getJson(route('sipat.dashboard'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->json('recentLogs');
        $this->assertSame([], $nullLogs);
    }

    public function test_cache_invalidation_covers_kpb_without_flushing_unrelated_keys(): void
    {
        Cache::put('unrelated_setting_key', 'STAY_ALIVE', 600);
        $service = app(SipatService::class);

        $this->assertSame(2, $service->getDashboardStats($this->userOpdA)['totalAset']);
        $beforeKpb = $service->getDashboardStats($this->userKpbA1);
        $this->assertSame(1, $beforeKpb['totalAset']);

        DB::table('aset_tanah')->insert([
            'kode_aset' => 'NIB-A1-NEW',
            'nama_aset' => 'Tanah Baru KPB A1',
            'opd' => 'Dinas Alpha',
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $this->kpbA1->id,
            'luas' => 500,
            'status_pencatatan' => 'TERCATAT_KIB_A',
        ]);

        $service->invalidateDashboardCache(null, $this->kpbA1->id);

        $afterKpb = $service->getDashboardStats($this->userKpbA1);
        $this->assertSame(2, $afterKpb['totalAset']);
        $this->assertSame(3, $service->getDashboardStats($this->userOpdA)['totalAset'], 'parent OPD');
        $this->assertSame('STAY_ALIVE', Cache::get('unrelated_setting_key'));

        // Global invalidation (tanpa argumen) juga memutus cache KPB A2 lewat epoch version
        $beforeKpbA2 = $service->getDashboardStats($this->userKpbA2);
        $this->assertSame(1, $beforeKpbA2['totalAset']);

        DB::table('aset_tanah')->insert([
            'kode_aset' => 'NIB-A2-NEW',
            'nama_aset' => 'Tanah Baru KPB A2',
            'opd' => 'Dinas Alpha',
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $this->kpbA2->id,
            'luas' => 600,
            'status_pencatatan' => 'TERCATAT_KIB_A',
        ]);
        $service->invalidateDashboardCache();

        $afterKpbA2 = $service->getDashboardStats($this->userKpbA2);
        $this->assertSame(2, $afterKpbA2['totalAset']);
        $this->assertSame('STAY_ALIVE', Cache::get('unrelated_setting_key'));
    }

    public function test_cache_invalidation_handles_unknown_sub_opd_safely_without_touching_unrelated_cache(): void
    {
        Cache::put('unrelated_setting_key', 'STAY_ALIVE', 600);
        $service = app(SipatService::class);

        $this->assertSame(2, $service->getDashboardStats($this->userOpdA)['totalAset']);
        $this->assertSame(1, $service->getDashboardStats($this->userKpbA1)['totalAset']);
        $this->assertSame(3, $service->getDashboardStats($this->superadmin)['totalAset']);
        $this->assertSame(3, $service->getPortalDashboardStats()['totalAset']);

        DB::table('aset_tanah')->insert([
            'kode_aset' => 'NIB-UNKNOWN-SUB',
            'nama_aset' => 'Tanah Uji Subunit Tak Dikenal',
            'opd' => 'Dinas Alpha',
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $this->kpbA1->id,
            'luas' => 400,
            'status_pencatatan' => 'TERCATAT_KIB_A',
        ]);

        // Subunit tidak ada di sub_opds -> wajib fallback ke bump epoch version tanpa Cache::flush()
        $service->invalidateDashboardCache(null, 999999);

        $this->assertSame(2, $service->getDashboardStats($this->userKpbA1)['totalAset']);
        $this->assertSame(3, $service->getDashboardStats($this->userOpdA)['totalAset']);
        $this->assertSame(4, $service->getDashboardStats($this->superadmin)['totalAset']);
        $this->assertSame(4, $service->getPortalDashboardStats()['totalAset']);
        $this->assertSame('STAY_ALIVE', Cache::get('unrelated_setting_key'));
    }

    public function test_portal_stats_remain_global_even_when_authenticated_as_opd_and_exclude_recent_logs(): void
    {
        $this->actingAs($this->userOpdA);
        $portalStats = app(UnifiedAssetSearchService::class)->getPortalStats();

        $this->assertSame(3, $portalStats['total_tanah']);
        $this->assertSame(3, $portalStats['sertifikasi']['total']);

        $publicSipat = app(SipatService::class)->getPortalDashboardStats();
        $this->assertSame(3, $publicSipat['totalAset']);
        $this->assertSame([], $publicSipat['recentLogs']);
    }
}
