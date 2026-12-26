<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Layanan transaksi peminjaman fisik & permintaan scan arsip dinamis.
 *
 * Menegakkan mesin status (pending -> approved -> returned / rejected),
 * penguncian baris untuk mencegah persetujuan/pengembalian ganda,
 * penjagaan slot box selama dipinjam, dan pemblokiran pinjaman pada arsip keluar/elektronik.
 */
class ArchiveLoanService
{
    public const RETURN_CONDITIONS = ['baik', 'rusak_ringan', 'rusak_berat'];

    public function __construct(private ArchiveEventLogger $events) {}

    /**
     * Buat permohonan layanan (pinjam_fisik atau scan_digital) berstatus pending.
     *
     * @param  array<string, mixed>  $data
     */
    public function requestLoan(ArchiveUnit $unit, ArchiveItem $item, array $data, User $actor): ArchiveLoan
    {
        return DB::transaction(function () use ($unit, $item, $data, $actor): ArchiveLoan {
            $lockedItem = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
            }

            if ($lockedItem->lifecycle === 'keluar') {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen yang berstatus keluar tidak dapat diajukan peminjaman.'],
                ]);
            }

            $jenis = (string) ($data['jenis_layanan'] ?? 'scan_digital');
            if (! in_array($jenis, ['scan_digital', 'pinjam_fisik'], true)) {
                throw ValidationException::withMessages([
                    'jenis_layanan' => ['Jenis layanan tidak valid.'],
                ]);
            }

            if ($jenis === 'pinjam_fisik' && $lockedItem->medium === 'elektronik') {
                throw ValidationException::withMessages([
                    'jenis_layanan' => ['Hanya arsip yang memiliki bentuk fisik yang dapat dipinjam secara fisik.'],
                ]);
            }

            $loan = ArchiveLoan::create([
                'archive_item_id' => $lockedItem->id,
                'user_id' => $actor->id,
                'opd_id' => ! empty($data['opd_id']) ? (int) $data['opd_id'] : $lockedItem->opd_id,
                'requester_name' => trim((string) ($data['requester_name'] ?? $actor->name)),
                'requester_phone' => $data['requester_phone'] ?? null,
                'requester_email' => $data['requester_email'] ?? $actor->email,
                'requester_org' => $data['requester_org'] ?? null,
                'jenis_layanan' => $jenis,
                'tanggal_pinjam' => $data['tanggal_pinjam'] ?? now('Asia/Makassar')->toDateString(),
                'due_on' => $jenis === 'pinjam_fisik' ? ($data['due_on'] ?? null) : null,
                'status_persetujuan' => 'pending',
                'keperluan' => trim((string) ($data['keperluan'] ?? '')),
            ]);

