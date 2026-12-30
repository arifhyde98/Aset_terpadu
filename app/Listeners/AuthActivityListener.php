<?php

namespace App\Listeners;

use App\DataTransferObjects\ActivityRecordData;
use App\Models\User;
use App\Services\ActivityRecordingService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;

/**
 * Listener terstandar untuk kejadian autentikasi Laravel (Tahap 1B Paket B3).
 *
 * Mencatat login, logout, gagal login, lockout, dan reset password
 * tanpa pernah mencatat password maupun token reset.
 */
class AuthActivityListener
{
    public function __construct(
        private readonly ActivityRecordingService $recorder
    ) {}

    public function handleLogin(Login $event): void
    {
        $user = $event->user;
        $email = $user instanceof User ? $user->email : (string) ($user->email ?? 'unknown');
        $snapshot = $user instanceof User ? $this->recorder->snapshotFromUser($user) : null;

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'login',
            description: "Pengguna berhasil login: {$email}",
            type: 'info',
            subjectType: 'user',
            subjectId: $user instanceof User ? (int) $user->id : null,
            newData: [
                'guard' => $event->guard,
                'remember' => $event->remember,
                'ip_address' => request()?->ip(),
            ],
            actorSnapshot: $snapshot,
        ));
    }

    public function handleLogout(Logout $event): void
    {
        $user = $event->user;
        if (!$user) {
            return;
        }

        $email = $user instanceof User ? $user->email : (string) ($user->email ?? 'unknown');
        $snapshot = $user instanceof User ? $this->recorder->snapshotFromUser($user) : null;

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'logout',
            description: "Pengguna logout: {$email}",
            type: 'info',
            subjectType: 'user',
            subjectId: $user instanceof User ? (int) $user->id : null,
            newData: [
                'guard' => $event->guard,
                'ip_address' => request()?->ip(),
            ],
            actorSnapshot: $snapshot,
        ));
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user;
        $email = isset($event->credentials['email'])
            ? (string) $event->credentials['email']
            : ($user instanceof User ? $user->email : 'unknown');

        // Pelaku gagal login belum terverifikasi: JANGAN menyematkan akun target sebagai user_id/actor_id!
        // Referensi akun target disimpan terpisah di metadata (tanpa password/kredensial).
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'login_failed',
            description: "Percobaan login gagal untuk akun: {$email}",
            type: 'warning',
            subjectType: 'user',
            subjectId: $user instanceof User ? (int) $user->id : null,
            newData: [
                'guard' => $event->guard,
                'target_user_id' => $user instanceof User ? (int) $user->id : null,
                'target_email' => $email,
                'ip_address' => request()?->ip(),
            ],
            actorSnapshot: [
                'actor_id' => null,
                'actor_name' => null,
                'actor_type' => 'unknown',
            ],
        ));
    }

    public function handleLockout(Lockout $event): void
    {
        $email = (string) ($event->request->input('email') ?? 'unknown');

        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'lockout',
            description: "Akun dikunci sementara akibat terlalu banyak percobaan login: {$email}",
            type: 'danger',
            subjectType: 'user',
            newData: [
                'email' => $email,
                'ip_address' => $event->request->ip(),
            ],
            actorSnapshot: [
                'actor_id' => null,
                'actor_type' => 'unknown',
            ],
        ));
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $user = $event->user;
        $email = $user instanceof User ? $user->email : (string) ($user->email ?? 'unknown');
        $snapshot = $user instanceof User ? $this->recorder->snapshotFromUser($user) : null;

        // Jangan pernah mencatat password baru maupun token reset!
        $this->recorder->record(new ActivityRecordData(
            moduleKey: 'system',
            actionKey: 'password_reset',
            description: "Reset kata sandi berhasil untuk akun: {$email}",
            type: 'warning',
            subjectType: 'user',
            subjectId: $user instanceof User ? (int) $user->id : null,
            newData: [
                'ip_address' => request()?->ip(),
            ],
            actorSnapshot: $snapshot,
            isMandatoryAudit: true,
            journalEventType: 'auth.password_reset',
        ));
    }
}
