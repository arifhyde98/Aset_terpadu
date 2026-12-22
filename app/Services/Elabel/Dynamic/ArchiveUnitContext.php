<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Pengelola konteks unit pengelola arsip aktif per pengguna dan per permintaan.
 *
 * Penugasan selalu diverifikasi ulang langsung ke database pada setiap permintaan
 * sehingga pencabutan akses berlaku segera meskipun sesi masih terbuka atau cache hangat.
 */
class ArchiveUnitContext
{
    public const SESSION_KEY = 'archive_active_unit_id';

    public function __construct(private ArchiveEventLogger $events) {}

    /**
     * Ambil daftar unit pengelola arsip aktif yang diizinkan untuk pengguna (kueri segar ke DB).
     *
     * @return Collection<int, ArchiveUnit>
     */
    public function accessibleUnits(?User $user): Collection
    {
        if (! $user) {
            return collect();
        }

        if ($user->role === UserRole::SUPERADMIN) {
            return ArchiveUnit::with('opd')
                ->active()
                ->orderBy('nama')
                ->get();
        }

        if (in_array($user->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            return ArchiveUnit::with('opd')
                ->active()
                ->whereHas('activeMemberships', static function ($query) use ($user): void {
                    $query->where('user_id', $user->id);
                })
                ->orderBy('nama')
                ->get();
        }

        return collect();
    }

    /**
     * Periksa apakah pengguna memiliki akses aktif ke unit tertentu.
     */
    public function hasAccessToUnit(?User $user, int $unitId): bool
    {
        if (! $user || $unitId <= 0) {
            return false;
        }

        if ($user->role === UserRole::SUPERADMIN) {
            return ArchiveUnit::active()->whereKey($unitId)->exists();
        }

        if (in_array($user->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            return ArchiveUnit::active()
                ->whereKey($unitId)
                ->whereHas('activeMemberships', static function ($query) use ($user): void {
                    $query->where('user_id', $user->id);
                })
                ->exists();
        }

        return false;
    }

    /**
     * Resolusi unit aktif untuk permintaan saat ini.
     *
     * - Jika tepat 1 unit diizinkan: pilih otomatis.
     * - Jika > 1 unit: gunakan pilihan sesi yang masih sah; jika belum memilih, kembalikan null.
     * - Jika penugasan unit pada sesi sudah dicabut: hapus dari sesi dan kembalikan null.
     */
    public function resolveActiveUnit(Request $request, ?User $user = null): ?ArchiveUnit
    {
        $resolvedUser = $user ?? $request->user();
        $units = $this->accessibleUnits($resolvedUser);

        if ($units->isEmpty()) {
            if ($request->hasSession()) {
                $request->session()->forget(self::SESSION_KEY);
            }

            return null;
        }

        $selectedId = $request->hasSession() ? (int) $request->session()->get(self::SESSION_KEY, 0) : 0;

        if ($selectedId > 0) {
            $matched = $units->firstWhere('id', $selectedId);
            if ($matched instanceof ArchiveUnit) {
                return $matched;
            }

            // Penugasan unit sebelumnya sudah dicabut atau unit dinonaktifkan
            if ($request->hasSession()) {
                $request->session()->forget(self::SESSION_KEY);
            }
        }

        if ($units->count() === 1) {
            $single = $units->first();
            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_KEY, $single->id);
            }

            return $single;
        }

        return null;
    }

    /**
     * Tetapkan unit aktif pilihan pengguna setelah memvalidasi ulang penugasan di server.
     */
    public function setActiveUnit(Request $request, User $user, int $unitId): ?ArchiveUnit
    {
        if (! $this->hasAccessToUnit($user, $unitId)) {
            $this->events->log(
                action: 'active_unit_denied',
                subjectType: ArchiveUnit::class,
                subjectId: $unitId,
                unitId: null,
                oldData: null,
                newData: ['requested_unit_id' => $unitId],
                actor: $user
            );

            return null;
        }

        $unit = ArchiveUnit::with('opd')->find($unitId);
        if (! $unit) {
            return null;
        }

        $previousUnitId = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $unit->id);
        }

        $this->events->log(
            action: 'active_unit_selected',
            subjectType: ArchiveUnit::class,
            subjectId: $unit->id,
            unitId: $unit->id,
            oldData: ['previous_unit_id' => $previousUnitId],
            newData: ['active_unit_id' => $unit->id, 'unit_kode' => $unit->kode],
            actor: $user
        );

        return $unit;
    }
}