            $this->events->log(
                action: 'loan_requested',
                subjectType: ArchiveLoan::class,
                subjectId: $loan->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'archive_item_id' => $lockedItem->id,
                    'jenis_layanan' => $loan->jenis_layanan,
                    'due_on' => $loan->due_on?->toDateString(),
                ],
                actor: $actor
            );

            return $loan->load('item');
        });
    }

    /**
     * Setujui permohonan layanan (hanya sah saat status pending; mencegah 2 persetujuan fisik bersamaan).
     */
    public function approve(ArchiveUnit $unit, ArchiveLoan $loan, User $actor, ?string $note = null): ArchiveLoan
    {
        return DB::transaction(function () use ($unit, $loan, $actor, $note): ArchiveLoan {
            // Urutan kunci deterministik: item -> loan
            $lockedItem = ArchiveItem::whereKey($loan->archive_item_id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Layanan arsip berada di luar unit pengelola aktif Anda.');
            }

            $lockedLoan = ArchiveLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->status_persetujuan !== 'pending') {
                throw new HttpException(409, 'Permohonan layanan ini sudah diproses sebelumnya.');
            }

            if ($lockedItem->lifecycle === 'keluar') {
                throw new HttpException(409, 'Dokumen sudah berstatus keluar sehingga permohonan tidak dapat disetujui.');
            }

            if ($lockedLoan->jenis_layanan === 'pinjam_fisik') {
                $alreadyBorrowed = ArchiveLoan::where('archive_item_id', $lockedItem->id)
                    ->where('jenis_layanan', 'pinjam_fisik')
                    ->where('status_persetujuan', 'approved')
                    ->where('id', '!=', $lockedLoan->id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyBorrowed) {
                    throw new HttpException(409, 'Dokumen fisik ini sedang dipinjam oleh permohonan lain.');
                }

                // Slot box tetap dipertahankan saat dipinjam (archive_box_id tidak dikosongkan)
                $lockedItem->update(['lock_version' => $lockedItem->lock_version + 1, 'status' => 'Dipinjam']);
            }

            $lockedLoan->update([
                'status_persetujuan' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now()->utc(),
                'catatan_admin' => $note !== null ? trim($note) : $lockedLoan->catatan_admin,
            ]);

            $this->events->log(
                action: 'loan_approved',
                subjectType: ArchiveLoan::class,
                subjectId: $lockedLoan->id,
                unitId: $unit->id,
                oldData: ['status_persetujuan' => 'pending'],
                newData: ['status_persetujuan' => 'approved', 'jenis_layanan' => $lockedLoan->jenis_layanan],
                actor: $actor
            );

            return $lockedLoan->fresh('item');
        });
    }

    /**
     * Tolak permohonan layanan (hanya sah saat status pending).
     */
    public function reject(ArchiveUnit $unit, ArchiveLoan $loan, User $actor, ?string $note = null): ArchiveLoan
    {
        return DB::transaction(function () use ($unit, $loan, $actor, $note): ArchiveLoan {
            $lockedItem = ArchiveItem::whereKey($loan->archive_item_id)->lockForUpdate()->firstOrFail();
            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Layanan arsip berada di luar unit pengelola aktif Anda.');
            }

            $lockedLoan = ArchiveLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($lockedLoan->status_persetujuan !== 'pending') {
                throw new HttpException(409, 'Permohonan layanan ini sudah diproses sebelumnya.');
            }

            $lockedLoan->update([
                'status_persetujuan' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now()->utc(),
                'catatan_admin' => $note !== null ? trim($note) : $lockedLoan->catatan_admin,
            ]);

            $this->events->log(
                action: 'loan_rejected',
                subjectType: ArchiveLoan::class,
                subjectId: $lockedLoan->id,
                unitId: $unit->id,
                oldData: ['status_persetujuan' => 'pending'],
                newData: ['status_persetujuan' => 'rejected'],
                actor: $actor
            );

            return $lockedLoan->fresh('item');
        });
    }

    /**
     * Catat pengembalian arsip fisik (hanya sah saat pinjam_fisik & approved; mencegah pengembalian ganda).
     */
    public function markReturned(
        ArchiveUnit $unit,
        ArchiveLoan $loan,
        User $actor,
        string $returnCondition = 'baik',
        ?string $note = null
    ): ArchiveLoan {
        if (! in_array($returnCondition, self::RETURN_CONDITIONS, true)) {
            throw ValidationException::withMessages([
                'return_condition' => ['Kondisi pengembalian tidak valid.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $loan, $actor, $returnCondition, $note): ArchiveLoan {
            $lockedItem = ArchiveItem::whereKey($loan->archive_item_id)->lockForUpdate()->firstOrFail();
            if ((int) $lockedItem->unit_id !== (int) $unit->id) {
                abort(403, 'Layanan arsip berada di luar unit pengelola aktif Anda.');
            }

            $lockedLoan = ArchiveLoan::whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($lockedLoan->jenis_layanan !== 'pinjam_fisik') {
                throw new HttpException(409, 'Pengembalian hanya berlaku untuk peminjaman fisik.');
            }

            if ($lockedLoan->status_persetujuan !== 'approved') {
                throw new HttpException(409, 'Pinjaman ini sudah dikembalikan atau belum berstatus disetujui.');
            }

            $now = now()->utc();

            $lockedLoan->update([
                'status_persetujuan' => 'returned',
                'returned_at' => $now,
                'returned_by' => $actor->id,
                'return_condition' => $returnCondition,
                'catatan_admin' => $note !== null ? trim($note) : $lockedLoan->catatan_admin,
            ]);

            if ($lockedItem->lifecycle !== 'keluar') {
                $lockedItem->update(['lock_version' => $lockedItem->lock_version + 1, 'status' => 'Tersedia']);
            }

            $this->events->log(
                action: 'loan_returned',
                subjectType: ArchiveLoan::class,
                subjectId: $lockedLoan->id,
                unitId: $unit->id,
                oldData: ['status_persetujuan' => 'approved'],
                newData: [
                    'status_persetujuan' => 'returned',
                    'return_condition' => $returnCondition,
                    'returned_at' => $now->toIso8601String(),
                ],
                actor: $actor
            );

            return $lockedLoan->fresh('item');
        });
    }
}
