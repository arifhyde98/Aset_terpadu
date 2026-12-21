<?php

namespace App\Services\Elabel;

use App\Enums\UserRole;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Elabel\ElabelLoan;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BpkbArchiveService
{
    public function __construct(private BpkbFileService $files) {}

    public function archive(int $id, string $reason, ?string $detail, ?string $support): void
    {
        DB::transaction(function () use ($id, $reason, $detail, $support) {
            $item = ElabelBpkb::lockForUpdate()->find($id);
            if (! $item || ! $item->availableForLoan() ||
                ElabelBpkbDelete::where('bpkb_id', $id)->whereNull('restored_at')->exists()) {
                throw new DomainException('BPKB tidak tersedia atau sudah keluar.');
            }
            $archive = new ElabelBpkbDelete;
            $archive->fill($item->only($item->getFillable()));
            $archive->fill([
                'bpkb_id' => $id, 'box_code' => $item->box?->box_code,
                'deleted_by' => auth()->id(), 'deleted_at' => now(),
                'reason' => $reason, 'reason_detail' => $detail, 'support_doc_path' => $support,
            ])->saveOrFail();
            $item->update(['status' => 'Dihapus']);
            $this->log('delete', $archive, $id);
        });
    }

    /** Always lock the catalog row before its archive and loan rows. */
    private function lockedPair(int $id): array
    {
        $parentId = ElabelBpkbDelete::whereKey($id)->value('bpkb_id');
        $item = ElabelBpkb::lockForUpdate()->find($parentId);
        $archive = ElabelBpkbDelete::lockForUpdate()->find($id);
        if (! $archive || $archive->isRestored() || $archive->bpkb_id != $parentId
            || ElabelBpkbDelete::where('bpkb_id', $parentId)->whereNull('restored_at')
                ->where('id', '!=', $id)->lockForUpdate()->first()) {
            throw new DomainException('Arsip tidak aktif atau ada lebih dari satu siklus keluar aktif.');
        }
        if ($item) {
            if ($item->status !== 'Dihapus') {
                throw new DomainException('BPKB induk masih aktif.');
            }
            foreach (['plate_number', 'year', 'no_bpkb', 'no_rangka', 'no_mesin', 'sipat_opd_id'] as $field) {
                if ((string) $item->$field !== (string) $archive->$field) {
                    throw new DomainException('Identitas arsip tidak cocok dengan induk.');
                }
            }
        }

        return [$item, $archive];
    }

    public function restore(int $id, ?string $note): void
    {
        DB::transaction(function () use ($id, $note) {
            [$item, $archive] = $this->lockedPair($id);
            if (! trim((string) $archive->plate_number) || ! $archive->year ||
                ElabelBpkb::samePlateYear($archive->plate_number, $archive->year)
                    ->when($item, fn ($q) => $q->whereKeyNot($item->id))->lockForUpdate()->first()) {
                throw new DomainException('Nomor polisi atau tahun kosong atau sudah terdaftar.');
            }
            $boxId = $item?->box_id ?? $archive->box_id;
            $box = ElabelBox::lockForUpdate()->find($boxId);
            if (! $box || ElabelBpkb::active()->where('box_id', $boxId)->lockForUpdate()->get(['id'])->count() >= ElabelBox::CAPACITY) {
                throw new DomainException('Box asal tidak tersedia atau penuh. Periksa penempatan arsip.');
            }
            if (! $item) {
                $item = new ElabelBpkb;
                $item->fill($archive->only($item->getFillable()));
                $item->vehicle_type = $archive->vehicle_type ?: $box->vehicle_type;
                $item->input_by = $archive->input_by ?: auth()->id();
                $item->pdf_path = $this->files->recoverPdf($archive->pdf_path);
            } elseif ($item->pdf_path && ! str_starts_with($item->pdf_path, 'tg:') && ! $this->files->resolvePdf($item->pdf_path)) {
                throw new DomainException('Periksa berkas PDF sebelum memulihkan BPKB.');
            }
            $item->status = 'Tersedia';
            $item->saveOrFail();
            $archive->update(['restored_at' => now(), 'restored_by' => auth()->id(), 'restore_note' => $note]);
            $this->log('restore', $archive, $item->id);
        }, 3);
    }

    public function destroy(int $id): void
    {
        abort_unless(auth()->user()?->role === UserRole::SUPERADMIN, 403);
        DB::transaction(function () use ($id) {
            [$item, $archive] = $this->lockedPair($id);
            $parentId = $archive->bpkb_id;
            if (ElabelLoan::where('bpkb_id', $parentId)->lockForUpdate()->first()
                || ElabelBpkbDelete::where('bpkb_id', $parentId)->whereKeyNot($id)->lockForUpdate()->first()
                || ($item && ($item->ocrStagings()->exists() || $item->pdf_path !== $archive->pdf_path))) {
                throw new DomainException('Masih ada riwayat, referensi OCR atau perbedaan PDF. Penghapusan dibatalkan.');
            }
            if (! $item && ElabelBpkb::samePlateYear((string) $archive->plate_number, (int) $archive->year)
                ->lockForUpdate()->first()) {
                throw new DomainException('Identitas arsip lama masih digunakan dalam katalog.');
            }
            $this->log('purge', $archive, $parentId);
            $archive->delete();
            $item?->delete();
            // A shared reference aborts this transaction, including the audit entry.
            foreach (array_filter([$archive->pdf_path, $archive->support_doc_path]) as $path) {
                if ($this->files->isFileReferenced($path)) {
                    throw new DomainException('Berkas masih digunakan transaksi lain.');
                }
                $this->files->cleanupAfterCommit($path);
            }
        });
    }

    private function log(string $action, ElabelBpkbDelete $archive, int $id): void
    {
        DB::afterCommit(function () {
            try {
                Cache::forget('sipat_landing_portal_stats');
                Cache::put('elabel_catalog_version', (string) Str::uuid(), 600);
            } catch (\Throwable $e) {
                report($e);
            }
        });
        ElabelActivityLog::create([
            'user_id' => auth()->id(), 'module' => 'BPKB', 'action' => $action,
            'description' => "BPKB #$id, arsip #{$archive->id}, asal #{$archive->bpkb_id}, {$archive->reason}",
            'reference_type' => 'bpkb', 'reference_id' => $id, 'ip_address' => request()->ip(),
            'old_data' => json_encode($archive->toArray(), JSON_THROW_ON_ERROR),
        ]);
    }
}
