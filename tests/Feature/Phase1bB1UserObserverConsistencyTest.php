<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

/**
 * Sengaja TANPA DatabaseTransactions agar DB::afterCommit() benar-benar
 * dievaluasi pada batas transaksi nyata (level 0).
 */
class Phase1bB1UserObserverConsistencyTest extends TestCase
{
    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureSqliteSchema();
        $this->cleanupRows();

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        Storage::fake('public');

        $this->superadmin = User::factory()->create([
            'name' => 'Superadmin Observer Uji',
            'email' => 'sa.obs@test.local',
            'role' => UserRole::SUPERADMIN,
        ]);

        DB::table('activities')->delete();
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
        if (Schema::hasTable('elabel_activity_logs')) {
            DB::table('elabel_activity_logs')->delete();
        }
        if (Schema::hasTable('activities')) {
            DB::table('activities')->delete();
        }
        if (Schema::hasTable('users')) {
            DB::table('users')->delete();
        }
        if (Schema::hasTable('opds')) {
            DB::table('opds')->delete();
        }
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
                $table->foreign('user_id')->references('id')->on('users')->onDelete('set null');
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

                $table->foreign('user_id', 'elabel_activity_logs_user_id_foreign')
                    ->references('id')
                    ->on('users')
                    ->onDelete('restrict')
                    ->onUpdate('set null');
            });
        }
    }

    public function test_1_delete_success_with_avatar_logs_once_and_removes_avatar(): void
    {
        $avatarPath = 'avatars/success-user.png';
        Storage::disk('public')->put($avatarPath, 'fake-png-content');

        $target = User::factory()->create([
            'name' => 'Target Hapus Sukses',
            'email' => 'hapus.sukses@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarPath,
            'plain_password' => 'RAHASIA_PLAIN_PWD',
        ]);
        DB::table('activities')->delete();

        $this->actingAs($this->superadmin);
        $target->delete();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        Storage::disk('public')->assertMissing($avatarPath);

        $logs = DB::table('activities')->where('description', 'like', '%hapus.sukses@test.local%')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($this->superadmin->id, (int) $logs[0]->user_id);
        $this->assertSame('danger', $logs[0]->type);
        $this->assertStringNotContainsString('RAHASIA_PLAIN_PWD', (string) $logs[0]->old_data);
        $this->assertStringNotContainsString('plain_password', (string) $logs[0]->old_data);
        $this->assertStringNotContainsString('"password"', (string) $logs[0]->old_data);
    }

    public function test_2_delete_rejected_by_fk_preserves_avatar_and_writes_zero_delete_logs(): void
    {
        $avatarPath = 'avatars/fk-protected.png';
        Storage::disk('public')->put($avatarPath, 'keep-me');

        $target = User::factory()->create([
            'name' => 'Target FK Restrict',
            'email' => 'hapus.fk@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarPath,
        ]);
        DB::table('elabel_activity_logs')->insert([
            'user_id' => $target->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Referensi FK restrict',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
        DB::table('activities')->delete();

        // A. Direct model delete
        $this->actingAs($this->superadmin);
        $caught = false;
        try {
            $target->delete();
        } catch (QueryException) {
            $caught = true;
        }
        $this->assertTrue($caught, 'FK elabel_activity_logs_user_id_foreign wajib menolak penghapusan.');
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        Storage::disk('public')->assertExists($avatarPath);
        $this->assertSame(0, DB::table('activities')->where('description', 'like', '%hapus.fk@test.local%')->count());

        // B. HTTP DELETE /users/{id} harus mengembalikan redirect error bersih (bukan 500)
        $res = $this->actingAs($this->superadmin)->delete(route('users.destroy', $target));
        $res->assertRedirect(route('users.index'));
        $res->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        Storage::disk('public')->assertExists($avatarPath);
        $this->assertSame(0, DB::table('activities')->where('description', 'like', '%hapus.fk@test.local%')->count());
    }

    public function test_3_rollback_after_deleted_event_preserves_avatar_and_rolls_back_log(): void
    {
        $avatarPath = 'avatars/rollback-user.png';
        Storage::disk('public')->put($avatarPath, 'keep-on-rollback');

        $target = User::factory()->create([
            'name' => 'Target Rollback',
            'email' => 'hapus.rollback@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarPath,
        ]);
        DB::table('activities')->delete();

        $this->actingAs($this->superadmin);
        try {
            DB::transaction(function () use ($target): void {
                $target->delete();
                throw new RuntimeException('Simulasi gagal sesudah deleted event');
            });
            $this->fail('Transaksi seharusnya gagal dan rollback.');
        } catch (RuntimeException) {
            // Diharapkan
        }

        $this->assertDatabaseHas('users', ['id' => $target->id]);
        Storage::disk('public')->assertExists($avatarPath);
        $this->assertSame(0, DB::table('activities')->where('description', 'like', '%hapus.rollback@test.local%')->count());
    }

    public function test_4_storage_failure_after_commit_keeps_delete_and_logs_warning(): void
    {
        $avatarPath = 'avatars/storage-fail.png';

        $target = User::factory()->create([
            'name' => 'Target Storage Fail',
            'email' => 'hapus.storagefail@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarPath,
        ]);
        DB::table('activities')->delete();

        $failingDisk = \Mockery::mock(FilesystemAdapter::class);
        $failingDisk->shouldReceive('delete')->once()->with($avatarPath)->andThrow(new RuntimeException('Disk read-only'));
        Storage::shouldReceive('disk')->with('public')->andReturn($failingDisk);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function (string $message, array $context) use ($target, $avatarPath): bool {
                return str_contains($message, 'avatar')
                    && ($context['user_id'] ?? null) === $target->id
                    && ($context['avatar_path'] ?? null) === $avatarPath;
            });

        $this->actingAs($this->superadmin);
        $target->delete();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertSame(1, DB::table('activities')->where('description', 'like', '%hapus.storagefail@test.local%')->count());
    }

    public function test_5_delete_without_avatar_succeeds_and_logs_once(): void
    {
        $target = User::factory()->create([
            'name' => 'Target Tanpa Avatar',
            'email' => 'hapus.noavatar@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => null,
        ]);
        DB::table('activities')->delete();

        $this->actingAs($this->superadmin);
        $target->delete();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $logs = DB::table('activities')->where('description', 'like', '%hapus.noavatar@test.local%')->get();
        $this->assertCount(1, $logs);
        $this->assertSame($this->superadmin->id, (int) $logs[0]->user_id);
    }

    public function test_director_deleting_context(): void {
        $other=User::factory()->create(['role'=>UserRole::ADMIN]);
        $target=User::factory()->create(['role'=>UserRole::ADMIN]);
        DB::table('activities')->delete();
        $this->actingAs($this->superadmin);
        User::deleting(function() use ($other){ $this->actingAs($other); });
        DB::transaction(fn()=>$target->delete());
        $this->assertSame($this->superadmin->id,(int)DB::table('activities')->value('user_id'));
    }

    public function test_director_delete_controller_success(): void {
        $target=User::factory()->create(['role'=>UserRole::ADMIN, 'avatar'=>'avatars/dir.png']);
        Storage::disk('public')->put('avatars/dir.png','test');
        DB::table('activities')->delete();
        $this->actingAs($this->superadmin)->delete(route('users.destroy',$target))->assertRedirect(route('users.index'));
        $this->assertDatabaseMissing('users',['id'=>$target->id]);
        Storage::disk('public')->assertMissing('avatars/dir.png');
        $this->assertSame(1,DB::table('activities')->count());
    }

    public function test_retry_after_fk_rejection_and_rollback_does_not_reuse_stale_actor_context(): void
    {
        $secondActor = User::factory()->create([
            'name' => 'Admin Pelaku Kedua',
            'email' => 'admin.kedua@test.local',
            'role' => UserRole::ADMIN,
        ]);

        // Skenario A: Gagal karena FK restrict oleh superadmin, lalu berhasil oleh secondActor pada instance sama
        $avatarA = 'avatars/retry-fk.png';
        Storage::disk('public')->put($avatarA, 'fk-retry');
        $targetA = User::factory()->create([
            'name' => 'Target Retry FK',
            'email' => 'retry.fk@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarA,
        ]);
        DB::table('elabel_activity_logs')->insert([
            'user_id' => $targetA->id,
            'action' => 'create',
            'module' => 'BPKB',
            'description' => 'Blok FK sementara',
            'created_at' => now()->format('Y-m-d H:i:s'),
        ]);
        DB::table('activities')->delete();

        $this->actingAs($this->superadmin);
        try {
            $targetA->delete();
            $this->fail('Seharusnya gagal FK restrict.');
        } catch (QueryException) {
            // Diharapkan
        }
        Storage::disk('public')->assertExists($avatarA);
        $this->assertSame(0, DB::table('activities')->where('description', 'like', '%retry.fk@test.local%')->count());

        // Lepas blok FK dan coba ulang dengan pelaku berbeda pada instance $targetA yang sama
        DB::table('elabel_activity_logs')->where('user_id', $targetA->id)->delete();
        $this->actingAs($secondActor);
        $targetA->delete();

        $this->assertDatabaseMissing('users', ['id' => $targetA->id]);
        Storage::disk('public')->assertMissing($avatarA);
        $logsA = DB::table('activities')->where('description', 'like', '%retry.fk@test.local%')->get();
        $this->assertCount(1, $logsA);
        $this->assertSame($secondActor->id, (int) $logsA[0]->user_id);

        // Skenario B: Rollback setelah deleted oleh superadmin, lalu berhasil oleh secondActor pada instance sama
        $avatarB = 'avatars/retry-rb.png';
        Storage::disk('public')->put($avatarB, 'rb-retry');
        $targetB = User::factory()->create([
            'name' => 'Target Retry Rollback',
            'email' => 'retry.rb@test.local',
            'role' => UserRole::ADMIN,
            'avatar' => $avatarB,
        ]);
        DB::table('activities')->delete();

        $this->actingAs($this->superadmin);
        try {
            DB::transaction(function () use ($targetB): void {
                $targetB->delete();
                throw new RuntimeException('Rollback uji retry');
            });
            $this->fail('Seharusnya rollback.');
        } catch (RuntimeException) {
            // Diharapkan
        }
        Storage::disk('public')->assertExists($avatarB);
        $this->assertSame(0, DB::table('activities')->where('description', 'like', '%retry.rb@test.local%')->count());

        // Setelah deleted() berjalan lalu transaksi rollback, konteks di WeakMap sudah ter-pull (tidak ada snapshot basi)
        $this->assertNull(app(\App\Services\UserDeletionContextStore::class)->pull($targetB));

        // Ambil instance segar (karena Eloquent menandai $targetB->exists = false sebelum rollback)
        $targetBRetry = User::findOrFail($targetB->id);
        $this->actingAs($secondActor);
        DB::transaction(function () use ($targetBRetry): void {
            $targetBRetry->delete();
        });

        $this->assertDatabaseMissing('users', ['id' => $targetB->id]);
        Storage::disk('public')->assertMissing($avatarB);
        $logsB = DB::table('activities')->where('description', 'like', '%retry.rb@test.local%')->get();
        $this->assertCount(1, $logsB);
        $this->assertSame($secondActor->id, (int) $logsB[0]->user_id);
    }
}
