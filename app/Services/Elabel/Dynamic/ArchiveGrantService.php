<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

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
     * Buat token snapshot bertanda tangan HMAC untuk melindungi formulir web (termasuk tanpa JS)
     * dari konflik dua tab dan pemberian ulang hak yang kedaluwarsa/tercabut.
     *
     * @param  array<int|string, array<int, string>>  $activeAbilitiesByUser
     */
    public function buildSnapshotToken(int $unitId, int $itemId, array $activeAbilitiesByUser): string
    {
        $normalized = [];
        foreach ($activeAbilitiesByUser as $uid => $abilities) {
            $clean = array_values(array_unique(array_intersect($abilities, ArchiveItemGrant::ABILITIES)));
            sort($clean);
            if (! empty($clean)) {
                $normalized[(string) $uid] = $clean;
            }
        }
        ksort($normalized);

        $payload = json_encode([
            'u' => $unitId,
            'i' => $itemId,
            'g' => $normalized,
        ], JSON_UNESCAPED_SLASHES);

        $encoded = rtrim(strtr(base64_encode((string) $payload), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encoded, (string) config('app.key'));

        return $encoded.'.'.$sig;
    }

    /**
     * Verifikasi token snapshot dan ambil daftar ability aktif yang dilihat formulir untuk user target.
     *
     * @return array<int, string>|null
     */
    public function resolveSnapshotForUser(?string $token, int $unitId, int $itemId, int $targetUserId): ?array
    {
        if (! is_string($token) || ! str_contains($token, '.')) {
            return null;
        }

        [$encoded, $sig] = explode('.', $token, 2);
        $expectedSig = hash_hmac('sha256', $encoded, (string) config('app.key'));
        if (! hash_equals($expectedSig, $sig)) {
            return null;
        }

        $padded = strtr($encoded, '-_', '+/');
        $padLen = (4 - (strlen($padded) % 4)) % 4;
        $raw = base64_decode($padded.str_repeat('=', $padLen), true);
        if ($raw === false) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }
        if ((int) ($decoded['u'] ?? 0) !== $unitId || (int) ($decoded['i'] ?? 0) !== $itemId) {
            return null;
        }

        $usersMap = $decoded['g'] ?? [];
        if (! is_array($usersMap)) {
            return null;
        }

        $list = $usersMap[(string) $targetUserId] ?? [];
        if (! is_array($list)) {
            return [];
        }

        $clean = array_values(array_unique(array_intersect($list, ArchiveItemGrant::ABILITIES)));
        sort($clean);

        return $clean;
    }

    /**
     * Sinkronisasi daftar ability untuk satu pengguna pada satu dokumen sensitif.
     *
     * @param  array<int, string>  $abilities
     * @param  array<int, string>|null  $knownActiveAbilities
     * @return array{granted: array<int, string>, revoked: array<int, string>}
     */
    public function syncUserGrants(
        ArchiveItem $item,
        User $targetUser,
        array $abilities,
        User $actor,
        ?string $expiresAt = null,
        bool $expiresAtProvided = false,
        ?array $knownActiveAbilities = null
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
        $knownActiveSet = $knownActiveAbilities !== null
            ? array_values(array_unique(array_intersect($knownActiveAbilities, ArchiveItemGrant::ABILITIES)))
            : null;
        $hasExplicitExpiry = $expiresAtProvided || $expiresAt !== null;

        return DB::transaction(function () use ($item, $targetUser, $targetAbilities, $actor, $expiresAt, $hasExplicitExpiry, $knownActiveSet): array {
            // Kunci baris induk ArchiveItem agar perubahan bersamaan terserialisasi termasuk saat 0 baris izin
            ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            $now = now()->utc();
            $existing = ArchiveItemGrant::where('archive_item_id', $item->id)
                ->where('user_id', $targetUser->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('ability');

            $isCurrentlyActive = static function (?ArchiveItemGrant $grant) use ($now): bool {
                if (! $grant instanceof ArchiveItemGrant || $grant->revoked_at !== null) {
                    return false;
                }

                return $grant->expires_at === null || $grant->expires_at->gt($now);
            };

            $currentActiveAbilities = [];
            foreach ($existing as $ability => $grant) {
                if ($isCurrentlyActive($grant)) {
                    $currentActiveAbilities[] = $ability;
                }
            }

            // Proteksi konflik dua tab / perubahan bersamaan: jika ada hak baru yang aktif setelah formulir dibuka
            // dan tidak termasuk dalam target simpan (termasuk Cabut Semua), tolak agar hak baru tidak hilang diam-diam.
            if ($knownActiveSet !== null) {
                $addedSinceOpen = array_values(array_diff($currentActiveAbilities, $knownActiveSet));
                $wouldSilentlyRevoke = array_values(array_diff($addedSinceOpen, $targetAbilities));
                if (! empty($wouldSilentlyRevoke)) {
                    throw new ConflictHttpException(
                        'Hak akses petugas pada dokumen ini telah berubah di sesi atau tab lain sejak formulir dibuka. Muat ulang halaman untuk meninjau izin terbaru sebelum menyimpan.'
                    );
                }
            }

            $granted = [];
            $revoked = [];

            foreach ($existing as $ability => $grant) {
                if ($isCurrentlyActive($grant) && ! in_array($ability, $targetAbilities, true)) {
                    $grant->update(['revoked_at' => $now]);
                    $revoked[] = $ability;
                }
            }

            foreach ($targetAbilities as $ability) {
                $grant = $existing->get($ability);
                if ($isCurrentlyActive($grant)) {
                    // Pertahankan expires_at asli hak aktif jika pemanggil tidak mengirim expires_at eksplisit
                    if ($hasExplicitExpiry) {
                        $grant->update([
                            'granted_by' => $actor->id,
                            'expires_at' => $expiresAt,
                            'revoked_at' => null,
                        ]);
                        $granted[] = $ability;
                    }

                    continue;
                }

                // Hindari memberi ulang hak yang sudah kedaluwarsa atau tercabut karena formulir lama (stale)
                if ($knownActiveSet !== null && in_array($ability, $knownActiveSet, true)) {
                    continue;
                }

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

            if (! empty($granted) || ! empty($revoked)) {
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
            }

            return compact('granted', 'revoked');
        });
    }
}
