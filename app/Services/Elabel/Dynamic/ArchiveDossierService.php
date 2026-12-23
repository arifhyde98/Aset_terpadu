<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveItem;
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
 * Layanan transaksional Berkas Kegiatan (A6.1).
 *
 * Seluruh operasi tulis berjalan dalam transaksi DB dengan penguncian deterministik
 * (archive_dossiers -> archive_dossier_entries -> archive_items), validasi unit,
 * pemeriksaan izin metadata per dokumen, pencegahan duplikasi, dan audit terstruktur.
 */
class ArchiveDossierService
{
    public function __construct(
        private ArchiveEventLogger $events,
        private ArchiveFeatureFlag $features,
        private ArchiveSchemaReadiness $readiness
    ) {}

    /**
     * Buat Berkas Kegiatan baru dengan kode unik buatan server per unit.
     *
     * Mendukung pembuatan manual (A6.1) maupun pembuatan berbasis snapshot templat (A6.2)
     * secara atomik dalam satu transaksi database.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(ArchiveUnit $unit, array $data, User $actor): ArchiveDossier
    {
        $responsibleUserId = $this->resolveEligibleResponsibleUserId($unit, $data['responsible_user_id'] ?? null, $actor);
        $tahun = (int) $data['tahun'];
        $status = in_array($data['status'] ?? ArchiveDossier::STATUS_AKTIF, ArchiveDossier::EDITABLE_STATUSES, true)
            ? (string) ($data['status'] ?? ArchiveDossier::STATUS_AKTIF)
            : ArchiveDossier::STATUS_AKTIF;

        $rawMode = $data['creation_mode'] ?? null;
        $creationMode = ($rawMode === null || $rawMode === '') ? 'manual' : (string) $rawMode;
        if (! in_array($creationMode, ['manual', 'template'], true)) {
            throw ValidationException::withMessages([
                'creation_mode' => ['Mode pembuatan berkas hanya boleh manual atau template.'],
            ]);
        }

        $rawTemplateId = $data['template_id'] ?? null;
        $rawTemplateLockVersion = $data['template_lock_version'] ?? null;
        $hasTemplateId = $rawTemplateId !== null && $rawTemplateId !== '';
        $hasTemplateLockVersion = $rawTemplateLockVersion !== null && $rawTemplateLockVersion !== '';

        if ($creationMode !== 'template') {
            $errors = [];
            if ($hasTemplateId) {
                $errors['template_id'] = ['Mode pembuatan manual tidak boleh menyertakan templat.'];
            }
            if ($hasTemplateLockVersion) {
                $errors['template_lock_version'] = ['Mode pembuatan manual tidak boleh menyertakan versi templat.'];
            }
            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }
        }

        $templateId = null;
        $expectedTemplateLockVersion = null;

        if ($creationMode === 'template') {
            $isValidTemplateId = (is_int($rawTemplateId) && $rawTemplateId >= 1)
                || (is_string($rawTemplateId) && preg_match('/^[1-9][0-9]*$/', $rawTemplateId) === 1);
            $isValidTemplateVersion = (is_int($rawTemplateLockVersion) && $rawTemplateLockVersion >= 1)
                || (is_string($rawTemplateLockVersion) && preg_match('/^[1-9][0-9]*$/', $rawTemplateLockVersion) === 1);

            $errors = [];
            if (! $isValidTemplateId) {
                $errors['template_id'] = ['Pilih templat berkas kegiatan yang akan digunakan.'];
            }
            if (! $isValidTemplateVersion) {
                $errors['template_lock_version'] = ['Versi pratinjau templat wajib berupa bilangan bulat positif.'];
            }
            if (! empty($errors)) {
                throw ValidationException::withMessages($errors);
            }

            $templateId = (int) $rawTemplateId;
            $expectedTemplateLockVersion = (int) $rawTemplateLockVersion;

            if (! $this->features->isDossierTemplateUnitEnabled((int) $unit->id)) {
                throw new NotFoundHttpException('Fitur Templat Berkas Kegiatan belum diaktifkan untuk unit ini.');
            }
            if (! $this->readiness->isDossierTemplateReady()) {
                throw new ConflictHttpException('Struktur database Templat Berkas Kegiatan (A6.2) belum tersedia.');
            }
        }

        return DB::transaction(function () use ($unit, $data, $tahun, $status, $responsibleUserId, $templateId, $expectedTemplateLockVersion, $actor): ArchiveDossier {
            $sourceTemplate = null;
            $templateItems = collect();

            if ($templateId !== null) {
                $sourceTemplate = ArchiveDossierTemplate::query()
                    ->whereKey($templateId)
                    ->lockForUpdate()
                    ->first();

                if (! $sourceTemplate) {
                    throw ValidationException::withMessages([
                        'template_id' => ['Templat berkas kegiatan tidak ditemukan.'],
                    ]);
                }

                if ((int) $sourceTemplate->unit_id !== (int) $unit->id) {
                    throw new AccessDeniedHttpException('Templat berada di luar unit pengelola aktif Anda.');
                }

                if (! Gate::forUser($actor)->allows('use', $sourceTemplate)) {
                    throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk menggunakan templat ini.');
                }

                if (! $sourceTemplate->isActive()) {
                    throw new ConflictHttpException('Templat yang dipilih sudah dinonaktifkan dan tidak dapat digunakan untuk kegiatan baru.');
                }

                if ((int) $sourceTemplate->lock_version !== $expectedTemplateLockVersion) {
                    throw new ConflictHttpException('Templat yang Anda pilih telah diperbarui oleh petugas lain. Tinjau ulang pratinjau templat terbaru sebelum menyimpan berkas kegiatan.');
                }

                $templateItems = $sourceTemplate->items()->get();
            }

            $kode = $this->generateUniqueCode($unit, $tahun);

            $dossier = ArchiveDossier::create([
                'unit_id' => $unit->id,
                'kode' => $kode,
                'nama' => trim((string) $data['nama']),
                'tahun' => $tahun,
                'keterangan' => isset($data['keterangan']) && trim((string) $data['keterangan']) !== ''
                    ? trim((string) $data['keterangan'])
                    : null,
                'responsible_user_id' => $responsibleUserId,
                'status' => $status,
                'access_level' => ArchiveDossier::ACCESS_INTERNAL,
                'created_by' => $actor->id,
                'lock_version' => 1,
            ]);

            // Snapshot persyaratan dari templat (hanya label, sifat wajib/opsional, dan urutan; tanpa dokumen/lampiran/tautan)
            foreach ($templateItems as $tplItem) {
                ArchiveDossierEntry::create([
                    'dossier_id' => $dossier->id,
                    'archive_item_id' => null,
                    'expected_label' => $tplItem->expected_label,
                    'required' => (bool) $tplItem->required,
                    'sort_order' => (int) $tplItem->sort_order,
                    'created_by' => $actor->id,
                ]);
            }

            $eventData = [
                'kode' => $dossier->kode,
                'nama' => $dossier->nama,
                'tahun' => $dossier->tahun,
                'status' => $dossier->status,
                'responsible_user_id' => $dossier->responsible_user_id,
                'creation_mode' => $sourceTemplate ? 'template' : 'manual',
            ];

            if ($sourceTemplate) {
                $eventData['source_template_id'] = $sourceTemplate->id;
                $eventData['source_template_kode'] = $sourceTemplate->kode;
                $eventData['source_template_nama'] = $sourceTemplate->nama;
                $eventData['source_template_lock_version'] = (int) $sourceTemplate->lock_version;
                $eventData['snapshot_entries_count'] = $templateItems->count();
            }

            $this->events->log(
                action: 'dossier_created',
                subjectType: ArchiveDossier::class,
                subjectId: $dossier->id,
                unitId: $unit->id,
                oldData: null,
                newData: $eventData,
                actor: $actor
            );

            return $dossier;
        });
    }

    /**
     * Perbarui informasi Berkas Kegiatan (ditolak jika sudah ditutup atau lock_version usang).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ArchiveUnit $unit, ArchiveDossier $dossier, array $data, User $actor): ArchiveDossier
    {
        $responsibleUserId = array_key_exists('responsible_user_id', $data)
            ? $this->resolveEligibleResponsibleUserId($unit, $data['responsible_user_id'], $actor)
            : $dossier->responsible_user_id;

        return DB::transaction(function () use ($unit, $dossier, $data, $responsibleUserId, $actor): ArchiveDossier {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup dan tidak dapat diubah.');
            }

            $this->assertLockVersion($locked, $data['lock_version'] ?? null);

            $old = [
                'nama' => $locked->nama,
                'tahun' => $locked->tahun,
                'keterangan' => $locked->keterangan,
                'responsible_user_id' => $locked->responsible_user_id,
                'status' => $locked->status,
            ];

            $nextStatus = isset($data['status']) && in_array($data['status'], ArchiveDossier::EDITABLE_STATUSES, true)
                ? (string) $data['status']
                : $locked->status;

            $locked->update([
                'nama' => trim((string) $data['nama']),
                'tahun' => (int) $data['tahun'],
                'keterangan' => isset($data['keterangan']) && trim((string) $data['keterangan']) !== ''
                    ? trim((string) $data['keterangan'])
                    : null,
                'responsible_user_id' => $responsibleUserId,
                'status' => $nextStatus,
                'lock_version' => (int) $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'dossier_updated',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: $old,
                newData: [
                    'nama' => $locked->nama,
                    'tahun' => $locked->tahun,
                    'keterangan' => $locked->keterangan,
                    'responsible_user_id' => $locked->responsible_user_id,
                    'status' => $locked->status,
                ],
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    /**
     * Tambahkan persyaratan dokumen baru (wajib/opsional), opsional langsung menautkan dokumen.
     *
     * @param  array<string, mixed>  $data
     */
    public function addEntry(ArchiveUnit $unit, ArchiveDossier $dossier, array $data, User $actor): ArchiveDossierEntry
    {
        return DB::transaction(function () use ($unit, $dossier, $data, $actor): ArchiveDossierEntry {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup sehingga persyaratan baru tidak dapat ditambahkan.');
            }

            $this->assertLockVersion($locked, $data['lock_version'] ?? null);

            $itemId = ! empty($data['archive_item_id']) ? (int) $data['archive_item_id'] : null;
            $linkedItem = null;

            if ($itemId !== null) {
                $linkedItem = $this->validateAndLockItemForLinking($unit, $locked, $itemId, $actor);
            }

            $nextSort = isset($data['sort_order']) && is_numeric($data['sort_order'])
                ? (int) $data['sort_order']
                : ((int) ArchiveDossierEntry::where('dossier_id', $locked->id)->max('sort_order') + 1);

            try {
                $entry = ArchiveDossierEntry::create([
                    'dossier_id' => $locked->id,
                    'archive_item_id' => $linkedItem?->id,
                    'expected_label' => trim((string) $data['expected_label']),
                    'required' => (bool) ($data['required'] ?? true),
                    'sort_order' => max(0, $nextSort),
                    'created_by' => $actor->id,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                throw new ConflictHttpException('Dokumen tersebut sudah tertaut pada berkas kegiatan ini.', $e);
            }

            $locked->increment('lock_version');

            $this->events->log(
                action: 'dossier_entry_added',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: null,
                newData: array_filter([
                    'entry_id' => $entry->id,
                    'expected_label' => $entry->expected_label,
                    'required' => $entry->required,
                    'sort_order' => $entry->sort_order,
                    'archive_item_id' => $linkedItem?->id,
                ], static fn (mixed $v): bool => $v !== null),
                actor: $actor
            );

            return $entry;
        });
    }

    /**
     * Perbarui label/sifat wajib-opsional persyaratan dokumen.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateEntry(ArchiveUnit $unit, ArchiveDossier $dossier, ArchiveDossierEntry $entry, array $data, User $actor): ArchiveDossierEntry
    {
        return DB::transaction(function () use ($unit, $dossier, $entry, $data, $actor): ArchiveDossierEntry {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup sehingga persyaratan tidak dapat diubah.');
            }

            $this->assertLockVersion($locked, $data['lock_version'] ?? null);

            $lockedEntry = $this->lockEntryForDossier($locked, $entry);
            $this->assertCanMutateLinkedEntry($lockedEntry, $actor);

            $old = [
                'entry_id' => $lockedEntry->id,
                'expected_label' => $lockedEntry->expected_label,
                'required' => (bool) $lockedEntry->required,
                'sort_order' => (int) $lockedEntry->sort_order,
            ];

            $lockedEntry->update([
                'expected_label' => trim((string) $data['expected_label']),
                'required' => (bool) $data['required'],
                'sort_order' => isset($data['sort_order']) ? max(0, (int) $data['sort_order']) : $lockedEntry->sort_order,
            ]);

            $locked->increment('lock_version');

            $this->events->log(
                action: 'dossier_entry_updated',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: $old,
                newData: [
                    'entry_id' => $lockedEntry->id,
                    'expected_label' => $lockedEntry->expected_label,
                    'required' => (bool) $lockedEntry->required,
                    'sort_order' => (int) $lockedEntry->sort_order,
                ],
                actor: $actor
            );

            return $lockedEntry->fresh();
        });
    }

    /**
     * Tautkan dokumen archive_items yang sudah terdaftar ke sebuah persyaratan berkas.
     * Menolak penimpaan slot yang sudah terisi (409), lintas unit (403), tanpa grant view_metadata (403),
     * lock_version usang (409), atau duplikat dalam berkas yang sama (409).
     */
    public function linkItem(ArchiveUnit $unit, ArchiveDossier $dossier, ArchiveDossierEntry $entry, int $archiveItemId, User $actor, int $expectedLockVersion): ArchiveDossierEntry
    {
        return DB::transaction(function () use ($unit, $dossier, $entry, $archiveItemId, $actor, $expectedLockVersion): ArchiveDossierEntry {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup sehingga dokumen tidak dapat ditautkan.');
            }

            $this->assertLockVersion($locked, $expectedLockVersion);

            $lockedEntry = $this->lockEntryForDossier($locked, $entry);
            $this->assertCanMutateLinkedEntry($lockedEntry, $actor);

            // Tolak penimpaan slot yang sudah terisi; penggantian wajib melalui alur lepas -> tautkan eksplisit
            if ($lockedEntry->archive_item_id !== null) {
                throw new ConflictHttpException('Persyaratan ini sudah memiliki dokumen tertaut. Lepas tautan terlebih dahulu sebelum menautkan dokumen lain.');
            }

            $item = $this->validateAndLockItemForLinking($unit, $locked, $archiveItemId, $actor, $lockedEntry->id);

            try {
                $lockedEntry->update([
                    'archive_item_id' => $item->id,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                throw new ConflictHttpException('Dokumen tersebut sudah tertaut pada persyaratan lain dalam berkas kegiatan ini.', $e);
            }

            $locked->increment('lock_version');

            $this->events->log(
                action: 'dossier_item_linked',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'entry_id' => $lockedEntry->id,
                    'expected_label' => $lockedEntry->expected_label,
                    'archive_item_id' => $item->id,
                ],
                actor: $actor
            );

            return $lockedEntry->fresh(['archiveItem' => static function ($q): void {
                $q->select(['id', 'unit_id', 'archive_type_id', 'access_level', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'tahun_dokumen', 'medium', 'lifecycle']);
            }, 'archiveItem.archiveType:id,kode,nama']);
        });
    }

    /**
     * Lepas tautan dokumen dari persyaratan tanpa menghapus persyaratan maupun dokumen sumber.
     */
    public function unlinkItem(ArchiveUnit $unit, ArchiveDossier $dossier, ArchiveDossierEntry $entry, User $actor, int $expectedLockVersion): ArchiveDossierEntry
    {
        return DB::transaction(function () use ($unit, $dossier, $entry, $actor, $expectedLockVersion): ArchiveDossierEntry {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup sehingga tautan dokumen tidak dapat dilepas.');
            }

            $this->assertLockVersion($locked, $expectedLockVersion);

            $lockedEntry = $this->lockEntryForDossier($locked, $entry);
            $this->assertCanMutateLinkedEntry($lockedEntry, $actor);

            if ($lockedEntry->archive_item_id === null) {
                throw new ConflictHttpException('Persyaratan ini belum memiliki dokumen tertaut.');
            }

            $previousItemId = (int) $lockedEntry->archive_item_id;

            $lockedEntry->update([
                'archive_item_id' => null,
            ]);

            $locked->increment('lock_version');

            $this->events->log(
                action: 'dossier_item_unlinked',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: [
                    'entry_id' => $lockedEntry->id,
                    'expected_label' => $lockedEntry->expected_label,
                    'archive_item_id' => $previousItemId,
                ],
                newData: [
                    'entry_id' => $lockedEntry->id,
                    'expected_label' => $lockedEntry->expected_label,
                    'archive_item_id' => null,
                ],
                actor: $actor
            );

            return $lockedEntry->fresh();
        });
    }

