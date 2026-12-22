<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveTypeVersion;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan manajemen Master Jenis Arsip dan penerbitan versi formulir (Form Builder).
 *
 * Versi yang telah diterbitkan bersifat immutable sehingga dokumen lama tetap terbaca
 * sesuai skema asalnya. Kolom archive_types.schema_fields diperbarui sebagai salinan
 * kompatibilitas versi terkini di dalam transaksi yang sama.
 */
class ArchiveTypeVersionService
{
    public const SAFE_ICONS = [
        'bi-folder2',
        'bi-file-earmark-text',
        'bi-award',
        'bi-journal-text',
        'bi-archive',
        'bi-card-checklist',
        'bi-envelope-paper',
        'bi-file-earmark-check',
        'bi-briefcase',
        'bi-clipboard-data',
    ];

    public const ALLOWED_FIELD_TYPES = [
        'text',
        'textarea',
        'number',
        'date',
        'select',
        'checkbox',
        'file',
    ];

    public const MAX_FIELDS = 40;

    public function __construct(
        private ArchiveEventLogger $events,
        private ArchiveTypeQuery $typeQuery
    ) {}

    /**
     * Sanitasi dan validasi definisi kolom Form Builder.
     *
     * @param  array<int, array<string, mixed>>  $rawFields
     * @return array<int, array<string, mixed>>
     */
    public function sanitizeSchemaFields(array $rawFields): array
    {
        if (count($rawFields) > self::MAX_FIELDS) {
            throw ValidationException::withMessages([
                'schema_fields' => ['Jumlah kolom formulir maksimal '.self::MAX_FIELDS.' kolom.'],
            ]);
        }

        $sanitized = [];
        $seenKeys = [];
        $order = 1;

        foreach ($rawFields as $index => $field) {
            if (! is_array($field)) {
                continue;
            }

            $rawKey = strtolower(trim((string) ($field['name'] ?? '')));
            $label = trim((string) ($field['label'] ?? ''));

            if ($rawKey === '' || $label === '') {
                throw ValidationException::withMessages([
                    "schema_fields.{$index}" => ['Setiap kolom formulir wajib memiliki kunci (name) dan label.'],
                ]);
            }

            if (preg_match('/^[a-z][a-z0-9_]{0,63}$/', $rawKey) !== 1) {
                throw ValidationException::withMessages([
                    "schema_fields.{$index}.name" => ["Kunci kolom '{$rawKey}' harus huruf kecil, diawali huruf, dan hanya berisi a-z, 0-9, atau garis bawah (_)."],
                ]);
            }

            if (isset($seenKeys[$rawKey])) {
                throw ValidationException::withMessages([
                    "schema_fields.{$index}.name" => ["Kunci kolom '{$rawKey}' tidak boleh duplikat dalam satu formulir."],
                ]);
            }
            $seenKeys[$rawKey] = true;

            $type = strtolower(trim((string) ($field['type'] ?? 'text')));
            if (! in_array($type, self::ALLOWED_FIELD_TYPES, true)) {
                throw ValidationException::withMessages([
                    "schema_fields.{$index}.type" => ["Tipe kolom '{$type}' tidak didukung."],
                ]);
            }

            $options = [];
            if ($type === 'select') {
                $rawOptions = $field['options'] ?? [];
                if (is_string($rawOptions)) {
                    $rawOptions = explode(',', $rawOptions);
                }
                if (is_array($rawOptions)) {
                    $options = array_values(array_unique(array_filter(
                        array_map(static fn (mixed $v): string => trim((string) $v), $rawOptions),
                        static fn (string $v): bool => $v !== ''
                    )));
                }
                if (empty($options)) {
                    throw ValidationException::withMessages([
                        "schema_fields.{$index}.options" => ["Kolom pilihan '{$label}' wajib memiliki minimal satu opsi."],
                    ]);
                }
            }

            $sanitized[] = [
                'name' => $rawKey,
                'label' => mb_substr($label, 0, 120),
                'type' => $type,
                'required' => (bool) ($field['required'] ?? false),
                'options' => $options,
                'order' => isset($field['order']) && (int) $field['order'] > 0 ? (int) $field['order'] : $order,
            ];
            $order++;
        }

        usort($sanitized, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_values($sanitized);
    }

    /**
     * Buat jenis arsip baru pada unit pengelola beserta versi formulir v1.
     *
     * @param  array<string, mixed>  $data
     */
    public function createType(ArchiveUnit $unit, array $data, User $actor): ArchiveType
    {
        $schemaFields = $this->sanitizeSchemaFields($data['schema_fields'] ?? []);
        $icon = in_array($data['icon'] ?? '', self::SAFE_ICONS, true) ? $data['icon'] : 'bi-folder2';

        return DB::transaction(function () use ($unit, $data, $schemaFields, $icon, $actor): ArchiveType {
            $type = ArchiveType::create([
                'unit_id' => $unit->id,
                'kode' => strtoupper(trim((string) $data['kode'])),
                'nama' => trim((string) $data['nama']),
                'deskripsi' => $data['deskripsi'] ?? null,
                'icon' => $icon,
                'warna_badge' => $data['warna_badge'] ?? 'primary',
                'schema_fields' => $schemaFields,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $version = ArchiveTypeVersion::create([
                'archive_type_id' => $type->id,
                'version' => 1,
                'schema_fields' => $schemaFields,
                'published_at' => now()->utc(),
                'published_by' => $actor->id,
            ]);

            $this->events->log(
                action: 'type_created',
                subjectType: ArchiveType::class,
                subjectId: $type->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'kode' => $type->kode,
                    'nama' => $type->nama,
                    'version' => $version->version,
                    'field_count' => count($schemaFields),
                ],
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return $type->load('latestVersion');
        });
    }

    /**
     * Terbitkan versi formulir baru (v2, v3, ...) tanpa mengubah versi sebelumnya.
     *
     * @param  array<int, array<string, mixed>>  $rawFields
     */
    public function publishVersion(ArchiveType $type, array $rawFields, User $actor): ArchiveTypeVersion
    {
        $schemaFields = $this->sanitizeSchemaFields($rawFields);

        return DB::transaction(function () use ($type, $schemaFields, $actor): ArchiveTypeVersion {
            $lockedType = ArchiveType::whereKey($type->id)->lockForUpdate()->firstOrFail();
            $currentMax = (int) ArchiveTypeVersion::where('archive_type_id', $lockedType->id)->max('version');
            $nextVersion = $currentMax + 1;

            $version = ArchiveTypeVersion::create([
                'archive_type_id' => $lockedType->id,
                'version' => $nextVersion,
                'schema_fields' => $schemaFields,
                'published_at' => now()->utc(),
                'published_by' => $actor->id,
            ]);

            // Salinan kompatibilitas versi terkini dalam transaksi yang sama
            $lockedType->update([
                'schema_fields' => $schemaFields,
            ]);

            $this->events->log(
                action: 'type_version_published',
                subjectType: ArchiveTypeVersion::class,
                subjectId: $version->id,
                unitId: $lockedType->unit_id,
                oldData: ['previous_version' => $currentMax],
                newData: [
                    'archive_type_id' => $lockedType->id,
                    'version' => $version->version,
                    'field_keys' => array_column($schemaFields, 'name'),
                ],
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return $version;
        });
    }

    /**
     * Nonaktifkan jenis arsip (dipakai untuk jenis yang sudah memiliki box/dokumen).
     */
    public function deactivateType(ArchiveType $type, User $actor): ArchiveType
    {
        return DB::transaction(function () use ($type, $actor): ArchiveType {
            $before = ['is_active' => $type->is_active];
            $type->update(['is_active' => false]);

            $this->events->log(
                action: 'type_deactivated',
                subjectType: ArchiveType::class,
                subjectId: $type->id,
                unitId: $type->unit_id,
                oldData: $before,
                newData: ['is_active' => false],
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());

            return $type->fresh();
        });
    }

    /**
     * Hapus jenis arsip hanya jika belum dipakai oleh box atau dokumen mana pun.
     */
    public function deleteUnusedType(ArchiveType $type, User $actor): void
    {
        $itemsCount = $type->items()->count();
        $boxesCount = $type->boxes()->count();

        if ($itemsCount > 0 || $boxesCount > 0) {
            throw ValidationException::withMessages([
                'archive_type' => ["Jenis arsip '{$type->nama}' tidak dapat dihapus karena masih digunakan oleh {$itemsCount} dokumen dan {$boxesCount} box. Nonaktifkan jenis arsip untuk menjaga riwayat."],
            ]);
        }

        DB::transaction(function () use ($type, $actor): void {
            $snapshot = ['kode' => $type->kode, 'nama' => $type->nama];
            $unitId = $type->unit_id;
            $typeId = $type->id;

            ArchiveTypeVersion::where('archive_type_id', $typeId)->delete();
            $type->delete();

            $this->events->log(
                action: 'type_deleted',
                subjectType: ArchiveType::class,
                subjectId: $typeId,
                unitId: $unitId,
                oldData: $snapshot,
                newData: null,
                actor: $actor
            );

            DB::afterCommit(fn () => $this->typeQuery->invalidateCache());
        });
    }
}
