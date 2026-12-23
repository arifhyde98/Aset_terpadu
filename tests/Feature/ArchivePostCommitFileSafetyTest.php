<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\DynamicArchiveService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian commit nyata (TANPA DatabaseTransactions) untuk membuktikan:
 * 1. Kegagalan pemeriksaan referensi/pembersihan pascacommit TIDAK pernah menghapus PDF baru
 *    yang sudah di-commit di database, dan mempertahankan berkas lama untuk percobaan ulang.
 * 2. Rollback transaksi asli sebelum commit tetap membersihkan hanya berkas baru dan menjaga berkas lama.
 */
class ArchivePostCommitFileSafetyTest extends TestCase
{
    protected const PDF_OLD = "%PDF-1.4\nOLD COMMIT FILE\n%%EOF\n";

    protected const PDF_NEW = "%PDF-1.4\nNEW COMMIT FILE\n%%EOF\n";

    public function test_post_commit_cleanup_failure_never_deletes_committed_new_pdf_and_keeps_old_pdf(): void
    {
        $originalDefault = DB::getDefaultConnection();
        $tmpDb = sys_get_temp_dir().'/sipat_post_commit_'.uniqid().'.sqlite';
        touch($tmpDb);

        config()->set('database.connections.post_commit_sqlite', [
            'driver' => 'sqlite',
            'database' => $tmpDb,
            'prefix' => '',
        ]);
        DB::purge('post_commit_sqlite');
        DB::setDefaultConnection('post_commit_sqlite');
        Storage::fake('local');
        Storage::fake('public');

        try {
            $this->createMinimalLegacyTables('post_commit_sqlite');

            $user = User::withoutEvents(static fn () => User::factory()->create(['role' => UserRole::SUPERADMIN]));
            $this->actingAs($user);

            $type = ArchiveType::create(['kode' => 'CMT', 'nama' => 'Uji Commit Nyata', 'is_active' => true]);
            Storage::disk('local')->put('dynamic/cmt/old.pdf', self::PDF_OLD);

            $item = ArchiveItem::create([
                'archive_type_id' => $type->id,
                'nomor_dokumen' => 'CMT-001',
                'nama_dokumen' => 'Dokumen Commit Nyata',
                'file_scan_pdf' => 'dynamic/cmt/old.pdf',
                'status' => 'Tersedia',
            ]);

            // Paksa kegagalan pada pembersihan pascacommit (simulasi DB error saat cek referensi)
            $this->app->bind(ArchiveFileService::class, static function ($app) {
                return new class($app->make(\App\Services\Elabel\Dynamic\ArchiveStorageService::class), $app->make(\App\Services\Elabel\Dynamic\ArchiveEventLogger::class)) extends ArchiveFileService
                {
                    public function safeDeleteUnreferencedFile(string $disk, ?string $path): bool
                    {
                        throw new RuntimeException('Simulasi kegagalan cek referensi pascacommit');
                    }
                };
            });

            $service = new DynamicArchiveService();
            $updated = $service->updateItem(
                $item,
                ['nomor_dokumen' => 'CMT-001', 'nama_dokumen' => 'Dokumen Commit Baru'],
                UploadedFile::fake()->createWithContent('new-committed.pdf', self::PDF_NEW)
            );

            $fresh = $updated->fresh();
            $this->assertNotSame('dynamic/cmt/old.pdf', $fresh->file_scan_pdf);

            // Berkas baru yang sudah di-commit WAJIB tetap ada; berkas lama juga dipertahankan untuk retry
            $this->assertTrue(Storage::disk('local')->exists($fresh->file_scan_pdf), 'PDF baru yang sudah di-commit tidak boleh terhapus!');
            $this->assertTrue(Storage::disk('local')->exists('dynamic/cmt/old.pdf'), 'PDF lama harus tetap dipertahankan bila pembersihan pascacommit gagal!');

            // Rollback asli di tengah transaksi tetap membersihkan HANYA berkas baru dan menjaga berkas terkini
            $currentPdf = $fresh->file_scan_pdf;
            $filesBeforeRollback = Storage::disk('local')->allFiles('dynamic/cmt');

            $failingBeforeCommit = new class extends DynamicArchiveService
            {
                public function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null): void
                {
                    throw new RuntimeException('Simulasi rollback sebelum commit');
                }
            };

            try {
                $failingBeforeCommit->updateItem(
                    $fresh,
                    ['nomor_dokumen' => 'CMT-001', 'nama_dokumen' => 'Gagal Rollback'],
                    UploadedFile::fake()->createWithContent('should-rollback.pdf', self::PDF_NEW)
                );
                $this->fail('Seharusnya melempar RuntimeException sebelum commit.');
            } catch (RuntimeException $e) {
                $this->assertSame('Simulasi rollback sebelum commit', $e->getMessage());
            }

            $this->assertSame($currentPdf, $fresh->fresh()->file_scan_pdf);
            $this->assertTrue(Storage::disk('local')->exists($currentPdf));
            $this->assertSame($filesBeforeRollback, Storage::disk('local')->allFiles('dynamic/cmt'));
        } finally {
            DB::setDefaultConnection($originalDefault);
            DB::purge('post_commit_sqlite');
            @unlink($tmpDb);
        }
    }

    private function createMinimalLegacyTables(string $connection): void
    {
        Schema::connection($connection)->create('users', function ($table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('superadmin');
            $table->unsignedBigInteger('opd_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection($connection)->create('archive_types', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('kode');
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->string('icon')->nullable();
            $table->string('warna_badge')->nullable();
            $table->json('schema_fields')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::connection($connection)->create('archive_items', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('archive_type_id');
            $table->unsignedBigInteger('archive_box_id')->nullable();
            $table->unsignedBigInteger('opd_id')->nullable();
            $table->string('nomor_dokumen');
            $table->string('nama_dokumen');
            $table->integer('tahun_dokumen')->nullable();
            $table->json('metadata')->nullable();
            $table->string('file_scan_pdf')->nullable();
            $table->string('status')->default('Tersedia');
            $table->text('keterangan')->nullable();
            $table->unsignedBigInteger('input_by')->nullable();
            $table->timestamps();
        });

        Schema::connection($connection)->create('archive_attachments', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('archive_item_id');
            $table->string('kind')->default('primary');
            $table->string('logical_key')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('field_name')->nullable();
            $table->string('file_title')->nullable();
            $table->string('file_path');
            $table->string('file_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::connection($connection)->create('elabel_activity_logs', function ($table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('module');
            $table->text('description')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
}
