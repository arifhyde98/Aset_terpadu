<?php

namespace App\Observers;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\Opd;
use App\Services\AccountService;
use App\Services\ActivityRecordingService;

/**
 * Observer untuk Model Opd.
 *
 * Mengelola otomatisasi pembuatan akun admin saat OPD baru didaftarkan
 * dan pencatatan aktivitas terstandar via ActivityRecordingService.
 */
class OpdObserver
{
    public function __construct(
        private readonly ActivityRecordingService $recorder
    ) {}

    /**
     * Menangani event "created" OPD.
     */
    public function created(Opd $opd): void
    {
        // Auto-generate akun setiap kali OPD baru dibuat (Form/Import/Seeder)
        $result = app(AccountService::class)->createOpdAccount($opd);

        // Jika dalam konteks request web, flash password ke session
        // agar bisa ditampilkan di UI SweetAlert
        if (request()->hasSession()) {
            session()->flash('new_account', [
                'opd_nama' => $opd->nama,
                'email' => $result['user']->email,
                'password' => $result['password'],
            ]);
        }

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'create',
            description: "Menambahkan Master Data OPD: {$opd->nama}",
            type: 'success',
            subjectType: 'opd',
            subjectId: (int) $opd->id,
            oldData: null,
            newData: $opd->toArray(),
            opdId: (int) $opd->id,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Menangani event "updated" OPD.
     */
    public function updated(Opd $opd): void
    {
        $changes = $opd->getChanges();
        unset($changes['updated_at']);

        if (empty($changes)) {
            return;
        }

        $oldData = [];
        $newData = [];
        foreach ($changes as $key => $newVal) {
            $oldData[$key] = $opd->getOriginal($key);
            $newData[$key] = $newVal;
        }

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'update',
            description: "Memperbarui Master Data OPD: {$opd->nama}",
            type: 'warning',
            subjectType: 'opd',
            subjectId: (int) $opd->id,
            oldData: $oldData,
            newData: $newData,
            opdId: (int) $opd->id,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Menangani event "deleted" OPD.
     */
    public function deleted(Opd $opd): void
    {
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'delete',
            description: "Menghapus Master Data OPD: {$opd->nama}",
            type: 'danger',
            subjectType: 'opd',
            subjectId: (int) $opd->id,
            oldData: $opd->toArray(),
            newData: null,
            opdId: (int) $opd->id,
            isMandatoryAudit: true,
            journalEventType: 'opd.deleted',
            skipWhenBatchSuppressed: true,
        ));
    }
}
