<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

/**
 * Policy otorisasi Master Jenis Arsip dan Form Builder per unit pengelola.
 */
class ArchiveTypePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN, UserRole::ADMIN_ARSIP], true);
    }

    public function view(User $user, ArchiveType $type): bool
    {
        return $this->canAccessUnit($user, $type->unit_id);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN, UserRole::ADMIN_ARSIP], true);
    }

    public function update(User $user, ArchiveType $type): bool
    {
        return $this->canAccessUnit($user, $type->unit_id);
    }

    public function publishVersion(User $user, ArchiveType $type): bool
    {
        return $this->canAccessUnit($user, $type->unit_id);
    }

    public function delete(User $user, ArchiveType $type): bool
    {
        return $this->canAccessUnit($user, $type->unit_id);
    }

    private function canAccessUnit(User $user, ?int $unitId): bool
    {
        if ($user->role === UserRole::SUPERADMIN) {
            return true;
        }

        if ($unitId === null || $unitId <= 0) {
            return false;
        }

        return app(ArchiveUnitContext::class)->hasAccessToUnit($user, $unitId);
    }
}
