<?php

namespace App\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ActivityHistoryPresenter
{
    // Older activities store only the severity in type. Match the fixed B3
    // message templates within their module, never a color or payload shape.
    private const MESSAGES = [
        'erandis' => [
            'Menambahkan kendaraan baru: ' => ['create', 'Penambahan Kendaraan'],
            'Memperbarui data kendaraan: ' => ['update', 'Perubahan Kendaraan'],
            'Menghapus data kendaraan: ' => ['delete', 'Penghapusan Kendaraan'],
            'Melakukan pembersihan massal karakter khusus nomor mesin dan nomor rangka' => ['bulk_update', 'Pembersihan Data Kendaraan'],
            'Melakukan perbaikan massal posisi Nomor Mesin dan Nomor Rangka' => ['bulk_update', 'Perbaikan Data Kendaraan'],
        ],
        'pemanfaatan' => [
            'Menambahkan data Pemanfaatan BMD [' => ['create', 'Penambahan Pemanfaatan BMD'],
            'Memperbarui Pemanfaatan BMD [' => ['update', 'Perubahan Pemanfaatan BMD'],
            'Menghapus Pemanfaatan BMD [' => ['delete', 'Penghapusan Pemanfaatan BMD'],
        ],
        'other' => [
            'Menambahkan data bangunan baru: ' => ['create', 'Penambahan Bangunan'],
            'Memperbarui data bangunan: ' => ['update', 'Perubahan Bangunan'],
            'Menghapus data bangunan: ' => ['delete', 'Penghapusan Bangunan'],
            'Pengguna berhasil login: ' => ['login', 'Login Berhasil'],
            'Pengguna logout: ' => ['logout', 'Keluar dari Akun'],
            'Percobaan login gagal untuk akun: ' => ['login_failed', 'Login Gagal'],
            'Akun dikunci sementara akibat terlalu banyak percobaan login: ' => ['lockout', 'Akun Dikunci Sementara'],
            'Reset kata sandi berhasil untuk akun: ' => ['password_reset', 'Pengaturan Ulang Kata Sandi'],
            'Membuat akun baru: ' => ['create', 'Penambahan Pengguna'],
            'Memperbarui akun pengguna: ' => ['update', 'Perubahan Pengguna'],
            'Menghapus akun pengguna: ' => ['delete', 'Penghapusan Pengguna'],
            'Menambahkan Master Data OPD: ' => ['create', 'Penambahan OPD'],
            'Memperbarui Master Data OPD: ' => ['update', 'Perubahan OPD'],
            'Menghapus Master Data OPD: ' => ['delete', 'Penghapusan OPD'],
            'Mengunduh berkas backup: ' => ['download', 'Unduh Cadangan'],
            'Menghapus berkas backup dari server: ' => ['delete', 'Permintaan Penghapusan Cadangan'],
            'Gagal menghapus berkas backup: ' => ['delete', 'Penghapusan Cadangan Gagal'],
            'Penghapusan berkas backup ditolak storage: ' => ['delete', 'Penghapusan Cadangan Ditolak'],
            'Penghapusan berkas backup selesai: ' => ['delete', 'Cadangan Dihapus'],
            'Mengajukan sinkronisasi background dari ' => ['sync', 'Permintaan Sinkronisasi'],
            'Memulai sinkronisasi stream dari ' => ['sync', 'Sinkronisasi Dimulai'],
            'Sinkronisasi background selesai ' => ['sync', 'Proses Sinkronisasi Selesai'],
            'Menyinkronkan data penuh (100% replace) dari ' => ['sync', 'Proses Sinkronisasi Selesai'],
            'Sinkronisasi background gagal dari ' => ['sync', 'Sinkronisasi Gagal'],
            'Sinkronisasi background terhenti ' => ['sync', 'Sinkronisasi Terhenti'],
            'Sinkronisasi SSE stream gagal atau terhenti' => ['sync', 'Sinkronisasi Tidak Selesai'],
            'Memulai restore database dari ' => ['restore', 'Pemulihan Data Dimulai'],
            'Gagal restore database dari ' => ['restore', 'Pemulihan Data Gagal'],
            'Memulihkan / merestore database secara menyeluruh dari ' => ['restore', 'Pemulihan Data Selesai'],
        ],
    ];

