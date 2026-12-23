<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

/**
 * Policy otorisasi Templat Berkas Kegiatan (Paket A6.2).
 *
 * Mengikuti batas otorisasi Arsip Bidang: hanya Superadmin, Admin, atau Admin Arsip
 * yang memiliki penugasan aktif pada unit pengelola pemilik templat.
 */
class ArchiveDossierTemplatePolicy
{
    public function viewAny(User $user, ArchiveUnit $unit): bool
    {
        return $this->canOperateInUnit($user, (int) $unit->id);
    }

    public function view(User $user, ArchiveDossierTemplate $template): bool
    {
        return $this->canOperateInUnit($user, (int) $template->unit_id);
    }

    public function create(User $user, ArchiveUnit $unit): bool
    {
        return $this->canOperateInUnit($user, (int) $unit->id);
    }

    public function update(User $user, ArchiveDossierTemplate $template): bool
    {
        return $this->canOperateInUnit($user, (int) $template->unit_id);
    }

    public function deactivate(User $user, ArchiveDossierTemplate $template): bool
    {
        return $this->canOperateInUnit($user, (int) $template->unit_id);
    }

    public function use(User $user, ArchiveDossierTemplate $template): bool
    {
        return $this->canOperateInUnit($user, (int) $template->unit_id);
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
