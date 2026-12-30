<?php

namespace App\Services;

use App\Models\User;
use WeakMap;

/**
 * Penyimpan konteks penghapusan User yang terikat langsung pada objek model
 * menggunakan WeakMap selama siklus hidup request/scoped container.
 *
 * - Tidak menempelkan atribut ke model (aman dari save/serialisasi).
 * - Tidak bergantung pada instance Observer yang sama antar event Eloquent.
 * - Tidak menggunakan daftar statis berbasis spl_object_id.
 */
final class UserDeletionContextStore
{
    /** @var WeakMap<User, array{actor_id: ?int, user_id: int, email: string, avatar: ?string, old_data: array<string, mixed>}> */
    private WeakMap $contexts;

    public function __construct()
    {
        $this->contexts = new WeakMap();
    }

    /**
     * @param  array{actor_id: ?int, user_id: int, email: string, avatar: ?string, old_data: array<string, mixed>}  $context
     */
    public function put(User $user, array $context): void
    {
        $this->contexts[$user] = $context;
    }

    /**
     * Mengambil dan langsung menghapus konteks agar tidak terpakai ulang pada percobaan berikutnya.
     *
     * @return array{actor_id: ?int, user_id: int, email: string, avatar: ?string, old_data: array<string, mixed>}|null
     */
    public function pull(User $user): ?array
    {
        if (!isset($this->contexts[$user])) {
            return null;
        }

        $context = $this->contexts[$user];
        unset($this->contexts[$user]);

        return $context;
    }

    public function forget(User $user): void
    {
        unset($this->contexts[$user]);
    }
}
