<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

/**
 * Policy otorisasi Box Fisik & Cetak Label QR Mandiri Arsip Bidang (BACKLOG-01 & BACKLOG-02).
 */
class ArchiveBoxPolicy
{
    public function viewAny(User $user, ArchiveUnit $unit): bool
    {
        return $this->canOperateInUnit($user, (int) $unit->id);
    }

    public function view(User $user, ArchiveBox $box): bool
    {
        return $box->unit_id !== null
            && $this->canOperateInUnit($user, (int) $box->unit_id);
    }

    public function printLabel(User $user, ArchiveBox $box): bool
    {
        return $box->unit_id !== null
            && $this->canOperateInUnit($user, (int) $box->unit_id);
    }

    public function updateLocation(User $user, ArchiveBox $box): bool
    {
        return $box->unit_id !== null
            && $this->canOperateInUnit($user, (int) $box->unit_id);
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
