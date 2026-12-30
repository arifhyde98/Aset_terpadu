<?php

namespace Tests\Feature\Phase1bB2;

use App\Models\ActivityAdminJournal;
use App\Services\Phase1bB2\ActivityAdminJournalService;
use App\Services\Phase1bB2\AuditFallbackLogger;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivityAdminJournalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        $this->ensureTxProbeTable();
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        B2CandidateSchemaManager::install(['journals']);
    }

    private function ensureTxProbeTable(): void
    {
        if (!Schema::hasTable('b2_tx_probe')) {
            Schema::create('b2_tx_probe', function (Blueprint $table) {
                $table->id();
                $table->string('label');
            });
        } else {
            DB::table('b2_tx_probe')->delete();
        }
    }

    public function test_append_sanitizes_and_builds_verifiable_sha256_chain(): void
    {
        $service = app(ActivityAdminJournalService::class);

        $first = $service->append([
            'event_type' => 'retention.policy_drafted',
            'actor_id' => 1,
            'actor_name' => 'Superadmin Uji',
            'actor_role' => 'superadmin',
            'actor_opd_id' => 1,
            'actor_opd_name' => 'BKAD',
            'actor_type' => 'user',
            'target_type' => 'policy',
            'target_id' => 'POL-01',
            'summary' => 'Membuat draf kebijakan token=RAHASIA_JURNAL_01',
            'metadata' => ['api_key' => 'SECRET_KEY_123', 'note' => 'aman'],
        ]);

        $second = $service->append([
            'event_type' => 'retention.request_rejected',
            'actor_id' => 2,
            'actor_name' => 'Inspektur Uji',
            'actor_role' => 'auditor',
            'actor_type' => 'user',
            'summary' => 'Menolak permohonan karena dasar hukum belum ditetapkan',
        ]);

        $this->assertSame(1, $first->sequence_no);
        $this->assertSame(ActivityAdminJournalService::GENESIS_HASH, $first->prev_hash);
        $this->assertSame(2, $second->sequence_no);
        $this->assertSame($first->entry_hash, $second->prev_hash);
        $this->assertTrue($first->is_retention_exempt);
        $this->assertStringNotContainsString('RAHASIA_JURNAL_01', $first->summary);
        $this->assertStringNotContainsString('SECRET_KEY_123', (string) $first->metadata);

        $verification = $service->verifyChainIntegrity();
        $this->assertTrue($verification['valid']);
        $this->assertSame(2, $verification['checked_count']);
        $this->assertEmpty($verification['errors']);
    }

    public function test_model_and_database_triggers_block_update_and_delete(): void
    {
        $service = app(ActivityAdminJournalService::class);
        $entry = $service->append([
            'event_type' => 'audit.config_changed',
            'actor_id' => 1,
            'actor_name' => 'Superadmin',
            'summary' => 'Perubahan konfigurasi audit',
        ]);

        // 1. Model Eloquent menolak UPDATE
        $updateModelBlocked = false;
        try {
            $entry->summary = 'Diubah ilegal';
            $entry->save();
        } catch (LogicException) {
            $updateModelBlocked = true;
        }
        $this->assertTrue($updateModelBlocked, 'Model Eloquent harus menolak UPDATE pada activity_admin_journals.');

        // 2. Model Eloquent menolak DELETE
        $deleteModelBlocked = false;
        try {
            $entry->fresh()->delete();
        } catch (LogicException) {
            $deleteModelBlocked = true;
        }
        $this->assertTrue($deleteModelBlocked, 'Model Eloquent harus menolak DELETE pada activity_admin_journals.');

        // 3. Raw SQL UPDATE ditolak oleh trigger DB
        $updateSqlBlocked = false;
        try {
            DB::table('activity_admin_journals')->where('id', $entry->id)->update(['summary' => 'Bypass model']);
        } catch (QueryException) {
            $updateSqlBlocked = true;
        }
        $this->assertTrue($updateSqlBlocked, 'Trigger DB harus menolak raw SQL UPDATE pada activity_admin_journals.');

        // 4. Raw SQL DELETE ditolak oleh trigger DB
        $deleteSqlBlocked = false;
        try {
            DB::table('activity_admin_journals')->where('id', $entry->id)->delete();
        } catch (QueryException) {
            $deleteSqlBlocked = true;
        }
        $this->assertTrue($deleteSqlBlocked, 'Trigger DB harus menolak raw SQL DELETE pada activity_admin_journals.');

        $this->assertSame(1, DB::table('activity_admin_journals')->count());
        $this->assertSame('Perubahan konfigurasi audit', DB::table('activity_admin_journals')->where('id', $entry->id)->value('summary'));
    }

    public function test_same_transaction_atomicity_and_rollback(): void
    {
        $service = app(ActivityAdminJournalService::class);

        try {
            DB::transaction(function () use ($service): void {
                DB::table('b2_tx_probe')->insert(['label' => 'mutasi-bisnis-rollback']);
                $service->append([
                    'event_type' => 'retention.request_created',
                    'actor_id' => 1,
                    'summary' => 'Harus ikut rollback bersama transaksi bisnis',
                ]);
                throw new RuntimeException('Simulasi kegagalan setelah jurnal ditulis dalam transaksi sama');
            });
        } catch (RuntimeException) {
            // Diharapkan
        }

        $this->assertSame(0, DB::table('b2_tx_probe')->count());
        $this->assertSame(0, DB::table('activity_admin_journals')->count());
    }

    public function test_restricted_mysql_user_can_only_select_and_insert(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Uji hak akses user MySQL terbatas hanya berlaku pada driver MySQL.');
        }

        $restrictedUser = getenv('B2_RESTRICTED_MYSQL_USER');
        $restrictedPass = getenv('B2_RESTRICTED_MYSQL_PASS');
        if (!$restrictedUser || !$restrictedPass) {
            $this->markTestSkipped('Variabel lingkungan B2_RESTRICTED_MYSQL_USER tidak disetel.');
        }

        $socket = (string) config('database.connections.mysql.unix_socket');
        $dbName = (string) config('database.connections.mysql.database');
        $pdo = new \PDO("mysql:unix_socket={$socket};dbname={$dbName};charset=utf8mb4", $restrictedUser, $restrictedPass, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
        ]);

        // SELECT & INSERT harus berhasil
        $stmt = $pdo->prepare(
            'INSERT INTO activity_admin_journals (journal_uuid, sequence_no, event_type, actor_type, summary, prev_hash, entry_hash, is_retention_exempt, recorded_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)'
        );
        $uuid = (string) \Illuminate\Support\Str::uuid();
        $hash = hash('sha256', $uuid);
        $stmt->execute([$uuid, 1, 'restricted.insert', 'user', 'Uji user terbatas', ActivityAdminJournalService::GENESIS_HASH, $hash, '2026-12-30 10:00:00']);

        $count = (int) $pdo->query('SELECT COUNT(*) FROM activity_admin_journals')->fetchColumn();
        $this->assertSame(1, $count);

        // UPDATE harus ditolak oleh privilege DAN trigger
        $updateFailed = false;
        try {
            $pdo->exec("UPDATE activity_admin_journals SET summary = 'ilegal'");
        } catch (\PDOException $e) {
            $updateFailed = true;
            $this->assertStringContainsString('UPDATE command denied', $e->getMessage());
        }
        $this->assertTrue($updateFailed);

        // DELETE harus ditolak oleh privilege DAN trigger
        $deleteFailed = false;
        try {
            $pdo->exec('DELETE FROM activity_admin_journals');
        } catch (\PDOException $e) {
            $deleteFailed = true;
            $this->assertStringContainsString('DELETE command denied', $e->getMessage());
        }
        $this->assertTrue($deleteFailed);

        // TRUNCATE/DROP harus ditolak oleh privilege
        $dropFailed = false;
        try {
            $pdo->exec('DROP TABLE activity_admin_journals');
        } catch (\PDOException) {
            $dropFailed = true;
        }
        $this->assertTrue($dropFailed);
    }

    public function test_audit_fallback_logger_sanitizes_and_handles_unwritable_path(): void
    {
        $tmpLog = sys_get_temp_dir() . '/sipat_b2_fallback_test_' . uniqid() . '.log';
        config()->set('logging.channels.audit_fallback_test_ok', [
            'driver' => 'single',
            'path' => $tmpLog,
            'level' => 'warning',
        ]);

        $logger = app(AuditFallbackLogger::class);
        $ok = $logger->recordFailure('journal.write_failed', [
            'correlation_id' => 'corr-123',
            'actor_id' => 9,
            'actor_type' => 'user',
            'error_code' => 'DB_LOCK_TIMEOUT',
            'summary' => 'Gagal mencatat password=RAHASIA_FALLBACK_99',
            'raw_payload' => 'JANGAN_DISALIN_KE_LOG',
        ], 'audit_fallback_test_ok');

        $this->assertTrue($ok['written']);
        $content = (string) file_get_contents($tmpLog);
        $this->assertStringContainsString('[DISAMARKAN]', $content);
        $this->assertStringNotContainsString('RAHASIA_FALLBACK_99', $content);
        $this->assertStringNotContainsString('JANGAN_DISALIN_KE_LOG', $content);
        @unlink($tmpLog);

        // Jalur yang tidak bisa ditulisi (mengarah ke /dev/null/tidak_mungkin.log)
        config()->set('logging.channels.audit_fallback_test_fail', [
            'driver' => 'single',
            'path' => '/dev/null/tidak_mungkin_dibuat/audit_fallback.log',
            'level' => 'warning',
        ]);

        $fail = $logger->recordFailure('journal.write_failed', [
            'summary' => 'Skenario disk gagal token=RAHASIA_FAIL_88',
        ], 'audit_fallback_test_fail');

        $this->assertFalse($fail['written']);
        $this->assertNotNull($fail['error']);
        $this->assertStringNotContainsString('RAHASIA_FAIL_88', (string) $fail['error']);
    }
}
