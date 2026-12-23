<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Penjaga isolasi jalur Arsip Dinamis lama agar tidak pernah dapat membaca,
 * mengubah, menghapus, mengunduh, mengekspor, atau menautkan objek yang sudah
 * dikelola oleh Modul Manajemen Arsip Bidang (unit_id !== null), termasuk saat
 * sakelar ARSIP_BIDANG_ENABLED bernilai false.
 *
 * Seluruh pemeriksaan kolom unit_id aman pada skema sebelum migrasi A2/A3.
 */
class ArchiveLegacyGuard
{
    public function hasUnitColumn(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'unit_id');
    }

    public function scopeLegacyOnly(Builder $query, string $table): Builder
    {
        if ($this->hasUnitColumn($table)) {
            $query->whereNull("{$table}.unit_id");
        }

        return $query;
    }

    public function isManagedByUnit(ArchiveType|ArchiveBox|ArchiveItem|ArchiveLoan|null $model): bool
    {
        if ($model === null) {
            return false;
        }

        if ($model instanceof ArchiveLoan) {
            $model->loadMissing('item');

            return $this->isManagedByUnit($model->item);
        }

        $unitId = $model->getAttribute('unit_id');

        return $unitId !== null && (int) $unitId > 0;
    }

    public function abortIfManagedByUnit(ArchiveType|ArchiveBox|ArchiveItem|ArchiveLoan|null ...$models): void
    {
        foreach ($models as $model) {
            if ($this->isManagedByUnit($model)) {
                abort(403, 'Objek ini telah dikelola oleh Modul Manajemen Arsip Bidang dan tidak dapat diakses melalui jalur Arsip Dinamis lama.');
            }
        }
    }
}
