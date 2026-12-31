<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Opd;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use DatabaseTransactions;

    private User $superadmin;
    private User $admin;
    private User $adminArsip;
    private User $opdUserA;
    private User $opdUserB;
    private User $kpbUser;

    /**
     * Verifikasi isolasi ketat SEBELUM persiapan skema atau mutasi apa pun (R1.3).
     */
    protected function setUpTraits()
    {
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureSqliteTestSchema();
        return parent::setUpTraits();
    }

    protected function setUp(): void
    {
        parent::setUp();

        IsolatedDatabaseGuard::assertCurrentConnectionSafe();

        // Bersihkan seluruh tabel log dalam transaksi tes agar dataset deterministik.
        DB::table('activities')->delete();
        if (Schema::hasTable('audit_logs')) {
            DB::table('audit_logs')->delete();
        }
        if (Schema::hasTable('elabel_activity_logs')) {
            DB::table('elabel_activity_logs')->delete();
        }

        $opdA = Opd::create(['nama' => 'OPD Uji Alpha', 'singkatan' => 'OUA', 'aktif' => true]);
        $opdB = Opd::create(['nama' => 'OPD Uji Beta', 'singkatan' => 'OUB', 'aktif' => true]);

        $this->superadmin = User::factory()->create([
            'name' => 'Superadmin Uji',
            'email' => 'superadmin.activity@test.local',
            'role' => UserRole::SUPERADMIN,
        ]);
        $this->admin = User::factory()->create([
            'name' => 'Admin Aset Uji',
            'email' => 'admin.activity@test.local',
            'role' => UserRole::ADMIN,
        ]);
        $this->adminArsip = User::factory()->create([
            'name' => 'Admin Arsip Uji',
            'email' => 'adminarsip.activity@test.local',
            'role' => UserRole::ADMIN_ARSIP,
        ]);
        $this->opdUserA = User::factory()->create([
            'name' => 'Operator OPD Alpha',
            'email' => 'opda.activity@test.local',
            'role' => UserRole::OPD,
            'opd_id' => $opdA->id,
        ]);
        $this->opdUserB = User::factory()->create([
            'name' => 'Operator OPD Beta',
            'email' => 'opdb.activity@test.local',
            'role' => UserRole::OPD,
            'opd_id' => $opdB->id,
        ]);
        $this->kpbUser = User::factory()->create([
            'name' => 'Operator KPB Uji',
            'email' => 'kpb.activity@test.local',
            'role' => UserRole::KPB,
            'opd_id' => $opdA->id,
        ]);

        // Bersihkan log observer dari pembuatan user/opd fixture di atas
        DB::table('activities')->delete();
    }

    private function ensureSqliteTestSchema(): void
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

    public function test_authorization_matrix_for_index_detail_and_clear(): void
    {
        $actId = DB::table('activities')->insertGetId([
            'user_id' => $this->opdUserA->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Log Uji Otorisasi',
            'type' => 'info',
            'created_at' => '2026-12-20 10:00:00',
            'updated_at' => '2026-12-20 10:00:00',
        ]);

        // Guest
        $this->get(route('activities.index'))->assertRedirect(route('login'));
        $this->getJson(route('activities.show', ['source' => 'activities', 'id' => $actId]))->assertUnauthorized();
        $this->delete(route('activities.clear'))->assertRedirect(route('login'));

        // Admin, OPD, KPB diarahkan keluar (CheckRole)
        foreach ([$this->admin, $this->opdUserA, $this->kpbUser] as $nonSuperadmin) {
            $this->actingAs($nonSuperadmin)->get(route('activities.index'))->assertRedirect(route('home'));
            $this->actingAs($nonSuperadmin)->getJson(route('activities.show', ['source' => 'activities', 'id' => $actId]))->assertRedirect(route('home'));
            $this->actingAs($nonSuperadmin)->delete(route('activities.clear'), ['modules' => ['erandis' => '1']])->assertRedirect(route('home'));
        }

        // Admin Arsip ditolak 403
        $this->actingAs($this->adminArsip)->get(route('activities.index'))->assertForbidden();
        $this->actingAs($this->adminArsip)->getJson(route('activities.show', ['source' => 'activities', 'id' => $actId]))->assertForbidden();
        $this->actingAs($this->adminArsip)->delete(route('activities.clear'), ['modules' => ['erandis' => '1']])->assertForbidden();

        // Superadmin dapat melihat daftar & detail, tetapi ditolak 403 pada clear
        $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk();
        $this->actingAs($this->superadmin)->getJson(route('activities.show', ['source' => 'activities', 'id' => $actId]))->assertOk();
        $this->actingAs($this->superadmin)->delete(route('activities.clear'), ['modules' => ['erandis' => '1']])->assertForbidden();
    }

    public function test_clear_endpoint_is_disabled_and_never_modifies_any_source_table(): void
    {
        DB::table('activities')->insert([
            'id' => 101,
            'user_id' => $this->opdUserA->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Data Kendaraan Penting',
            'type' => 'success',
            'created_at' => '2026-12-20 08:00:00',
            'updated_at' => '2026-12-20 08:00:00',
        ]);
        DB::table('activities')->insert([
            'id' => 102,
            'user_id' => $this->opdUserB->id,
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => 'Setoran RKUD Penting',
            'type' => 'update',
            'created_at' => '2026-12-20 09:00:00',
            'updated_at' => '2026-12-20 09:00:00',
        ]);
        DB::table('audit_logs')->insert([
            'id' => 101,
            'user_id' => $this->opdUserA->id,
            'action' => 'create',
            'entity' => 'aset_tanah',
            'entity_id' => 5,
            'new_data' => json_encode(['nama_aset' => 'Tanah Negara']),
            'created_at' => '2026-12-20 10:00:00',
        ]);
        DB::table('elabel_activity_logs')->insert([
            'id' => 101,
            'user_id' => $this->admin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Arsip BPKB Penting',
            'created_at' => '2026-12-20 11:00:00',
        ]);

        $snapshotBefore = [
            'activities' => DB::table('activities')->orderBy('id')->get()->toArray(),
            'audit_logs' => DB::table('audit_logs')->orderBy('id')->get()->toArray(),
            'elabel_activity_logs' => DB::table('elabel_activity_logs')->orderBy('id')->get()->toArray(),
        ];

        $payloads = [
            ['modules' => ['erandis' => '1']],
            ['modules' => ['sipat' => '1']],
            ['modules' => ['elabel' => '1']],
            ['modules' => ['erandis' => '1', 'sipat' => '1', 'elabel' => '1']],
            [],
            ['modules' => ['invalid_module' => '1']],
        ];

        foreach ($payloads as $payload) {
            $this->actingAs($this->superadmin)
                ->delete(route('activities.clear'), $payload)
                ->assertForbidden();

            $this->actingAs($this->superadmin)
                ->deleteJson(route('activities.clear'), $payload)
                ->assertForbidden()
                ->assertJsonStructure(['message']);
        }

        // Pastikan tidak ada tombol/form/skrip hapus di HTML
        $html = $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('activities/clear', $html);
        $this->assertStringNotContainsString('Bersihkan Log', $html);
        $this->assertStringNotContainsString('clear-logs-confirm', $html);

        $snapshotAfter = [
            'activities' => DB::table('activities')->orderBy('id')->get()->toArray(),
            'audit_logs' => DB::table('audit_logs')->orderBy('id')->get()->toArray(),
            'elabel_activity_logs' => DB::table('elabel_activity_logs')->orderBy('id')->get()->toArray(),
        ];

        $this->assertEquals($snapshotBefore, $snapshotAfter);
    }

    public function test_classification_colliding_ids_counts_and_detail_routing(): void
    {
        // ID = 10 bertabrakan di ketiga tabel sekaligus
        DB::table('activities')->insert([
            'id' => 10,
            'user_id' => $this->opdUserA->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Kendaraan memiliki sertifikat uji STNK',
            'type' => 'info',
            'created_at' => '2026-12-21 12:00:00',
            'updated_at' => '2026-12-21 12:00:00',
        ]);
        DB::table('audit_logs')->insert([
            'id' => 10,
            'user_id' => $this->opdUserB->id,
            'action' => 'create',
            'entity' => 'aset_tanah',
            'entity_id' => 77,
            'new_data' => json_encode(['nama_aset' => 'Tanah Collide 10']),
            'created_at' => '2026-12-21 12:00:00',
        ]);
        DB::table('elabel_activity_logs')->insert([
            'id' => 10,
            'user_id' => $this->admin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Arsip eLABEL Collide 10',
            'created_at' => '2026-12-21 12:00:00',
        ]);

        // Pemanfaatan BMD memakai module_id=2 namun harus masuk pemanfaatan, bukan sipat
        DB::table('activities')->insert([
            'id' => 11,
            'user_id' => $this->opdUserA->id,
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => 'Memverifikasi setoran RKUD [STS-001]',
            'type' => 'update',
            'created_at' => '2026-12-21 11:00:00',
            'updated_at' => '2026-12-21 11:00:00',
        ]);

        // Modul bangunan -> other
        DB::table('activities')->insert([
            'id' => 12,
            'user_id' => $this->opdUserB->id,
            'module_id' => 4,
            'module_key' => 'bangunan',
            'description' => 'Menambahkan gedung KIB C',
            'type' => 'create',
            'created_at' => '2026-12-21 10:00:00',
            'updated_at' => '2026-12-21 10:00:00',
        ]);

        // Konflik module_key=erandis & module_id=2 -> other
        DB::table('activities')->insert([
            'id' => 13,
            'user_id' => null,
            'module_id' => 2,
            'module_key' => 'erandis',
            'description' => 'Log ambigu modul konflik',
            'type' => 'info',
            'created_at' => null,
            'updated_at' => null,
        ]);

        // User terhapus (user_id tidak ada di users; gunakan audit_logs yang tidak memiliki FK ketat di MySQL)
        DB::table('audit_logs')->insert([
            'id' => 14,
            'user_id' => 999999,
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 14,
            'new_data' => json_encode(['nama_aset' => 'Log dari user sudah dihapus']),
            'created_at' => '2026-12-21 09:00:00',
        ]);

        $response = $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk();
        $counts = $response->viewData('counts');

        $this->assertSame(1, $counts['erandis']);
        $this->assertSame(2, $counts['sipat']); // audit_logs#10 + activities#14
        $this->assertSame(1, $counts['elabel']);
        $this->assertSame(1, $counts['pemanfaatan']);
        $this->assertSame(2, $counts['other']); // bangunan + konflik ambigu
        $this->assertSame(7, $counts['all']);
        $this->assertSame(
            $counts['all'],
            $counts['erandis'] + $counts['sipat'] + $counts['elabel'] + $counts['pemanfaatan'] + $counts['other']
        );

        // Pastikan timestamp NULL berada paling akhir & pelaku tidak diketahui tidak ditulis "Sistem"
        $items = $response->viewData('activities')->items();
        $last = end($items);
        $this->assertSame(13, $last->id);
        $this->assertNull($last->created_at);
        $this->assertSame('Pelaku tidak diketahui', $last->actor['name']);
        $this->assertSame('unknown', $last->actor['status']);

        $deletedActorRow = collect($items)->firstWhere('id', 14);
        $this->assertSame('deleted', $deletedActorRow->actor['status']);
        $this->assertStringContainsString('999999', $deletedActorRow->actor['name']);

        // Pastikan ID=10 di masing-masing sumber mengembalikan record yang tepat
        $dAct = $this->actingAs($this->superadmin)->getJson('/activities/activities/10')->assertOk();
        $this->assertSame('activities', $dAct->json('data.source'));
        $this->assertSame('erandis', $dAct->json('data.module_key'));
        $this->assertStringContainsString('sertifikat uji STNK', $dAct->json('data.description'));

        $dAud = $this->actingAs($this->superadmin)->getJson('/activities/audit_logs/10')->assertOk();
        $this->assertSame('audit_logs', $dAud->json('data.source'));
        $this->assertSame('sipat', $dAud->json('data.module_key'));
        $this->assertStringContainsString('Tanah Collide 10', $dAud->json('data.description'));

        $dEla = $this->actingAs($this->superadmin)->getJson('/activities/elabel_activity_logs/10')->assertOk();
        $this->assertSame('elabel_activity_logs', $dEla->json('data.source'));
        $this->assertSame('elabel', $dEla->json('data.module_key'));
        $this->assertStringContainsString('Arsip eLABEL Collide 10', $dEla->json('data.description'));
    }

    public function test_search_literal_wildcards_module_filter_and_pagination_reset(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            DB::table('activities')->insert([
                'user_id' => $this->opdUserA->id,
                'module_id' => 1,
                'module_key' => 'erandis',
                'description' => "Kendaraan rutin #{$i}",
                'type' => 'info',
                'created_at' => sprintf('2026-12-22 10:%02d:00', $i),
                'updated_at' => sprintf('2026-12-22 10:%02d:00', $i),
            ]);
        }

        // Literal wildcard % dan _
        DB::table('activities')->insert([
            'user_id' => $this->opdUserB->id,
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => 'Target 100% kode_uji khusus',
            'type' => 'success',
            'created_at' => '2026-12-22 11:00:00',
            'updated_at' => '2026-12-22 11:00:00',
        ]);

        // Contextual SIPAT audit_logs search
        DB::table('audit_logs')->insert([
            'user_id' => $this->opdUserB->id,
            'action' => 'create',
            'entity' => 'aset_tanah',
            'entity_id' => 88,
            'new_data' => json_encode(['nama_aset' => 'Lahan Puskesmas Donggala']),
            'created_at' => '2026-12-22 12:00:00',
        ]);

        // Maksimal 20 per halaman & rekonsiliasi penuh lintas halaman tanpa duplikasi/hilang
        $p1 = $this->actingAs($this->superadmin)->get(route('activities.index', ['page' => 1]))->assertOk();
        $p2 = $this->actingAs($this->superadmin)->get(route('activities.index', ['page' => 2]))->assertOk();

        $this->assertCount(20, $p1->viewData('activities')->items());
        $this->assertCount(7, $p2->viewData('activities')->items());

        $pairs = collect(array_merge($p1->viewData('activities')->items(), $p2->viewData('activities')->items()))
            ->map(fn ($item) => $item->source . ':' . $item->id)
            ->all();
        $this->assertCount(27, array_unique($pairs));

        // Link tab mempertahankan search dan membuang parameter page
        $htmlWithPageAndSearch = $this->actingAs($this->superadmin)
            ->get(route('activities.index', ['module' => 'all', 'search' => 'rutin', 'page' => 2]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('module=erandis&amp;search=rutin', $htmlWithPageAndSearch);
        $this->assertStringNotContainsString('module=erandis&amp;search=rutin&amp;page=2', $htmlWithPageAndSearch);

        // Pencarian literal %
        $searchPct = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => '100%']))->assertOk();
        $this->assertSame(1, $searchPct->viewData('counts')['all']);
        $this->assertSame(1, $searchPct->viewData('counts')['pemanfaatan']);

        // Pencarian literal _
        $searchUnder = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => 'kode_uji']))->assertOk();
        $this->assertSame(1, $searchUnder->viewData('counts')['all']);

        // Pencarian konteks audit_logs
        $searchSipat = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => 'Puskesmas Donggala']))->assertOk();
        $this->assertSame(1, $searchSipat->viewData('counts')['sipat']);

        // Pencarian berdasarkan email & nama pengguna
        $searchEmail = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => 'opdb.activity@test.local']))->assertOk();
        $this->assertSame(2, $searchEmail->viewData('counts')['all']);
    }

    public function test_detail_security_headers_validation_redaction_and_broken_json(): void
    {
        $id = DB::table('activities')->insertGetId([
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Update akun password=supersecret_inline <script>alert(1)</script>',
            'type' => 'warning',
            'old_data' => json_encode([
                'password' => 'OLD-SECRET-PW',
                'api_token' => 'OLD-TOKEN',
                'nested' => ['refresh_token' => 'OLD-REF'],
                'count' => 0,
                'active' => false,
                'empty_str' => '',
                'nullable' => null,
            ]),
            'new_data' => '{corrupt-raw-secret-token-value',
            'created_at' => '2026-12-23 09:00:00',
            'updated_at' => '2026-12-23 09:00:00',
        ]);

        // HTML list tidak membocorkan raw payload maupun rahasia
        $listHtml = $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('OLD-SECRET-PW', $listHtml);
        $this->assertStringNotContainsString('OLD-TOKEN', $listHtml);
        $this->assertStringNotContainsString('corrupt-raw-secret-token-value', $listHtml);
        $this->assertStringNotContainsString('supersecret_inline', $listHtml);
        $this->assertStringNotContainsString('data-before=', $listHtml);
        $this->assertStringNotContainsString('data-after=', $listHtml);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $listHtml);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $listHtml);

        // Pastikan view Riwayat Aktivitas tidak memakai innerHTML dan memiliki AbortController + requestId guard
        $bladeSource = (string) file_get_contents(resource_path('views/activities/index.blade.php'));
        $this->assertStringNotContainsString('innerHTML', $bladeSource);
        $this->assertStringContainsString('AbortController', $listHtml);
        $this->assertStringContainsString('activeRequestId', $listHtml);
        $this->assertStringContainsString('Coba Lagi', $listHtml);

        // Allowlist source & validasi ID
        $this->actingAs($this->superadmin)->getJson('/activities/users/1')
            ->assertStatus(422)
            ->assertHeader('Cache-Control');
        $this->actingAs($this->superadmin)->getJson('/activities/activities/0')->assertStatus(422);
        $this->actingAs($this->superadmin)->getJson('/activities/activities/-5')->assertStatus(422);
        $this->actingAs($this->superadmin)->getJson('/activities/activities/abc')->assertStatus(422);
        $this->actingAs($this->superadmin)->getJson('/activities/activities/987654321')
            ->assertNotFound()
            ->assertJson(['message' => 'Data aktivitas tidak ditemukan.']);

        // Detail valid: disamarkan, JSON rusak tidak bocor, Cache-Control private no-store
        $detail = $this->actingAs($this->superadmin)->getJson("/activities/activities/{$id}")->assertOk();
        $cacheControl = (string) $detail->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);

        $rawJson = (string) $detail->getContent();
        $this->assertStringNotContainsString('OLD-SECRET-PW', $rawJson);
        $this->assertStringNotContainsString('OLD-TOKEN', $rawJson);
        $this->assertStringNotContainsString('OLD-REF', $rawJson);
        $this->assertStringNotContainsString('corrupt-raw-secret-token-value', $rawJson);
        $this->assertStringNotContainsString('supersecret_inline', $rawJson);
        $this->assertStringNotContainsString('ip_address', $rawJson);
        $this->assertStringNotContainsString('user_agent', $rawJson);

        $this->assertSame('[DISAMARKAN]', $detail->json('data.before_data.password'));
        $this->assertSame('[DISAMARKAN]', $detail->json('data.before_data.nested.refresh_token'));
        $this->assertSame(0, $detail->json('data.before_data.count'));
        $this->assertFalse($detail->json('data.before_data.active'));
        $this->assertSame('', $detail->json('data.before_data.empty_str'));
        $this->assertNull($detail->json('data.before_data.nullable'));
        $this->assertSame('invalid_json', $detail->json('data.after_status'));
        $this->assertNull($detail->json('data.after_data'));
    }

    public function test_query_count_stays_constant_as_row_volume_grows(): void
    {
        $service = new ActivityLogService();

        for ($i = 1; $i <= 5; $i++) {
            DB::table('activities')->insert([
                'user_id' => $this->opdUserA->id,
                'module_id' => 1,
                'module_key' => 'erandis',
                'description' => "Small #{$i}",
                'type' => 'info',
                'created_at' => sprintf('2026-12-20 01:%02d:00', $i),
                'updated_at' => sprintf('2026-12-20 01:%02d:00', $i),
            ]);
        }

        $service->resetSchemaCache();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resSmall = $service->getPaginatedActivities('all', '', 1, '/activities', []);
        $queriesSmall = count(DB::getQueryLog());
        DB::disableQueryLog();

        for ($i = 6; $i <= 60; $i++) {
            DB::table('activities')->insert([
                'user_id' => $this->opdUserB->id,
                'module_id' => 1,
                'module_key' => 'erandis',
                'description' => "Large #{$i}",
                'type' => 'info',
                'created_at' => sprintf('2026-12-20 02:%02d:00', $i % 60),
                'updated_at' => sprintf('2026-12-20 02:%02d:00', $i % 60),
            ]);
        }

        $service->resetSchemaCache();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $resLarge = $service->getPaginatedActivities('all', '', 1, '/activities', []);
        $queriesLarge = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(5, $resSmall['counts']['all']);
        $this->assertSame(60, $resLarge['counts']['all']);
        $this->assertSame($queriesSmall, $queriesLarge, 'Jumlah kueri tidak boleh bertambah seiring jumlah baris.');
    }

    public function test_regression_writers_for_four_modules_are_readable_with_accurate_categories(): void
    {
        Activity::log('Tambah kendaraan dinas DN 1234 XY', 'success', Activity::MODULE_ERANDIS, 'erandis');
        Activity::logSipat('Perbarui aset tanah Kantor Bupati', 'warning');
        Activity::log('Verifikasi setoran RKUD [STS-999]', 'update', Activity::MODULE_SIPAT, 'pemanfaatan');
        ElabelActivityLog::create([
            'user_id' => $this->superadmin->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Registrasi BPKB DN 1234 XY',
        ]);

        $response = $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk();
        $counts = $response->viewData('counts');

        $this->assertSame(1, $counts['erandis']);
        $this->assertSame(1, $counts['sipat']);
        $this->assertSame(1, $counts['elabel']);
        $this->assertSame(1, $counts['pemanfaatan']);
        $this->assertSame(4, $counts['all']);
    }

    public function test_missing_optional_tables_are_handled_gracefully(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Pengujian drop tabel opsional hanya diizinkan pada SQLite :memory:.');
        }

        IsolatedDatabaseGuard::assertCurrentConnectionSafe(true);

        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('elabel_activity_logs');

        DB::table('activities')->insert([
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Hanya tabel activities yang tersedia',
            'type' => 'info',
            'created_at' => '2026-12-25 08:00:00',
            'updated_at' => '2026-12-25 08:00:00',
        ]);

        $service = new ActivityLogService();
        $result = $service->getPaginatedActivities('all', '', 1, '/activities', []);

        $this->assertSame(1, $result['counts']['all']);
        $this->assertSame(['audit_logs', 'elabel_activity_logs'], $result['unavailable_sources']);
        $this->assertNull($service->findDetail('audit_logs', 1));
    }

    /**
     * Reproduksi kasus regresi gabungan Audit Direktur R1 (R1.1 + R1.2):
     * activities module_id=2, module_key=pemanfaatan, type=update, old_data kosong,
     * deskripsi & new_data memuat token sintetis berlabel.
     */
    public function test_director_r1_combined_regression_pemanfaatan_update_token_and_label(): void
    {
        $textToken = 'SYNTH_TEXT_TOKEN_R1_9988';
        $jsonToken = 'SYNTH_JSON_TOKEN_R1_7766';

        $id = DB::table('activities')->insertGetId([
            'user_id' => $this->superadmin->id,
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => "Verifikasi setoran RKUD token={$textToken} untuk kontrak K-01",
            'type' => 'update',
            'old_data' => null,
            'new_data' => json_encode([
                'status' => 'lunas',
                'token' => $jsonToken,
            ]),
            'created_at' => '2026-12-26 10:00:00',
            'updated_at' => '2026-12-26 10:00:00',
        ]);

        // 1. HTML daftar: kedua token harus hilang, label Pembaruan Data tampil, Data Baru TIDAK muncul
        $listResp = $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk();
        $listHtml = (string) $listResp->getContent();
        $this->assertStringNotContainsString($textToken, $listHtml);
        $this->assertStringNotContainsString($jsonToken, $listHtml);
        $this->assertStringContainsString('[DISAMARKAN]', $listHtml);
        $this->assertStringContainsString('Verifikasi setoran RKUD', $listHtml);
        $this->assertStringContainsString('kontrak K-01', $listHtml);
        $this->assertStringContainsString('Pembaruan Data', $listHtml);
        $this->assertStringNotContainsString('Data Baru', $listHtml);

        // 2. JSON detail: kedua token harus hilang, label aksi update & status payload netral
        $detailResp = $this->actingAs($this->superadmin)->getJson("/activities/activities/{$id}")->assertOk();
        $detailRaw = (string) $detailResp->getContent();
        $this->assertStringNotContainsString($textToken, $detailRaw);
        $this->assertStringNotContainsString($jsonToken, $detailRaw);
        $this->assertSame('[DISAMARKAN]', $detailResp->json('data.after_data.token'));
        $this->assertSame('lunas', $detailResp->json('data.after_data.status'));
        $this->assertSame('update', $detailResp->json('data.action_key'));
        $this->assertSame('Pembaruan Data', $detailResp->json('data.action_label'));
        $this->assertSame('Data sesudah', $detailResp->json('data.payload_label'));

        // 3. Anti-oracle search: mencari nilai token yang disamarkan tidak boleh menampilkan baris tersebut
        $searchLeak = $this->actingAs($this->superadmin)
            ->get(route('activities.index', ['search' => $textToken]))
            ->assertOk();
        $this->assertSame(0, $searchLeak->viewData('counts')['all']);
        $this->assertCount(0, $searchLeak->viewData('activities')->items());

        // Pencarian positif non-rahasia tetap menemukan baris dengan token disamarkan
        $searchSafe = $this->actingAs($this->superadmin)
            ->get(route('activities.index', ['search' => 'kontrak K-01']))
            ->assertOk();
        $this->assertSame(1, $searchSafe->viewData('counts')['pemanfaatan']);
        $this->assertStringNotContainsString($textToken, (string) $searchSafe->getContent());
    }

    /**
     * R1.2: Verifikasi akurasi label aksi eksplisit vs label payload netral di ketiga sumber.
     */
    public function test_action_labels_are_separated_from_payload_presence_and_severity(): void
    {
        // activities: type warning (bukan aksi eksplisit) + hanya old_data -> label netral "Data sebelum" (BUKAN "Data Dihapus")
        DB::table('activities')->insert([
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Catatan peringatan satu sisi sebelum',
            'type' => 'warning',
            'old_data' => json_encode(['status' => 'lama']),
            'new_data' => null,
            'created_at' => '2026-12-27 10:03:00',
            'updated_at' => '2026-12-27 10:03:00',
        ]);

        // activities: type info + kedua sisi -> label netral "Perbandingan"
        DB::table('activities')->insert([
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Catatan info dua sisi',
            'type' => 'info',
            'old_data' => json_encode(['a' => 1]),
            'new_data' => json_encode(['a' => 2]),
            'created_at' => '2026-12-27 10:02:00',
            'updated_at' => '2026-12-27 10:02:00',
        ]);

        // audit_logs: action update + hanya new_data (JSON rusak) -> Pembaruan Data + Data sesudah
        DB::table('audit_logs')->insert([
            'user_id' => $this->superadmin->id,
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 55,
            'old_data' => null,
            'new_data' => '{broken-audit-secret-999',
            'created_at' => '2026-12-27 10:01:00',
        ]);

        // elabel_activity_logs: action create / delete eksplisit
        DB::table('elabel_activity_logs')->insert([
            'user_id' => $this->superadmin->id,
            'action' => 'delete',
            'module' => 'BPKB',
            'description' => 'Hapus arsip uji',
            'old_data' => json_encode(['plate' => 'DN 1 XY']),
            'new_data' => null,
            'created_at' => '2026-12-27 10:00:00',
        ]);

        $html = (string) $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Data Dihapus', $html);
        $this->assertStringNotContainsString('Data Baru', $html);
        $this->assertStringNotContainsString('broken-audit-secret-999', $html);
        $this->assertStringContainsString('Data sebelum', $html);
        $this->assertStringContainsString('Perbandingan', $html);
        $this->assertStringContainsString('Pembaruan Data', $html);
        $this->assertStringContainsString('Data sesudah', $html);
        $this->assertStringContainsString('Penghapusan Data', $html);
    }

    /**
     * R1.4: Uji kesetaraan urutan pagination antara jalur Top-K per sumber dan urutan kanonikal penuh.
     */
    public function test_top_k_pagination_matches_canonical_order_across_pages_and_collisions(): void
    {
        $timestamps = [
            '2026-12-28 12:00:00',
            '2026-12-28 12:00:00', // waktu sama persis
            '2026-12-28 11:00:00',
            '2026-12-28 10:00:00',
            null, // waktu kosong wajib paling akhir
        ];

        $expected = [];
        for ($i = 1; $i <= 18; $i++) {
            $ts = $timestamps[$i % count($timestamps)];
            DB::table('activities')->insert([
                'id' => $i,
                'user_id' => $this->opdUserA->id,
                'module_id' => ($i % 3 === 0) ? 2 : 1,
                'module_key' => ($i % 3 === 0) ? 'pemanfaatan' : 'erandis',
                'description' => "Order act #{$i}",
                'type' => 'info',
                'created_at' => $ts,
                'updated_at' => $ts,
            ]);
            $expected[] = ['source' => 'activities', 'id' => $i, 'created_at' => $ts];

            DB::table('audit_logs')->insert([
                'id' => $i,
                'user_id' => $this->opdUserB->id,
                'action' => 'update',
                'entity' => 'aset_tanah',
                'entity_id' => $i,
                'new_data' => json_encode(['nama_aset' => "Order aud #{$i}"]),
                'created_at' => $ts,
            ]);
            $expected[] = ['source' => 'audit_logs', 'id' => $i, 'created_at' => $ts];

            DB::table('elabel_activity_logs')->insert([
                'id' => $i,
                'user_id' => $this->admin->id,
                'action' => 'create',
                'module' => 'BPKB',
                'description' => "Order ela #{$i}",
                'created_at' => $ts,
            ]);
            $expected[] = ['source' => 'elabel_activity_logs', 'id' => $i, 'created_at' => $ts];
        }

        usort($expected, static function (array $a, array $b): int {
            $aNull = $a['created_at'] === null ? 1 : 0;
            $bNull = $b['created_at'] === null ? 1 : 0;
            if ($aNull !== $bNull) {
                return $aNull <=> $bNull;
            }
            if ($a['created_at'] !== $b['created_at']) {
                return strcmp((string) $b['created_at'], (string) $a['created_at']);
            }
            if ($a['source'] !== $b['source']) {
                return strcmp($a['source'], $b['source']);
            }
            return $b['id'] <=> $a['id'];
        });

        $expectedKeys = array_map(static fn (array $r) => $r['source'] . ':' . $r['id'], $expected);
        $actualKeys = [];

        $service = new ActivityLogService();
        for ($page = 1; $page <= 3; $page++) {
            $res = $service->getPaginatedActivities('all', '', $page, '/activities', []);
            foreach ($res['activities']->items() as $item) {
                $actualKeys[] = $item->source . ':' . $item->id;
            }
        }

        $this->assertSame($expectedKeys, $actualKeys);
        $this->assertCount(54, array_unique($actualKeys));
    }

    /**
     * R2.1: Deskripsi dengan awalan label nonsensitif (contoh Direktur: "Verifikasi: token=CONTOHUJI")
     * tidak boleh membocorkan nilai sensitif di HTML daftar, JSON detail, maupun pencarian.
     */
    public function test_r2_prefix_label_does_not_bypass_inline_sanitization_in_http_responses(): void
    {
        $id = DB::table('activities')->insertGetId([
            'user_id' => $this->superadmin->id,
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => 'Verifikasi: token=CONTOHUJI dan Catatan: password=CONTOHPW Payload: {"nested":{"api_key":"CONTOHKEY","nama":"Aman"}}',
            'type' => 'update',
            'old_data' => null,
            'new_data' => json_encode(['status' => 'lunas', 'token' => 'CONTOHJSONTOK']),
            'created_at' => '2026-12-29 09:00:00',
            'updated_at' => '2026-12-29 09:00:00',
        ]);

        $listHtml = (string) $this->actingAs($this->superadmin)->get(route('activities.index'))->assertOk()->getContent();
        $detailJson = (string) $this->actingAs($this->superadmin)->getJson("/activities/activities/{$id}")->assertOk()->getContent();

        foreach (['CONTOHUJI', 'CONTOHPW', 'CONTOHKEY', 'CONTOHJSONTOK'] as $secret) {
            $this->assertStringNotContainsString($secret, $listHtml, "R2.1 bocor di HTML daftar: {$secret}");
            $this->assertStringNotContainsString($secret, $detailJson, "R2.1 bocor di JSON detail: {$secret}");
        }

        $this->assertStringContainsString('[DISAMARKAN]', $listHtml);
        $this->assertStringContainsString('Aman', $listHtml);
        $this->assertStringContainsString('Aman', $detailJson);

        $searchRes = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => 'CONTOHUJI']))->assertOk();
        $this->assertSame(0, $searchRes->viewData('counts')['all']);
        $this->assertCount(0, $searchRes->viewData('activities')->items());
    }

    /**
     * R2.2: Konsistensi pencarian anti-oracle pada batas 4.999, 5.000, 5.001 kandidat,
     * serta data campuran dengan 1 kecocokan biasa yang sah (tanpa menaikkan batas semata).
     */
    public function test_r2_search_anti_oracle_remains_consistent_past_5000_candidates(): void
    {
        $needle = 'R2ORACLETOKEN7788';
        $now = '2026-12-29 10:00:00';
        $baseRows = [];

        $insertBulk = function (int $start, int $end) use ($needle, $now): void {
            $batch = [];
            for ($i = $start; $i <= $end; $i++) {
                $batch[] = [
                    'user_id' => $this->superadmin->id,
                    'module_id' => 2,
                    'module_key' => 'pemanfaatan',
                    'description' => "Verifikasi: token={$needle}_{$i} selesai",
                    'type' => 'update',
                    'old_data' => null,
                    'new_data' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (count($batch) >= 500) {
                    DB::table('activities')->insert($batch);
                    $batch = [];
                }
            }
            if (!empty($batch)) {
                DB::table('activities')->insert($batch);
            }
        };

        // 4.999 baris secret-only
        $insertBulk(1, 4999);
        $r4999 = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => $needle]))->assertOk();
        $this->assertSame(0, $r4999->viewData('counts')['all'], '4.999 kandidat secret-only harus 0');
        $this->assertCount(0, $r4999->viewData('activities')->items());

        // 5.000 baris secret-only
        $insertBulk(5000, 5000);
        $r5000 = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => $needle]))->assertOk();
        $this->assertSame(0, $r5000->viewData('counts')['all'], '5.000 kandidat secret-only harus 0');
        $this->assertCount(0, $r5000->viewData('activities')->items());

        // 5.001 baris secret-only (dulu gagal di R1 karena cap 5.000!)
        $insertBulk(5001, 5001);
        $r5001 = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => $needle]))->assertOk();
        $this->assertSame(0, $r5001->viewData('counts')['all'], '5.001 kandidat secret-only harus 0');
        $this->assertCount(0, $r5001->viewData('activities')->items());
        $r5001Tab = $this->actingAs($this->superadmin)->get(route('activities.index', ['module' => 'pemanfaatan', 'search' => $needle, 'page' => 2]))->assertOk();
        $this->assertSame(0, $r5001Tab->viewData('counts')['pemanfaatan']);
        $this->assertCount(0, $r5001Tab->viewData('activities')->items());

        // Campuran: 5.001 secret-only + 1 kecocokan biasa sah
        $legitId = DB::table('activities')->insertGetId([
            'user_id' => $this->superadmin->id,
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => "Laporan referensi {$needle} resmi",
            'type' => 'info',
            'old_data' => null,
            'new_data' => null,
            'created_at' => '2026-12-29 11:00:00',
            'updated_at' => '2026-12-29 11:00:00',
        ]);

        $rMixed = $this->actingAs($this->superadmin)->get(route('activities.index', ['search' => $needle]))->assertOk();
        $this->assertSame(1, $rMixed->viewData('counts')['all']);
        $this->assertSame(1, $rMixed->viewData('counts')['erandis']);
        $this->assertSame(0, $rMixed->viewData('counts')['pemanfaatan']);
        $items = $rMixed->viewData('activities')->items();
        $this->assertCount(1, $items);
        $this->assertSame($legitId, $items[0]->id);
    }

    public static function sensitiveKeySpellings(): iterable
    {
        foreach (['sessionId', 'session_id', 'session-id', 'SeSsIoNID',
            'privateKey', 'private_key', 'private-key', 'PRIVATEKEY', 'apiKey', 'setCookie'] as $key) {
            yield $key => [$key];
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sensitiveKeySpellings')]
    public function test_sensitive_keys_are_consistent_across_payload_description_and_search(string $key): void
    {
        $this->actingAs($this->superadmin);
        $id = DB::table('activities')->insertGetId([
            'module_id' => 2,
            'module_key' => 'pemanfaatan',
            'description' => "Verifikasi: {$key}=UJI7799",
            'old_data' => json_encode(['nested' => [[$key => 'LAMA7799']]]),
            'new_data' => json_encode(['nested' => [[$key => 'BARU7799']]]),
        ]);

        $this->get('/activities')->assertOk()->assertDontSee('UJI7799');
        $this->getJson("/activities/activities/{$id}")->assertOk()
            ->assertJsonPath('data.description', "Verifikasi: {$key}=[DISAMARKAN]")
            ->assertJsonPath("data.before_data.nested.0.{$key}", '[DISAMARKAN]')
            ->assertJsonPath("data.after_data.nested.0.{$key}", '[DISAMARKAN]')
            ->assertDontSee('UJI7799')->assertDontSee('LAMA7799')->assertDontSee('BARU7799');

        $search = $this->get('/activities?search=UJI7799')->assertOk();
        $this->assertSame(0, $search->viewData('counts')['all']);
        $this->assertSame(0, $search->viewData('activities')->total());
        $this->assertEmpty($search->viewData('activities')->items());

        $publicId = DB::table('activities')->insertGetId([
            'module_id' => 1,
            'module_key' => 'erandis',
            'description' => 'Nomor publik UJI7799',
        ]);
        foreach (['all', 'pemanfaatan', 'erandis'] as $module) {
            $response = $this->get("/activities?module={$module}&search=UJI7799")->assertOk();
            $counts = $response->viewData('counts');
            $this->assertSame(1, $counts['all']);
            $this->assertSame(1, $counts['erandis']);
            $this->assertSame(0, $counts['pemanfaatan']);
            $this->assertSame($module === 'pemanfaatan' ? [] : [$publicId],
                $response->viewData('activities')->pluck('id')->all());
        }
    }

    public function test_history_uses_recorded_identity_across_name_changes_and_rejects_mismatched_records(): void
    {
        if (!Schema::hasTable('activity_event_projections')) {
            if (DB::getDriverName() !== 'sqlite') {
                $this->markTestSkipped('Memerlukan skema proyeksi B2 di database uji.');
            }
            (require database_path('migrations_candidates/phase1b_b2/2026_12_30_000001_create_activity_event_projections_table.php'))->up();
        }

        $this->actingAs($this->superadmin);
        app(\App\Listeners\AuthActivityListener::class)->handleLogin(
            new \Illuminate\Auth\Events\Login('web', $this->opdUserA, false)
        );
        $event = DB::table('activities')->where('description', 'like', 'Pengguna berhasil login:%')->latest('id')->first();
        $url = route('activities.show', ['source' => 'activities', 'id' => $event->id]);
        $page = route('activities.index', ['search' => 'berhasil login']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.actor.note', 'Profil saat ini')
            ->assertJsonPath('data.action_label', 'Login Berhasil');

        app(\App\Services\Phase1bB2\ActivityProjectionService::class)->projectRecord('activities', $event, [
            'actor_type' => 'user', 'actor_id' => $this->opdUserA->id,
            'actor_name' => 'Nama <Lama>', 'actor_opd_name' => 'OPD Asal',
        ]);
        DB::table('users')->where('id', $this->opdUserA->id)->update(['name' => 'Nama Terkini']);
        $this->get($page)->assertOk()->assertSee('Login Berhasil')->assertSee('Saat kejadian')
            ->assertSee('Nama <Lama>')->assertDontSee('Nama Terkini')->assertDontSee('JSON Mentah');
        $this->getJson($url)->assertOk()->assertJsonPath('data.actor.name', 'Nama <Lama>')
            ->assertJsonPath('data.actor.opd', 'OPD Asal')->assertJsonPath('data.actor.email', null)
            ->assertJsonPath('data.actor.status', 'historical');
        DB::table('activity_event_projections')->where('source_table', 'activities')
            ->where('source_id', $event->id)->update(['source_created_at' => '2001-01-01 00:00:00']);
        $this->getJson($url)->assertOk()->assertJsonPath('data.actor.name', 'Nama Terkini')
            ->assertJsonPath('data.actor.note', 'Profil saat ini');
    }

    public function test_history_labels_known_b3_events_without_guessing_from_severity_or_target_account(): void
    {
        $this->actingAs($this->superadmin);
        app(\App\Listeners\AuthActivityListener::class)->handleFailed(
            new \Illuminate\Auth\Events\Failed('web', $this->opdUserA, ['email' => $this->opdUserA->email])
        );
        $id = DB::table('activities')->where('description', 'like', 'Percobaan login gagal%')->max('id');
        $this->getJson(route('activities.show', ['source' => 'activities', 'id' => $id]))
            ->assertOk()->assertJsonPath('data.action_label', 'Login Gagal')
            ->assertJsonPath('data.actor.status', 'unknown')->assertJsonPath('data.actor.email', null);

        foreach ([
            ['erandis', 'success', 'Menambahkan kendaraan baru: DD 1234', 'Penambahan Kendaraan'],
            ['erandis', 'danger', 'Menghapus data kendaraan: DD 1234', 'Penghapusan Kendaraan'],
            ['system', 'warning', 'Memperbarui akun pengguna: uji@example.test', 'Perubahan Pengguna'],
            ['system', 'danger', 'Keterangan lama', null],
            ['sipat', 'info', 'Pengguna berhasil login: data lama', null],
        ] as [$module, $type, $description, $label]) {
            $id = DB::table('activities')->insertGetId([
                'user_id' => $this->opdUserB->id, 'module_key' => $module, 'module_id' => 1,
                'description' => $description, 'type' => $type, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->getJson(route('activities.show', ['source' => 'activities', 'id' => $id]))
                ->assertOk()->assertJsonPath('data.action_label', $label);
        }
        $this->get(route('activities.index'))->assertOk()->assertSee('Perubahan Pengguna')
            ->assertSee('Login Gagal')->assertSee('Penambahan Kendaraan')->assertSee('Penghapusan Kendaraan')
            ->assertSee('Profil saat ini')->assertSee('Rincian teknis');
    }
}
