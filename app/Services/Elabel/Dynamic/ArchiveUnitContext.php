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
 * Penugasan, status aktif unit, aktivasi eksplisit (activated_at), kesiapan skema,
 * dan daftar unit pilot selalu diverifikasi ulang pada setiap permintaan.
 * Bila pilihan unit gugur, pengguna wajib memilih ulang dan sistem tidak pernah
 * melakukan perpindahan otomatis ke unit lain pada pengiriman formulir lama.
 */
class ArchiveUnitContext
{
    public const SESSION_KEY = 'archive_active_unit_id';

    public const SESSION_MAP_KEY = 'archive_active_unit_by_user';

    public const SESSION_RESELECT_MAP_KEY = 'archive_unit_reselect_by_user';

    public function __construct(
        private ArchiveEventLogger $events,
        private ArchiveFeatureFlag $features,
        private ArchiveSchemaReadiness $schemaReadiness
    ) {}

    /**
     * Periksa apakah sebuah unit memenuhi seluruh syarat operasional Arsip Bidang:
     * skema operasional siap, sakelar global aktif, unit aktif, sudah diaktivasi eksplisit,
     * dan masuk daftar unit pilot.
     */
    public function isUnitOperational(ArchiveUnit $unit): bool
    {
        return $this->schemaReadiness->isOperationalReady()
            && $this->features->isEnabled()
            && $unit->active
            && $unit->activated_at !== null
            && $this->features->isUnitEnabled((int) $unit->id);
    }

    /**
     * Ambil daftar unit pengelola arsip yang diizinkan untuk pengguna (kueri segar ke DB).
     *
     * @return Collection<int, ArchiveUnit>
     */
    public function accessibleUnits(?User $user, bool $operationalOnly = true): Collection
    {
        if (! $user || ! $this->schemaReadiness->isPreparationReady()) {
            return collect();
        }

        if ($operationalOnly && ! $this->schemaReadiness->isOperationalReady()) {
            return collect();
        }

        $query = ArchiveUnit::with('opd')->active()->orderBy('nama');

        if ($user->role === UserRole::SUPERADMIN) {
            $units = $query->get();
        } elseif (in_array($user->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)) {
            $units = $query
                ->whereHas('activeMemberships', static function ($q) use ($user): void {
                    $q->where('user_id', $user->id);
                })
                ->get();
        } else {
            return collect();
        }

        if (! $operationalOnly) {
            return $units;
        }

        return $units
            ->filter(fn (ArchiveUnit $unit): bool => $this->isUnitOperational($unit))
            ->values();
    }

    /**
     * Periksa apakah pengguna memiliki akses aktif ke unit tertentu.
     */
    public function hasAccessToUnit(?User $user, int $unitId, bool $operationalOnly = true): bool
    {
        if (! $user || $unitId <= 0 || ! $this->schemaReadiness->isPreparationReady()) {
            return false;
        }

        if ($operationalOnly && ! $this->schemaReadiness->isOperationalReady()) {
            return false;
        }

        $unit = ArchiveUnit::active()->whereKey($unitId)->first();
        if (! $unit) {
            return false;
        }

        $hasRoleAccess = $user->role === UserRole::SUPERADMIN
            || (in_array($user->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true)
                && $unit->activeMemberships()->where('user_id', $user->id)->exists());

        if (! $hasRoleAccess) {
            return false;
        }

        return $operationalOnly ? $this->isUnitOperational($unit) : true;
    }

