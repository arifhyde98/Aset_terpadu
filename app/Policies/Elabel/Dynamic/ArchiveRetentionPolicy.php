<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

class ArchiveRetentionPolicy
{
    public function viewAny(User $user, ArchiveUnit $unit): bool
    {
        return $this->hasOperationalUnitAccess($user, $unit);
    }

    public function createRule(User $user, ArchiveUnit $unit): bool
    {
        return $this->hasOperationalUnitAccess($user, $unit);
    }

    public function approveRule(User $user, ArchiveRetentionRule $rule): bool
    {
        if (! in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)) {
            return false;
        }

        return $this->hasOperationalUnitAccess($user, $rule->unit);
    }

    public function decide(User $user, ArchiveRetentionReview|ArchiveUnit $subject): bool
    {
        $unit = $subject instanceof ArchiveRetentionReview ? $subject->unit : $subject;

        return $this->hasOperationalUnitAccess($user, $unit);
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
