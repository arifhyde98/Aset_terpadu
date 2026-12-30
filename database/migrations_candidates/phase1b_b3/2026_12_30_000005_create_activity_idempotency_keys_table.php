<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KANDIDAT MIGRASI TAHAP 1B PAKET B3 (BUKAN MIGRASI OTOMATIS).
 *
 * Kunci idempotensi opsional di tingkat database untuk mencegah duplikasi
 * pencatatan ringkasan operasi logis saat permintaan diulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('activity_idempotency_keys')) {
            return;
        }

        Schema::create('activity_idempotency_keys', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('idempotency_key', 128)->unique('uq_aik_key');
            $table->char('event_uuid', 36);
            $table->char('correlation_id', 36)->nullable()->index('idx_aik_correlation_id');
            $table->string('source_table', 32);
            $table->unsignedBigInteger('source_id');
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        // Tidak menjatuhkan tabel kunci idempotensi secara otomatis.
    }
};
