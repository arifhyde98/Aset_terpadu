<?php

namespace App\Observers;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\User;
use App\Services\ActivityRecordingService;
use App\Services\UserDeletionContextStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Observer untuk Model User.
 *
 * Tahap 1B B1.5 + B3:
 * - Konteks penghapusan disimpan dalam layanan scoped WeakMap<User, array>.
 * - Seluruh pencatatan diarahkan ke ActivityRecordingService (modul 'system').
 * - Penghapusan akun bersifat wajib audit (menulis jurnal B2 di transaksi yang sama bila aktif).
 * - Berkas avatar dihapus hanya di DB::afterCommit() dengan penanganan error aman.
 */
class UserObserver
{
    public function __construct(
        private readonly UserDeletionContextStore $deletionContexts,
        private readonly ActivityRecordingService $recorder,
    ) {}

    /**
     * Menangani event "created" User.
     */
    public function created(User $user): void
    {
        $roleName = $user->role instanceof \UnitEnum ? $user->role->value : $user->role;
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'create',
            description: "Membuat akun baru: {$user->email} ({$roleName})",
            type: 'info',
            subjectType: 'user',
            subjectId: (int) $user->id,
            oldData: null,
            newData: $this->sanitizeUserData($user->toArray()),
            opdId: $user->opd_id ? (int) $user->opd_id : null,
            subOpdId: $user->sub_opd_id ? (int) $user->sub_opd_id : null,
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Menangani event "updated" User.
     */
    public function updated(User $user): void
    {
        $changes = $user->getChanges();
        unset($changes['updated_at'], $changes['remember_token']);

        if (empty($changes)) {
            return;
        }

        $oldData = [];
        $newData = [];
        foreach ($changes as $key => $newVal) {
            $oldData[$key] = $user->getOriginal($key);
            $newData[$key] = $newVal;
        }

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'update',
            description: "Memperbarui akun pengguna: {$user->email}",
            type: 'warning',
            subjectType: 'user',
            subjectId: (int) $user->id,
            oldData: $this->sanitizeUserData($oldData),
            newData: $this->sanitizeUserData($newData),
            opdId: $user->opd_id ? (int) $user->opd_id : null,
            subOpdId: $user->sub_opd_id ? (int) $user->sub_opd_id : null,
            isMandatoryAudit: array_key_exists('role', $changes) || array_key_exists('opd_id', $changes) || array_key_exists('sub_opd_id', $changes),
            journalEventType: 'user.updated',
            skipWhenBatchSuppressed: true,
        ));
    }

    /**
     * Simpan konteks pelaku & objek sebelum SQL DELETE dieksekusi.
     * Menimpa snapshot lama bila terdapat percobaan ulang pada instance model yang sama.
     */
    public function deleting(User $user): void
    {
        $this->deletionContexts->put($user, [
            'actor_snapshot' => $this->recorder->resolveActorSnapshot(),
            'actor_id' => auth()->id(),
            'user_id' => (int) $user->id,
            'email' => (string) $user->email,
            'opd_id' => $user->opd_id ? (int) $user->opd_id : null,
            'sub_opd_id' => $user->sub_opd_id ? (int) $user->sub_opd_id : null,
            'avatar' => $user->avatar ? (string) $user->avatar : null,
            'old_data' => $this->sanitizeUserData($user->toArray()),
        ]);
    }

    /**
     * Hanya dipanggil setelah SQL DELETE berhasil.
     * - Log aktivitas & jurnal wajib dicatat dalam transaksi aktif sehingga ikut rollback bila transaksi gagal sesudahnya.
     * - Berkas avatar dihapus setelah commit melalui DB::afterCommit().
     */
    public function deleted(User $user): void
    {
        $context = $this->deletionContexts->pull($user) ?? [
            'actor_snapshot' => $this->recorder->resolveActorSnapshot(),
            'actor_id' => auth()->id(),
            'user_id' => (int) $user->id,
            'email' => (string) $user->email,
            'opd_id' => $user->opd_id ? (int) $user->opd_id : null,
            'sub_opd_id' => $user->sub_opd_id ? (int) $user->sub_opd_id : null,
            'avatar' => $user->avatar ? (string) $user->avatar : null,
            'old_data' => $this->sanitizeUserData($user->toArray()),
        ];

        $actorSnapshot = $context['actor_snapshot'];
        if (($actorSnapshot['actor_id'] ?? null) !== null && (int) $actorSnapshot['actor_id'] === (int) $context['user_id']) {
            $actorSnapshot['actor_id'] = null;
        }

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'delete',
            description: "Menghapus akun pengguna: {$context['email']}",
            type: 'danger',
            subjectType: 'user',
            subjectId: (int) $context['user_id'],
            oldData: $context['old_data'],
            newData: null,
            actorSnapshot: $actorSnapshot,
            isMandatoryAudit: true,
            journalEventType: 'user.deleted',
            opdId: $context['opd_id'],
            subOpdId: $context['sub_opd_id'],
        ));

        $avatarPath = $context['avatar'];
        if ($avatarPath === null || $avatarPath === '') {
            return;
        }

        $userId = $context['user_id'];
        $email = $context['email'];

        DB::afterCommit(static function () use ($userId, $email, $avatarPath): void {
            try {
                $deleted = Storage::disk('public')->delete($avatarPath);
                if ($deleted === false) {
                    Log::warning('Gagal menghapus berkas avatar pengguna setelah commit; diperlukan pembersihan manual.', [
                        'user_id' => $userId,
                        'email' => $email,
                        'disk' => 'public',
                        'avatar_path' => $avatarPath,
                        'recovery' => 'Periksa izin storage dan hapus berkas yatim secara manual bila tidak lagi dirujuk.',
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Terjadi galat saat menghapus berkas avatar pengguna setelah commit; diperlukan pembersihan manual.', [
                    'user_id' => $userId,
                    'email' => $email,
                    'disk' => 'public',
                    'avatar_path' => $avatarPath,
                    'error' => $e->getMessage(),
                    'recovery' => 'Periksa izin storage dan hapus berkas yatim secara manual bila tidak lagi dirujuk.',
                ]);
            }
        });
    }

    /**
     * Menyaring atribut sensitif agar tidak tercatat pada log aktivitas.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitizeUserData(array $data): array
    {
        unset($data['password'], $data['plain_password'], $data['remember_token']);
        return $data;
    }
}
