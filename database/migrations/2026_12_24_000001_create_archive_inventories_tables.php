<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('archive_inventories')) {
            Schema::create('archive_inventories', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->foreignId('archive_box_id')->constrained('archive_boxes')->restrictOnDelete();
                $table->string('kode', 50);
                $table->string('state', 30)->default('open');
                $table->unsignedBigInteger('active_box_id')->nullable();
                $table->json('expected_box_snapshot')->nullable();
                $table->text('notes')->nullable();
                $table->text('closing_notes')->nullable();
                $table->timestamp('box_drift_acknowledged_at')->nullable();
                $table->foreignId('box_drift_acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('box_drift_reviewed_item_ids')->nullable();
                $table->json('scope_reviews')->nullable();
                $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at');
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();

                $table->unique(['unit_id', 'kode'], 'archive_inventories_unit_kode_unique');
                $table->unique('active_box_id', 'archive_inventories_active_box_unique');
                $table->index(['unit_id', 'state', 'started_at'], 'archive_inventories_unit_state_started_idx');
                $table->index(['archive_box_id', 'state'], 'archive_inventories_box_state_idx');
            });
        }

        if (! Schema::hasTable('archive_inventory_lines')) {
            Schema::create('archive_inventory_lines', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('inventory_id')->constrained('archive_inventories')->cascadeOnDelete();
                $table->foreignId('archive_item_id')->constrained('archive_items')->restrictOnDelete();
                $table->string('line_type', 30)->default('expected');
                $table->json('expected_location');
                $table->string('result', 30)->default('belum_diperiksa');
                $table->text('notes')->nullable();
                $table->foreignId('actual_box_id')->nullable()->constrained('archive_boxes')->nullOnDelete();
                $table->string('actual_location_note', 255)->nullable();
                $table->foreignId('active_loan_id')->nullable()->constrained('archive_loans')->nullOnDelete();
                $table->timestamp('observed_at')->nullable();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('review_acknowledged_at')->nullable();
                $table->json('reviewed_state')->nullable();
                $table->json('result_history')->nullable();
                $table->timestamps();

                $table->unique(['inventory_id', 'archive_item_id'], 'archive_inventory_lines_inv_item_unique');
                $table->index(['inventory_id', 'result'], 'archive_inventory_lines_inv_result_idx');
                $table->index(['inventory_id', 'line_type'], 'archive_inventory_lines_inv_type_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_inventory_lines');
        Schema::dropIfExists('archive_inventories');
    }
};
