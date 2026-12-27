<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplateItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Layanan transaksional & kueri Templat Berkas Kegiatan (Paket A6.2).
 *
 * Seluruh templat dimiliki oleh masing-masing unit pengelola arsip dan hanya
 * menyimpan struktur persyaratan (nama persyaratan, wajib/opsional, urutan).
 * Perubahan maupun penonaktifan templat tidak pernah mengubah berkas kegiatan
 * yang sudah dibuat karena pembuatan berkas memakai mekanisme snapshot.
 */
class ArchiveDossierTemplateService
{
    public function __construct(
        private ArchiveEventLogger $events
    ) {}

    /**
     * Daftar paginasi templat untuk unit aktif dengan pencarian dan filter status.
     *
     * @param  array{q?: string|null, status?: string|null}  $filters
     */
    public function paginateForUnit(ArchiveUnit $unit, array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = ArchiveDossierTemplate::query()
            ->where('unit_id', $unit->id)
            ->with([
                'items',
                'creator:id,name',
                'updater:id,name',
                'deactivator:id,name',
            ]);

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('kode', 'LIKE', "%{$keyword}%")
                    ->orWhere('nama', 'LIKE', "%{$keyword}%")
                    ->orWhere('deskripsi', 'LIKE', "%{$keyword}%");
            });
        }

        $status = (string) ($filters['status'] ?? 'active');
        if ($status === 'active') {
            $query->where('active', true);
        } elseif ($status === 'inactive') {
            $query->where('active', false);
        }

        return $query
            ->orderByDesc('active')
            ->orderBy('nama')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Ambil seluruh templat aktif pada unit beserta daftar persyaratan terurut
     * dalam satu snapshot pembacaan konsisten agar lock_version dan daftar items
     * selalu berasal dari revisi yang sama.
     *
     * @return Collection<int, ArchiveDossierTemplate>
     */
    public function activeTemplatesForUnit(ArchiveUnit $unit): Collection
    {
        return DB::transaction(static function () use ($unit): Collection {
            return ArchiveDossierTemplate::query()
                ->where('unit_id', $unit->id)
                ->where('active', true)
                ->with('items')
                ->orderBy('nama')
                ->orderBy('id')
                ->get();
        });
    }

    /**
     * Ambil satu templat beserta daftar persyaratan dalam satu snapshot pembacaan konsisten.
     */
    public function loadConsistent(ArchiveDossierTemplate $template): ArchiveDossierTemplate
    {
        return DB::transaction(static function () use ($template): ArchiveDossierTemplate {
            return ArchiveDossierTemplate::query()
                ->whereKey($template->id)
                ->with('items')
                ->firstOrFail();
        });
    }

    /**
     * Kode tetap hanya untuk pemasangan data awal. Formulir web tetap memakai kode otomatis.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(ArchiveUnit $unit, array $data, User $actor, ?string $initialCode = null): ArchiveDossierTemplate
    {
        $normalizedItems = $this->normalizeItems($data['items'] ?? []);

        return DB::transaction(function () use ($unit, $data, $normalizedItems, $actor, $initialCode): ArchiveDossierTemplate {
            $kode = $initialCode ?? $this->generateUniqueCode($unit);

            $template = ArchiveDossierTemplate::create([
                'unit_id' => $unit->id,
                'kode' => $kode,
                'nama' => trim((string) $data['nama']),
                'deskripsi' => isset($data['deskripsi']) && trim((string) $data['deskripsi']) !== ''
                    ? trim((string) $data['deskripsi'])
                    : null,
                'active' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
                'lock_version' => 1,
            ]);

            foreach ($normalizedItems as $item) {
                ArchiveDossierTemplateItem::create([
                    'template_id' => $template->id,
                    'expected_label' => $item['expected_label'],
                    'required' => $item['required'],
                    'sort_order' => $item['sort_order'],
                ]);
            }

            $this->events->log(
                action: 'dossier_template_created',
                subjectType: ArchiveDossierTemplate::class,
                subjectId: $template->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'kode' => $template->kode,
                    'nama' => $template->nama,
                    'items_count' => count($normalizedItems),
                    'required_count' => count(array_filter($normalizedItems, static fn (array $it): bool => $it['required'])),
                ],
                actor: $actor
            );

            return $template->fresh(['items', 'creator:id,name', 'updater:id,name']);
        });
    }

    /**
     * Perbarui templat aktif (ditolak jika nonaktif atau lock_version usang).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(ArchiveUnit $unit, ArchiveDossierTemplate $template, array $data, User $actor): ArchiveDossierTemplate
    {
        $normalizedItems = $this->normalizeItems($data['items'] ?? []);

        return DB::transaction(function () use ($unit, $template, $data, $normalizedItems, $actor): ArchiveDossierTemplate {
            $locked = $this->lockTemplateForUnit($unit, $template);

            if (! $locked->isActive()) {
                throw new ConflictHttpException('Templat yang sudah dinonaktifkan tidak dapat diubah.');
            }

            $this->assertLockVersion($locked, $data['lock_version'] ?? null);

            $old = [
                'nama' => $locked->nama,
                'deskripsi' => $locked->deskripsi,
                'items_count' => $locked->items()->count(),
            ];

            $locked->update([
                'nama' => trim((string) $data['nama']),
                'deskripsi' => isset($data['deskripsi']) && trim((string) $data['deskripsi']) !== ''
                    ? trim((string) $data['deskripsi'])
                    : null,
                'updated_by' => $actor->id,
                'lock_version' => (int) $locked->lock_version + 1,
            ]);

            $locked->items()->delete();
            foreach ($normalizedItems as $item) {
                ArchiveDossierTemplateItem::create([
                    'template_id' => $locked->id,
                    'expected_label' => $item['expected_label'],
                    'required' => $item['required'],
                    'sort_order' => $item['sort_order'],
                ]);
            }

            $this->events->log(
                action: 'dossier_template_updated',
                subjectType: ArchiveDossierTemplate::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: $old,
                newData: [
                    'nama' => $locked->nama,
                    'deskripsi' => $locked->deskripsi,
                    'items_count' => count($normalizedItems),
                    'required_count' => count(array_filter($normalizedItems, static fn (array $it): bool => $it['required'])),
                ],
                actor: $actor
            );

            return $locked->fresh(['items', 'creator:id,name', 'updater:id,name']);
        });
    }

    /**
     * Nonaktifkan templat (tidak memengaruhi berkas kegiatan yang sudah dibuat).
     */
    public function deactivate(ArchiveUnit $unit, ArchiveDossierTemplate $template, User $actor, mixed $expectedLockVersion): ArchiveDossierTemplate
    {
        return DB::transaction(function () use ($unit, $template, $actor, $expectedLockVersion): ArchiveDossierTemplate {
            $locked = $this->lockTemplateForUnit($unit, $template);

            if (! $locked->isActive()) {
                throw new ConflictHttpException('Templat ini sudah dinonaktifkan sebelumnya.');
            }

            $this->assertLockVersion($locked, $expectedLockVersion);

            $deactivatedAt = now()->utc();
            $locked->update([
                'active' => false,
                'updated_by' => $actor->id,
                'deactivated_by' => $actor->id,
                'deactivated_at' => $deactivatedAt,
                'lock_version' => (int) $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'dossier_template_deactivated',
                subjectType: ArchiveDossierTemplate::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['active' => true],
                newData: [
                    'active' => false,
                    'deactivated_by' => $actor->id,
                    'deactivated_at' => $deactivatedAt->toIso8601String(),
                ],
                actor: $actor
            );

            return $locked->fresh(['items', 'deactivator:id,name']);
        });
    }

    /**
     * Format templat untuk respons JSON dan pratinjau UI.
     *
     * @return array<string, mixed>
     */
    public function formatPayload(ArchiveDossierTemplate $template): array
    {
        $template->loadMissing('items');

        $items = $template->items->values()->map(static fn (ArchiveDossierTemplateItem $it): array => [
            'id' => $it->id,
            'expected_label' => $it->expected_label,
            'required' => (bool) $it->required,
            'sort_order' => (int) $it->sort_order,
        ])->all();

        $requiredCount = count(array_filter($items, static fn (array $it): bool => $it['required']));

        return [
            'id' => $template->id,
            'unit_id' => $template->unit_id,
            'kode' => $template->kode,
            'nama' => $template->nama,
            'deskripsi' => $template->deskripsi,
            'active' => (bool) $template->active,
            'status_label' => $template->statusLabel(),
            'lock_version' => (int) $template->lock_version,
            'items_count' => count($items),
            'required_count' => $requiredCount,
            'optional_count' => count($items) - $requiredCount,
            'items' => $items,
            'created_at' => $template->created_at?->utc()->toIso8601String(),
            'deactivated_at' => $template->deactivated_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Normalisasi dan urutkan daftar persyaratan templat.
     *
     * @param  array<int, mixed>  $rawItems
     * @return array<int, array{expected_label: string, required: bool, sort_order: int}>
     */
    private function normalizeItems(array $rawItems): array
    {
        $normalized = [];

        foreach (array_values($rawItems) as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['expected_label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $rawRequired = $row['required'] ?? true;
            $required = filter_var($rawRequired, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($required === null) {
                $required = (bool) $rawRequired;
            }

            $sortOrder = isset($row['sort_order']) && is_numeric($row['sort_order'])
                ? max(0, min(9999, (int) $row['sort_order']))
                : ($idx + 1);

            $normalized[] = [
                'expected_label' => $label,
                'required' => $required,
                'sort_order' => $sortOrder,
                '_seq' => $idx,
            ];
        }

        if (empty($normalized)) {
            throw ValidationException::withMessages([
                'items' => ['Templat wajib memiliki minimal satu persyaratan dokumen.'],
            ]);
        }

        usort($normalized, static function (array $a, array $b): int {
            return $a['sort_order'] <=> $b['sort_order'] ?: $a['_seq'] <=> $b['_seq'];
        });

        return array_map(static fn (array $row): array => [
            'expected_label' => $row['expected_label'],
            'required' => $row['required'],
            'sort_order' => $row['sort_order'],
        ], $normalized);
    }

    private function lockTemplateForUnit(ArchiveUnit $unit, ArchiveDossierTemplate $template): ArchiveDossierTemplate
    {
        $locked = ArchiveDossierTemplate::query()
            ->whereKey($template->id)
            ->lockForUpdate()
            ->first();

        if (! $locked || (int) $locked->unit_id !== (int) $unit->id) {
            throw new AccessDeniedHttpException('Templat berada di luar unit pengelola aktif Anda.');
        }

        return $locked;
    }

    private function assertLockVersion(ArchiveDossierTemplate $locked, mixed $expectedVersion): void
    {
        $isValidInt = is_int($expectedVersion) && $expectedVersion >= 1;
        $isValidStr = is_string($expectedVersion) && preg_match('/^[1-9][0-9]*$/', $expectedVersion) === 1;

        if (! $isValidInt && ! $isValidStr) {
            throw ValidationException::withMessages([
                'lock_version' => ['Versi data templat wajib berupa bilangan bulat positif.'],
            ]);
        }

        if ((int) $expectedVersion !== (int) $locked->lock_version) {
            throw new ConflictHttpException('Data templat telah diubah oleh petugas lain. Muat ulang halaman sebelum melanjutkan.');
        }
    }

    private function generateUniqueCode(ArchiveUnit $unit): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = strtoupper(substr((string) Str::ulid(), -6));
            $candidate = sprintf('TMP-%s', $suffix);

            $exists = ArchiveDossierTemplate::query()
                ->where('unit_id', $unit->id)
                ->where('kode', $candidate)
                ->exists();

            if (! $exists) {
                return $candidate;
            }
        }

        return sprintf('TMP-%s', strtoupper(substr((string) Str::ulid(), -10)));
    }
}
