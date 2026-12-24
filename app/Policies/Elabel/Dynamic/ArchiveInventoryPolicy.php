<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

class ArchiveInventoryPolicy
{
    public function viewAny(User $user, ArchiveUnit $unit): bool
    {
        return $this->hasOperationalUnitAccess($user, $unit);
    }

    public function view(User $user, ArchiveInventory $inventory): bool
    {
        return $this->hasOperationalUnitAccess($user, $inventory->unit);
    }

    public function create(User $user, ArchiveUnit $unit): bool
    {
        return $this->hasOperationalUnitAccess($user, $unit);
    }

    public function record(User $user, ArchiveInventory $inventory): bool
    {
        return $inventory->isOpen() && $this->hasOperationalUnitAccess($user, $inventory->unit);
    }

    public function close(User $user, ArchiveInventory $inventory): bool
    {
        return $inventory->isOpen() && $this->hasOperationalUnitAccess($user, $inventory->unit);
    }

    private function hasOperationalUnitAccess(User $user, ?ArchiveUnit $unit): bool
    {
        if (! $unit || ! $unit->active) {
            return false;
        }

        if (! in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            return false;
        }

        return app(ArchiveUnitContext::class)->hasAccessToUnit($user, (int) $unit->id);
    }
}
