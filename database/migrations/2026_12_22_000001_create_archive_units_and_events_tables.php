<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('archive_units')) {
            Schema::create('archive_units', function (Blueprint $table) {
                $table->id();
                $table->foreignId('opd_id')->constrained('opds')->restrictOnDelete();
                $table->string('kode', 50);
                $table->string('nama', 255);
                $table->boolean('active')->default(true);
                $table->timestamp('activated_at')->nullable();
                $table->timestamps();

                $table->unique(['opd_id', 'kode'], 'archive_units_opd_kode_unique');
                $table->index(['active', 'opd_id'], 'archive_units_active_opd_idx');
            });
        }

        if (! Schema::hasTable('archive_unit_users')) {
            Schema::create('archive_unit_users', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('assigned_at');
                $table->timestamp('revoked_at')->nullable();
                $table->timestamps();

                $table->unique(['unit_id', 'user_id'], 'archive_unit_users_unit_user_unique');
                $table->index(['user_id', 'revoked_at'], 'archive_unit_users_user_revoked_idx');
            });
        }

        if (! Schema::hasTable('archive_events')) {
            Schema::create('archive_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('unit_id')->nullable()->constrained('archive_units')->nullOnDelete();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 100);
                $table->string('subject_type', 150);
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('request_id', 100)->nullable();
                $table->json('old_data')->nullable();
                $table->json('new_data')->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->index(['unit_id', 'occurred_at', 'id'], 'archive_events_unit_occurred_idx');
                $table->index(['actor_id', 'occurred_at'], 'archive_events_actor_occurred_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_events');
        Schema::dropIfExists('archive_unit_users');
        Schema::dropIfExists('archive_units');
    }
};
