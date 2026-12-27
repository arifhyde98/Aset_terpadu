<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Query Box Fisik & Penyusun Data Label QR Arsip Bidang yang patuh privasi (BACKLOG-01 & BACKLOG-02).
 *
 * - Menghitung dokumen terlihat (visible_items_count) secara eksklusif melalui
 *   ArchiveCatalogQuery::applyVisibilityScope() sesuai hak viewMetadata & grant aktif.
 * - Tidak pernah mengekspos hitungan mentah items_count, persentase isi aktual,
 *   daftar isi dokumen, maupun metadata sensitif pada halaman box, JSON, atau label cetak.
 * - Memeriksa validitas byte UTF-8, karakter kontrol, string "0", dan keunikan global
 *   identitas efektif QR secara per-box agar daftar tetap 200 dan cetak menolak konflik netral.
 */
class ArchiveBoxQuery
{
    public function __construct(
        private ArchiveCatalogQuery $catalogQuery,
        private ArchiveQrCodeService $qrCode
    ) {}

    /**
     * Ambil daftar box milik unit aktif dengan hitungan dokumen yang sah dilihat pengguna
     * serta status kesiapan QR per-box tanpa pernah gagal 500 akibat data lama yang tidak valid.
     *
     * @param  array{q?: string|null}  $filters
     * @return Collection<int, ArchiveBox>
     */
    public function forUnitWithVisibleCount(User $user, ArchiveUnit $unit, array $filters = [], string $orderBy = 'id_desc'): Collection
    {
        $query = ArchiveBox::forUnit($unit->id)
            ->with(['archiveType:id,unit_id,kode,nama,is_active', 'rack:id,room_id,kode,levels,active', 'rack.room:id,unit_id,kode,nama,active'])
            ->withCount([
                'items as visible_items_count' => function (Builder $itemQuery) use ($user, $unit): void {
                    $this->catalogQuery->applyVisibilityScope($itemQuery, $user, $unit);
                },
            ]);

        $keyword = trim((string) ($filters['q'] ?? ''));
        if ($keyword !== '') {
            $query->where(static function (Builder $q) use ($keyword): void {
                $q->where('nomor_box', 'LIKE', "%{$keyword}%")
                    ->orWhere('barcode_code', 'LIKE', "%{$keyword}%")
                    ->orWhere('lokasi_rak', 'LIKE', "%{$keyword}%");
            });
        }

        if ($orderBy === 'nomor_asc') {
            $query->orderBy('nomor_box')->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        $boxes = $query->get();
        $ambiguousCodes = $this->findAmbiguousCodesForBoxes($boxes);

        foreach ($boxes as $box) {
            $status = $this->evaluateBoxQrStatus($box, $ambiguousCodes);
            $box->setAttribute('effective_barcode_code', $status['barcode_code']);
            $box->setAttribute('qr_printable', $status['qr_printable']);
            $box->setAttribute('qr_issue', $status['qr_issue']);
            $box->setAttribute('verified_location', $this->resolveVerifiedLocation($box, (int) $unit->id));
            $box->setAttribute('verified_archive_type', $this->resolveVerifiedArchiveType($box, (int) $unit->id));
        }

        return $boxes;
    }

    /**
     * Muat ulang visible_items_count dengan cakupan visibilitas yang sama seperti daftar
     * untuk satu box (digunakan pada respons PATCH lokasi agar tidak mengembalikan 0 palsu).
     */
    public function loadVisibleCountForBox(ArchiveBox $box, User $user, ArchiveUnit $unit): ArchiveBox
    {
        $box->loadMissing([
            'archiveType:id,unit_id,kode,nama,is_active',
            'rack:id,room_id,kode,levels,active',
            'rack.room:id,unit_id,kode,nama,active',
        ]);

        $visibleCount = $box->items()
            ->where(function (Builder $itemQuery) use ($user, $unit): void {
                $this->catalogQuery->applyVisibilityScope($itemQuery, $user, $unit);
            })
            ->count();

        $box->setAttribute('visible_items_count', $visibleCount);
        $box->setAttribute('verified_location', $this->resolveVerifiedLocation($box, (int) $unit->id));
        $box->setAttribute('verified_archive_type', $this->resolveVerifiedArchiveType($box, (int) $unit->id));

        return $box;
    }

    /**
     * Format data box untuk respons JSON tanpa membocorkan hitungan mentah atau indikator kapasitas tersembunyi.
     *
     * @return array<string, mixed>
     */
    public function formatBoxForJson(ArchiveBox $box): array
    {
        $status = $box->getAttribute('qr_printable') !== null
            ? [
                'barcode_code' => $box->getAttribute('effective_barcode_code'),
                'qr_printable' => (bool) $box->getAttribute('qr_printable'),
                'qr_issue' => $box->getAttribute('qr_issue'),
            ]
            : $this->evaluateBoxQrStatus($box, $this->findAmbiguousCodesForBoxes(collect([$box])));

        $verifiedType = $box->getAttribute('verified_archive_type');
        if (! is_array($verifiedType)) {
            $verifiedType = $this->resolveVerifiedArchiveType($box);
        }

        return [
            'id' => $box->id,
            'unit_id' => $box->unit_id,
            'nomor_box' => $box->nomor_box,
            'barcode_code' => $status['barcode_code'],
            'qr_printable' => $status['qr_printable'],
            'qr_issue' => $status['qr_issue'],
            'tahun' => $box->tahun,
            'active' => (bool) $box->active,
            'visible_items_count' => (int) ($box->getAttribute('visible_items_count') ?? 0),
            'archive_type' => $verifiedType['valid'] ? [
                'id' => $verifiedType['id'],
                'kode' => $verifiedType['kode'],
                'nama' => $verifiedType['nama'],
            ] : [
                'id' => null,
                'kode' => null,
                'nama' => $verifiedType['nama'],
            ],
            'location' => $this->formatLocation($box),
        ];
    }

    /**
     * Susun data label QR cetak untuk satu atau beberapa box milik unit aktif.
     * Memvalidasi kepemilikan unit, policy printLabel, keabsahan byte/karakter QR,
     * serta keunikan global identitas efektif QR (menolak konflik secara netral).
     * Label TIDAK memuat jumlah dokumen, daftar isi, maupun data sensitif apa pun.
     *
     * @param  array<int, int>  $boxIds
     * @return Collection<int, array<string, mixed>>
     */
    public function resolvePrintableLabels(User $user, ArchiveUnit $unit, array $boxIds): Collection
    {
        $uniqueIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $boxIds),
            static fn (int $id): bool => $id > 0
        )));

        if (empty($uniqueIds)) {
            throw new NotFoundHttpException('Pilih minimal satu box untuk mencetak label.');
        }

        $boxes = ArchiveBox::query()
            ->whereIn('id', $uniqueIds)
            ->with(['unit.opd:id,nama,singkatan', 'archiveType:id,unit_id,kode,nama,is_active', 'rack:id,room_id,kode,levels,active', 'rack.room:id,unit_id,kode,nama,active'])
            ->get()
            ->keyBy('id');

        $selectedModels = collect();
        foreach ($uniqueIds as $id) {
            /** @var ArchiveBox|null $box */
            $box = $boxes->get($id);
            if (! $box) {
                throw new NotFoundHttpException('Box arsip tidak ditemukan.');
            }

            if ((int) $box->unit_id !== (int) $unit->id) {
                throw new AccessDeniedHttpException('Box berada di luar unit pengelola aktif Anda.');
            }

            if (! Gate::forUser($user)->allows('printLabel', $box)) {
                throw new AccessDeniedHttpException('Anda tidak memiliki izin untuk mencetak label box ini.');
            }

            $selectedModels->push($box);
        }

        // Periksa keunikan global (termasuk pesaing di luar pilihan atau di unit lain, tanpa mengungkap unit lain)
        $ambiguousCodes = $this->findAmbiguousCodesForBoxes($selectedModels);

        $ordered = collect();
        foreach ($selectedModels as $box) {
            $rawEffective = $this->extractEffectiveIdentity($box);
            $validationError = $this->qrCode->validatePayloadError($rawEffective);
            if ($validationError !== null) {
                throw ValidationException::withMessages([
                    'box_ids' => ["Label untuk box {$box->nomor_box} tidak dapat dicetak: {$validationError}"],
                ]);
            }

            $barcodeCode = trim((string) $rawEffective);
            if (isset($ambiguousCodes[$barcodeCode])) {
                throw new ConflictHttpException(
                    "Kode identifikasi QR untuk box {$box->nomor_box} tidak unik sehingga label tidak dapat dicetak. Sesuaikan kode box terlebih dahulu."
                );
            }

            $loc = $this->formatLocation($box);
            $verifiedType = $this->resolveVerifiedArchiveType($box, (int) $unit->id);

            $ordered->push([
                'box_id' => $box->id,
                'opd_name' => $box->unit?->opd?->nama ?? $unit->opd?->nama ?? 'Badan Pengelolaan Keuangan dan Aset Daerah',
                'unit_kode' => $unit->kode,
                'unit_nama' => $unit->nama,
                'nomor_box' => $box->nomor_box,
                'barcode_code' => $barcodeCode,
                'archive_type_kode' => $verifiedType['valid'] ? ($verifiedType['kode'] ?? '-') : '-',
                'archive_type_nama' => $verifiedType['valid'] ? $verifiedType['nama'] : 'Jenis arsip perlu ditinjau',
                'room_label' => $loc['room_label'],
                'rack_label' => $loc['rack_label'],
                'shelf_label' => $loc['shelf_label'],
                'lokasi_ringkas' => $loc['summary'],
                'tahun' => $box->tahun,
                'qr_svg' => $this->qrCode->toSvg($barcodeCode, 140),
            ]);
        }

        return $ordered;
    }

    /**
     * Ekstrak identitas efektif box (barcode_code bila tidak kosong setelah trim,
     * selain itu fallback nomor_box). String "0" dipertahankan dan TIDAK dianggap kosong.
     */
    public function extractEffectiveIdentity(ArchiveBox $box): ?string
    {
        if ($box->barcode_code !== null) {
            $rawBarcode = (string) $box->barcode_code;
            if (preg_match('/[\x00-\x1F\x7F]/', $rawBarcode) === 1) {
                return $rawBarcode;
            }
            if (trim($rawBarcode) !== '') {
                return trim($rawBarcode);
            }
        }

        if ($box->nomor_box !== null) {
            $rawNomor = (string) $box->nomor_box;
            if (preg_match('/[\x00-\x1F\x7F]/', $rawNomor) === 1) {
                return $rawNomor;
            }
            if (trim($rawNomor) !== '') {
                return trim($rawNomor);
            }
        }

        return null;
    }

    /**
     * Deteksi kode identitas efektif yang dipakai oleh lebih dari 1 box di seluruh tabel
     * archive_boxes (termasuk fallback nomor_box & pesaing yang tidak dipilih / lintas unit).
     *
     * @param  Collection<int, ArchiveBox>  $boxes
     * @return array<string, bool>
     */
    private function findAmbiguousCodesForBoxes(Collection $boxes): array
    {
        $codes = [];
        foreach ($boxes as $box) {
            $raw = $this->extractEffectiveIdentity($box);
            if ($raw !== null && $this->qrCode->validatePayloadError($raw) === null) {
                $codes[trim($raw)] = true;
            }
        }

        if (empty($codes)) {
            return [];
        }

        $targetList = array_keys($codes);

        // Ambil kandidat box secara efisien lalu hitung identitas efektif sebenarnya di PHP
        // agar akurat terhadap spasi tepi, fallback nomor_box, dan string "0" di SQLite maupun MySQL.
        $candidates = ArchiveBox::query()
            ->select(['id', 'barcode_code', 'nomor_box'])
            ->where(static function (Builder $q) use ($targetList): void {
                $q->whereIn('barcode_code', $targetList)
                    ->orWhereIn('nomor_box', $targetList)
                    ->orWhereRaw('TRIM(COALESCE(barcode_code, "")) IN ('.implode(',', array_fill(0, count($targetList), '?')).')', $targetList)
                    ->orWhereRaw('TRIM(COALESCE(nomor_box, "")) IN ('.implode(',', array_fill(0, count($targetList), '?')).')', $targetList);
            })
            ->get();

        $counts = [];
        foreach ($candidates as $cand) {
            $eff = $this->extractEffectiveIdentity($cand);
            if ($eff !== null && isset($codes[$eff])) {
                $counts[$eff] = ($counts[$eff] ?? 0) + 1;
            }
        }

        $ambiguous = [];
        foreach ($counts as $code => $cnt) {
            if ($cnt > 1) {
                $ambiguous[$code] = true;
            }
        }

        return $ambiguous;
    }

    /**
     * @param  array<string, bool>  $ambiguousCodes
     * @return array{barcode_code: string|null, qr_printable: bool, qr_issue: string|null}
     */
    private function evaluateBoxQrStatus(ArchiveBox $box, array $ambiguousCodes): array
    {
        $raw = $this->extractEffectiveIdentity($box);
        $err = $this->qrCode->validatePayloadError($raw);
        if ($err !== null) {
            return [
                'barcode_code' => $raw,
                'qr_printable' => false,
                'qr_issue' => $err,
            ];
        }

        $clean = trim((string) $raw);
        if (isset($ambiguousCodes[$clean])) {
            return [
                'barcode_code' => $clean,
                'qr_printable' => false,
                'qr_issue' => 'Kode identifikasi QR tidak unik sehingga label tidak dapat dicetak.',
            ];
        }

        return [
            'barcode_code' => $clean,
            'qr_printable' => true,
            'qr_issue' => null,
        ];
    }

    /**
     * Evaluasi integritas kepemilikan jenis arsip pada box (F01-R1).
     * Tidak pernah mengekspos ID, kode, atau nama jenis arsip milik unit lain.
     *
     * @return array{valid: bool, id: int|null, kode: string|null, nama: string}
     */
    public function resolveVerifiedArchiveType(ArchiveBox $box, ?int $expectedUnitId = null): array
    {
        $unitId = $expectedUnitId ?? (int) $box->unit_id;
        $type = $box->archiveType;

        if ($type !== null && (int) $type->unit_id === $unitId) {
            return [
                'valid' => true,
                'id' => (int) $type->id,
                'kode' => (string) $type->kode,
                'nama' => (string) $type->nama,
            ];
        }

        return [
            'valid' => false,
            'id' => null,
            'kode' => null,
            'nama' => 'Jenis arsip perlu ditinjau',
        ];
    }

    /**
     * Evaluasi integritas relasi lokasi fisik box di sisi server:
     * - Terverifikasi hanya jika rack & room ada, room->unit_id == unit box/aktif,
     *   rack & room keduanya aktif, serta shelf_no terisi dan berada dalam 1..rack->levels.
     * - Tidak pernah menebak T1 untuk shelf_no kosong dan tidak pernah membocorkan
     *   kode/nama ruangan/rak lintas unit maupun teks salinan pada relasi tidak konsisten.
     *
     * @return array{
     *     status: string,
     *     has_verified_rack: bool,
     *     has_inconsistent_location: bool,
     *     room_id: int|null,
     *     room_kode: string|null,
     *     room_nama: string|null,
     *     rack_id: int|null,
     *     rack_kode: string|null,
     *     shelf_no: int|null,
     *     legacy_location: string|null,
     *     room_label: string,
     *     rack_label: string,
     *     shelf_label: string,
     *     summary: string,
     *     short_label: string,
     *     path_label: string,
     *     previous_label: string
     * }
     */
    public function resolveVerifiedLocation(ArchiveBox $box, ?int $expectedUnitId = null): array
    {
        $unitId = $expectedUnitId ?? (int) $box->unit_id;
        $hasRackRef = $box->rack_id !== null;

        if ($hasRackRef) {
            $rack = $box->rack;
            $room = $rack?->room;
            $shelfNo = $box->shelf_no !== null ? (int) $box->shelf_no : null;
            $isConsistent = $rack !== null
                && $room !== null
                && (int) $room->unit_id === $unitId
                && (bool) $rack->active
                && (bool) $room->active
                && $shelfNo !== null
                && $shelfNo >= 1
                && $shelfNo <= (int) $rack->levels;

            if ($isConsistent) {
                $roomKode = (string) $room->kode;
                $roomNama = (string) $room->nama;
                $rackKode = (string) $rack->kode;
                $summary = "{$roomKode} / {$rackKode} / T{$shelfNo}";

                return [
                    'status' => 'verified',
                    'has_verified_rack' => true,
                    'has_inconsistent_location' => false,
                    'room_id' => (int) $room->id,
                    'room_kode' => $roomKode,
                    'room_nama' => $roomNama,
                    'rack_id' => (int) $rack->id,
                    'rack_kode' => $rackKode,
                    'shelf_no' => $shelfNo,
                    'legacy_location' => null,
                    'room_label' => $roomNama !== '' ? "{$roomKode} — {$roomNama}" : $roomKode,
                    'rack_label' => $rackKode,
                    'shelf_label' => "Tingkat {$shelfNo}",
                    'summary' => $summary,
                    'short_label' => $summary,
                    'path_label' => "{$roomKode} → {$rackKode} → Tingkat {$shelfNo} → {$box->nomor_box}",
                    'previous_label' => "{$roomKode} → {$rackKode} → Tingkat {$shelfNo}",
                ];
            }

            // Relasi rusak / lintas unit / rak atau ruangan nonaktif / tingkat di luar batas:
            // tampilkan peringatan netral tanpa mengekspos detail lintas unit atau teks salinan.
            return [
                'status' => 'inconsistent',
                'has_verified_rack' => false,
                'has_inconsistent_location' => true,
                'room_id' => null,
                'room_kode' => null,
                'room_nama' => null,
                'rack_id' => null,
                'rack_kode' => null,
                'shelf_no' => null,
                'legacy_location' => null,
                'room_label' => 'Lokasi perlu diatur ulang',
                'rack_label' => '-',
                'shelf_label' => '-',
                'summary' => 'Lokasi perlu diatur ulang',
                'short_label' => 'Lokasi perlu diatur ulang',
                'path_label' => "Lokasi perlu diatur ulang → {$box->nomor_box}",
                'previous_label' => 'Relasi lokasi tidak konsisten (perlu diatur ulang)',
            ];
        }

        $fallback = trim((string) ($box->lokasi_rak ?? ''));
        if ($fallback !== '') {
            return [
                'status' => 'legacy',
                'has_verified_rack' => false,
                'has_inconsistent_location' => false,
                'room_id' => null,
                'room_kode' => null,
                'room_nama' => null,
                'rack_id' => null,
                'rack_kode' => null,
                'shelf_no' => null,
                'legacy_location' => $fallback,
                'room_label' => $fallback,
                'rack_label' => '-',
                'shelf_label' => '-',
                'summary' => $fallback,
                'short_label' => "Keterangan lama: {$fallback} (belum di rak)",
                'path_label' => "Belum terhubung ke rak (keterangan lama: {$fallback}) → {$box->nomor_box}",
                'previous_label' => "{$fallback} (keterangan lama, belum terhubung ke rak)",
            ];
        }

        return [
            'status' => 'unplaced',
            'has_verified_rack' => false,
            'has_inconsistent_location' => false,
            'room_id' => null,
            'room_kode' => null,
            'room_nama' => null,
            'rack_id' => null,
            'rack_kode' => null,
            'shelf_no' => null,
            'legacy_location' => null,
            'room_label' => 'Belum ditempatkan',
            'rack_label' => '-',
            'shelf_label' => '-',
            'summary' => 'Belum ditempatkan',
            'short_label' => 'Belum ditempatkan',
            'path_label' => "Belum ditempatkan → {$box->nomor_box}",
            'previous_label' => 'Belum ditempatkan',
        ];
    }

    /**
     * @return array{room_label: string, rack_label: string, shelf_label: string, summary: string}
     */
    private function formatLocation(ArchiveBox $box): array
    {
        $resolved = $box->getAttribute('verified_location');
        if (! is_array($resolved)) {
            $resolved = $this->resolveVerifiedLocation($box);
        }

        return [
            'room_label' => $resolved['room_label'],
            'rack_label' => $resolved['rack_label'],
            'shelf_label' => $resolved['shelf_label'],
            'summary' => $resolved['summary'],
        ];
    }
}
