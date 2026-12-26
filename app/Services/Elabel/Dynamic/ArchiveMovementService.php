<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan transaksi perpindahan lokasi fisik arsip antar box/map dalam satu unit.
 *
 * Urutan kunci deterministik: archive_items -> archive_boxes (ID menaik) -> archive_loans.
 */
class ArchiveMovementService
{
    public function __construct(private ArchiveEventLogger $events) {}

    /**
     * Pindahkan arsip fisik ke box/map tujuan dalam unit pengelola yang sama.
     */
    public function move(
        ArchiveUnit $unit,
        ArchiveItem $item,
        int $toBoxId,
        ?int $toFolderId,
        string $reason,
        User $actor
    ): ArchiveMovement {
        return DB::transaction(function () use ($unit, $item, $toBoxId, $toFolderId, $reason, $actor): ArchiveMovement {
            // 1. Kunci item terlebih dahulu
            $lockedItem = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
            }

            if ($lockedItem->medium === 'elektronik' || ! $lockedItem->archive_box_id) {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen elektronik tanpa lokasi fisik tidak dapat dipindahkan.'],
                ]);
            }

            if ($lockedItem->lifecycle === 'keluar') {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen yang berstatus keluar tidak dapat dipindahkan sebelum dipulihkan.'],
                ]);
            }

            // 2. Kunci box asal & tujuan dalam urutan ID menaik (cegah deadlock)
            $fromBoxId = (int) $lockedItem->archive_box_id;
            $boxIds = array_values(array_unique([$fromBoxId, $toBoxId]));
            sort($boxIds);

            $lockedBoxes = ArchiveBox::whereIn('id', $boxIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $toBox = $lockedBoxes->get($toBoxId);
            if (! $toBox || (int) $toBox->unit_id !== (int) $unit->id || (int) $toBox->archive_type_id !== (int) $lockedItem->archive_type_id || ! $toBox->active) {
                throw ValidationException::withMessages([
                    'to_box_id' => ['Box tujuan tidak valid, nonaktif, berbeda jenis arsip, atau berbeda unit pengelola.'],
                ]);
            }

            // 3. Periksa tidak ada pinjaman fisik aktif
            $hasActivePhysicalLoan = ArchiveLoan::where('archive_item_id', $lockedItem->id)
                ->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->lockForUpdate()
                ->exists();

            if ($hasActivePhysicalLoan) {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen yang sedang dipinjam secara fisik tidak dapat dipindahkan.'],
                ]);
            }

            // Cek kapasitas box tujuan (jika berpindah ke box berbeda)
            if ($toBoxId !== $fromBoxId) {
                $usedSlots = ArchiveItem::where('archive_box_id', $toBox->id)
                    ->where('lifecycle', '!=', 'keluar')
                    ->count();

                if ($usedSlots >= (int) $toBox->kapasitas_maksimal) {
                    throw ValidationException::withMessages([
                        'to_box_id' => ["Box tujuan {$toBox->nomor_box} sudah mencapai batas penyimpanan. Pilih box lain yang tersedia."],
                    ]);
                }
            }

            if ($toFolderId !== null) {
                $folder = ArchiveFolder::whereKey($toFolderId)->first();
                if (! $folder || (int) $folder->archive_box_id !== $toBoxId || ! $folder->active) {
                    throw ValidationException::withMessages([
                        'to_folder_id' => ['Map tujuan tidak ditemukan, nonaktif, atau bukan bagian dari box tujuan.'],
                    ]);
                }
            }

            if ($toBoxId === $fromBoxId && (int) $lockedItem->folder_id === (int) $toFolderId) {
                throw ValidationException::withMessages([
                    'to_box_id' => ['Lokasi tujuan sama dengan lokasi saat ini.'],
                ]);
            }

            $fromFolderId = $lockedItem->folder_id ? (int) $lockedItem->folder_id : null;
            $now = now()->utc();

            $lockedItem->update([
                'lock_version' => $lockedItem->lock_version + 1,
                'archive_box_id' => $toBoxId,
                'folder_id' => $toFolderId,
            ]);

            $movement = ArchiveMovement::create([
                'archive_item_id' => $lockedItem->id,
                'from_box_id' => $fromBoxId,
                'to_box_id' => $toBoxId,
                'from_folder_id' => $fromFolderId,
                'to_folder_id' => $toFolderId,
                'actor_id' => $actor->id,
                'moved_at' => $now,
                'reason' => trim($reason),
            ]);

            $this->events->log(
                action: 'item_moved',
                subjectType: ArchiveMovement::class,
                subjectId: $movement->id,
                unitId: $unit->id,
                oldData: ['archive_box_id' => $fromBoxId, 'folder_id' => $fromFolderId],
                newData: ['archive_box_id' => $toBoxId, 'folder_id' => $toFolderId, 'reason' => $movement->reason],
                actor: $actor
            );

            return $movement->load(['item', 'fromBox', 'toBox', 'fromFolder', 'toFolder', 'actor']);
        });
    }
}
