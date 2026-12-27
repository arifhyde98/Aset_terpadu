<?php

namespace App\Observers;

use App\Models\Activity;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Services\Pemanfaatan\PemanfaatanService;

/**
 * Observer untuk pencatatan Audit Trail & invalidasi cache terarah Modul Pemanfaatan BMD.
 */
class PemanfaatanBmdObserver
{
    public function created(PemanfaatanBmd $pemanfaatan): void
    {
        Activity::log(
            "Menambahkan data Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            'create',
            Activity::MODULE_SIPAT,
            'pemanfaatan',
            null,
            $pemanfaatan->toArray()
        );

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

        Activity::log(
            "Memperbarui Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            'update',
            Activity::MODULE_SIPAT,
            'pemanfaatan',
            $oldData,
            $changes
        );

        app(PemanfaatanService::class)->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);
    }

    public function deleted(PemanfaatanBmd $pemanfaatan): void
    {
        Activity::log(
            "Menghapus Pemanfaatan BMD [{$pemanfaatan->kode_pemanfaatan}] - {$pemanfaatan->judul_peruntukan}",
            'delete',
            Activity::MODULE_SIPAT,
            'pemanfaatan',
            $pemanfaatan->toArray(),
            null
        );

        app(PemanfaatanService::class)->invalidateDashboardCache($pemanfaatan->opd_id, $pemanfaatan->sub_opd_id);
    }
}
