<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * KANDIDAT MIGRASI TAHAP 1B PAKET B2 (BUKAN MIGRASI OTOMATIS).
 *
 * Disimpan di database/migrations_candidates/phase1b_b2/ agar
 * `php artisan migrate` tidak menjalankannya secara otomatis.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_event_projections')) {
            $this->ensureProjectionIndexesSafe();
            return;
        }

        Schema::create('activity_event_projections', function (Blueprint $table) {
            $table->bigIncrements('id');

            // Identitas baris proyeksi terpisah dari correlation_id lintas modul.
            $table->char('event_uuid', 36)->unique('uq_aep_event_uuid');
            $table->char('correlation_id', 36)->nullable()->index('idx_aep_correlation_id');

            $table->string('source_table', 32);
            $table->unsignedBigInteger('source_id');
            $table->string('module_key', 32);
            $table->string('activity_type', 64)->nullable();
            $table->dateTime('source_created_at')->nullable();
            $table->boolean('has_before')->default(false);
            $table->boolean('has_after')->default(false);

            // Kolom identitas historis terproteksi.
            // Catatan desain B2.1: sengaja TIDAK menyalin actor_email untuk meminimalkan paparan data pribadi.
            $table->string('actor_identity_status', 24)->default('unavailable'); // captured | system | unavailable
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 255)->nullable();
            $table->string('actor_role', 64)->nullable();
            $table->unsignedBigInteger('actor_opd_id')->nullable();
            $table->string('actor_opd_name', 255)->nullable();
            $table->string('actor_opd_source', 32)->nullable();
            $table->string('actor_type', 32)->default('unknown'); // user | system | cli | queue | unknown
            $table->dateTime('identity_recorded_at')->nullable();

            // Kolom proyeksi pencarian tersanitasi (dapat dibangun ulang tanpa menyentuh identitas historis).
            $table->text('sanitized_description')->nullable();
            $table->mediumText('sanitized_search_text')->nullable();
            $table->string('sanitizer_version', 32)->default('r2.1-v1');
            $table->dateTime('projected_at');
            $table->dateTime('search_rebuilt_at')->nullable();

            $table->unique(['source_table', 'source_id'], 'uq_aep_source');
            $table->index(['source_created_at', 'source_table', 'source_id'], 'idx_aep_timeline');
            $table->index(['module_key', 'source_created_at', 'source_id'], 'idx_aep_module_timeline');
            $table->index('sanitizer_version', 'idx_aep_sanitizer_version');
            $table->index('actor_id', 'idx_aep_actor_id');
        });
    }

    /**
     * Memulihkan indeks wajib yang hilang secara aman tanpa menghapus baris data.
     * Bila ditemukan duplikat pada kandidat indeks unik, hentikan dengan RuntimeException.
     */
    private function ensureProjectionIndexesSafe(): void
    {
        $required = [
            'uq_aep_event_uuid' => ['unique' => true, 'columns' => ['event_uuid']],
            'uq_aep_source' => ['unique' => true, 'columns' => ['source_table', 'source_id']],
            'idx_aep_correlation_id' => ['unique' => false, 'columns' => ['correlation_id']],
            'idx_aep_timeline' => ['unique' => false, 'columns' => ['source_created_at', 'source_table', 'source_id']],
            'idx_aep_module_timeline' => ['unique' => false, 'columns' => ['module_key', 'source_created_at', 'source_id']],
            'idx_aep_sanitizer_version' => ['unique' => false, 'columns' => ['sanitizer_version']],
            'idx_aep_actor_id' => ['unique' => false, 'columns' => ['actor_id']],
        ];

        $existing = \App\Support\Phase1bB2\B2CandidateSchemaManager::listTableIndexes('activity_event_projections');

        foreach ($required as $name => $spec) {
            if (
                isset($existing[$name])
                && (bool) $existing[$name]['unique'] === $spec['unique']
                && $existing[$name]['columns'] === $spec['columns']
            ) {
                continue;
            }

            if ($spec['unique']) {
                $hasDup = DB::table('activity_event_projections')
                    ->select($spec['columns'])
                    ->groupBy($spec['columns'])
                    ->havingRaw('COUNT(*) > 1')
                    ->limit(1)
                    ->exists();
                if ($hasDup) {
                    $colsLabel = implode(', ', $spec['columns']);
                    throw new \RuntimeException(
                        "Pemulihan indeks unik '{$name}' pada activity_event_projections dihentikan aman: ditemukan duplikat pada ({$colsLabel}). Tidak ada data yang dihapus."
                    );
                }
            }

            if (isset($existing[$name])) {
                continue; // Hindari drop otomatis indeks eksisting yang mismatch tanpa intervensi operator.
            }

            Schema::table('activity_event_projections', function (Blueprint $table) use ($name, $spec): void {
                if ($spec['unique']) {
                    $table->unique($spec['columns'], $name);
                } else {
                    $table->index($spec['columns'], $name);
                }
            });
        }
    }

    public function down(): void
    {
        // Sengaja tidak menjatuhkan tabel otomatis untuk mencegah kehilangan bukti identitas historis.
        // Penghapusan hanya boleh dilakukan melalui prosedur isolasi pengujian khusus.
    }
};
