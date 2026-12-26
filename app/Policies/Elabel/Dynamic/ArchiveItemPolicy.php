<?php

namespace App\Policies\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;

/**
 * Policy otorisasi per dokumen Arsip Bidang.
 *
 * Dokumen sensitif (terbatas, rahasia, sangat_rahasia) wajib memiliki grant aktif
 * per kemampuan (view_metadata, read_file, download, edit, loan) — termasuk untuk Superadmin.
 */
class ArchiveItemPolicy
{
    public function viewMetadata(User $user, ArchiveItem $item): bool
    {
        return $this->allowsAbility($user, $item, 'view_metadata');
    }

    public function readFile(User $user, ArchiveItem $item): bool
    {
        return $this->allowsAbility($user, $item, 'read_file');
    }

    public function download(User $user, ArchiveItem $item): bool
    {
        return $this->allowsAbility($user, $item, 'download');
    }

    /**
     * Pratinjau berkas asli di browser mensyaratkan ketiga izin:
     * viewMetadata, readFile, dan download (batas konservatif P5b).
     */
    public function preview(User $user, ArchiveItem $item): bool
    {
        return $this->viewMetadata($user, $item)
            && $this->readFile($user, $item)
            && $this->download($user, $item);
    }

    public function edit(User $user, ArchiveItem $item): bool
    {
        return $this->allowsAbility($user, $item, 'edit');
    }

    public function loan(User $user, ArchiveItem $item): bool
    {
        return $this->allowsAbility($user, $item, 'loan');
    }

    public function manageGrants(User $user, ArchiveItem $item): bool
    {
        if (! $this->inUnit($user, $item)) {
            return false;
        }

        if (in_array($item->access_level, ['rahasia', 'sangat_rahasia'], true)) {
            return $user->role === UserRole::SUPERADMIN;
        }

        return in_array($user->role, [UserRole::SUPERADMIN, UserRole::ADMIN, UserRole::ADMIN_ARSIP], true);
    }

    private function allowsAbility(User $user, ArchiveItem $item, string $ability): bool
    {
        if (! $this->inUnit($user, $item)) {
            return false;
        }

        if (! $item->isSensitive()) {
            return true;
        }

        // Dokumen sensitif tunduk pada grant aktif per kemampuan, termasuk bagi Superadmin
        return $item->activeGrants()
            ->where('user_id', $user->id)
            ->where('ability', $ability)
            ->exists();
    }

    private function inUnit(User $user, ArchiveItem $item): bool
    {
        if ($item->unit_id === null || (int) $item->unit_id <= 0) {
            return false;
        }

        return app(ArchiveUnitContext::class)->hasAccessToUnit($user, (int) $item->unit_id);
    }
}
