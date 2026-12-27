<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveInventoryLine;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Layanan transaksional Stock Opname Arsip Bidang (A6.3 V2).
 *
 * Prinsip bisnis mutlak:
 * - Stock Opname HANYA mencatat hasil pemeriksaan fisik; TIDAK PERNAH mengubah
 *   lokasi, status, peminjaman, kapasitas, atau metadata dokumen induk (archive_items).
 * - Menolak konflik antara qr_code dan archive_box_id (422) tanpa membuat sesi/event.
 * - Mencegah sesi aktif ganda untuk box yang sama melalui lockForUpdate + unique active_box_id.
 * - Menggunakan optimistic locking (lock_version) pada seluruh mutasi sesi.
 * - Mencegah penguncian sesi apabila masih ada hasil kedaluwarsa (live drift belum ditinjau),
 *   status Dipinjam yang pinjamannya sudah kembali, atau dokumen fisik baru masuk ke box
 *   yang belum ditinjau, serta memverifikasi cakupan penuh di dalam transaksi terkunci.
 */
class ArchiveInventoryService
{
    public function __construct(
        private ArchiveInventoryQuery $queries,
        private ArchiveBoxQuery $boxQuery,
        private ArchiveQrCodeService $qrService,
        private ArchiveEventLogger $events
    ) {}

    /**
     * Validasi dan resolusi box berdasarkan QR / kode manual / ID box secara server-side.
     * Menolak konflik bila keduanya diisi namun merujuk box berbeda (422), kode kosong/tidak valid,
     * ambigu global (409), tidak ditemukan (422), tidak aktif (422), atau lintas unit (403).
     *
     * @return array{box: ArchiveBox, effective_code: string, location_label: string, open_inventory: ?ArchiveInventory}
     */
    public function resolveBoxForInventory(ArchiveUnit $unit, ?string $qrCode, ?int $boxId): array
    {
        $hasQr = $qrCode !== null && trim($qrCode) !== '';
        $hasBoxId = $boxId !== null && $boxId > 0;

        if (! $hasQr && ! $hasBoxId) {
            throw ValidationException::withMessages([
                'qr_code' => ['Pindai QR box, masukkan kode QR secara manual, atau pilih box dari daftar unit.'],
            ]);
        }

        $qrBox = null;
        if ($hasQr) {
            $payloadError = $this->qrService->validatePayloadError($qrCode);
            if ($payloadError !== null) {
                throw ValidationException::withMessages(['qr_code' => [$payloadError]]);
            }

            $normalized = trim((string) $qrCode);
            $matches = $this->findBoxesByEffectiveIdentity($normalized);

            if ($matches->isEmpty()) {
                throw ValidationException::withMessages([
                    'qr_code' => ['Kode QR atau nomor box tidak ditemukan. Periksa kembali kode yang dipindai.'],
                ]);
            }

            if ($matches->count() > 1) {
                throw new ConflictHttpException(
                    'Kode identifikasi box terdeteksi ganda sehingga tidak dapat dipindai dengan aman. Perbaiki keunikan kode box terlebih dahulu.'
                );
            }

            /** @var ArchiveBox $qrBox */
            $qrBox = $matches->first();
        }

        $selectedBox = null;
        if ($hasBoxId) {
            $selectedBox = ArchiveBox::with(['rack.room', 'archiveType'])->find($boxId);
            if (! $selectedBox) {
                throw ValidationException::withMessages([
                    'archive_box_id' => ['Box arsip yang dipilih tidak ditemukan.'],
                ]);
            }
        }

        // Jika keduanya diisi, keduanya WAJIB merujuk pada box yang sama!
        if ($qrBox !== null && $selectedBox !== null && (int) $qrBox->id !== (int) $selectedBox->id) {
            throw ValidationException::withMessages([
                'archive_box_id' => ['Kode QR dan pilihan box yang dimasukkan tidak cocok. Gunakan salah satu atau pastikan keduanya merujuk pada box yang sama.'],
            ]);
        }

        /** @var ArchiveBox $box */
        $box = $qrBox ?? $selectedBox;

        if ((int) $box->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Box berada di luar unit pengelola aktif Anda.');
        }

        if (! $box->active) {
            throw ValidationException::withMessages([
                'archive_box_id' => ['Box arsip berstatus nonaktif sehingga tidak dapat dilakukan Stock Opname.'],
            ]);
        }

        $effectiveCode = $this->boxQuery->extractEffectiveIdentity($box);
        if ($effectiveCode !== null && $effectiveCode !== '' && $this->findBoxesByEffectiveIdentity($effectiveCode)->count() > 1) {
            throw new ConflictHttpException(
                'Kode identifikasi box terdeteksi ganda sehingga tidak dapat digunakan untuk Stock Opname. Perbaiki keunikan kode box terlebih dahulu.'
            );
        }

        $openInventory = ArchiveInventory::query()
            ->where('active_box_id', $box->id)
            ->first();

        return [
            'box' => $box->loadMissing(['rack.room', 'archiveType']),
            'effective_code' => $effectiveCode,
            'location_label' => $this->formatBoxLocation($box),
            'open_inventory' => $openInventory,
        ];
    }

