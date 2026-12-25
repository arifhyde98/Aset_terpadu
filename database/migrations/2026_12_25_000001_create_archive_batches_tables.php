<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('archive_batches')) {
            Schema::create('archive_batches', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('archive_type_id')->nullable()->constrained('archive_types')->nullOnDelete();
                $table->foreignId('archive_type_version_id')->nullable()->constrained('archive_type_versions')->nullOnDelete();
                $table->string('kind', 40);
                $table->string('kode', 50);
                $table->string('source_filename', 255)->nullable();
                $table->string('source_path', 500)->nullable();
                $table->char('source_checksum', 64)->nullable();
                $table->string('idempotency_key', 100);
                $table->json('payload_meta')->nullable();
                $table->string('result_path', 500)->nullable();
                $table->char('result_checksum', 64)->nullable();
                $table->string('state', 30)->default('previewed');
                $table->unsignedInteger('total_rows')->default(0);
                $table->unsignedInteger('valid_rows')->default(0);
                $table->unsignedInteger('invalid_rows')->default(0);
                $table->unsignedInteger('processed_rows')->default(0);
                $table->timestamp('committed_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();

                $table->unique(['unit_id', 'kind', 'idempotency_key'], 'archive_batches_unit_kind_idem_unique');
                $table->unique(['unit_id', 'kode'], 'archive_batches_unit_kode_unique');
                $table->index(['unit_id', 'kind', 'state', 'created_at'], 'archive_batches_unit_kind_state_created_idx');
                $table->index(['actor_id', 'state'], 'archive_batches_actor_state_idx');
            });
        }

        if (! Schema::hasTable('archive_batch_rows')) {
            Schema::create('archive_batch_rows', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('batch_id')->constrained('archive_batches')->cascadeOnDelete();
                $table->unsignedInteger('row_no');
                $table->json('raw_payload')->nullable();
                $table->json('normalized_payload')->nullable();
                $table->json('errors')->nullable();
                $table->foreignId('archive_item_id')->nullable()->constrained('archive_items')->nullOnDelete();
                $table->string('state', 30)->default('valid');
                $table->timestamps();

                $table->unique(['batch_id', 'row_no'], 'archive_batch_rows_batch_row_unique');
                $table->index(['batch_id', 'state'], 'archive_batch_rows_batch_state_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_batch_rows');
        Schema::dropIfExists('archive_batches');
    }
};
