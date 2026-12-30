<?php

namespace App\Observers;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Services\ActivityRecordingService;
use App\Services\Pemanfaatan\PemanfaatanService;

/**
 * Observer untuk pencatatan Audit Trail terstandar & invalidasi cache terarah Modul Pemanfaatan BMD.
 */
class PemanfaatanBmdObserver
{
    public function __construct(
        private readonly ActivityRecordingService $recorder
    ) {}

    public function created(PemanfaatanBmd $pemanfaatan): void
    {
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'pemanfaatan',
            actionKey: 'create',
            description: "Menambahkan data Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            type: 'create',
            subjectType: 'pemanfaatan_bmd',
            subjectId: (int) $pemanfaatan->id,
            oldData: null,
            newData: $pemanfaatan->toArray(),
            opdId: $pemanfaatan->opd_id ? (int) $pemanfaatan->opd_id : null,
            subOpdId: $pemanfaatan->sub_opd_id ? (int) $pemanfaatan->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));

        app(PemanfaatanService::class)->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);
    }

    public function updated(PemanfaatanBmd $pemanfaatan): void
    {
        $changes = $pemanfaatan->getChanges();
        unset($changes['updated_at']);

        if (empty($changes)) {
            return;
        }

        $oldData = array_intersect_key($pemanfaatan->getOriginal(), $changes);

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'pemanfaatan',
            actionKey: 'update',
            description: "Memperbarui Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            type: 'update',
            subjectType: 'pemanfaatan_bmd',
            subjectId: (int) $pemanfaatan->id,
            oldData: $oldData,
            newData: $changes,
            opdId: $pemanfaatan->opd_id ? (int) $pemanfaatan->opd_id : null,
            subOpdId: $pemanfaatan->sub_opd_id ? (int) $pemanfaatan->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));

        app(PemanfaatanService::class)->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);
    }

    public function deleted(PemanfaatanBmd $pemanfaatan): void
    {
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'pemanfaatan',
            actionKey: 'delete',
            description: "Menghapus Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            type: 'delete',
            subjectType: 'pemanfaatan_bmd',
            subjectId: (int) $pemanfaatan->id,
            oldData: $pemanfaatan->toArray(),
            newData: null,
            opdId: $pemanfaatan->opd_id ? (int) $pemanfaatan->opd_id : null,
            subOpdId: $pemanfaatan->sub_opd_id ? (int) $pemanfaatan->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));

        app(PemanfaatanService::class)->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);
    }
}
