<?php

namespace Tests\Feature\Phase1bB3;

use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\ActivityRecordingService;
use App\Support\ActivityBatchContext;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

/**
 * Pembuktian mekanisme B3 pada dua jalur prioritas pertama:
 * 1. Penghapusan & pengelolaan akun (UserObserver + jurnal wajib).
 * 2. Perubahan & pembaruan massal kendaraan (VehicleObserver + ActivityBatchContext).
 */
class UserAndVehicleRecordingTest extends TestCase
{
    private User $superadmin;
    private Opd $opd;

    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->cleanupRows();
        $this->ensureSchema();
        ActivityRecordingService::resetColumnCache();

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        Storage::fake('public');

        $this->opd = Opd::withoutEvents(fn () => Opd::create(['nama' => 'Dinas Perhubungan Uji', 'singkatan' => 'DISHUB', 'aktif' => true]));
        $this->superadmin = User::withoutEvents(fn () => User::factory()->create([
            'name' => 'Superadmin B3',
            'email' => 'sa.b3@test.local',
            'role' => UserRole::SUPERADMIN,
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
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        foreach (['activities', 'vehicles', 'users', 'opds'] as $t) {
            if (Schema::hasTable($t)) {
                DB::table($t)->delete();
            }
        }
    }

    private function ensureSchema(): void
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
        if (!Schema::hasTable('vehicles')) {
            Schema::create('vehicles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('opd_id')->nullable();
                $table->unsignedBigInteger('sub_opd_id')->nullable();
                $table->string('opd')->nullable();
                $table->string('no_polisi')->nullable();
                $table->string('merk')->nullable();
                $table->string('tipe')->default('Minibus');
                $table->string('jenis')->default('Roda 4');
                $table->string('status')->default('Tersedia');
                $table->string('no_rangka')->nullable();
                $table->string('no_mesin')->nullable();
                $table->string('nibar')->nullable();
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

        B2CandidateSchemaManager::install(['projections', 'journals']);
    }

    public function test_user_deletion_records_standardized_system_activity_and_mandatory_journal(): void
    {
        config()->set('activity_b2.enabled', true);

        $avatarPath = 'avatars/b3-target.png';
        Storage::disk('public')->put($avatarPath, 'png');

        $target = User::withoutEvents(fn () => User::factory()->create([
            'name' => 'Target Hapus B3',
            'email' => 'target.b3@test.local',
            'role' => UserRole::OPD,
            'opd_id' => $this->opd->id,
            'avatar' => $avatarPath,
        ]));

        $this->actingAs($this->superadmin);
        $target->delete();

        $this->assertDatabaseHas('activities', [
            'user_id' => $this->superadmin->id,
            'module_key' => 'system',
            'type' => 'danger',
            'description' => 'Menghapus akun pengguna: target.b3@test.local',
        ]);
        $this->assertSame(1, DB::table('activities')->count());
        $this->assertSame(1, DB::table('activity_admin_journals')->where('event_type', 'user.deleted')->count());
        $this->assertSame(1, DB::table('activity_event_projections')->where('source_table', 'activities')->count());
        Storage::disk('public')->assertMissing($avatarPath);
    }

    public function test_vehicle_observer_and_batch_suppression_prevent_duplicate_logs(): void
    {
        $this->actingAs($this->superadmin);

        // 1. Mutasi tunggal melalui model Vehicle -> tercatat oleh VehicleObserver
        $v1 = Vehicle::create([
            'opd_id' => $this->opd->id,
            'opd' => $this->opd->nama,
            'no_polisi' => 'DN 1111 AB',
            'merk' => 'Toyota Avanza',
            'tipe' => 'Minibus',
            'jenis' => 'Roda 4',
            'status' => 'Tersedia',
            'no_rangka' => 'RANGKA-111',
            'no_mesin' => 'MESIN-111',
        ]);
        $v1->update(['merk' => 'Toyota Innova']);

        $this->assertSame(2, DB::table('activities')->where('module_key', 'erandis')->count());

        // 2. Operasi massal dengan ActivityBatchContext::suppress() -> hanya 1 entri ringkasan batch, BUKAN N log observer!
        DB::table('activities')->delete();

        app(ActivityBatchContext::class)->suppress(function (string $cid) use ($v1): void {
            $v1->update(['no_rangka' => 'RANGKA111CLEAN']);
            Vehicle::create([
                'opd_id' => $this->opd->id,
                'opd' => $this->opd->nama,
                'no_polisi' => 'DN 2222 CD',
                'merk' => 'Honda Beat',
                'tipe' => 'Matic',
                'jenis' => 'Roda 2',
                'status' => 'Tersedia',
                'no_rangka' => 'RANGKA-222',
                'no_mesin' => 'MESIN-222',
            ]);

            app(ActivityRecordingService::class)->recordBatch(
                moduleKey: 'erandis',
                actionKey: 'bulk_update',
                description: 'Pembersihan massal kendaraan uji [Jumlah data: 2]',
                summaryPayload: ['affected_count' => 2],
                type: 'info',
                correlationId: $cid,
                subjectType: 'vehicle',
            );
        });

        $this->assertSame(1, DB::table('activities')->count());
        $this->assertDatabaseHas('activities', [
            'module_key' => 'erandis',
            'description' => 'Pembersihan massal kendaraan uji [Jumlah data: 2]',
        ]);
    }

    public function test_user_opd_and_kpb_changes_via_controller_roll_back_when_journal_fails(): void
    {
        config()->set('activity_b2.enabled', true);

        $opd2 = Opd::withoutEvents(fn () => Opd::create(['nama' => 'OPD Tujuan Uji', 'singkatan' => 'OTU', 'aktif' => true]));
        $subOpd1 = DB::table('sub_opds')->insertGetId([
            'opd_id' => $this->opd->id, 'nama' => 'Sub OPD Awal', 'aktif' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $subOpd2 = DB::table('sub_opds')->insertGetId([
            'opd_id' => $opd2->id, 'nama' => 'Sub OPD Tujuan', 'aktif' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $target = User::withoutEvents(fn () => User::factory()->create([
            'role' => UserRole::KPB,
            'opd_id' => $this->opd->id,
            'sub_opd_id' => $subOpd1,
        ]));

        $journal = $this->createMock(\App\Services\Phase1bB2\ActivityAdminJournalService::class);
        $journal->expects($this->once())->method('append')->willThrowException(new \RuntimeException('Journal unavailable'));
        $this->app->instance(\App\Services\Phase1bB2\ActivityAdminJournalService::class, $journal);

        $request = new \App\Http\Requests\Admin\UpdateUserRequest();
        $request->setValidator(validator([
            'role' => UserRole::KPB->value,
            'opd_id' => $opd2->id,
            'sub_opd_id' => $subOpd2,
        ], [
            'role' => 'required',
            'opd_id' => 'nullable|integer',
            'sub_opd_id' => 'nullable|integer',
        ]));

        $thrown = false;
        try {
            app(\App\Http\Controllers\Admin\UserController::class)->update($request, $target);
        } catch (\RuntimeException $e) {
            $thrown = $e->getMessage() === 'Journal unavailable';
        }

        $this->assertTrue($thrown);
        $fresh = $target->fresh();
        $this->assertSame((int) $this->opd->id, (int) $fresh->opd_id);
        $this->assertSame((int) $subOpd1, (int) $fresh->sub_opd_id);
        $this->assertSame(0, DB::table('activities')->count());
    }
}
