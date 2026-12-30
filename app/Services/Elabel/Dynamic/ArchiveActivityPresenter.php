<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnitUser;
use Illuminate\Support\Collection;

final class ArchiveActivityPresenter
{
    private const LABELS = [
        'active_unit_selected' => 'Memilih unit kerja',
        'active_unit_denied' => 'Akses ke unit ditolak',
        'pilot_unit_denied' => 'Akses ditolak karena unit belum dipilih atau belum tersedia',
        'stale_unit_context_denied' => 'Akses ditolak karena pilihan unit sudah berubah',
        'role_boundary_denied' => 'Akses ditolak karena petugas tidak memiliki izin',
        'unit_created' => 'Membuat unit arsip',
        'unit_updated' => 'Mengubah data unit arsip',
        'unit_activated' => 'Mengaktifkan unit arsip',
        'unit_member_assigned' => 'Menugaskan petugas ke unit',
        'unit_member_reassigned' => 'Menugaskan kembali petugas ke unit',
        'unit_member_revoked' => 'Mengakhiri penugasan petugas',
        'type_created' => 'Menambahkan jenis arsip',
        'type_version_published' => 'Menerbitkan formulir baru untuk jenis arsip',
        'type_deactivated' => 'Menonaktifkan jenis arsip',
        'type_deleted' => 'Menghapus jenis arsip',
        'room_created' => 'Menambahkan ruang penyimpanan',
        'room_updated' => 'Mengubah data ruang penyimpanan',
        'room_deleted' => 'Menghapus ruang penyimpanan',
        'rack_created' => 'Menambahkan rak',
        'rack_updated' => 'Mengubah data rak',
        'box_created' => 'Menambahkan boks arsip',
        'box_label_printed' => 'Mencetak label boks',
        'box_location_updated' => 'Mengubah lokasi boks',
        'folder_created' => 'Menambahkan map arsip',
        'folder_updated' => 'Mengubah data map arsip',
        'storage_settings_updated' => 'Mengubah pengaturan penyimpanan',
        'item_registered' => 'Mendaftarkan arsip',
        'item_updated' => 'Memperbarui data arsip',
        'item_moved' => 'Memindahkan arsip',
        'item_exited' => 'Mencatat arsip keluar',
        'item_restored' => 'Mengembalikan arsip ke penyimpanan',
        'item_grants_updated' => 'Mengubah hak akses arsip',
        'sensitive_metadata_viewed' => 'Melihat rincian arsip terbatas',
        'file_version_uploaded' => 'Mengunggah berkas dokumen',
        'file_version_previewed' => 'Melihat pratinjau dokumen',
        'file_version_downloaded' => 'Mengunduh dokumen',
        'dossier_template_created' => 'Membuat templat persyaratan',
        'dossier_template_updated' => 'Mengubah templat persyaratan',
        'dossier_template_deactivated' => 'Menonaktifkan templat persyaratan',
        'dossier_created' => 'Membuat berkas kegiatan',
        'dossier_updated' => 'Memperbarui berkas kegiatan',
        'dossier_entry_added' => 'Menambahkan persyaratan dokumen',
        'dossier_entry_updated' => 'Mengubah persyaratan dokumen',
        'dossier_entry_removed' => 'Menghapus persyaratan dokumen',
        'dossier_item_linked' => 'Menautkan dokumen ke berkas kegiatan',
        'dossier_item_unlinked' => 'Melepas tautan dokumen dari berkas kegiatan',
        'dossier_closed' => 'Menutup dan mengunci berkas kegiatan',
        'inventory_started' => 'Memulai pemeriksaan fisik arsip',
        'inventory_line_recorded' => 'Mencatat hasil pemeriksaan arsip',
        'inventory_unexpected_found' => 'Menemukan arsip di luar daftar pemeriksaan',
        'inventory_box_drift_reviewed' => 'Meninjau perbedaan lokasi boks',
        'inventory_closed' => 'Menutup pemeriksaan fisik arsip',
        'loan_requested' => 'Mengajukan layanan arsip',
        'loan_approved' => 'Menyetujui permohonan layanan arsip',
        'loan_rejected' => 'Menolak permohonan layanan arsip',
        'loan_returned' => 'Mencatat pengembalian arsip pinjaman',
        'catalog_exported' => 'Mengekspor katalog arsip',
        'report_exported' => 'Mengekspor laporan arsip',
        'batch_bulk_upload_processed' => 'Memproses unggahan beberapa berkas',
        'batch_import_previewed' => 'Memeriksa data sebelum impor',
        'batch_import_committed' => 'Menyimpan hasil impor arsip',
        'batch_import_retried' => 'Mengulangi impor arsip',
        'batch_export_blocked' => 'Permintaan ekspor arsip ditolak',
        'batch_export_completed' => 'Menyelesaikan ekspor arsip',
        'batch_export_downloaded' => 'Mengunduh hasil ekspor arsip',
        'retention_rule_created' => 'Membuat aturan masa simpan arsip',
        'retention_rule_approved' => 'Menyetujui aturan masa simpan arsip',
        'retention_evaluated' => 'Memeriksa masa simpan arsip',
        'retention_review_held' => 'Menunda peninjauan masa simpan arsip',
        'retention_review_hold_released' => 'Melanjutkan peninjauan masa simpan arsip',
        'retention_decision_recorded' => 'Mencatat keputusan masa simpan arsip',
    ];

