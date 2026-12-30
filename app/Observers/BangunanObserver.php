<?php

namespace App\Observers;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\Bangunan;
use App\Services\ActivityRecordingService;
use Illuminate\Support\Facades\Cache;

class BangunanObserver
{
    public function __construct(
        private readonly ActivityRecordingService $recorder
    ) {}

    /**
     * Handle the Bangunan "created" event.
     */
    public function created(Bangunan $bangunan): void
    {
        $this->invalidateCache($bangunan);

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'bangunan',
            actionKey: 'create',
            description: "Menambahkan data bangunan baru: {$bangunan->nama_bangunan} ({$bangunan->kode_bangunan})",
            type: 'create',
            subjectType: 'bangunan',
            subjectId: (int) $bangunan->id,
            oldData: null,
            newData: $bangunan->toArray(),
            opdId: $bangunan->opd_id ? (int) $bangunan->opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Handle the Bangunan "updated" event.
     */
    public function updated(Bangunan $bangunan): void
    {
        $this->invalidateCache($bangunan);

        $changes = $bangunan->getChanges();
        unset($changes['updated_at']);

        if (!empty($changes)) {
            $old = [];
            foreach (array_keys($changes) as $key) {
                $old[$key] = $bangunan->getOriginal($key);
            }

            $this->recorder->record(new ActivityRecordData(
                moduleKey: 'bangunan',
                actionKey: 'update',
                description: "Memperbarui data bangunan: {$bangunan->nama_bangunan} ({$bangunan->kode_bangunan})",
                type: 'update',
                subjectType: 'bangunan',
                subjectId: (int) $bangunan->id,
                oldData: $old,
                newData: $changes,
                opdId: $bangunan->opd_id ? (int) $bangunan->opd_id : null,
                skipWhenBatchSuppressed: true,
            ));
        }
    }

    /**
     * Handle the Bangunan "deleted" event.
     */
    public function deleted(Bangunan $bangunan): void
    {
        $this->invalidateCache($bangunan);

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'bangunan',
            actionKey: 'delete',
            description: "Menghapus data bangunan: {$bangunan->nama_bangunan} ({$bangunan->kode_bangunan})",
            type: 'delete',
            subjectType: 'bangunan',
            subjectId: (int) $bangunan->id,
            oldData: $bangunan->toArray(),
            newData: null,
            opdId: $bangunan->opd_id ? (int) $bangunan->opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Invalidasi cache statistik bangunan secara tertarget.
     */
    protected function invalidateCache(Bangunan $bangunan): void
    {
        Cache::forget('bangunan.stats.global');
        if ($bangunan->opd_id) {
            Cache::forget("bangunan.stats.opd.{$bangunan->opd_id}");
        }
    }
}
