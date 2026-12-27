<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveStorageSetting;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Layanan manajemen struktur lokasi penyimpanan fisik (Ruangan -> Rak -> Box -> Map)
 * dan konfigurasi penyimpanan per unit pengelola arsip.
 */
class ArchiveStorageService
{
    public const ALLOWED_LABEL_FORMATS = ['standard', 'compact', 'qr_only'];

    public function __construct(private ArchiveEventLogger $events) {}

    /**
     * Buat ruangan baru pada unit pengelola.
     *
     * @param  array<string, mixed>  $data
     */
    public function createRoom(ArchiveUnit $unit, array $data, User $actor): ArchiveRoom
    {
        return DB::transaction(function () use ($unit, $data, $actor): ArchiveRoom {
            $room = ArchiveRoom::create([
                'unit_id' => $unit->id,
                'kode' => strtoupper(trim((string) $data['kode'])),
                'nama' => trim((string) $data['nama']),
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : true,
            ]);

            $this->events->log(
                action: 'room_created',
                subjectType: ArchiveRoom::class,
                subjectId: $room->id,
                unitId: $unit->id,
                oldData: null,
                newData: ['kode' => $room->kode, 'nama' => $room->nama, 'active' => $room->active],
                actor: $actor
            );

            return $room;
        });
    }

    /**
     * Perbarui ruangan; menolak penonaktifan bila masih memuat rak aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRoom(ArchiveUnit $unit, ArchiveRoom $room, array $data, User $actor): ArchiveRoom
    {
        $this->assertRoomInUnit($room, $unit);

        $wantActive = array_key_exists('active', $data) ? (bool) $data['active'] : $room->active;
        if (! $wantActive && $room->activeRacks()->exists()) {
            throw ValidationException::withMessages([
                'active' => ['Ruangan tidak dapat dinonaktifkan karena masih memiliki rak aktif di dalamnya.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $room, $data, $wantActive, $actor): ArchiveRoom {
            $before = ['kode' => $room->kode, 'nama' => $room->nama, 'active' => $room->active];

            $room->update([
                'kode' => isset($data['kode']) ? strtoupper(trim((string) $data['kode'])) : $room->kode,
                'nama' => isset($data['nama']) ? trim((string) $data['nama']) : $room->nama,
                'active' => $wantActive,
            ]);

            $this->events->log(
                action: 'room_updated',
                subjectType: ArchiveRoom::class,
                subjectId: $room->id,
                unitId: $unit->id,
                oldData: $before,
                newData: ['kode' => $room->kode, 'nama' => $room->nama, 'active' => $room->active],
                actor: $actor
            );

            return $room->fresh();
        });
    }

    /**
     * Hapus ruangan hanya jika benar-benar kosong (tanpa rak).
     */
    public function deleteRoom(ArchiveUnit $unit, ArchiveRoom $room, User $actor): void
    {
        $this->assertRoomInUnit($room, $unit);

        if ($room->racks()->exists()) {
            throw ValidationException::withMessages([
                'room' => ['Ruangan tidak dapat dihapus karena masih memiliki data rak.'],
            ]);
        }

        DB::transaction(function () use ($unit, $room, $actor): void {
            $snapshot = ['kode' => $room->kode, 'nama' => $room->nama];
            $id = $room->id;
            $room->delete();

            $this->events->log(
                action: 'room_deleted',
                subjectType: ArchiveRoom::class,
                subjectId: $id,
                unitId: $unit->id,
                oldData: $snapshot,
                newData: null,
                actor: $actor
            );
        });
    }