    /**
     * Resolusi unit aktif untuk permintaan saat ini.
     *
     * Tidak pernah mengisi activated_at secara otomatis.
     * - Jika pilihan sesi sebelumnya gugur: tandai perlu pilih ulang (reselectRequired)
     *   sehingga sistem TIDAK pernah diam-diam berpindah otomatis ke unit tersisa.
     * - Jika tepat 1 unit operasional & tidak dalam status perlu pilih ulang: pilih otomatis.
     */
    public function resolveActiveUnit(Request $request, ?User $user = null, bool $operationalOnly = true): ?ArchiveUnit
    {
        $resolvedUser = $user ?? $request->user();
        $units = $this->accessibleUnits($resolvedUser, $operationalOnly);

        $selectedId = $this->readSessionSelection($request, $resolvedUser);

        if ($units->isEmpty()) {
            if ($selectedId > 0) {
                $this->markReselectRequired($request, $resolvedUser);
            }
            $this->clearSessionSelection($request, $resolvedUser);

            return null;
        }

        if ($selectedId > 0) {
            $matched = $units->firstWhere('id', $selectedId);
            if ($matched instanceof ArchiveUnit) {
                return $matched;
            }

            // Pilihan unit sebelumnya gugur (dicabut, nonaktif, atau dikeluarkan dari pilot):
            // hapus pilihan dan tandai pengguna wajib memilih ulang secara eksplisit.
            $this->clearSessionSelection($request, $resolvedUser);
            $this->markReselectRequired($request, $resolvedUser);

            return null;
        }

        if ($this->isReselectRequired($request, $resolvedUser)) {
            return null;
        }

        if ($units->count() === 1) {
            $single = $units->first();
            $this->writeSessionSelection($request, $resolvedUser, (int) $single->id);

            return $single;
        }

        return null;
    }

    /**
     * Tetapkan unit aktif pilihan pengguna setelah memvalidasi ulang penugasan, aktivasi, dan daftar pilot di server.
     */
    public function setActiveUnit(Request $request, User $user, int $unitId): ?ArchiveUnit
    {
        if (! $this->hasAccessToUnit($user, $unitId, operationalOnly: true)) {
            $hasMembershipOnly = $this->hasAccessToUnit($user, $unitId, operationalOnly: false);

            $this->events->log(
                action: $hasMembershipOnly ? 'pilot_unit_denied' : 'active_unit_denied',
                subjectType: ArchiveUnit::class,
                subjectId: $unitId,
                unitId: null,
                oldData: null,
                newData: [
                    'requested_unit_id' => $unitId,
                    'reason' => $hasMembershipOnly ? 'unit_not_pilot_or_not_activated' : 'no_unit_membership',
                ],
                actor: $user
            );

            return null;
        }

        $unit = ArchiveUnit::with('opd')->find($unitId);
        if (! $unit) {
            return null;
        }

        $previousUnitId = $this->readSessionSelection($request, $user) ?: null;
        $this->writeSessionSelection($request, $user, (int) $unit->id);
        $this->clearReselectRequired($request, $user);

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

    public function isReselectRequired(Request $request, ?User $user): bool
    {
        if (! $request->hasSession() || ! $user) {
            return false;
        }

        $map = (array) $request->session()->get(self::SESSION_RESELECT_MAP_KEY, []);

        return (bool) ($map[$user->id] ?? false);
    }

    private function markReselectRequired(Request $request, ?User $user): void
    {
        if (! $request->hasSession() || ! $user) {
            return;
        }

        $map = (array) $request->session()->get(self::SESSION_RESELECT_MAP_KEY, []);
        $map[$user->id] = true;
        $request->session()->put(self::SESSION_RESELECT_MAP_KEY, $map);
    }

    private function clearReselectRequired(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $map = (array) $request->session()->get(self::SESSION_RESELECT_MAP_KEY, []);
        unset($map[$user->id]);
        $request->session()->put(self::SESSION_RESELECT_MAP_KEY, $map);
    }

    private function readSessionSelection(Request $request, ?User $user): int
    {
        if (! $request->hasSession() || ! $user) {
            return 0;
        }

        $map = (array) $request->session()->get(self::SESSION_MAP_KEY, []);
        if (array_key_exists($user->id, $map)) {
            return (int) $map[$user->id];
        }

        return (int) $request->session()->get(self::SESSION_KEY, 0);
    }

    private function writeSessionSelection(Request $request, User $user, int $unitId): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $map = (array) $request->session()->get(self::SESSION_MAP_KEY, []);
        $map[$user->id] = $unitId;
        $request->session()->put(self::SESSION_MAP_KEY, $map);
    }

    private function clearSessionSelection(Request $request, ?User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        if ($user) {
            $map = (array) $request->session()->get(self::SESSION_MAP_KEY, []);
            unset($map[$user->id]);
            $request->session()->put(self::SESSION_MAP_KEY, $map);
        }

        $request->session()->forget(self::SESSION_KEY);
    }
}