    /** Format only the authorized page, after cross-unit location redaction. */
    public function rows(Collection $events, int $unitId, Collection $hiddenItemIds): Collection
    {
        $ids = fn (string $type) => $events->where('subject_type', $type)->pluck('subject_id')->filter();
        $memberIds = $ids(ArchiveUnitUser::class);
        $boxIds = $ids(ArchiveBox::class);
        foreach ($events->where('action', 'item_moved') as $movement) {
            foreach ([$movement->old_data, $movement->new_data] as $data) {
                if (is_int($data['archive_box_id'] ?? null)) {
                    $boxIds->push($data['archive_box_id']);
                }
            }
        }
        $members = $memberIds->isEmpty() ? collect() : ArchiveUnitUser::where('unit_id', $unitId)->whereIn('id', $memberIds)
            ->with('user:id,name')->get()->keyBy('id');
        $boxes = $boxIds->isEmpty() ? collect() : ArchiveBox::where('unit_id', $unitId)->whereIn('id', $boxIds)
            ->pluck('nomor_box', 'id');
        $itemIds = $events->toBase()->map(fn (ArchiveEvent $event) => $this->itemId($event))
            ->filter()->unique()->diff($hiddenItemIds);
        $registers = $itemIds->isEmpty() ? collect() : ArchiveItem::where('unit_id', $unitId)->whereIn('id', $itemIds)
            ->pluck('register_no', 'id');

        return $events->map(function (ArchiveEvent $event) use ($members, $boxes, $registers) {
            $action = $event->action;
            $new = (array) $event->new_data;
            $old = (array) $event->old_data;
            $details = $this->details($action, $new, $old);
            if ($event->subject_type === ArchiveUnitUser::class && str_starts_with($action, 'unit_member_')) {
                $member = $members->get($event->subject_id);
                if ($member && (string) $member->user_id === (string) ($new['user_id'] ?? '')) {
                    $details[] = $member->user?->name;
                }
            }
            if ($event->subject_type === ArchiveBox::class && in_array($action, ['box_location_updated', 'box_label_printed'])
                && ($new['count'] ?? 1) === 1 && ($number = $boxes->get($event->subject_id))) {
                array_unshift($details, "Boks $number");
            }
            if ($action === 'item_moved') {
                foreach (['Dari' => $old, 'Ke' => $new] as $prefix => $data) {
                    $id = $data['archive_box_id'] ?? null;
                    if (is_int($id) && ($number = $boxes->get($id))) {
                        $details[] = "$prefix boks $number";
                    }
                }
            }
            if ($register = $registers->get($this->itemId($event))) {
                array_unshift($details, "No. register $register");
            }

            return [
                'time' => $event->occurred_at?->timezone('Asia/Makassar')->format('d/m/Y H:i:s'),
                'actor' => $event->actor?->name ?? 'Petugas tidak tercatat',
                'label' => self::LABELS[$action] ?? 'Aktivitas arsip lainnya',
                'detail' => implode(' · ', array_filter($details)),
            ];
        });
    }

