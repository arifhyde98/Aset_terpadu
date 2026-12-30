<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class Phase1bB1LegacyAuditLogsConsolidationTest extends TestCase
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

        foreach (['activities', 'audit_logs', 'elabel_activity_logs'] as $tbl) {
            if (Schema::hasTable($tbl)) {
                DB::table($tbl)->delete();
            }
        }

        $opd = Opd::create(['nama' => 'OPD Audit Uji', 'singkatan' => 'OAU', 'aktif' => true]);

        $this->superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN, 'email' => 'sa.legacy@test.local']);
        $this->admin = User::factory()->create(['role' => UserRole::ADMIN, 'email' => 'adm.legacy@test.local']);
        $this->adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP, 'email' => 'aa.legacy@test.local']);
        $this->opdUser = User::factory()->create(['role' => UserRole::OPD, 'opd_id' => $opd->id, 'email' => 'opd.legacy@test.local']);
        $this->kpbUser = User::factory()->create(['role' => UserRole::KPB, 'opd_id' => $opd->id, 'email' => 'kpb.legacy@test.local']);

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
    }

    public function test_role_matrix_restricts_legacy_audit_logs_to_superadmin(): void
    {
        DB::table('audit_logs')->insert([
            'id' => 50,
            'user_id' => $this->superadmin->id,
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 12,
            'old_data' => json_encode(['nama_aset' => 'Tanah Lama']),
            'new_data' => json_encode(['nama_aset' => 'Tanah Baru']),
            'created_at' => '2026-12-20 10:00:00',
        ]);

        // Guest
        $this->get(route('master.logs.index'))->assertRedirect(route('login'));
        $this->getJson(route('master.logs.show', ['id' => 50]))->assertUnauthorized();

        // Admin, OPD, KPB ditolak (redirect ke home sesuai CheckRole)
        foreach ([$this->admin, $this->opdUser, $this->kpbUser] as $denied) {
            $this->actingAs($denied)->get(route('master.logs.index'))->assertRedirect(route('home'));
            $this->actingAs($denied)->getJson(route('master.logs.show', ['id' => 50]))->assertRedirect(route('home'));
        }

        // Admin Arsip ditolak 403
        $this->actingAs($this->adminArsip)->get(route('master.logs.index'))->assertForbidden();
        $this->actingAs($this->adminArsip)->getJson(route('master.logs.show', ['id' => 50]))->assertForbidden();
    }

    public function test_superadmin_index_redirects_to_unified_sipat_activities_with_private_no_store(): void
    {
        $res = $this->actingAs($this->superadmin)->get(route('master.logs.index', [
            'search' => 'Tanah Uji',
            'entity' => 'users',
            'action' => 'update',
        ]));

        $res->assertRedirect(route('activities.index', [
            'module' => 'sipat',
            'search' => 'Tanah Uji',
        ]));

        $cc = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cc);
        $this->assertStringContainsString('private', $cc);
    }

    public function test_superadmin_detail_uses_activity_log_service_only_audit_logs_and_sanitizes_r21(): void
    {
        // Collision ID 77 antara activities dan audit_logs
        DB::table('activities')->insert([
            'id' => 77,
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'REKAMAN_ACTIVITIES_BUKAN_AUDIT_LOGS',
            'type' => 'info',
            'created_at' => '2026-12-20 10:00:00',
            'updated_at' => '2026-12-20 10:00:00',
        ]);

        DB::table('audit_logs')->insert([
            'id' => 77,
            'user_id' => null,
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 777,
            'old_data' => json_encode([
                'nama_aset' => 'Tanah Audit token=INLINE_SECRET_OLD',
                'password' => 'PWD_SECRET_77',
                'nested' => [
                    'apiKey' => 'APIKEY_SECRET_77',
                    'sessionId' => 'SESS_SECRET_77',
                    'privateKey' => 'PRIV_SECRET_77',
                ],
            ]),
            'new_data' => json_encode([
                'nama_aset' => 'Tanah Audit Baru',
                'ok' => 'publik',
            ]),
            'ip_address' => '192.0.2.77',
            'user_agent' => 'LegacyUA/1.0',
            'created_at' => '2026-12-20 11:00:00',
        ]);

        // JSON rusak
        DB::table('audit_logs')->insert([
            'id' => 78,
            'user_id' => null,
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 778,
            'old_data' => '{broken-json-secret=RAW_BROKEN_SECRET',
            'new_data' => null,
            'created_at' => '2026-12-20 12:00:00',
        ]);

        // ID tidak valid -> 422
        foreach (['0', '-1', 'abc'] as $badId) {
            $badRes = $this->actingAs($this->superadmin)->getJson(route('master.logs.show', ['id' => $badId]));
            $badRes->assertStatus(422);
            $this->assertStringContainsString('no-store', strtolower((string) $badRes->headers->get('Cache-Control')));
        }

        // ID tidak ditemukan -> 404
        $this->actingAs($this->superadmin)->getJson(route('master.logs.show', ['id' => 999999]))->assertNotFound();

        // Detail valid -> sumber audit_logs, sanitasi R2.1, tanpa ip/ua/Sistem
        $res = $this->actingAs($this->superadmin)->getJson(route('master.logs.show', ['id' => 77]));
        $res->assertOk();
        $cc = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cc);
        $this->assertStringContainsString('private', $cc);

        $data = $res->json('data');
        $this->assertSame('audit_logs', $data['source']);
        $this->assertSame(77, $data['id']);
        $this->assertArrayNotHasKey('ip_address', $data);
        $this->assertArrayNotHasKey('user_agent', $data);
        $this->assertSame('Pelaku tidak diketahui', $data['actor']['name']);
        $this->assertNotSame('Sistem', $data['actor']['name']);

        $rawJson = $res->getContent();
        $this->assertStringNotContainsString('REKAMAN_ACTIVITIES_BUKAN_AUDIT_LOGS', $rawJson);
        foreach (['INLINE_SECRET_OLD', 'PWD_SECRET_77', 'APIKEY_SECRET_77', 'SESS_SECRET_77', 'PRIV_SECRET_77', '192.0.2.77', 'LegacyUA/1.0'] as $secret) {
            $this->assertStringNotContainsString($secret, $rawJson);
        }
        $this->assertSame('[DISAMARKAN]', $data['before_data']['password']);
        $this->assertSame('[DISAMARKAN]', $data['before_data']['nested']['apiKey']);
        $this->assertSame('[DISAMARKAN]', $data['before_data']['nested']['sessionId']);
        $this->assertSame('[DISAMARKAN]', $data['before_data']['nested']['privateKey']);

        // JSON rusak tidak bocor
        $broken = $this->actingAs($this->superadmin)->getJson(route('master.logs.show', ['id' => 78]));
        $broken->assertOk();
        $this->assertSame('invalid_json', $broken->json('data.before_status'));
        $this->assertNull($broken->json('data.before_data'));
        $this->assertStringNotContainsString('RAW_BROKEN_SECRET', $broken->getContent());
    }
}