    /**
     * Mulai sesi Stock Opname baru dan simpan snapshot dokumen fisik/keduanya pada box.
     *
     * @param  array<string, mixed>  $data
     */
    public function startSession(ArchiveUnit $unit, array $data, User $actor): ArchiveInventory
    {
        $resolved = $this->resolveBoxForInventory(
            $unit,
            isset($data['qr_code']) ? (string) $data['qr_code'] : null,
            ! empty($data['archive_box_id']) ? (int) $data['archive_box_id'] : null
        );

        /** @var ArchiveBox $targetBox */
        $targetBox = $resolved['box'];
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        if ($notes === '') {
            $notes = null;
        }

        try {
            return DB::transaction(function () use ($unit, $targetBox, $notes, $actor): ArchiveInventory {
                $lockedBox = ArchiveBox::with(['rack.room', 'archiveType'])
                    ->whereKey($targetBox->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedBox->unit_id !== (int) $unit->id) {
                    throw new AccessDeniedHttpException('Box berada di luar unit pengelola aktif Anda.');
                }

                if (! $lockedBox->active) {
                    throw ValidationException::withMessages([
                        'archive_box_id' => ['Box arsip berstatus nonaktif sehingga tidak dapat dilakukan Stock Opname.'],
                    ]);
                }

                $alreadyOpen = ArchiveInventory::query()
                    ->where('active_box_id', $lockedBox->id)
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyOpen) {
                    throw new ConflictHttpException(
                        'Box ini sudah memiliki sesi Stock Opname yang masih berjalan. Lanjutkan atau tutup sesi yang aktif terlebih dahulu.'
                    );
                }

                $startedAt = now()->utc();
                $kode = $this->generateUniqueKode($unit);

                $boxSnapshot = [
                    'archive_box_id' => $lockedBox->id,
                    'nomor_box' => $lockedBox->nomor_box,
                    'barcode_code' => $this->boxQuery->extractEffectiveIdentity($lockedBox),
                    'archive_type_kode' => $lockedBox->archiveType?->kode,
                    'archive_type_nama' => $lockedBox->archiveType?->nama,
                    'room_kode' => $lockedBox->rack?->room?->kode,
                    'room_nama' => $lockedBox->rack?->room?->nama,
                    'rack_kode' => $lockedBox->rack?->kode,
                    'shelf_no' => $lockedBox->shelf_no,
                    'lokasi_rak' => $lockedBox->lokasi_rak,
                    'tahun' => $lockedBox->tahun,
                ];

                $inventory = ArchiveInventory::create([
                    'unit_id' => $unit->id,
                    'archive_box_id' => $lockedBox->id,
                    'kode' => $kode,
                    'state' => ArchiveInventory::STATE_OPEN,
                    'active_box_id' => $lockedBox->id,
                    'expected_box_snapshot' => $boxSnapshot,
                    'notes' => $notes,
                    'closing_notes' => null,
                    'started_by' => $actor->id,
                    'started_at' => $startedAt,
                    'lock_version' => 1,
                ]);

                // Snapshot dokumen fisik & keduanya (TIDAK termasuk dokumen murni elektronik & dokumen keluar)
                $expectedItems = ArchiveItem::query()
                    ->where('unit_id', $unit->id)
                    ->where('archive_box_id', $lockedBox->id)
                    ->whereIn('medium', ['fisik', 'keduanya'])
                    ->where('lifecycle', '!=', 'keluar')
                    ->with(['folder:id,kode,nama'])
                    ->orderBy('id')
                    ->get();

                $activeLoansByItem = $this->queries->activePhysicalLoansByItemIds($expectedItems->pluck('id'));

                foreach ($expectedItems as $item) {
                    /** @var ArchiveLoan|null $activeLoan */
                    $activeLoan = $activeLoansByItem->get($item->id);

                    ArchiveInventoryLine::create([
                        'inventory_id' => $inventory->id,
                        'archive_item_id' => $item->id,
                        'line_type' => ArchiveInventoryLine::TYPE_EXPECTED,
                        'expected_location' => $this->buildExpectedLocationSnapshot($item, $lockedBox, $activeLoan, $startedAt->toIso8601String()),
                        'result' => ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA,
                        'result_history' => [],
                    ]);
                }

                $this->events->log(
                    action: 'inventory_started',
                    subjectType: ArchiveInventory::class,
                    subjectId: $inventory->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: [
                        'kode' => $inventory->kode,
                        'archive_box_id' => $lockedBox->id,
                        'state' => ArchiveInventory::STATE_OPEN,
                    ],
                    actor: $actor
                );

                return $inventory;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(
                'Box ini sudah memiliki sesi Stock Opname yang masih berjalan. Muat ulang halaman untuk melanjutkan sesi tersebut.'
            );
        }
    }

    /**
     * Catat atau perbarui hasil pemeriksaan satu dokumen pada sesi Stock Opname,
     * sekaligus menyimpan keadaan live terakhir (`reviewed_state`) yang telah ditinjau petugas.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordLineResult(
        ArchiveUnit $unit,
        ArchiveInventory $inventory,
        ArchiveItem $item,
        array $data,
        User $actor
    ): ArchiveInventoryLine {
        $result = (string) ($data['result'] ?? '');
        if (! in_array($result, ArchiveInventoryLine::RESULTS, true)) {
            throw ValidationException::withMessages(['result' => ['Status hasil pemeriksaan tidak valid.']]);
        }

        $lockVersion = $this->extractValidLockVersion($data);
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        if ($notes === '') {
            $notes = null;
        }
        $actualLocationNote = isset($data['actual_location_note']) ? trim((string) $data['actual_location_note']) : null;
        if ($actualLocationNote === '') {
            $actualLocationNote = null;
        }
        $actualBoxId = ! empty($data['actual_box_id']) ? (int) $data['actual_box_id'] : null;

        return DB::transaction(function () use ($unit, $inventory, $item, $result, $lockVersion, $notes, $actualLocationNote, $actualBoxId, $actor, $data): ArchiveInventoryLine {
            $lockedInv = ArchiveInventory::whereKey($inventory->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedInv->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
            }

            if (! $lockedInv->isOpen()) {
                throw new ConflictHttpException('Sesi Stock Opname sudah ditutup dan terkunci.');
            }

            if ((int) $lockedInv->lock_version !== $lockVersion) {
                throw new ConflictHttpException(
                    'Sesi Stock Opname telah diperbarui oleh petugas lain. Muat ulang halaman untuk mendapatkan versi terbaru sebelum menyimpan.'
                );
            }

            $line = ArchiveInventoryLine::query()
                ->where('inventory_id', $lockedInv->id)
                ->where('archive_item_id', $item->id)
                ->lockForUpdate()
                ->first();

            $freshItem = ArchiveItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ((int) $freshItem->unit_id !== (int) $unit->id || ! Gate::forUser($actor)->allows('viewMetadata', $freshItem)) {
                throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
            }

            if (! $line) {
                throw new NotFoundHttpException('Dokumen tidak terdaftar pada sesi Stock Opname ini.');
            }

            $liveActiveLoan = ArchiveLoan::query()
                ->where('archive_item_id', $freshItem->id)
                ->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->whereNull('returned_at')
                ->latest('id')
                ->first();

            $expectedToken = $this->queries->reviewToken($lockedInv, $freshItem, $liveActiveLoan, $actor);
            if (! hash_equals($expectedToken, $data['review_token'] ?? '')) {
                throw new ConflictHttpException(
                    'Data dokumen berubah sejak halaman dibuka. Hasil belum disimpan. Muat ulang dan periksa kembali dokumen ini.'
                );
            }

            // Temuan dari luar box tetap merupakan selisih hingga lokasi resmi diselaraskan.
            if ($line->line_type === ArchiveInventoryLine::TYPE_UNEXPECTED_FOUND
                && $result === ArchiveInventoryLine::RESULT_LENGKAP
                && (int) $freshItem->archive_box_id !== (int) $lockedInv->archive_box_id) {
                throw ValidationException::withMessages([
                    'result' => ['Temuan masih tercatat di luar box ini. Catat selisih atau selesaikan pemindahan resmi dahulu.'],
                ]);
            }

            // Validasi khusus status Dipinjam: wajib memiliki peminjaman fisik aktif yang sah
            $verifiedLoanId = null;
            if ($result === ArchiveInventoryLine::RESULT_DIPINJAM) {
                if (! $liveActiveLoan) {
                    throw ValidationException::withMessages([
                        'result' => ['Status Dipinjam hanya dapat dipilih apabila dokumen memiliki transaksi peminjaman fisik aktif yang sah.'],
                    ]);
                }

                $verifiedLoanId = $liveActiveLoan->id;
            }

            // Validasi khusus status Salah Lokasi: wajib mencantumkan box atau catatan lokasi aktual
            $validatedActualBoxId = null;
            $validatedActualNote = null;
            if ($result === ArchiveInventoryLine::RESULT_SALAH_LOKASI) {
                if ($actualBoxId !== null) {
                    $actualBox = ArchiveBox::find($actualBoxId);
                    if (! $actualBox || (int) $actualBox->unit_id !== (int) $unit->id) {
                        throw ValidationException::withMessages([
                            'actual_box_id' => ['Box lokasi aktual tidak valid atau berada di luar unit aktif.'],
                        ]);
                    }
                    $validatedActualBoxId = $actualBox->id;
                }

                $validatedActualNote = $actualLocationNote;

                if ($validatedActualBoxId === null && $validatedActualNote === null) {
                    throw ValidationException::withMessages([
                        'actual_location_note' => ['Untuk status Salah Lokasi, pilih box lokasi aktual atau isi keterangan lokasi ditemukan.'],
                    ]);
                }
            }

            $nowUtc = now()->utc();
            $previousResult = (string) $line->result;
            $reviewedState = $result === ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA
                ? null
                : $this->queries->buildLiveState($freshItem, $liveActiveLoan);

            $history = is_array($line->result_history) ? $line->result_history : [];
            $history[] = [
                'from' => $previousResult,
                'to' => $result,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'at_utc' => $nowUtc->toIso8601String(),
                'notes' => $notes,
                'actual_box_id' => $validatedActualBoxId,
                'actual_location_note' => $validatedActualNote,
                'active_loan_id' => $verifiedLoanId,
                'reviewed_state' => $reviewedState,
            ];

            $line->update([
                'result' => $result,
                'notes' => $notes,
                'actual_box_id' => $validatedActualBoxId,
                'actual_location_note' => $validatedActualNote,
                'active_loan_id' => $verifiedLoanId,
                'observed_at' => $result === ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA ? null : $nowUtc,
                'actor_id' => $actor->id,
                'review_acknowledged_at' => $result === ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA ? null : $nowUtc,
                'reviewed_state' => $reviewedState,
                'result_history' => $history,
            ]);

            $lockedInv->increment('lock_version');

            $this->events->log(
                action: 'inventory_line_recorded',
                subjectType: ArchiveInventory::class,
                subjectId: $lockedInv->id,
                unitId: $unit->id,
                oldData: [
                    'archive_item_id' => $freshItem->id,
                    'result' => $previousResult,
                ],
                newData: [
                    'archive_item_id' => $freshItem->id,
                    'result' => $result,
                    'active_loan_id' => $verifiedLoanId,
                    'actual_box_id' => $validatedActualBoxId,
                ],
                actor: $actor
            );

            return $line->fresh(['item', 'actualBox', 'activeLoan', 'actor']);
        });
    }

    /**
     * Catat temuan dokumen milik unit yang ditemukan secara fisik di dalam box sesi ini
     * padahal sistem mencatatnya pada box/lokasi lain — TANPA memindahkan dokumen asli.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordUnexpectedFound(
        ArchiveUnit $unit,
        ArchiveInventory $inventory,
        array $data,
        User $actor
    ): ArchiveInventoryLine {
        $lockVersion = $this->extractValidLockVersion($data);
        $itemId = (int) ($data['archive_item_id'] ?? 0);
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        if ($notes === '') {
            $notes = null;
        }

        return DB::transaction(function () use ($unit, $inventory, $lockVersion, $itemId, $notes, $actor): ArchiveInventoryLine {
            $lockedInv = ArchiveInventory::with('box')->whereKey($inventory->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedInv->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
            }

            if (! $lockedInv->isOpen()) {
                throw new ConflictHttpException('Sesi Stock Opname sudah ditutup dan terkunci.');
            }

            if ((int) $lockedInv->lock_version !== $lockVersion) {
                throw new ConflictHttpException(
                    'Sesi Stock Opname telah diperbarui oleh petugas lain. Muat ulang halaman sebelum menyimpan.'
                );
            }

            $item = ArchiveItem::with(['box.rack.room', 'folder'])->whereKey($itemId)->lockForUpdate()->first();
            if (! $item || (int) $item->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
            }

            if (! Gate::forUser($actor)->allows('viewMetadata', $item)) {
                throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
            }

            if (! in_array($item->medium, ['fisik', 'keduanya'], true)) {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen murni elektronik tidak dapat dicatat sebagai temuan fisik.'],
                ]);
            }

            if ($item->lifecycle === 'keluar') {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen berstatus keluar tidak dapat dicatat sebagai temuan fisik di box.'],
                ]);
            }

            if ((int) $item->archive_box_id === (int) $lockedInv->archive_box_id) {
                throw ValidationException::withMessages([
                    'archive_item_id' => ['Dokumen tersebut memang terdaftar pada box ini.'],
                ]);
            }

            $exists = ArchiveInventoryLine::query()
                ->where('inventory_id', $lockedInv->id)
                ->where('archive_item_id', $item->id)
                ->exists();

            if ($exists) {
                throw new ConflictHttpException('Dokumen tersebut sudah tercatat dalam sesi Stock Opname ini.');
            }

            $nowUtc = now()->utc();
            $activeLoan = ArchiveLoan::query()
                ->where('archive_item_id', $item->id)
                ->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->whereNull('returned_at')
                ->latest('id')
                ->first();

            $reviewedState = $this->queries->buildLiveState($item, $activeLoan);
            $actualNote = 'Ditemukan secara fisik di Box '.($lockedInv->box?->nomor_box ?? ('#'.$lockedInv->archive_box_id));

            $line = ArchiveInventoryLine::create([
                'inventory_id' => $lockedInv->id,
                'archive_item_id' => $item->id,
                'line_type' => ArchiveInventoryLine::TYPE_UNEXPECTED_FOUND,
                'expected_location' => $this->buildExpectedLocationSnapshot($item, $item->box, $activeLoan, $nowUtc->toIso8601String()),
                'result' => ArchiveInventoryLine::RESULT_SALAH_LOKASI,
                'notes' => $notes,
                'actual_box_id' => $lockedInv->archive_box_id,
                'actual_location_note' => $actualNote,
                'observed_at' => $nowUtc,
                'actor_id' => $actor->id,
                'review_acknowledged_at' => $nowUtc,
                'reviewed_state' => $reviewedState,
                'result_history' => [[
                    'from' => null,
                    'to' => ArchiveInventoryLine::RESULT_SALAH_LOKASI,
                    'actor_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'at_utc' => $nowUtc->toIso8601String(),
                    'notes' => $notes,
                    'actual_box_id' => $lockedInv->archive_box_id,
                    'actual_location_note' => $actualNote,
                    'active_loan_id' => null,
                    'reviewed_state' => $reviewedState,
                ]],
            ]);

            $lockedInv->increment('lock_version');

            $this->events->log(
                action: 'inventory_unexpected_found',
                subjectType: ArchiveInventory::class,
                subjectId: $lockedInv->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'archive_item_id' => $item->id,
                    'result' => ArchiveInventoryLine::RESULT_SALAH_LOKASI,
                    'actual_box_id' => $lockedInv->archive_box_id,
                ],
                actor: $actor
            );

            return $line->fresh(['item', 'actualBox', 'actor']);
        });
    }

    /**
     * Catat tinjauan eksplisit atas dokumen fisik baru yang masuk ke box setelah snapshot awal,
     * TANPA mengubah snapshot awal daftar pemeriksaan.
     *
     * @param  array<string, mixed>  $data
     */
    public function acknowledgeBoxDrift(ArchiveUnit $unit, ArchiveInventory $inventory, array $data, User $actor): ArchiveInventory
    {
        $lockVersion = $this->extractValidLockVersion($data);

        if ((int) $inventory->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        return DB::transaction(function () use ($unit, $inventory, $lockVersion, $actor, $data): ArchiveInventory {
            // Urutan kunci konsisten dengan startSession & updateBoxLocation: ArchiveBox -> ArchiveInventory -> ArchiveItem
            $initialBoxId = (int) $inventory->archive_box_id;
            if ($initialBoxId > 0) {
                ArchiveBox::whereKey($initialBoxId)->lockForUpdate()->first();
            }

            $lockedInv = ArchiveInventory::whereKey($inventory->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedInv->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
            }

            if (! $lockedInv->isOpen()) {
                throw new ConflictHttpException('Sesi Stock Opname sudah ditutup dan terkunci.');
            }

            if ((int) $lockedInv->lock_version !== $lockVersion) {
                throw new ConflictHttpException(
                    'Sesi Stock Opname telah diperbarui oleh petugas lain. Muat ulang halaman sebelum meninjau ulang cakupan box.'
                );
            }

            if ((int) $lockedInv->archive_box_id !== $initialBoxId) {
                ArchiveBox::whereKey($lockedInv->archive_box_id)->lockForUpdate()->first();
            }

            ArchiveItem::where('archive_box_id', $lockedInv->archive_box_id)
                ->orderBy('id')->lockForUpdate()->get(['id']);

            if (! $this->queries->hasFullCoverage($lockedInv, $actor, $unit)) {
                throw new AccessDeniedHttpException(
                    'Anda tidak memiliki izin untuk melakukan tindakan ini.'
                );
            }

            $boxDrift = $this->queries->detectBoxScopeDrift($lockedInv, $actor, $unit);
            if (! $boxDrift['has_unreviewed_all'] || ! isset($boxDrift['scope_token'])
                || ! hash_equals($boxDrift['scope_token'], $data['scope_token'] ?? '')) {
                throw new ConflictHttpException('Daftar dokumen berubah. Muat ulang dan periksa kembali sebelum mengonfirmasi.');
            }
            $nowUtc = now()->utc();

            $reviews = $lockedInv->scope_reviews ?? [];
            $reviews[] = [
                'actor_id' => $actor->id,
                'at_utc' => $nowUtc->toIso8601String(),
                'item_ids' => $boxDrift['all_new_item_ids'],
                'states' => $boxDrift['states'],
            ];
            $lockedInv->update([
                'scope_reviews' => $reviews,
                'box_drift_acknowledged_at' => $nowUtc,
                'box_drift_acknowledged_by' => $actor->id,
                'box_drift_reviewed_item_ids' => $boxDrift['all_new_item_ids'],
                'lock_version' => ((int) $lockedInv->lock_version) + 1,
            ]);

            // Audit event netral tanpa mencantumkan jumlah/judul dokumen sensitif
            $this->events->log(
                action: 'inventory_box_drift_reviewed',
                subjectType: ArchiveInventory::class,
                subjectId: $lockedInv->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'kode' => $lockedInv->kode,
                    'archive_box_id' => $lockedInv->archive_box_id,
                    'acknowledged_at_utc' => $nowUtc->toIso8601String(),
                ],
                actor: $actor
            );

            return $lockedInv->fresh(['box', 'starter', 'closer']);
        });
    }

    /**
     * Tutup dan kunci sesi Stock Opname di dalam transaksi terkunci penuh.
     * Menjaga catatan awal tetap utuh dengan menyimpan catatan penutupan pada `closing_notes`.
     *
     * @param  array<string, mixed>  $data
     */
    public function closeSession(ArchiveUnit $unit, ArchiveInventory $inventory, array $data, User $actor): ArchiveInventory
    {
        $lockVersion = $this->extractValidLockVersion($data);
        $closingNotes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        if ($closingNotes === '') {
            $closingNotes = null;
        }

        if ((int) $inventory->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        return DB::transaction(function () use ($unit, $inventory, $lockVersion, $closingNotes, $actor): ArchiveInventory {
            // Urutan kunci konsisten dengan startSession & updateBoxLocation: ArchiveBox -> ArchiveInventory -> ArchiveInventoryLine -> ArchiveItem
            $initialBoxId = (int) $inventory->archive_box_id;
            if ($initialBoxId > 0) {
                ArchiveBox::whereKey($initialBoxId)->lockForUpdate()->first();
            }

            $lockedInv = ArchiveInventory::whereKey($inventory->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedInv->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
            }

            if (! $lockedInv->isOpen()) {
                throw new ConflictHttpException('Sesi Stock Opname sudah ditutup sebelumnya.');
            }

            if ((int) $lockedInv->lock_version !== $lockVersion) {
                throw new ConflictHttpException(
                    'Sesi Stock Opname telah diperbarui oleh petugas lain. Muat ulang halaman sebelum menutup sesi.'
                );
            }

            if ((int) $lockedInv->archive_box_id !== $initialBoxId) {
                ArchiveBox::whereKey($lockedInv->archive_box_id)->lockForUpdate()->first();
            }

            $lines = ArchiveInventoryLine::query()
                ->where('inventory_id', $lockedInv->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $lineItemIds = $lines->pluck('archive_item_id')->map(static fn ($id): int => (int) $id)->unique()->values();
            $liveBoxItems = ArchiveItem::query()
                ->where('unit_id', $unit->id)
                ->where('archive_box_id', $lockedInv->archive_box_id)
                ->whereIn('medium', ['fisik', 'keduanya'])
                ->where('lifecycle', '!=', 'keluar')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $allItemIdsToLock = $lineItemIds->merge($liveBoxItems->pluck('id')->map(static fn ($id): int => (int) $id))->unique()->sort()->values();
            $lockedItemsById = $allItemIdsToLock->isEmpty()
                ? collect()
                : ArchiveItem::whereIn('id', $allItemIdsToLock)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // 1. Wajib memiliki kewenangan penuh atas seluruh dokumen sesi & dokumen baru pada box (pesan netral)
            if (! $this->queries->hasFullCoverage($lockedInv, $actor, $unit)) {
                throw new AccessDeniedHttpException(
                    'Anda tidak memiliki izin untuk melakukan tindakan ini.'
                );
            }

            // 2. Cegah penutupan prematur bila masih ada dokumen yang belum diperiksa
            $hasUnchecked = $lines->contains(static fn (ArchiveInventoryLine $l): bool => $l->result === ArchiveInventoryLine::RESULT_BELUM_DIPERIKSA);
            if ($hasUnchecked) {
                throw ValidationException::withMessages([
                    'inventory' => ['Masih terdapat dokumen yang belum diperiksa. Selesaikan pemeriksaan seluruh dokumen sebelum menutup sesi.'],
                ]);
            }

            // 3. Re-validasi live drift setiap baris & keabsahan peminjaman fisik aktif di dalam transaksi terkunci
            $liveLoansByItem = $this->queries->activePhysicalLoansByItemIds($lineItemIds);
            foreach ($lines as $line) {
                $line->setRelation('item', $lockedItemsById->get($line->archive_item_id));
                $liveLoan = $liveLoansByItem->get($line->archive_item_id);
                $drift = $this->queries->detectLineDrift($line, $liveLoan, true);

                if ($drift['needs_review']) {
                    if ($line->result === ArchiveInventoryLine::RESULT_DIPINJAM && ! $liveLoan) {
                        throw new ConflictHttpException(
                            'Status Dipinjam tidak lagi sesuai dengan peminjaman fisik aktif saat ini. Tinjau ulang dokumen terkait sebelum menutup sesi.'
                        );
                    }

                    throw new ConflictHttpException(
                        'Terdapat dokumen yang datanya berubah setelah pemeriksaan terakhir. Tinjau ulang dokumen terkait sebelum menutup sesi.'
                    );
                }
            }

            // 4. Periksa dokumen fisik baru yang masuk ke box setelah snapshot awal
            $boxDrift = $this->queries->detectBoxScopeDrift($lockedInv, $actor, $unit);
            if ($boxDrift['has_unreviewed_all']) {
                throw new ConflictHttpException(
                    'Terdapat dokumen fisik baru yang masuk ke box setelah sesi dimulai. Lakukan tinjauan cakupan box sebelum menutup sesi.'
                );
            }

            $closedAt = now()->utc();
            $lockedInv->update([
                'state' => ArchiveInventory::STATE_CLOSED,
                'active_box_id' => null,
                'closed_by' => $actor->id,
                'closed_at' => $closedAt,
                'closing_notes' => $closingNotes,
                'lock_version' => ((int) $lockedInv->lock_version) + 1,
            ]);

            $this->events->log(
                action: 'inventory_closed',
                subjectType: ArchiveInventory::class,
                subjectId: $lockedInv->id,
                unitId: $unit->id,
                oldData: ['state' => ArchiveInventory::STATE_OPEN],
                newData: [
                    'kode' => $lockedInv->kode,
                    'archive_box_id' => $lockedInv->archive_box_id,
                    'state' => ArchiveInventory::STATE_CLOSED,
                ],
                actor: $actor
            );

            return $lockedInv->fresh(['box', 'starter', 'closer']);
        });
    }

    /**
     * @return \Illuminate\Support\Collection<int, ArchiveBox>
     */
    private function findBoxesByEffectiveIdentity(string $normalizedCode)
    {
        return ArchiveBox::query()
            ->with(['rack.room', 'archiveType'])
            ->where(static function ($q) use ($normalizedCode): void {
                $q->where('barcode_code', $normalizedCode)
                    ->orWhere('nomor_box', $normalizedCode)
                    ->orWhereRaw('TRIM(COALESCE(barcode_code, "")) = ?', [$normalizedCode])
                    ->orWhereRaw('TRIM(COALESCE(nomor_box, "")) = ?', [$normalizedCode]);
            })
            ->get()
            ->filter(fn (ArchiveBox $box): bool => $this->boxQuery->extractEffectiveIdentity($box) === $normalizedCode)
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function extractValidLockVersion(array $data): int
    {
        $raw = $data['lock_version'] ?? null;
        if (! is_numeric($raw) || (int) $raw < 1 || (string) (int) $raw !== trim((string) $raw)) {
            throw ValidationException::withMessages([
                'lock_version' => ['Versi sesi pemeriksaan tidak valid atau hilang. Muat ulang halaman sebelum mencoba kembali.'],
            ]);
        }

        return (int) $raw;
    }

    private function generateUniqueKode(ArchiveUnit $unit): string
    {
        $year = now('Asia/Makassar')->format('Y');

        for ($attempt = 0; $attempt < 15; $attempt++) {
            $candidate = 'SO-'.$year.'-'.strtoupper(Str::random(6));
            $exists = ArchiveInventory::query()
                ->where('unit_id', $unit->id)
                ->where('kode', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }
        }

        return 'SO-'.$year.'-'.strtoupper(Str::random(10));
    }

    private function formatBoxLocation(ArchiveBox $box): string
    {
        if ($box->rack) {
            $room = $box->rack->room?->kode ?? '-';

            return "{$room} / {$box->rack->kode} / Tingkat ".($box->shelf_no ?? 1);
        }

        return (string) ($box->lokasi_rak ?: 'Belum ditempatkan pada rak');
    }

    /**
     * @return array<string, mixed>
     */
    private function buildExpectedLocationSnapshot(
        ArchiveItem $item,
        ?ArchiveBox $box,
        ?ArchiveLoan $activeLoan,
        string $snapshottedAtUtc
    ): array {
        return [
            'archive_box_id' => $item->archive_box_id,
            'box_nomor' => $box?->nomor_box,
            'folder_id' => $item->folder_id,
            'folder_kode' => $item->folder?->kode,
            'folder_nama' => $item->folder?->nama,
            'room_kode' => $box?->rack?->room?->kode,
            'rack_kode' => $box?->rack?->kode,
            'shelf_no' => $box?->shelf_no,
            'lokasi_rak' => $box?->lokasi_rak,
            'lifecycle' => $item->lifecycle,
            'medium' => $item->medium,
            'active_loan_id' => $activeLoan?->id,
            'snapshotted_at_utc' => $snapshottedAtUtc,
        ];
    }
}
