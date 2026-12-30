<?php

namespace App\Observers;

use App\DataTransferObjects\ActivityRecordData;
use App\Enums\UserRole;
use App\Models\Vehicle;
use App\Services\ActivityRecordingService;

/**
 * Observer untuk Model Vehicle.
 *
 * Mengelola audit trail terstandar via ActivityRecordingService dan otomatisasi OPD.
 */
class VehicleObserver
{
    public function __construct(
        private readonly ActivityRecordingService $recorder
    ) {}

    /**
     * Menangani event "creating" kendaraan.
     */
    public function creating(Vehicle $vehicle): void
    {
        // Otomatis set opd_id saat create jika user adalah Admin OPD
        if (auth()->check() && auth()->user()->role === UserRole::OPD) {
            $vehicle->opd_id = auth()->user()->opd_id;

            // Sinkronisasi teks OPD jika tersedia
            if (auth()->user()->opd) {
                $vehicle->opd = auth()->user()->opd->nama;
            }
        }
    }

    /**
     * Menangani event "created" kendaraan.
     */
    public function created(Vehicle $vehicle): void
    {
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'erandis',
            actionKey: 'create',
            description: "Menambahkan kendaraan baru: {$vehicle->no_polisi} ({$vehicle->merk})",
            type: 'success',
            subjectType: 'vehicle',
            subjectId: (int) $vehicle->id,
            oldData: null,
            newData: $vehicle->toArray(),
            opdId: $vehicle->opd_id ? (int) $vehicle->opd_id : null,
            subOpdId: $vehicle->sub_opd_id ? (int) $vehicle->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Menangani event "updated" kendaraan.
     */
    public function updated(Vehicle $vehicle): void
    {
        $changes = $vehicle->getChanges();
        unset($changes['updated_at']);

        if (empty($changes)) {
            return;
        }

        $oldData = [];
        $newData = [];
        foreach ($changes as $key => $newVal) {
            $oldData[$key] = $vehicle->getOriginal($key);
            $newData[$key] = $newVal;
        }

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'erandis',
            actionKey: 'update',
            description: "Memperbarui data kendaraan: {$vehicle->no_polisi}",
            type: 'warning',
            subjectType: 'vehicle',
            subjectId: (int) $vehicle->id,
            oldData: $oldData,
            newData: $newData,
            opdId: $vehicle->opd_id ? (int) $vehicle->opd_id : null,
            subOpdId: $vehicle->sub_opd_id ? (int) $vehicle->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Menangani event "deleted" kendaraan.
     */
    public function deleted(Vehicle $vehicle): void
    {
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'erandis',
            actionKey: 'delete',
            description: "Menghapus data kendaraan: {$vehicle->no_polisi}",
            type: 'danger',
            subjectType: 'vehicle',
            subjectId: (int) $vehicle->id,
            oldData: $vehicle->toArray(),
            newData: null,
            opdId: $vehicle->opd_id ? (int) $vehicle->opd_id : null,
            subOpdId: $vehicle->sub_opd_id ? (int) $vehicle->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }
}