    private function itemId(ArchiveEvent $event): ?int
    {
        if (! isset(self::LABELS[$event->action])) {
            return null;
        }
        $id = $event->subject_type === ArchiveItem::class
            ? $event->subject_id
            : ($event->new_data['archive_item_id'] ?? null);

        return is_int($id) && $id > 0 ? $id : null;
    }

    // Explicitly select public details per action. Never dump the audit payload.
    private function details(string $action, array $new, array $old): array
    {
        $data = $new + $old;
        $text = static fn ($v) => is_string($v) || is_int($v) ? trim((string) $v) : '';
        $code = $text($data['kode'] ?? null);
        $previousCode = $text($old['kode'] ?? null);
        if ($previousCode !== '' && $code !== '' && $previousCode !== $code) {
            $code = "Kode berubah dari $previousCode menjadi $code";
        }
        $status = null;
        if (isset($old['active'], $new['active']) && (bool) $old['active'] !== (bool) $new['active']) {
            $status = $new['active'] ? 'Diaktifkan' : 'Dinonaktifkan';
        }
        $name = $text($data['nama'] ?? null);
        $previous = $text($old['nama'] ?? null);
        if ($previous !== '' && $name !== '' && $previous !== $name) {
            $name = "Nama berubah dari “{$previous}” menjadi “{$name}”";
        }
        $count = static fn ($key, $suffix) => is_int($data[$key] ?? null) ? $data[$key]." $suffix" : null;
        $version = is_int($data['version'] ?? null) ? 'Versi '.$data['version'] : null;

        return match ($action) {
            'type_created' => [$name, $code, $count('field_count', 'isian tambahan')],
            'type_deleted', 'type_deactivated', 'room_created', 'room_updated', 'room_deleted',
            'folder_created', 'folder_updated', 'unit_activated', 'unit_created', 'unit_updated',
            'dossier_created', 'dossier_updated', 'dossier_template_deactivated' => [$name, $code, $status],
            'dossier_template_created', 'dossier_template_updated' => [
                $name, $code, $count('items_count', 'persyaratan'), $count('required_count', 'wajib'),
            ],
            'active_unit_selected' => [$text($new['unit_kode'] ?? null)],
            'rack_created', 'rack_updated' => [$code, $count('levels', 'tingkat'), $status],
            'box_created' => [$text($new['nomor_box'] ?? null)],
            'box_label_printed' => [$count('count', 'label')],
            'box_location_updated' => [
                $this->location($old, 'Dari'), $this->location($new, 'Ke'),
                ($new['mode'] ?? '') === 'detached' ? 'Boks dilepas dari rak' : null,
            ],
            'file_version_uploaded', 'file_version_previewed', 'file_version_downloaded',
            'retention_rule_created', 'retention_rule_approved', 'type_version_published' => [$version],
            'item_updated' => array_values(array_filter([
                'nama_dokumen' => 'nama dokumen', 'nomor_dokumen' => 'nomor dokumen', 'tahun_dokumen' => 'tahun dokumen',
            ], static fn ($key) => array_key_exists($key, $old) && array_key_exists($key, $new)
                && $old[$key] !== $new[$key], ARRAY_FILTER_USE_KEY)),
            'inventory_started', 'inventory_closed', 'inventory_box_drift_reviewed',
            'batch_export_downloaded', 'batch_export_blocked' => [$code],
            'catalog_exported', 'report_exported' => [$count('row_count', 'baris')],
            'batch_export_completed' => [$code, $count('total_rows', 'baris')],
            'batch_import_previewed' => [$code, $count('valid_rows', 'baris valid'), $count('invalid_rows', 'baris perlu diperbaiki')],
            'batch_bulk_upload_processed', 'batch_import_committed', 'batch_import_retried' => [
                $code, $count('committed_rows', 'berhasil'), $count('failed_rows', 'gagal'),
            ],
            default => [],
        };
    }

    private function location(array $data, string $prefix): ?string
    {
        $parts = [];
        foreach (['room_kode' => 'ruang', 'rack_kode' => 'rak', 'shelf_no' => 'tingkat'] as $key => $label) {
            $value = $data[$key] ?? null;
            if ((is_string($value) && trim($value) !== '') || is_int($value)) {
                $parts[] = "$label $value";
            }
        }

        return $parts ? $prefix.' '.implode(', ', $parts) : null;
    }
}
