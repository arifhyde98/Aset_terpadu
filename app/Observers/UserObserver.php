<?php

namespace App\Observers;

use App\Models\Activity;
use App\Models\User;
use App\Services\UserDeletionContextStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Observer untuk Model User.
 *
 * Tahap 1B B1.5 (Revisi R1):
 * - Konteks penghapusan disimpan dalam layanan scoped WeakMap<User, array>
 *   sehingga tetap konsisten walau Dispatcher membuat instance Observer baru.
 * - Tidak menghapus berkas fisik atau menulis log sukses di deleting().
 * - Log penghapusan ditulis pada deleted() (ikut rollback bila transaksi batal).
 * - Berkas avatar dihapus hanya di DB::afterCommit() dengan penanganan error aman.
 */
class UserObserver
{
    public function __construct(
        private readonly UserDeletionContextStore $deletionContexts
    ) {}

    /**
     * Menangani event "created" User.
     */
    public function created(User $user): void
    {
        $roleName = $user->role instanceof \UnitEnum ? $user->role->value : $user->role;
        Activity::log(
            "Membuat akun baru: {$user->email} ({$roleName})",
            'info',
            Activity::MODULE_ERANDIS,
            'erandis',
            null,
            $this->sanitizeUserData($user->toArray())
        );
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

        Activity::log(
            "Memperbarui akun pengguna: {$user->email}",
            'warning',
            Activity::MODULE_ERANDIS,
            'erandis',
            $this->sanitizeUserData($oldData),
            $this->sanitizeUserData($newData)
        );
    }

    /**
     * Simpan konteks pelaku & objek sebelum SQL DELETE dieksekusi.
     * Menimpa snapshot lama bila terdapat percobaan ulang pada instance model yang sama.
     */
    public function deleting(User $user): void
    {
        $this->deletionContexts->put($user, [
            'actor_id' => auth()->id(),
            'user_id' => (int) $user->id,
            'email' => (string) $user->email,
            'avatar' => $user->avatar ? (string) $user->avatar : null,
            'old_data' => $this->sanitizeUserData($user->toArray()),
        ]);
    }

    /**
     * Hanya dipanggil setelah SQL DELETE berhasil.
     * - Log aktivitas dicatat dalam transaksi aktif sehingga ikut rollback bila transaksi gagal sesudahnya.
     * - Berkas avatar dihapus setelah commit melalui DB::afterCommit().
     */
    public function deleted(User $user): void
    {
        $context = $this->deletionContexts->pull($user) ?? [
            'actor_id' => auth()->id(),
            'user_id' => (int) $user->id,
            'email' => (string) $user->email,
            'avatar' => $user->avatar ? (string) $user->avatar : null,
            'old_data' => $this->sanitizeUserData($user->toArray()),
        ];

        $actorId = $context['actor_id'];
        if ($actorId !== null && (int) $actorId === (int) $context['user_id']) {
            $actorId = null;
        }

        Activity::create([
            'user_id' => $actorId,
            'module_id' => Activity::MODULE_ERANDIS,
            'module_key' => 'erandis',
            'description' => "Menghapus akun pengguna: {$context['email']}",
            'type' => 'danger',
            'old_data' => json_encode($context['old_data']),
        ]);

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