    /**
     * Buat rak pada ruangan milik unit yang sama.
     *
     * @param  array<string, mixed>  $data
     */
    public function createRack(ArchiveUnit $unit, ArchiveRoom $room, array $data, User $actor): ArchiveRack
    {
        $this->assertRoomInUnit($room, $unit);

        if (! $room->active) {
            throw ValidationException::withMessages([
                'room_id' => ['Rak baru tidak dapat ditambahkan pada ruangan yang nonaktif.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $room, $data, $actor): ArchiveRack {
            $rack = ArchiveRack::create([
                'room_id' => $room->id,
                'kode' => strtoupper(trim((string) $data['kode'])),
                'levels' => max(1, (int) ($data['levels'] ?? 4)),
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : true,
            ]);

            $this->events->log(
                action: 'rack_created',
                subjectType: ArchiveRack::class,
                subjectId: $rack->id,
                unitId: $unit->id,
                oldData: null,
                newData: ['room_id' => $room->id, 'kode' => $rack->kode, 'levels' => $rack->levels],
                actor: $actor
            );

            return $rack;
        });
    }

    /**
     * Perbarui rak dengan penjagaan tingkat terpakai dan box aktif di dalam transaksi terkunci
     * (urutan kunci konsisten: ArchiveRack -> ArchiveBox).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRack(ArchiveUnit $unit, ArchiveRack $rack, array $data, User $actor): ArchiveRack
    {
        return DB::transaction(function () use ($unit, $rack, $data, $actor): ArchiveRack {
            $lockedRack = ArchiveRack::with('room')
                ->whereKey($rack->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertRoomInUnit($lockedRack->room, $unit);

            $wantActive = array_key_exists('active', $data) ? (bool) $data['active'] : $lockedRack->active;
            $newLevels = isset($data['levels']) ? (int) $data['levels'] : (int) $lockedRack->levels;

            $rackBoxes = ArchiveBox::query()
                ->where('rack_id', $lockedRack->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'active', 'shelf_no']);

            if (! $wantActive && $rackBoxes->contains(static fn (ArchiveBox $b): bool => (bool) $b->active)) {
                throw ValidationException::withMessages([
                    'active' => ['Rak tidak dapat dinonaktifkan karena masih menampung box aktif.'],
                ]);
            }

            $maxUsedShelf = (int) ($rackBoxes->max('shelf_no') ?? 0);
            if ($maxUsedShelf > 0 && $newLevels < $maxUsedShelf) {
                throw ValidationException::withMessages([
                    'levels' => ["Jumlah tingkat rak tidak boleh lebih kecil dari tingkat {$maxUsedShelf} yang sudah ditempati box."],
                ]);
            }

            $before = ['kode' => $lockedRack->kode, 'levels' => $lockedRack->levels, 'active' => $lockedRack->active];

            $lockedRack->update([
                'kode' => isset($data['kode']) ? strtoupper(trim((string) $data['kode'])) : $lockedRack->kode,
                'levels' => $newLevels,
                'active' => $wantActive,
            ]);

            $this->events->log(
                action: 'rack_updated',
                subjectType: ArchiveRack::class,
                subjectId: $lockedRack->id,
                unitId: $unit->id,
                oldData: $before,
                newData: ['kode' => $lockedRack->kode, 'levels' => $lockedRack->levels, 'active' => $lockedRack->active],
                actor: $actor
            );

            return $lockedRack->fresh('room');
        });
    }

    /**
     * Atur lokasi fisik box (tempatkan ke rak, pindahkan rak/tingkat, atau lepas ke Tanpa rak).
     *
     * Urutan kunci transaksi konsisten: ArchiveRack (urut ID) -> ArchiveBox -> ArchiveInventory.
     * Hanya memperbarui rack_id, shelf_no, lokasi_rak, dan updated_at.
     *
     * @param  array<string, mixed>  $data
     * @return array{box: ArchiveBox, changed: bool, mode: string}
     */
    public function updateBoxLocation(ArchiveUnit $unit, ArchiveBox $box, array $data, User $actor): array
    {
        if ((int) $box->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Box berada di luar unit pengelola aktif Anda.');
        }

        if (! Gate::forUser($actor)->allows('updateLocation', $box)) {
            throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk mengatur lokasi box ini.');
        }

        $mode = (string) ($data['placement_mode'] ?? 'rack');
        $isDetach = $mode === 'detach';
        $targetRoomId = ! $isDetach && ! empty($data['room_id']) ? (int) $data['room_id'] : null;
        $targetRackId = ! $isDetach && ! empty($data['rack_id']) ? (int) $data['rack_id'] : null;
        $targetShelfNo = ! $isDetach && ! empty($data['shelf_no']) ? (int) $data['shelf_no'] : null;

        $expectedToken = ! empty($data['expected_location_token']) ? (string) $data['expected_location_token'] : null;
        $expectedRackId = array_key_exists('expected_rack_id', $data) && $data['expected_rack_id'] !== null ? (int) $data['expected_rack_id'] : null;
        $expectedShelfNo = array_key_exists('expected_shelf_no', $data) && $data['expected_shelf_no'] !== null ? (int) $data['expected_shelf_no'] : null;
        $expectedLokasiRak = array_key_exists('expected_lokasi_rak', $data) && $data['expected_lokasi_rak'] !== null ? (string) $data['expected_lokasi_rak'] : null;

        try {
            return DB::transaction(function () use (
                $unit,
                $box,
                $actor,
                $isDetach,
                $targetRoomId,
                $targetRackId,
                $targetShelfNo,
                $expectedToken,
                $expectedRackId,
                $expectedShelfNo,
                $expectedLokasiRak
            ): array {
                // 1. Kunci rak tujuan terlebih dahulu (sebelum ArchiveBox) agar selaras dengan updateRack & bebas deadlock.
                $lockedTargetRack = null;
                if (! $isDetach) {
                    if (! $targetRackId) {
                        throw ValidationException::withMessages([
                            'rack_id' => ['Pilih rak / loker tujuan, atau pilih opsi Tanpa rak secara eksplisit.'],
                        ]);
                    }

                    $lockedTargetRack = ArchiveRack::with('room')
                        ->whereKey($targetRackId)
                        ->lockForUpdate()
                        ->first();

                    if (! $lockedTargetRack || ! $lockedTargetRack->room || (int) $lockedTargetRack->room->unit_id !== (int) $unit->id) {
                        throw ValidationException::withMessages([
                            'rack_id' => ['Rak tidak termasuk dalam unit pengelola aktif Anda.'],
                        ]);
                    }

                    if ($targetRoomId !== null && (int) $lockedTargetRack->room_id !== $targetRoomId) {
                        throw ValidationException::withMessages([
                            'rack_id' => ['Rak yang dipilih tidak berada di dalam ruangan terpilih.'],
                        ]);
                    }

                    if (! $lockedTargetRack->room->active) {
                        throw ValidationException::withMessages([
                            'room_id' => ['Ruangan tujuan sedang nonaktif sehingga tidak dapat digunakan untuk penempatan box.'],
                        ]);
                    }

                    if (! $lockedTargetRack->active) {
                        throw ValidationException::withMessages([
                            'rack_id' => ['Rak tujuan sedang nonaktif sehingga tidak dapat digunakan untuk penempatan box.'],
                        ]);
                    }

                    if (! $targetShelfNo || $targetShelfNo < 1 || $targetShelfNo > (int) $lockedTargetRack->levels) {
                        throw ValidationException::withMessages([
                            'shelf_no' => ["Tingkat rak harus berada di antara 1 sampai {$lockedTargetRack->levels} untuk rak {$lockedTargetRack->kode}."],
                        ]);
                    }
                }

                // 2. Kunci baris box dan periksa ulang akses, unit, status aktif, dan kesegaran snapshot lokasi.
                $lockedBox = ArchiveBox::with(['rack.room'])
                    ->whereKey($box->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedBox->unit_id !== (int) $unit->id || ! Gate::forUser($actor)->allows('updateLocation', $lockedBox)) {
                    throw new AccessDeniedHttpException('Akses Anda terhadap box pada unit ini sudah tidak berlaku.');
                }

                if (! $lockedBox->active) {
                    throw ValidationException::withMessages([
                        'box' => ['Box berstatus nonaktif sehingga lokasinya tidak dapat diubah.'],
                    ]);
                }

                $currentRackId = $lockedBox->rack_id !== null ? (int) $lockedBox->rack_id : null;
                $currentShelfNo = $lockedBox->shelf_no !== null ? (int) $lockedBox->shelf_no : null;
                $currentLokasiRak = $lockedBox->lokasi_rak !== null ? (string) $lockedBox->lokasi_rak : null;

                // Normalisasi spasi tepi untuk perbandingan snapshot agar tidak konflik palsu akibat TrimStrings
                if ($expectedToken !== null) {
                    if (! hash_equals($this->locationSnapshotToken($lockedBox), $expectedToken)) {
                        throw new ConflictHttpException(
                            'Lokasi box telah berubah oleh petugas lain sejak formulir dibuka. Muat ulang halaman Daftar Box terlebih dahulu sebelum menyimpan.'
                        );
                    }
                } elseif (
                    $currentRackId !== $expectedRackId
                    || $currentShelfNo !== $expectedShelfNo
                    || trim((string) ($currentLokasiRak ?? '')) !== trim((string) ($expectedLokasiRak ?? ''))
                ) {
                    throw new ConflictHttpException(
                        'Lokasi box telah berubah oleh petugas lain sejak formulir dibuka. Muat ulang halaman Daftar Box terlebih dahulu sebelum menyimpan.'
                    );
                }

                // 3. Pengaman Stock Opname terbuka pada box ini (diperiksa di server bila skema tersedia, tanpa bergantung sakelar UI).
                if ($this->hasOpenInventoryForBox((int) $lockedBox->id)) {
                    throw new ConflictHttpException(
                        'Lokasi box tidak dapat diubah selama sesi Stock Opname pada box ini masih terbuka. Selesaikan sesi Stock Opname terlebih dahulu.'
                    );
                }

                $newRackId = $isDetach ? null : $lockedTargetRack->id;
                $newShelfNo = $isDetach ? null : $targetShelfNo;
                $newLokasiRak = $isDetach
                    ? null
                    : trim(($lockedTargetRack->room?->kode ?? '').' / '.$lockedTargetRack->kode.' / T'.$targetShelfNo);

                $changed = $currentRackId !== $newRackId
                    || $currentShelfNo !== $newShelfNo
                    || ($currentLokasiRak ?? '') !== ($newLokasiRak ?? '');

                if (! $changed) {
                    return [
                        'box' => $lockedBox,
                        'changed' => false,
                        'mode' => 'unchanged',
                    ];
                }

                $prevHasRack = $currentRackId !== null;
                $prevRackInUnit = $prevHasRack
                    && $lockedBox->rack !== null
                    && $lockedBox->rack->room !== null
                    && (int) $lockedBox->rack->room->unit_id === (int) $unit->id;

                // F01-R1: Jangan mencatat detail lokasi/kode ruangan/rak/salinan lintas unit ke audit unit aktif
                if ($prevHasRack && ! $prevRackInUnit) {
                    $before = [
                        'rack_id' => null,
                        'room_id' => null,
                        'room_kode' => null,
                        'rack_kode' => null,
                        'shelf_no' => null,
                        'lokasi_rak' => null,
                        'location_inconsistent' => true,
                        'repaired_from_inconsistent_relation' => true,
                    ];
                } else {
                    $before = [
                        'rack_id' => $currentRackId,
                        'room_id' => $prevRackInUnit ? (int) $lockedBox->rack->room_id : null,
                        'room_kode' => $prevRackInUnit ? (string) $lockedBox->rack->room->kode : null,
                        'rack_kode' => $prevRackInUnit ? (string) $lockedBox->rack->kode : null,
                        'shelf_no' => $currentShelfNo,
                        'lokasi_rak' => $currentLokasiRak,
                    ];
                }

                $lockedBox->rack_id = $newRackId;
                $lockedBox->shelf_no = $newShelfNo;
                $lockedBox->lokasi_rak = $newLokasiRak;
                $lockedBox->save();

                $actionMode = $isDetach
                    ? 'detached'
                    : ($currentRackId === null ? 'placed' : 'moved');

                $after = [
                    'rack_id' => $newRackId,
                    'room_id' => $isDetach ? null : $lockedTargetRack->room_id,
                    'room_kode' => $isDetach ? null : $lockedTargetRack->room?->kode,
                    'rack_kode' => $isDetach ? null : $lockedTargetRack->kode,
                    'shelf_no' => $newShelfNo,
                    'lokasi_rak' => $newLokasiRak,
                    'mode' => $actionMode,
                ];

                $this->events->log(
                    action: 'box_location_updated',
                    subjectType: ArchiveBox::class,
                    subjectId: $lockedBox->id,
                    unitId: $unit->id,
                    oldData: $before,
                    newData: $after,
                    actor: $actor
                );

                return [
                    'box' => $lockedBox->fresh(['rack.room', 'archiveType']),
                    'changed' => true,
                    'mode' => $actionMode,
                ];
            }, 3);
        } catch (DeadlockException $e) {
            throw new ConflictHttpException(
                'Perubahan lokasi box bersaing dengan operasi lain pada box yang sama. Muat ulang halaman Daftar Box dan coba lagi.',
                $e
            );
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            $driverCode = (int) ($e->errorInfo[1] ?? 0);
            if ($sqlState === '40001' || $driverCode === 1213 || $driverCode === 1205) {
                throw new ConflictHttpException(
                    'Perubahan lokasi box bersaing dengan operasi lain pada box yang sama. Muat ulang halaman Daftar Box dan coba lagi.',
                    $e
                );
            }
            throw $e;
        }
    }

    /**
     * Buat token snapshot HMAC untuk kondisi lokasi box saat ini tanpa mengekspos teks mentah
     * (mencegah kebocoran teks salinan lintas unit sekaligus kebal terhadap pemangkasan spasi).
     */
    public function locationSnapshotToken(ArchiveBox $box): string
    {
        $payload = implode('|', [
            (int) $box->id,
            $box->rack_id !== null ? (int) $box->rack_id : '',
            $box->shelf_no !== null ? (int) $box->shelf_no : '',
            trim((string) ($box->lokasi_rak ?? '')),
        ]);

        return hash_hmac('sha256', $payload, (string) config('app.key', 'archive-box-location'));
    }

    /**
     * Periksa apakah box sedang memiliki sesi Stock Opname terbuka.
     * Aman pada instalasi yang belum memasang tabel stock opname dan tidak bergantung sakelar UI.
     */
    public function hasOpenInventoryForBox(int $boxId): bool
    {
        if (! Schema::hasTable('archive_inventories')) {
            return false;
        }

        $query = DB::table('archive_inventories')->where('archive_box_id', $boxId);

        if (Schema::hasColumn('archive_inventories', 'active_box_id')) {
            $query->where(static function ($q) use ($boxId): void {
                $q->where('active_box_id', $boxId)
                    ->orWhere('state', 'open');
            });
        } elseif (Schema::hasColumn('archive_inventories', 'state')) {
            $query->where('state', 'open');
        }

        return $query->lockForUpdate()->exists();
    }

    /**
     * Buat map di dalam box milik unit yang sama.
     *
     * @param  array<string, mixed>  $data
     */
    public function createFolder(ArchiveUnit $unit, ArchiveBox $box, array $data, User $actor): ArchiveFolder
    {
        $this->assertBoxInUnit($box, $unit);

        return DB::transaction(function () use ($unit, $box, $data, $actor): ArchiveFolder {
            $folder = ArchiveFolder::create([
                'archive_box_id' => $box->id,
                'kode' => strtoupper(trim((string) $data['kode'])),
                'nama' => trim((string) $data['nama']),
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : true,
            ]);

            $this->events->log(
                action: 'folder_created',
                subjectType: ArchiveFolder::class,
                subjectId: $folder->id,
                unitId: $unit->id,
                oldData: null,
                newData: ['archive_box_id' => $box->id, 'kode' => $folder->kode, 'nama' => $folder->nama],
                actor: $actor
            );

            return $folder;
        });
    }

    /**
     * Perbarui map di dalam box milik unit yang sama.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateFolder(ArchiveUnit $unit, ArchiveFolder $folder, array $data, User $actor): ArchiveFolder
    {
        $folder->loadMissing('box');
        $this->assertBoxInUnit($folder->box, $unit);

        return DB::transaction(function () use ($unit, $folder, $data, $actor): ArchiveFolder {
            $before = ['kode' => $folder->kode, 'nama' => $folder->nama, 'active' => $folder->active];

            $folder->update([
                'kode' => isset($data['kode']) ? strtoupper(trim((string) $data['kode'])) : $folder->kode,
                'nama' => isset($data['nama']) ? trim((string) $data['nama']) : $folder->nama,
                'active' => array_key_exists('active', $data) ? (bool) $data['active'] : $folder->active,
            ]);

            $this->events->log(
                action: 'folder_updated',
                subjectType: ArchiveFolder::class,
                subjectId: $folder->id,
                unitId: $unit->id,
                oldData: $before,
                newData: ['kode' => $folder->kode, 'nama' => $folder->nama, 'active' => $folder->active],
                actor: $actor
            );

            return $folder->fresh('box');
        });
    }

    /**
     * Ambil konfigurasi penyimpanan unit atau nilai bawaan sistem.
     */
    public function getSettingsForUnit(ArchiveUnit $unit): ArchiveStorageSetting
    {
        $existing = ArchiveStorageSetting::where('unit_id', $unit->id)->first();
        if ($existing instanceof ArchiveStorageSetting) {
            return $existing;
        }

        return new ArchiveStorageSetting([
            'unit_id' => $unit->id,
            'capacity_default' => 100,
            'label_format' => 'standard',
            'max_upload_bytes' => (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024),
        ]);
    }

    /**
     * Simpan konfigurasi penyimpanan unit; batas sistem selalu berlaku jika lebih ketat.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateSettings(ArchiveUnit $unit, array $data, User $actor): ArchiveStorageSetting
    {
        $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);
        $requestedMax = (int) $data['max_upload_bytes'];

        if ($requestedMax > $systemMax) {
            throw ValidationException::withMessages([
                'max_upload_bytes' => ["Batas ukuran unggahan tidak boleh melebihi batas sistem ({$systemMax} byte)."],
            ]);
        }

        return DB::transaction(function () use ($unit, $data, $requestedMax, $actor): ArchiveStorageSetting {
            $existing = ArchiveStorageSetting::where('unit_id', $unit->id)->first();
            $before = $existing ? [
                'capacity_default' => $existing->capacity_default,
                'label_format' => $existing->label_format,
                'max_upload_bytes' => $existing->max_upload_bytes,
            ] : null;

            $setting = ArchiveStorageSetting::updateOrCreate(
                ['unit_id' => $unit->id],
                [
                    'capacity_default' => (int) $data['capacity_default'],
                    'label_format' => (string) $data['label_format'],
                    'max_upload_bytes' => $requestedMax,
                ]
            );

            $this->events->log(
                action: 'storage_settings_updated',
                subjectType: ArchiveStorageSetting::class,
                subjectId: $setting->id,
                unitId: $unit->id,
                oldData: $before,
                newData: [
                    'capacity_default' => $setting->capacity_default,
                    'label_format' => $setting->label_format,
                    'max_upload_bytes' => $setting->max_upload_bytes,
                ],
                actor: $actor
            );

            return $setting;
        });
    }

    private function assertRoomInUnit(?ArchiveRoom $room, ArchiveUnit $unit): void
    {
        if (! $room || (int) $room->unit_id !== (int) $unit->id) {
            throw ValidationException::withMessages([
                'room_id' => ['Ruangan tidak termasuk dalam unit pengelola arsip aktif Anda.'],
            ]);
        }
    }

    private function assertBoxInUnit(?ArchiveBox $box, ArchiveUnit $unit): void
    {
        if (! $box || (int) $box->unit_id !== (int) $unit->id) {
            throw ValidationException::withMessages([
                'archive_box_id' => ['Box tidak termasuk dalam unit pengelola arsip aktif Anda.'],
            ]);
        }
    }
}