    public function __construct(private readonly ActivityLogService $logs) {}

    /** @param array<int, object> $rows */
    public function present(array $rows): void
    {
        $history = $this->snapshots($rows);
        foreach ($rows as $row) {
            $snapshot = $history[$row->source][$row->id] ?? null;
            if ($snapshot && ! $this->matches($snapshot, $row)) {
                $snapshot = null;
            }
            $row->actor = $this->actor($row->actor, $snapshot);
            $row->source_label = ActivityLogService::SOURCE_LABELS[$row->source];
            if ($row->source !== ActivityLogService::SOURCE_ACTIVITIES) {
                continue;
            }
            $action = $this->logs->resolveExplicitAction($snapshot->activity_type ?? '');
            if (! $row->action_key && $action['key']) {
                $row->action_key = $action['key'];
                $row->action_label = $action['label'];
                $row->action_badge = $action['badge'];
            }
            if ($row->module_key === 'erandis' && ! $row->action_key
                && preg_match('/^Menggabungkan [0-9]+ OPD ke dalam instansi /', $row->description)) {
                $row->action_key = 'merge';
                $row->action_label = 'Penggabungan OPD';
                $row->action_badge = 'warning';
            }
            foreach (self::MESSAGES[$row->module_key] ?? [] as $prefix => [$key, $label]) {
                if (str_starts_with($row->description, $prefix) && (! $row->action_key || $row->action_key === $key)) {
                    $row->action_key = $key;
                    $row->action_label = $label;
                    $row->action_badge = $row->type;
                    break;
                }
            }
        }
    }

    private function snapshots(array $rows): array
    {
        if (! $rows) {
            return [];
        }

        try {
            if (! Schema::hasTable('activity_event_projections')) {
                return [];
            }
            $ids = [];
            foreach ($rows as $row) {
                $ids[$row->source][] = $row->id;
            }
            $query = DB::table('activity_event_projections');
            foreach ($ids as $source => $keys) {
                $query->orWhere(fn ($q) => $q->where('source_table', $source)->whereIn('source_id', $keys));
            }
            $result = [];
            foreach ($query->get(['source_table', 'source_id', 'source_created_at', 'sanitized_description',
                'actor_identity_status', 'actor_id', 'actor_name', 'actor_opd_name', 'actor_type', 'activity_type']) as $entry) {
                $result[$entry->source_table][$entry->source_id] = $entry;
            }

            return $result;
        } catch (QueryException) {
            // A missing or partially installed optional schema must not block the history.
            return [];
        }
    }

    private function matches(object $entry, object $row): bool
    {
        return $row->created_at && $entry->source_created_at
            && Carbon::parse($row->created_at)->toDateTimeString() === $entry->source_created_at
            && $row->description === $entry->sanitized_description
            && ($row->actor['id'] === null || $row->actor['id'] === (int) $entry->actor_id);
    }

    private function actor(array $actor, ?object $entry): array
    {
        if ($entry?->actor_identity_status === 'system' && in_array($entry->actor_type, ['system', 'cli', 'queue'], true)) {
            return ['status' => 'system', 'name' => 'Sistem', 'email' => null, 'note' => 'Proses otomatis'];
        }
        if ($entry?->actor_identity_status === 'captured' && $entry->actor_type === 'user' && trim((string) $entry->actor_name) !== '') {
            return [
                'status' => 'historical',
                'name' => $this->logs->sanitizeInlineText($entry->actor_name),
                'email' => null,
                'note' => 'Saat kejadian',
                'opd' => $this->logs->sanitizeInlineText((string) $entry->actor_opd_name),
            ];
        }

        unset($actor['id']);
        $actor['note'] = match ($actor['status']) {
            'found' => 'Profil saat ini',
            'deleted' => 'Akun tidak tersedia',
            default => 'Identitas tidak tercatat',
        };

        return $actor;
    }
}
