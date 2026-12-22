<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Elabel\Dynamic\ArchiveUnitUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan transaksi manajemen Unit Pengelola Arsip dan penugasan anggotanya.
 */
class ArchiveUnitService
{
    public function __construct(
        private ArchiveEventLogger $events,
        private ArchiveTypeQuery $typeQuery,
        private ArchiveSchemaReadiness $schemaReadiness
    ) {}

    /**
     * Buat unit pengelola arsip baru di bawah OPD induk.
     *
     * @param  array<string, mixed>  $data
     */
    public function createUnit(array $data, User $actor): ArchiveUnit
    {
        return DB::transaction(function () use ($data, $actor): ArchiveUnit {
            // activated_at tidak boleh diisi lewat createUnit; wajib lewat activateUnit eksplisit
            $unit = ArchiveUnit::create([
                'opd_id' => (int) $data['opd_id'],
                'kode' => strtoupper(trim((string) $data['kode'])),
                'nama' => trim((string) $data['nama']),
                'active' => (bool) ($data['active'] ?? true),
                'activated_at' => null,
            ]);

            $this->events->log(
                action: 'unit_created',
                subjectType: ArchiveUnit::class,
                subjectId: $unit->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'opd_id' => $unit->opd_id,
                    'kode' => $unit->kode,
                    'nama' => $unit->nama,
                    'active' => $unit->active,
                ],
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return $unit;
        });
    }

