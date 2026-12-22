<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveStorageSetting;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
     * Perbarui rak dengan penjagaan tingkat terpakai dan box aktif.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateRack(ArchiveUnit $unit, ArchiveRack $rack, array $data, User $actor): ArchiveRack
    {
        $rack->loadMissing('room');
        $this->assertRoomInUnit($rack->room, $unit);

        $wantActive = array_key_exists('active', $data) ? (bool) $data['active'] : $rack->active;
        if (! $wantActive && $rack->activeBoxes()->exists()) {
            throw ValidationException::withMessages([
                'active' => ['Rak tidak dapat dinonaktifkan karena masih menampung box aktif.'],
            ]);
        }

        $newLevels = isset($data['levels']) ? (int) $data['levels'] : $rack->levels;
        $maxUsedShelf = (int) ($rack->boxes()->max('shelf_no') ?? 0);
        if ($maxUsedShelf > 0 && $newLevels < $maxUsedShelf) {
            throw ValidationException::withMessages([
                'levels' => ["Jumlah tingkat rak tidak boleh lebih kecil dari tingkat {$maxUsedShelf} yang sudah ditempati box."],
            ]);
        }

        return DB::transaction(function () use ($unit, $rack, $data, $wantActive, $newLevels, $actor): ArchiveRack {
            $before = ['kode' => $rack->kode, 'levels' => $rack->levels, 'active' => $rack->active];

            $rack->update([
                'kode' => isset($data['kode']) ? strtoupper(trim((string) $data['kode'])) : $rack->kode,
                'levels' => $newLevels,
                'active' => $wantActive,
            ]);

            $this->events->log(
                action: 'rack_updated',
                subjectType: ArchiveRack::class,
                subjectId: $rack->id,
                unitId: $unit->id,
                oldData: $before,
                newData: ['kode' => $rack->kode, 'levels' => $rack->levels, 'active' => $rack->active],
                actor: $actor
            );

            return $rack->fresh('room');
        });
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
