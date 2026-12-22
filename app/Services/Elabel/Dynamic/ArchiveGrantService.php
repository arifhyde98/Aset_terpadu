<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan manajemen hak akses per objek (dokumen terbatas, rahasia, sangat rahasia).
 */
class ArchiveGrantService
{
    public function __construct(
        private ArchiveUnitContext $unitContext,
        private ArchiveEventLogger $events
    ) {}

    /**
     * Sinkronisasi daftar ability untuk satu pengguna pada satu dokumen sensitif.
     *
     * @param  array<int, string>  $abilities
     * @return array{granted: array<int, string>, revoked: array<int, string>}
     */
    public function syncUserGrants(
        ArchiveItem $item,
        User $targetUser,
        array $abilities,
        User $actor,
        ?string $expiresAt = null
    ): array {
        // Rahasia dan sangat_rahasia hanya boleh diberikan oleh Superadmin
        if (in_array($item->access_level, ['rahasia', 'sangat_rahasia'], true) && $actor->role !== UserRole::SUPERADMIN) {
            abort(403, 'Hanya Superadmin yang berwenang mengatur izin dokumen rahasia atau sangat rahasia.');
        }

        // Izin per objek tidak boleh melampaui hak role & unit penerima
        if (! $this->unitContext->hasAccessToUnit($targetUser, (int) $item->unit_id)) {
            throw ValidationException::withMessages([
                'user_id' => ['Pengguna penerima izin tidak memiliki penugasan aktif pada unit dokumen ini.'],
            ]);
        }

        $targetAbilities = array_values(array_unique(array_intersect($abilities, ArchiveItemGrant::ABILITIES)));

        return DB::transaction(function () use ($item, $targetUser, $targetAbilities, $actor, $expiresAt): array {
            $now = now()->utc();
            $existing = ArchiveItemGrant::where('archive_item_id', $item->id)
                ->where('user_id', $targetUser->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('ability');

            $granted = [];
            $revoked = [];

            foreach ($existing as $ability => $grant) {
                if ($grant->revoked_at === null && ! in_array($ability, $targetAbilities, true)) {
                    $grant->update(['revoked_at' => $now]);
                    $revoked[] = $ability;
                }
            }

            foreach ($targetAbilities as $ability) {
                $grant = $existing->get($ability);
                if ($grant instanceof ArchiveItemGrant) {
                    $grant->update([
                        'granted_by' => $actor->id,
                        'expires_at' => $expiresAt,
                        'revoked_at' => null,
                    ]);
                } else {
                    ArchiveItemGrant::create([
                        'archive_item_id' => $item->id,
                        'user_id' => $targetUser->id,
                        'ability' => $ability,
                        'granted_by' => $actor->id,
                        'expires_at' => $expiresAt,
                        'revoked_at' => null,
                    ]);
                }
                $granted[] = $ability;
            }

            $this->events->log(
                action: 'item_grants_updated',
                subjectType: ArchiveItem::class,
                subjectId: $item->id,
                unitId: $item->unit_id,
                oldData: null,
                newData: [
                    'target_user_id' => $targetUser->id,
                    'granted' => $granted,
                    'revoked' => $revoked,
                ],
                actor: $actor
            );

            return compact('granted', 'revoked');
        });
    }
}