    /**
     * Aktivasi eksplisit unit pengelola arsip oleh Superadmin (terkunci & idempoten).
     *
     * Aktivasi bersamaan tidak boleh menimpa timestamp awal atau menghasilkan event ganda.
     *
     * @return array{unit: ArchiveUnit, already_activated: bool}
     */
    public function activateUnit(ArchiveUnit $unit, User $actor): array
    {
        if (! $this->schemaReadiness->isOperationalReady()) {
            throw ValidationException::withMessages([
                'schema' => ['Struktur database operasional Arsip Bidang (A2–A5) belum lengkap. Jalankan seluruh migrasi terlebih dahulu sebelum mengaktivasi unit.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $actor): array {
            $locked = ArchiveUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();

            if ($locked->activated_at !== null) {
                return [
                    'unit' => $locked->load('opd'),
                    'already_activated' => true,
                ];
            }

            if (! $locked->active) {
                throw ValidationException::withMessages([
                    'unit' => ['Unit pengelola arsip yang berstatus nonaktif tidak dapat diaktivasi.'],
                ]);
            }

            $now = now()->utc();
            $locked->update(['activated_at' => $now]);

            $this->events->log(
                action: 'unit_activated',
                subjectType: ArchiveUnit::class,
                subjectId: $locked->id,
                unitId: $locked->id,
                oldData: ['activated_at' => null],
                newData: [
                    'kode' => $locked->kode,
                    'nama' => $locked->nama,
                    'activated_at' => $now->toIso8601String(),
                ],
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return [
                'unit' => $locked->fresh('opd'),
                'already_activated' => false,
            ];
        });
    }

    /**
     * Perbarui informasi unit pengelola arsip.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateUnit(ArchiveUnit $unit, array $data, User $actor): ArchiveUnit
    {
        return DB::transaction(function () use ($unit, $data, $actor): ArchiveUnit {
            $before = [
                'opd_id' => $unit->opd_id,
                'kode' => $unit->kode,
                'nama' => $unit->nama,
                'active' => $unit->active,
            ];

            $unit->update([
                'opd_id' => isset($data['opd_id']) ? (int) $data['opd_id'] : $unit->opd_id,
                'kode' => isset($data['kode']) ? strtoupper(trim((string) $data['kode'])) : $unit->kode,
                'nama' => isset($data['nama']) ? trim((string) $data['nama']) : $unit->nama,
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : $unit->active,
            ]);

            $after = [
                'opd_id' => $unit->opd_id,
                'kode' => $unit->kode,
                'nama' => $unit->nama,
                'active' => $unit->active,
            ];

            $this->events->log(
                action: 'unit_updated',
                subjectType: ArchiveUnit::class,
                subjectId: $unit->id,
                unitId: $unit->id,
                oldData: $before,
                newData: $after,
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return $unit->fresh('opd');
        });
    }

    /**
     * Sinkronisasi penugasan anggota unit pengelola arsip.
     *
     * Penugasan ulang memperbarui baris yang ada (menghapus revoked_at) dan mencatat peristiwa audit.
     *
     * @param  array<int, int|string>  $userIds
     * @return array{assigned: array<int, int>, reassigned: array<int, int>, revoked: array<int, int>}
     */
    public function syncMembers(ArchiveUnit $unit, array $userIds, User $actor): array
    {
        $targetIds = array_values(array_unique(array_map('intval', $userIds)));

        if (! empty($targetIds)) {
            $invalidUsers = User::whereIn('id', $targetIds)
                ->get(['id', 'role'])
                ->filter(static fn (User $u): bool => ! in_array($u->role, [UserRole::ADMIN, UserRole::ADMIN_ARSIP], true));

            if ($invalidUsers->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'user_ids' => ['Hanya pengguna dengan peran Admin Aset atau Admin Arsip yang dapat ditugaskan ke unit pengelola arsip.'],
                ]);
            }
        }

        return DB::transaction(function () use ($unit, $targetIds, $actor): array {
            $now = now()->utc();
            $existing = ArchiveUnitUser::where('unit_id', $unit->id)->lockForUpdate()->get()->keyBy('user_id');

            $assigned = [];
            $reassigned = [];
            $revoked = [];

            // Cabut penugasan aktif yang tidak lagi ada di daftar target
            foreach ($existing as $userId => $membership) {
                if ($membership->revoked_at === null && ! in_array((int) $userId, $targetIds, true)) {
                    $membership->update(['revoked_at' => $now]);
                    $revoked[] = (int) $userId;

                    $this->events->log(
                        action: 'unit_member_revoked',
                        subjectType: ArchiveUnitUser::class,
                        subjectId: $membership->id,
                        unitId: $unit->id,
                        oldData: ['user_id' => (int) $userId, 'revoked_at' => null],
                        newData: ['user_id' => (int) $userId, 'revoked_at' => $now->toIso8601String()],
                        actor: $actor
                    );
                }
            }

            // Tambahkan atau aktifkan kembali penugasan target
            foreach ($targetIds as $userId) {
                $membership = $existing->get($userId);

                if ($membership instanceof ArchiveUnitUser) {
                    if ($membership->revoked_at !== null) {
                        $oldRevokedAt = $membership->revoked_at->toIso8601String();
                        $membership->update([
                            'assigned_by' => $actor->id,
                            'assigned_at' => $now,
                            'revoked_at' => null,
                        ]);
                        $reassigned[] = $userId;

                        $this->events->log(
                            action: 'unit_member_reassigned',
                            subjectType: ArchiveUnitUser::class,
                            subjectId: $membership->id,
                            unitId: $unit->id,
                            oldData: ['user_id' => $userId, 'revoked_at' => $oldRevokedAt],
                            newData: ['user_id' => $userId, 'revoked_at' => null, 'assigned_at' => $now->toIso8601String()],
                            actor: $actor
                        );
                    }

                    continue;
                }

                $created = ArchiveUnitUser::create([
                    'unit_id' => $unit->id,
                    'user_id' => $userId,
                    'assigned_by' => $actor->id,
                    'assigned_at' => $now,
                    'revoked_at' => null,
                ]);
                $assigned[] = $userId;

                $this->events->log(
                    action: 'unit_member_assigned',
                    subjectType: ArchiveUnitUser::class,
                    subjectId: $created->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: ['user_id' => $userId, 'assigned_at' => $now->toIso8601String()],
                    actor: $actor
                );
            }

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return compact('assigned', 'reassigned', 'revoked');
        });
    }
}
