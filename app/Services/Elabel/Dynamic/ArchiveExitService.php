<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan transaksi pengeluaran arsip (Arsip Keluar) dan pemulihannya (Pemulihan Arsip).
 *
 * Pengeluaran menyimpan snapshot lokasi, melepas slot box, dan TIDAK menghapus dokumen/berkas/riwayat.
 * Pemulihan memvalidasi ketersediaan slot box tujuan dan mencegah pemulihan berulang.
 */
class ArchiveExitService
{
    public function __construct(private ArchiveEventLogger $events) {}

    /**
     * Keluarkan dokumen arsip dengan alasan wajib; lepaskan slot box aktif dan simpan snapshot lokasi.
     */
    public function exitItem(ArchiveUnit $unit, ArchiveItem $item, string $reason, User $actor): ArchiveExit
    {
        return DB::transaction(function () use ($unit, $item, $reason, $actor): ArchiveExit {
            $lockedItem = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
            }

            if ($lockedItem->lifecycle === 'keluar') {
                throw new HttpException(409, 'Dokumen ini sudah berstatus keluar.');
            }

            if ($lockedItem->archive_box_id) {
                ArchiveBox::whereKey($lockedItem->archive_box_id)->lockForUpdate()->first();
            }

            $hasActivePhysicalLoan = ArchiveLoan::where('archive_item_id', $lockedItem->id)
                ->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->lockForUpdate()
                ->exists();

            if ($hasActivePhysicalLoan) {
                throw new HttpException(409, 'Dokumen yang sedang dipinjam secara fisik tidak dapat dikeluarkan.');
            }

            $snapshot = [
                'archive_box_id' => $lockedItem->archive_box_id,
                'nomor_box' => $lockedItem->box?->nomor_box,
                'folder_id' => $lockedItem->folder_id,
                'folder_kode' => $lockedItem->folder?->kode,
                'previous_status' => $lockedItem->status,
            ];

            $now = now()->utc();

            // Lepaskan lokasi aktif agar slot box tersedia kembali; berkas & riwayat tetap terjaga
            $lockedItem->update([
                'lock_version' => $lockedItem->lock_version + 1,
                'archive_box_id' => null,
                'folder_id' => null,
                'lifecycle' => 'keluar',
                'status' => 'Keluar',
            ]);

            $exit = ArchiveExit::create([
                'archive_item_id' => $lockedItem->id,
                'reason' => trim($reason),
                'location_snapshot' => $snapshot,
                'exited_at' => $now,
                'exited_by' => $actor->id,
                'restored_at' => null,
                'restored_by' => null,
            ]);

            $this->events->log(
                action: 'item_exited',
                subjectType: ArchiveExit::class,
                subjectId: $exit->id,
                unitId: $unit->id,
                oldData: $snapshot,
                newData: ['lifecycle' => 'keluar', 'reason' => $exit->reason],
                actor: $actor
            );

            return $exit->load('item');
        });
    }

    /**
     * Pulihkan dokumen keluar kembali ke katalog aktif; wajib memperoleh slot box valid untuk arsip fisik.
     */
    public function restoreExit(
        ArchiveUnit $unit,
        ArchiveExit $exit,
        User $actor,
        ?int $targetBoxId = null,
        ?int $targetFolderId = null
    ): ArchiveExit {
        return DB::transaction(function () use ($unit, $exit, $actor, $targetBoxId, $targetFolderId): ArchiveExit {
            // Urutan kunci deterministik: item -> target box -> exit
            $lockedItem = ArchiveItem::whereKey($exit->archive_item_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Arsip keluar berada di luar unit pengelola aktif Anda.');
            }

            $lockedExit = ArchiveExit::whereKey($exit->id)->lockForUpdate()->firstOrFail();
            if ($lockedExit->restored_at !== null) {
                throw new HttpException(409, 'Catatan arsip keluar ini sudah pernah dipulihkan.');
            }

            $resolvedBoxId = null;
            $resolvedFolderId = null;

            if ($lockedItem->medium !== 'elektronik') {
                $candidateBoxId = $targetBoxId ?: ($lockedExit->location_snapshot['archive_box_id'] ?? null);
                if (! $candidateBoxId) {
                    throw ValidationException::withMessages([
                        'archive_box_id' => ['Pemulihan arsip fisik wajib memilih box tujuan yang valid.'],
                    ]);
                }

                $box = ArchiveBox::whereKey((int) $candidateBoxId)->lockForUpdate()->first();
                if (! $box || (int) $box->unit_id !== (int) $unit->id || (int) $box->archive_type_id !== (int) $lockedItem->archive_type_id || ! $box->active) {
                    throw ValidationException::withMessages([
                        'archive_box_id' => ['Box tujuan pemulihan tidak valid, nonaktif, berbeda jenis, atau berbeda unit.'],
                    ]);
                }

                $usedSlots = ArchiveItem::where('archive_box_id', $box->id)
                    ->where('lifecycle', '!=', 'keluar')
                    ->count();

                if ($usedSlots >= (int) $box->kapasitas_maksimal) {
                    throw ValidationException::withMessages([
                        'archive_box_id' => ["Box {$box->nomor_box} sudah mencapai batas penyimpanan. Pilih box lain yang tersedia."],
                    ]);
                }

                $resolvedBoxId = $box->id;

                if ($targetFolderId !== null) {
                    $folder = ArchiveFolder::whereKey($targetFolderId)->first();
                    if (! $folder || (int) $folder->archive_box_id !== $resolvedBoxId || ! $folder->active) {
                        throw ValidationException::withMessages([
                            'folder_id' => ['Map tujuan tidak valid atau bukan bagian dari box yang dipilih.'],
                        ]);
                    }
                    $resolvedFolderId = $folder->id;
                }
            }

            $now = now()->utc();

            $lockedExit->update([
                'restored_at' => $now,
                'restored_by' => $actor->id,
            ]);

            $lockedItem->update([
                'lock_version' => $lockedItem->lock_version + 1,
                'archive_box_id' => $resolvedBoxId,
                'folder_id' => $resolvedFolderId,
                'lifecycle' => 'aktif',
                'status' => $lockedItem->medium === 'elektronik' ? 'Digital' : 'Tersedia',
            ]);

            $this->events->log(
                action: 'item_restored',
                subjectType: ArchiveExit::class,
                subjectId: $lockedExit->id,
                unitId: $unit->id,
                oldData: ['lifecycle' => 'keluar'],
                newData: [
                    'lifecycle' => 'aktif',
                    'archive_box_id' => $resolvedBoxId,
                    'folder_id' => $resolvedFolderId,
                    'restored_at' => $now->toIso8601String(),
                ],
                actor: $actor
            );

            return $lockedExit->fresh('item');
        });
    }
}
