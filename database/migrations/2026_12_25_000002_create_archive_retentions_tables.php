<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('archive_retention_rules')) {
            Schema::create('archive_retention_rules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->foreignId('archive_type_id')->constrained('archive_types')->restrictOnDelete();
                $table->unsignedInteger('version');
                $table->string('basis', 255);
                $table->string('trigger_event', 50);
                $table->unsignedInteger('active_months');
                $table->unsignedInteger('inactive_months');
                $table->string('final_disposition', 50);
                $table->text('notes')->nullable();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['archive_type_id', 'version'], 'arr_type_version_unique');
                $table->index(['unit_id', 'archive_type_id'], 'arr_unit_type_idx');
            });
        }

        if (! Schema::hasTable('archive_retention_reviews')) {
            Schema::create('archive_retention_reviews', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('unit_id')->constrained('archive_units')->restrictOnDelete();
                $table->foreignId('archive_item_id')->constrained('archive_items')->restrictOnDelete();
                $table->foreignId('rule_id')->constrained('archive_retention_rules')->restrictOnDelete();
                $table->date('trigger_date');
                $table->date('inactive_on');
                $table->date('due_on');
                $table->string('status', 50)->default('aktif');
                $table->text('hold_reason')->nullable();
                $table->foreignId('held_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('held_at')->nullable();
                $table->string('decision', 50)->nullable();
                $table->text('decision_notes')->nullable();
                $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('decided_at')->nullable();
                $table->string('evidence_path', 255)->nullable();
                $table->string('evidence_name', 255)->nullable();
                $table->unsignedInteger('lock_version')->default(1);
                $table->timestamps();

                $table->unique(['archive_item_id', 'rule_id'], 'arrv_item_rule_unique');
                $table->index(['unit_id', 'status', 'due_on'], 'arrv_unit_status_due_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_retention_reviews');
        Schema::dropIfExists('archive_retention_rules');
    }
};
