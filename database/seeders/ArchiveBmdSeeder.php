<?php

namespace Database\Seeders;

use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveDossierTemplateService;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use RuntimeException;

/** Pemasangan terpisah dari DatabaseSeeder. Lihat docs/elabel/seeder-bmd.md. */
final class ArchiveBmdSeeder extends Seeder
{
    private const UNIT_ID = 1;

    private const UNIT_CODE = 'BPKAD-BIDANG-ASET';

    public function run(): void
    {
        $actorId = filter_var(getenv('ARSIP_BMD_ACTOR_ID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $actorId) {
            throw new RuntimeException('Tentukan ARSIP_BMD_ACTOR_ID dengan ID petugas yang berwenang.');
        }

        $apply = getenv('ARSIP_BMD_APPLY') === '1';
        $rows = $this->install($actorId, $apply);

        $this->command?->info($apply ? 'Pemasangan selesai.' : 'Pratinjau tanpa penulisan data.');
        $this->command?->line('Unit '.self::UNIT_ID.' · '.self::UNIT_CODE.' · ID petugas '.$actorId);
        $this->command?->table(['Kode', 'Nama', 'Hasil'], $rows);
        $count = count(array_filter($rows, static fn (array $row) => $row[2] === 'Tambah'));
        $this->command?->line("Tambah {$count}, lewati ".(count($rows) - $count).'.');
    }

    /** @return list<array{string, string, string}> */
    public function install(int $actorId, bool $apply = false): array
    {
        return DB::transaction(function () use ($actorId, $apply): array {
            $query = ArchiveUnit::whereKey(self::UNIT_ID)->where('kode', self::UNIT_CODE);
            // Dua pemasangan bersamaan harus membaca daftar setelah pemasangan sebelumnya selesai.
            $unit = ($apply ? $query->lockForUpdate() : $query)->first();
            if (! $unit || ! app(ArchiveUnitContext::class)->isUnitOperational($unit)
                || ! app(ArchiveFeatureFlag::class)->isDossierTemplateUnitEnabled($unit->id)
                || ! app(ArchiveSchemaReadiness::class)->isDossierTemplateReady()) {
                throw new RuntimeException('Unit 1 Bidang Aset atau fitur templat belum siap. Tidak ada data ditambahkan.');
            }

            $actor = User::findOrFail($actorId);
            $gate = Gate::forUser($actor);
            $gate->authorize('create', ArchiveType::class);
            $gate->authorize('create', [ArchiveDossierTemplate::class, $unit]);

            $types = ArchiveBmdCatalog::types();
            $templates = ArchiveBmdCatalog::templates();
            $typeService = app(ArchiveTypeVersionService::class);
            $templateService = app(ArchiveDossierTemplateService::class);

            // Kode jenis unik global. Jangan mengambil nama atau konfigurasi unit lain.
            $occupied = ArchiveType::whereIn(DB::raw('UPPER(kode)'), array_column($types, 'kode'))
                ->pluck('kode')->map(fn ($code) => strtoupper($code))->flip();
            $rows = [];
            foreach ([ArchiveType::class => $types, ArchiveDossierTemplate::class => $templates] as $model => $entries) {
                $existing = $model::where('unit_id', $unit->id)->get(['kode', 'nama']);
                $codes = $existing->map(fn ($record) => strtoupper(trim($record->kode)))->flip();
                $names = $existing->map(fn ($record) => Str::lower(Str::squish($record->nama)))->flip();

                foreach ($entries as $data) {
                    $code = $data['kode'];
                    $name = $data['nama'];
                    $isType = $model === ArchiveType::class;
                    $reason = match (true) {
                        $codes->has($code) => 'Lewati (kode sudah ada)',
                        $names->has(Str::lower(Str::squish($name))) => 'Lewati (nama sudah ada)',
                        $isType && $codes->has(Str::after($code, 'BMD-')) => 'Lewati (kode lokal sudah ada)',
                        $isType && $occupied->has($code) => 'Lewati (kode global terpakai)',
                        default => 'Tambah',
                    };
                    $rows[] = [$code, $name, $reason];
                    if (! $apply || $reason !== 'Tambah') {
                        continue;
                    }

                    if ($isType) {
                        $typeService->createType($unit, $data, $actor);
                    } else {
                        $templateService->create($unit, $data, $actor, initialCode: $code);
                    }
                }
            }

            return $rows;
        });
    }
}
