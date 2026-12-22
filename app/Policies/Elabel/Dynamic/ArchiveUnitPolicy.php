<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;

/**
 * Policy otorisasi pengelolaan Unit Pengelola Arsip dan penugasan anggota.
 */
class ArchiveUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::SUPERADMIN;
    }

    public function view(User $user, ArchiveUnit $unit): bool
    {
        if ($user->role === UserRole::SUPERADMIN) {
            return true;
        }

        if (in_array($user->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            return $unit->active && $unit->activeMemberships()->where('user_id', $user->id)->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::SUPERADMIN;
    }

    public function update(User $user, ArchiveUnit $unit): bool
    {
        return $user->role === UserRole::SUPERADMIN;
    }

    public function manageMembers(User $user, ArchiveUnit $unit): bool
    {
        return $user->role === UserRole::SUPERADMIN;
    }

    public function activate(User $user, ArchiveUnit $unit): bool
    {
        return $user->role === UserRole::SUPERADMIN;
    }
}
