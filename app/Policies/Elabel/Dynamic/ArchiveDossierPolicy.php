<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

/**
 * Policy otorisasi Berkas Kegiatan (A6.1).
 *
 * Pada A6.1, berkas kegiatan dibatasi pada cakupan internal unit pengelola aktif
 * dan hanya dapat diakses oleh Superadmin, Admin, atau Admin Arsip yang memiliki
 * penugasan aktif pada unit bersangkutan.
 */
class ArchiveDossierPolicy
{
    public function viewAny(User $user, ArchiveUnit $unit): bool
    {
        return $this->canOperateInUnit($user, (int) $unit->id);
    }

    public function view(User $user, ArchiveDossier $dossier): bool
    {
        return $this->isInternalScope($dossier)
            && $this->canOperateInUnit($user, (int) $dossier->unit_id);
    }

    public function create(User $user, ArchiveUnit $unit): bool
    {
        return $this->canOperateInUnit($user, (int) $unit->id);
    }

    public function update(User $user, ArchiveDossier $dossier): bool
    {
        return $this->isInternalScope($dossier)
            && $this->canOperateInUnit($user, (int) $dossier->unit_id);
    }

    public function manageEntries(User $user, ArchiveDossier $dossier): bool
    {
        return $this->isInternalScope($dossier)
            && $this->canOperateInUnit($user, (int) $dossier->unit_id);
    }

    public function close(User $user, ArchiveDossier $dossier): bool
    {
        return $this->isInternalScope($dossier)
            && $this->canOperateInUnit($user, (int) $dossier->unit_id);
    }

    private function isInternalScope(ArchiveDossier $dossier): bool
    {
        return $dossier->access_level === ArchiveDossier::ACCESS_INTERNAL;
    }

    private function canOperateInUnit(User $user, int $unitId): bool
    {
        if (! in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            return false;
        }

        if ($unitId <= 0) {
            return false;
        }

        return app(ArchiveUnitContext::class)->hasAccessToUnit($user, $unitId);
    }
}