    /**
     * Hapus slot persyaratan yang belum tertaut dokumen (opsional).
     * Bila masih tertaut dokumen, tetap melepas tautan saja agar persyaratan tidak hilang tak sengaja.
     */
    public function removeEmptyEntry(ArchiveUnit $unit, ArchiveDossier $dossier, ArchiveDossierEntry $entry, User $actor, int $expectedLockVersion): void
    {
        DB::transaction(function () use ($unit, $dossier, $entry, $actor, $expectedLockVersion): void {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan sudah ditutup sehingga persyaratan tidak dapat dihapus.');
            }

            $this->assertLockVersion($locked, $expectedLockVersion);

            $lockedEntry = $this->lockEntryForDossier($locked, $entry);
            $this->assertCanMutateLinkedEntry($lockedEntry, $actor);

            if ($lockedEntry->archive_item_id !== null) {
                throw new ConflictHttpException('Lepas tautan dokumen terlebih dahulu sebelum menghapus persyaratan.');
            }

            $snapshot = [
                'entry_id' => $lockedEntry->id,
                'expected_label' => $lockedEntry->expected_label,
                'required' => (bool) $lockedEntry->required,
            ];

            $lockedEntry->delete();
            $locked->increment('lock_version');

            $this->events->log(
                action: 'dossier_entry_removed',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: $snapshot,
                newData: null,
                actor: $actor
            );
        });
    }

    /**
     * Tutup dan kunci Berkas Kegiatan.
     *
     * Menolak penutupan jika sudah ditutup (409), lock_version usang (409), atau jika terdapat
     * dokumen tertaut di dalam berkas yang tidak berada dalam kewenangan metadata (viewMetadata) aktor (403).
     */
    public function close(ArchiveUnit $unit, ArchiveDossier $dossier, User $actor, int $expectedLockVersion): ArchiveDossier
    {
        return DB::transaction(function () use ($unit, $dossier, $actor, $expectedLockVersion): ArchiveDossier {
            $locked = $this->lockDossierForUnit($unit, $dossier);

            if ($locked->isClosed()) {
                throw new ConflictHttpException('Berkas kegiatan ini sudah ditutup sebelumnya.');
            }

            $this->assertLockVersion($locked, $expectedLockVersion);

            // Kunci seluruh entri berkas agar tidak ada perubahan bersamaan saat penutupan
            $entries = ArchiveDossierEntry::query()
                ->where('dossier_id', $locked->id)
                ->lockForUpdate()
                ->with('archiveItem')
                ->get();

            // Wajib memiliki kewenangan atas seluruh cakupan dokumen tertaut sebelum menutup berkas
            foreach ($entries as $entry) {
                if ($entry->archive_item_id !== null && $entry->archiveItem !== null) {
                    if (! Gate::forUser($actor)->allows('viewMetadata', $entry->archiveItem)) {
                        throw new AccessDeniedHttpException(
                            'Anda tidak memiliki kewenangan atas seluruh cakupan dokumen dalam berkas kegiatan ini sehingga tidak dapat menutup berkas.'
                        );
                    }
                }
            }

            $oldStatus = $locked->status;
            $closedAtUtc = now()->utc();

            $locked->update([
                'status' => ArchiveDossier::STATUS_DITUTUP,
                'closed_by' => $actor->id,
                'closed_at' => $closedAtUtc,
                'lock_version' => (int) $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'dossier_closed',
                subjectType: ArchiveDossier::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['status' => $oldStatus],
                newData: [
                    'status' => ArchiveDossier::STATUS_DITUTUP,
                    'closed_by' => $actor->id,
                    'closed_at' => $closedAtUtc->toIso8601String(),
                ],
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    private function assertLockVersion(ArchiveDossier $locked, mixed $expectedVersion): void
    {
        $isValidInt = is_int($expectedVersion) && $expectedVersion >= 1;
        $isValidStr = is_string($expectedVersion) && preg_match('/^[1-9][0-9]*$/', $expectedVersion) === 1;

        if (! $isValidInt && ! $isValidStr) {
            throw ValidationException::withMessages([
                'lock_version' => ['Versi data berkas kegiatan wajib berupa bilangan bulat positif.'],
            ]);
        }

        if ((int) $expectedVersion !== (int) $locked->lock_version) {
            throw new ConflictHttpException('Data berkas kegiatan telah diubah oleh petugas lain. Muat ulang halaman sebelum melanjutkan.');
        }
    }

    private function lockDossierForUnit(ArchiveUnit $unit, ArchiveDossier $dossier): ArchiveDossier
    {
        $locked = ArchiveDossier::query()
            ->whereKey($dossier->id)
            ->lockForUpdate()
            ->first();

        if (! $locked || (int) $locked->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        return $locked;
    }

    private function lockEntryForDossier(ArchiveDossier $dossier, ArchiveDossierEntry $entry): ArchiveDossierEntry
    {
        $lockedEntry = ArchiveDossierEntry::query()
            ->whereKey($entry->id)
            ->where('dossier_id', $dossier->id)
            ->lockForUpdate()
            ->first();

        if (! $lockedEntry) {
            throw new NotFoundHttpException('Persyaratan dokumen tidak ditemukan pada berkas kegiatan ini.');
        }

        return $lockedEntry;
    }

    /**
     * Cegah pengguna tanpa izin viewMetadata mengubah atau melepas tautan dokumen sensitif yang tersembunyi.
     */
    private function assertCanMutateLinkedEntry(ArchiveDossierEntry $entry, User $actor): void
    {
        if ($entry->archive_item_id === null) {
            return;
        }

        $linkedItem = ArchiveItem::find($entry->archive_item_id);
        if ($linkedItem && ! Gate::forUser($actor)->allows('viewMetadata', $linkedItem)) {
            throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }
    }

    private function validateAndLockItemForLinking(
        ArchiveUnit $unit,
        ArchiveDossier $dossier,
        int $archiveItemId,
        User $actor,
        ?int $ignoreEntryId = null
    ): ArchiveItem {
        $item = ArchiveItem::query()
            ->whereKey($archiveItemId)
            ->lockForUpdate()
            ->first();

        if (! $item) {
            throw ValidationException::withMessages([
                'archive_item_id' => ['Dokumen arsip tidak ditemukan.'],
            ]);
        }

        if ((int) $item->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Dokumen berada di luar unit pengelola aktif Anda dan tidak dapat ditautkan.');
        }

        if (! Gate::forUser($actor)->allows('viewMetadata', $item)) {
            throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $duplicateQuery = ArchiveDossierEntry::query()
            ->where('dossier_id', $dossier->id)
            ->where('archive_item_id', $item->id)
            ->lockForUpdate();

        if ($ignoreEntryId !== null) {
            $duplicateQuery->where('id', '!=', $ignoreEntryId);
        }

        if ($duplicateQuery->exists()) {
            throw new ConflictHttpException('Dokumen tersebut sudah tertaut pada berkas kegiatan ini.');
        }

        return $item;
    }

    private function resolveEligibleResponsibleUserId(ArchiveUnit $unit, mixed $rawUserId, User $actor): ?int
    {
        if ($rawUserId === null || $rawUserId === '') {
            return $actor->id;
        }

        $userId = (int) $rawUserId;
        if ($userId <= 0) {
            return null;
        }

        $eligible = User::query()
            ->whereKey($userId)
            ->where(static function ($q) use ($unit): void {
                $q->where('role', UserRole::SUPERADMIN->value)
                    ->orWhereHas('archiveUnitMemberships', static function ($m) use ($unit): void {
                        $m->where('unit_id', $unit->id)->active();
                    });
            })
            ->exists();

        if (! $eligible) {
            throw ValidationException::withMessages([
                'responsible_user_id' => ['Penanggung jawab harus merupakan petugas aktif pada unit pengelola ini.'],
            ]);
        }

        return $userId;
    }

    private function generateUniqueCode(ArchiveUnit $unit, int $tahun): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = strtoupper(substr((string) Str::ulid(), -6));
            $candidate = sprintf('BK-%d-%s', $tahun, $suffix);

            $exists = ArchiveDossier::query()
                ->where('unit_id', $unit->id)
                ->where('kode', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }
        }

        return sprintf('BK-%d-%s', $tahun, strtoupper(substr((string) Str::ulid(), -10)));
    }
}
