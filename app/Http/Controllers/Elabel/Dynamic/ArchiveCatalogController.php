<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\RegisterArchiveItemRequest;
use App\Http\Requests\Elabel\Dynamic\SyncArchiveItemGrantsRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveItemRequest;
use App\Http\Requests\Elabel\Dynamic\UploadArchiveVersionRequest;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveCatalogQuery;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveRegistrationService;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Controller Registrasi (Menu 01), Katalog Terotorisasi (Menu 04),
 * Belum Digitalisasi (Menu 24), Versi Berkas Privat, dan Hak Per Objek.
 */
class ArchiveCatalogController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveCatalogQuery $catalog,
        private ArchiveRegistrationService $registration,
        private ArchiveFileService $files,
        private ArchiveGrantService $grants,
        private ArchiveEventLogger $events,
        private ArchiveFeatureFlag $features,
        private ArchiveSchemaReadiness $schemaReadiness
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['q', 'type_id', 'tahun', 'medium', 'access_level', 'digital']);

        $items = $this->catalog->filtered($request->user(), $unit, $filters)
            ->with(['archiveType', 'box', 'folder', 'primaryVersions'])
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            $payload = $items->getCollection()->map(function (ArchiveItem $item): array {
                return [
                    'id' => $item->id,
                    'register_no' => $item->register_no,
                    'nomor_dokumen' => $item->nomor_dokumen,
                    'nama_dokumen' => $item->nama_dokumen,
                    'medium' => $item->medium,
                    'access_level' => $item->access_level,
                    'digital_condition' => $this->catalog->digitalCondition($item),
                ];
            })->all();

            return response()->json([
                'unit_id' => $unit->id,
                'total' => $items->total(),
                'data' => $payload,
            ]);
        }

        $types = ArchiveType::forUnit($unit->id)->active()->orderBy('nama')->get();
        $dossierEnabled = $this->features->isDossierUnitEnabled((int) $unit->id)
            && $this->schemaReadiness->isDossierReady();

        // Hitung metadata tampilan & hak edit sekali per halaman secara berkelompok (O(1) kueri)
        // untuk mencegah N+1 pada baris desktop maupun kartu seluler.
        $isMissingView = ($filters['digital'] ?? null) === 'missing';
        $collection = $items->getCollection();
        $sensitiveIds = $isMissingView
            ? $collection->filter(static fn (ArchiveItem $it): bool => $it->isSensitive())->pluck('id')->all()
            : [];

        $grantedEditIds = [];
        if (! empty($sensitiveIds)) {
            $grantedEditIds = ArchiveItemGrant::query()
                ->whereIn('archive_item_id', $sensitiveIds)
                ->where('user_id', $request->user()->id)
                ->where('ability', 'edit')
                ->active()
                ->pluck('archive_item_id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all();
        }

        $itemViewMeta = [];
        foreach ($collection as $it) {
            $quickState = $this->catalog->quickScanState($it);
            $canEdit = $it->isSensitive()
                ? isset($grantedEditIds[(int) $it->id])
                : true;

            $itemViewMeta[$it->id] = [
                'digital_condition' => $this->catalog->digitalCondition($it),
                'lifecycle_meta' => $this->catalog->lifecycleMeta($it),
                'location_label' => $this->catalog->locationLabel($it),
                'quick_scan_state' => $quickState,
                'can_quick_scan' => $isMissingView && $quickState === 'eligible' && $canEdit,
            ];
        }

        return view('elabel.dynamic.catalog.index', [
            'unit' => $unit,
            'items' => $items,
            'types' => $types,
            'filters' => $filters,
            'catalogQuery' => $this->catalog,
            'dossierEnabled' => $dossierEnabled,
            'itemViewMeta' => $itemViewMeta,
        ]);
    }

    /**
     * Pencarian dokumen terotorisasi berpaginasi untuk layanan, pemindahan, dan pemetaan unggah.
     */
    public function search(Request $request): JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();
        $context = (string) $request->query('context', 'service');
        if (! in_array($context, ['service', 'movement', 'upload'], true)) {
            $context = 'service';
        }

        $perPage = max(1, min(25, (int) $request->query('per_page', 20)));
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'tahun' => $request->query('tahun'),
            'box_id' => $request->query('box_id'),
        ];

        $query = $this->catalog->searchForOperation($user, $unit, $context, $filters)
            ->with(['box:id,nomor_box', 'folder:id,kode,nama']);

        if ($context === 'upload') {
            $query->orderByRaw("CASE WHEN file_scan_pdf IS NULL OR file_scan_pdf = '' THEN 0 ELSE 1 END");
        }

        $paginator = $query->orderByDesc('id')->paginate($perPage);

        $data = $paginator->getCollection()->map(static function (ArchiveItem $item): array {
            return [
                'id' => $item->id,
                'register_no' => $item->register_no,
                'nomor_dokumen' => $item->nomor_dokumen,
                'nama_dokumen' => $item->nama_dokumen,
                'tahun_dokumen' => $item->tahun_dokumen,
                'medium' => $item->medium,
                'box_id' => $item->archive_box_id,
                'box_nomor' => $item->box?->nomor_box,
                'folder_id' => $item->folder_id,
                'folder_label' => $item->folder ? "{$item->folder->kode} — {$item->folder->nama}" : null,
                'has_file' => ! empty($item->file_scan_pdf),
            ];
        })->values()->all();

        return response()->json([
            'unit_id' => $unit->id,
            'context' => $context,
            'data' => $data,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['q', 'type_id', 'tahun', 'medium', 'access_level', 'digital']);

        $rows = $this->catalog->filtered($request->user(), $unit, $filters)
            ->with(['archiveType', 'box'])
            ->orderBy('id')
            ->get();

        $this->events->log(
            action: 'catalog_exported',
            subjectType: ArchiveUnit::class,
            subjectId: $unit->id,
            unitId: $unit->id,
            oldData: null,
            newData: ['row_count' => $rows->count(), 'filters' => $filters],
            actor: $request->user()
        );

        $sanitizeFormula = static function (?string $value): string {
            $str = (string) $value;

            return preg_match('/^\s*[=+\-@]/', $str) === 1 ? "'".$str : $str;
        };

        return response()->streamDownload(function () use ($rows, $sanitizeFormula): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Register No', 'Nomor Dokumen', 'Nama Dokumen', 'Jenis', 'Bentuk', 'Tingkat Akses', 'Box']);
            foreach ($rows as $item) {
                fputcsv($out, [
                    $sanitizeFormula($item->register_no),
                    $sanitizeFormula($item->nomor_dokumen),
                    $sanitizeFormula($item->nama_dokumen),
                    $sanitizeFormula($item->archiveType?->nama),
                    $sanitizeFormula($item->medium),
                    $sanitizeFormula($item->access_level),
                    $sanitizeFormula($item->box?->nomor_box),
                ]);
            }
            fclose($out);
        }, "katalog-arsip-{$unit->kode}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)
            ->active()
            ->with('latestVersion')
            ->orderBy('nama')
            ->get();

        $rooms = ArchiveRoom::forUnit($unit->id)
            ->active()
            ->with(['racks' => static fn ($q) => $q->where('active', true)->orderBy('kode')])
            ->orderBy('kode')
            ->get();

        $boxes = ArchiveBox::forUnit($unit->id)
            ->where('active', true)
            ->with([
                'archiveType:id,kode,nama',
                'rack:id,room_id,kode,levels,active',
                'rack.room:id,kode,nama,active',
                'activeFolders:id,archive_box_id,kode,nama',
            ])
            ->orderBy('nomor_box')
            ->get();

        $roomsPayload = $rooms->map(static function (ArchiveRoom $room): array {
            return [
                'id' => (int) $room->id,
                'kode' => (string) $room->kode,
                'nama' => (string) $room->nama,
                'racks' => $room->racks->map(static function ($rack): array {
                    return [
                        'id' => (int) $rack->id,
                        'room_id' => (int) $rack->room_id,
                        'kode' => (string) $rack->kode,
                        'levels' => (int) $rack->levels,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        $boxesPayload = $boxes->map(static function (ArchiveBox $box): array {
            $hasVerifiedRack = $box->rack !== null && $box->rack->room !== null;
            $roomKode = $hasVerifiedRack ? (string) $box->rack->room->kode : null;
            $roomNama = $hasVerifiedRack ? (string) $box->rack->room->nama : null;
            $rackKode = $hasVerifiedRack ? (string) $box->rack->kode : null;
            $shelfNo = $hasVerifiedRack ? (int) ($box->shelf_no ?? 1) : null;
            $legacyLocation = ! $hasVerifiedRack && trim((string) ($box->lokasi_rak ?? '')) !== ''
                ? trim((string) $box->lokasi_rak)
                : null;

            if ($hasVerifiedRack) {
                $locationShort = "{$roomKode} / {$rackKode} / T{$shelfNo}";
                $locationPath = "{$roomKode} → {$rackKode} → Tingkat {$shelfNo} → {$box->nomor_box}";
            } elseif ($legacyLocation !== null) {
                $locationShort = "Keterangan lama: {$legacyLocation} (belum di rak)";
                $locationPath = "Belum terhubung ke rak (keterangan lama: {$legacyLocation}) → {$box->nomor_box}";
            } else {
                $locationShort = 'Belum ditempatkan';
                $locationPath = "Belum ditempatkan → {$box->nomor_box}";
            }

            return [
                'id' => (int) $box->id,
                'archive_type_id' => (int) $box->archive_type_id,
                'archive_type_nama' => (string) ($box->archiveType?->nama ?? '-'),
                'nomor_box' => (string) $box->nomor_box,
                'has_verified_rack' => $hasVerifiedRack,
                'room_id' => $hasVerifiedRack ? (int) $box->rack->room_id : null,
                'room_kode' => $roomKode,
                'room_nama' => $roomNama,
                'rack_id' => $hasVerifiedRack ? (int) $box->rack_id : null,
                'rack_kode' => $rackKode,
                'shelf_no' => $shelfNo,
                'legacy_location' => $legacyLocation,
                'location_short' => $locationShort,
                'location_path' => $locationPath,
                'option_label' => "{$box->nomor_box} · {$locationShort}",
                'folders' => $box->activeFolders->map(static fn ($f): array => [
                    'id' => (int) $f->id,
                    'kode' => (string) $f->kode,
                    'label' => "{$f->kode} — {$f->nama}",
                ])->values()->all(),
            ];
        })->values()->all();

        if ($request->expectsJson() && $request->query('format') === 'location_options') {
            return response()->json([
                'unit_id' => (int) $unit->id,
                'rooms' => $roomsPayload,
                'boxes' => $boxesPayload,
            ]);
        }

        $opds = Opd::orderBy('nama')->get(['id', 'nama']);
        $selectedTypeId = (int) ($request->old('archive_type_id') ?: $request->query('type_id', $types->first()?->id ?? 0));
        $canManageBoxes = Gate::forUser($request->user())->allows('viewAny', [ArchiveBox::class, $unit]);

        return view('elabel.dynamic.catalog.create', compact(
            'unit',
            'types',
            'rooms',
            'boxes',
            'roomsPayload',
            'boxesPayload',
            'opds',
            'selectedTypeId',
            'canManageBoxes'
        ));
    }

    public function store(RegisterArchiveItemRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $item = $this->registration->register(
            $unit,
            $request->validated(),
            $request->user(),
            $request->file('file')
        );

        $canViewDetail = Gate::forUser($request->user())->allows('viewMetadata', $item);

        if ($request->expectsJson()) {
            if (! $canViewDetail) {
                return response()->json([
                    'data' => [
                        'id' => $item->id,
                        'register_no' => $item->register_no,
                        'access_level' => $item->access_level,
                        'requires_grant' => true,
                    ],
                    'message' => "Dokumen sensitif {$item->register_no} berhasil didaftarkan. Akses detail memerlukan pemberian izin eksplisit oleh Superadmin.",
                ], 201);
            }

            return response()->json(['data' => $item], 201);
        }

        if (! $canViewDetail) {
            $redirectRoute = $request->user()?->role === \App\Enums\UserRole::SUPERADMIN
                ? route('elabel.dynamic.sensitive-grants.index')
                : route('elabel.dynamic.catalog.index');

            return redirect($redirectRoute)
                ->with('success', "Dokumen sensitif {$item->register_no} berhasil didaftarkan. Akses detail memerlukan pemberian izin eksplisit.");
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $item)
            ->with('success', "Dokumen {$item->register_no} berhasil didaftarkan.");
    }

    public function show(Request $request, ArchiveItem $item): View|JsonResponse|Response
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('viewMetadata', $item);

        $item->load(['archiveType', 'typeVersion', 'box.rack.room', 'folder', 'opd', 'primaryVersions', 'attachments']);

        if ($item->isSensitive()) {
            $this->events->log(
                action: 'sensitive_metadata_viewed',
                subjectType: ArchiveItem::class,
                subjectId: $item->id,
                unitId: $unit->id,
                oldData: null,
                newData: ['access_level' => $item->access_level],
                actor: $request->user()
            );
        }

        $backParams = [];
        foreach (['q', 'type_id', 'tahun', 'medium', 'access_level', 'digital', 'page'] as $key) {
            $val = $request->query($key);
            if ($val !== null && $val !== '') {
                $backParams[$key] = $val;
            }
        }

        if ($request->query('format') === 'quick_view') {
            $user = $request->user();
            $canReadFile = Gate::forUser($user)->allows('readFile', $item);
            $canDownload = Gate::forUser($user)->allows('download', $item);

            $recentMovements = ArchiveMovement::query()
                ->where('archive_item_id', $item->id)
                ->with(['fromBox:id,nomor_box', 'toBox:id,nomor_box', 'actor:id,name'])
                ->orderByDesc('moved_at')
                ->limit(5)
                ->get();

            $recentLoans = ArchiveLoan::query()
                ->where('archive_item_id', $item->id)
                ->orderByDesc('id')
                ->limit(5)
                ->get(['id', 'archive_item_id', 'jenis_layanan', 'status_persetujuan', 'requester_name', 'keperluan', 'created_at']);

            $latestExit = ArchiveExit::query()
                ->where('archive_item_id', $item->id)
                ->with('exiter:id,name')
                ->orderByDesc('exited_at')
                ->first();

            $detailUrl = route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $backParams));

            return response()
                ->view('elabel.dynamic.catalog.partials.quick-view-modal-body', [
                    'unit' => $unit,
                    'item' => $item,
                    'digitalCondition' => $this->catalog->digitalCondition($item),
                    'lifecycleMeta' => $this->catalog->lifecycleMeta($item),
                    'locationLabel' => $this->catalog->locationLabel($item),
                    'schemaFields' => $item->typeVersion?->schema_fields ?? ($item->archiveType?->schema_fields ?? []),
                    'canReadFile' => $canReadFile,
                    'canDownload' => $canDownload,
                    'recentMovements' => $recentMovements,
                    'recentLoans' => $recentLoans,
                    'latestExit' => $latestExit,
                    'detailUrl' => $detailUrl,
                ])
                ->header('Cache-Control', 'private, no-store, no-cache, must-revalidate');
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $item,
                'digital_condition' => $this->catalog->digitalCondition($item),
            ]);
        }

        $unitMembers = Gate::allows('manageGrants', $item)
            ? $this->eligibleUnitMembers($unit)
            : collect();

        $activeGrantRows = $item->activeGrants()->get();
        $activeGrantsByUser = $activeGrantRows
            ->groupBy('user_id')
            ->map(static fn ($rows) => $rows->pluck('ability')->all());

        $activeGrantExpiriesByUser = [];
        foreach ($activeGrantRows->groupBy('user_id') as $uid => $rows) {
            $expMap = [];
            foreach ($rows as $row) {
                if ($row->expires_at) {
                    $expMap[$row->ability] = $row->expires_at->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA';
                }
            }
            if (! empty($expMap)) {
                $activeGrantExpiriesByUser[(string) $uid] = $expMap;
            }
        }

        $grantSnapshotToken = Gate::allows('manageGrants', $item)
            ? $this->grants->buildSnapshotToken((int) $unit->id, (int) $item->id, $activeGrantsByUser->all())
            : '';

        $backToCatalogUrl = route('elabel.dynamic.catalog.index', $backParams).'#catalog-item-'.$item->id;

        $isNotExited = ($item->lifecycle ?? 'aktif') !== 'keluar';
        $canEditItem = Gate::allows('edit', $item);
        $movementBoxes = ($isNotExited && $item->medium !== 'elektronik' && $canEditItem)
            ? ArchiveBox::forUnit($unit->id)
                ->where('active', true)
                ->where('archive_type_id', $item->archive_type_id)
                ->with('activeFolders:id,archive_box_id,kode,nama')
                ->withCount(['items as visible_active_count' => function ($q) use ($request, $unit): void {
                    $this->catalog->applyVisibilityScope($q, $request->user(), $unit)
                        ->where('lifecycle', '!=', 'keluar');
                }])
                ->orderBy('nomor_box')
                ->get()
            : collect();

        $hasActivePhysicalLoan = ($isNotExited && $canEditItem)
            ? ArchiveLoan::query()
                ->where('archive_item_id', $item->id)
                ->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->exists()
            : false;

        return view('elabel.dynamic.catalog.show', [
            'unit' => $unit,
            'item' => $item,
            'digitalCondition' => $this->catalog->digitalCondition($item),
            'locationLabel' => $this->catalog->locationLabel($item),
            'schemaFields' => $item->typeVersion?->schema_fields ?? ($item->archiveType?->schema_fields ?? []),
            'unitMembers' => $unitMembers,
            'activeGrantsByUser' => $activeGrantsByUser,
            'activeGrantExpiriesByUser' => $activeGrantExpiriesByUser,
            'grantSnapshotToken' => $grantSnapshotToken,
            'backToCatalogUrl' => $backToCatalogUrl,
            'movementBoxes' => $movementBoxes,
            'hasActivePhysicalLoan' => $hasActivePhysicalLoan,
        ]);
    }

    /**
     * Layar pemberian izin pertama dokumen sensitif khusus Superadmin.
     * Hanya menampilkan identitas non-sensitif (register_no, access_level, registered_at, daftar grant aktif)
     * tanpa mengungkap metadata, perihal, nomor dokumen, maupun berkas.
     */
    public function sensitiveGrantsIndex(Request $request): View|JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->role !== \App\Enums\UserRole::SUPERADMIN) {
            abort(403, 'Hanya Superadmin yang berwenang mengakses pengelolaan izin pertama dokumen sensitif.');
        }

        $unit = $this->activeUnit($request);
        $items = ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('access_level', '!=', 'internal')
            ->with(['activeGrants.user:id,name,email'])
            ->orderByDesc('id')
            ->get(['id', 'unit_id', 'register_no', 'access_level', 'lifecycle', 'registered_at']);

        $unitMembers = $this->eligibleUnitMembers($unit);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'data' => $items->map(static fn (ArchiveItem $it): array => [
                    'id' => $it->id,
                    'register_no' => $it->register_no,
                    'access_level' => $it->access_level,
                    'lifecycle' => $it->lifecycle,
                    'grants_count' => $it->activeGrants->count(),
                ])->all(),
            ]);
        }

        $grantSnapshotTokensByItem = [];
        foreach ($items as $it) {
            $byUser = $it->activeGrants
                ->groupBy('user_id')
                ->map(static fn ($rows) => $rows->pluck('ability')->values()->all())
                ->all();
            $grantSnapshotTokensByItem[(string) $it->id] = $this->grants->buildSnapshotToken((int) $unit->id, (int) $it->id, $byUser);
        }

        return view('elabel.dynamic.catalog.sensitive-grants', [
            'unit' => $unit,
            'items' => $items,
            'unitMembers' => $unitMembers,
            'grantSnapshotTokensByItem' => $grantSnapshotTokensByItem,
        ]);
    }

    public function update(UpdateArchiveItemRequest $request, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('edit', $item);

        $updated = $this->registration->updateMetadata($unit, $item, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $updated)
            ->with('success', 'Metadata dokumen berhasil diperbarui.');
    }

    public function versions(Request $request, ArchiveItem $item): JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('readFile', $item);

        $versions = $item->attachments()
            ->whereNotNull('verified_at')
            ->orderBy('logical_key')
            ->orderByDesc('version')
            ->get(['id', 'kind', 'logical_key', 'version', 'file_title', 'file_type', 'mime', 'file_size', 'checksum', 'verified_at']);

        return response()->json(['data' => $versions]);
    }

    public function uploadVersion(UploadArchiveVersionRequest $request, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('edit', $item);

        $validated = $request->validated();
        $isQuickScan = (bool) ($validated['quick_scan'] ?? false);

        $returnFilters = [];
        if ($isQuickScan) {
            foreach (['q', 'type_id', 'tahun', 'medium', 'access_level', 'digital'] as $key) {
                $val = $validated['return_'.$key] ?? null;
                if ($val !== null && $val !== '') {
                    $returnFilters[$key] = $val;
                }
            }
            if (! isset($returnFilters['digital'])) {
                $returnFilters['digital'] = 'missing';
            }
        }

        try {
            $attachment = $this->files->uploadVersion(
                $item,
                $unit,
                $request->file('file'),
                $request->user(),
                (string) ($validated['kind'] ?? 'primary'),
                (string) ($validated['logical_key'] ?? 'main'),
                null,
                $isQuickScan
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            if ($request->expectsJson() || ! $isQuickScan || $e->getStatusCode() !== 409) {
                throw $e;
            }

            $returnPage = isset($validated['return_page']) ? (int) $validated['return_page'] : 1;
            $redirectParams = $this->resolveValidCatalogReturnParams($request->user(), $unit, $returnFilters, $returnPage);

            return redirect()
                ->route('elabel.dynamic.catalog.index', $redirectParams)
                ->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $attachment], 201);
        }

        if ($isQuickScan) {
            $returnPage = isset($validated['return_page']) ? (int) $validated['return_page'] : 1;
            $redirectParams = $this->resolveValidCatalogReturnParams($request->user(), $unit, $returnFilters, $returnPage);

            return redirect()
                ->route('elabel.dynamic.catalog.index', $redirectParams)
                ->with('success', "Scan berkas v{$attachment->version} untuk {$item->register_no} berhasil diunggah.");
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $item)
            ->with('success', "Versi berkas v{$attachment->version} berhasil diunggah.");
    }

    /**
     * Hitung parameter kembali ke katalog agar halaman terakhir yang kosong otomatis kembali ke halaman valid.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function resolveValidCatalogReturnParams(User $user, ArchiveUnit $unit, array $filters, int $requestedPage): array
    {
        $params = $filters;
        if ($requestedPage > 1) {
            $remaining = $this->catalog->filtered($user, $unit, $filters)->count();
            $lastValidPage = max(1, (int) ceil($remaining / 25));
            $safePage = min($requestedPage, $lastValidPage);
            if ($safePage > 1) {
                $params['page'] = $safePage;
            }
        }

        return $params;
    }

    public function downloadVersion(Request $request, ArchiveItem $item, ArchiveAttachment $version): BinaryFileResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('download', $item);

        $target = $this->files->resolveDownloadTarget($item, $version);

        $this->events->log(
            action: 'file_version_downloaded',
            subjectType: ArchiveAttachment::class,
            subjectId: $version->id,
            unitId: $unit->id,
            oldData: null,
            newData: [
                'archive_item_id' => $item->id,
                'logical_key' => $version->logical_key,
                'version' => $version->version,
            ],
            actor: $request->user()
        );

        return response()->download($target['full_path'], $target['filename'], [
            'Content-Type' => $target['mime'],
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    public function previewVersion(Request $request, ArchiveItem $item, ArchiveAttachment $version): BinaryFileResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('preview', $item);

        $target = $this->files->resolveDownloadTarget($item, $version);
        $allowedPreviewMimes = ['application/pdf', 'image/jpeg', 'image/png'];
        $mime = strtolower((string) $target['mime']);
        if (! in_array($mime, $allowedPreviewMimes, true)) {
            abort(415, 'Format berkas ini tidak didukung untuk pratinjau langsung.');
        }

        $this->events->log(
            action: 'file_version_previewed',
            subjectType: ArchiveAttachment::class,
            subjectId: $version->id,
            unitId: $unit->id,
            oldData: null,
            newData: [
                'archive_item_id' => $item->id,
                'logical_key' => $version->logical_key,
                'version' => $version->version,
                'mime' => $mime,
            ],
            actor: $request->user()
        );

        $safeFilename = str_replace(['"', "\r", "\n"], '', $target['filename']);

        return response()->file($target['full_path'], [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$safeFilename.'"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function syncGrants(SyncArchiveItemGrantsRequest $request, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageGrants', $item);

        $validated = $request->validated();
        $targetUser = User::findOrFail((int) $validated['user_id']);
        $expiresAtProvided = $request->exists('expires_at');

        $knownActiveAbilities = null;
        if ($request->boolean('known_active_present') || $request->exists('known_active_abilities')) {
            $knownActiveAbilities = array_values((array) ($validated['known_active_abilities'] ?? []));
        } elseif (! empty($validated['grant_snapshot_token'])) {
            $knownActiveAbilities = $this->grants->resolveSnapshotForUser(
                (string) $validated['grant_snapshot_token'],
                (int) $unit->id,
                (int) $item->id,
                (int) $targetUser->id
            );
        }

        // Jalur formulir HTML tanpa JS: jika penyimpanan akan mencabut hak aktif apa pun (termasuk Cabut Semua)
        // dan belum melalui konfirmasi eksplisit (revocation_confirmed=1), tampilkan tahap tinjau terlebih dahulu
        // tanpa mengubah izin atau menulis audit sukses.
        if (! $request->expectsJson() && ! $request->boolean('revocation_confirmed') && $knownActiveAbilities !== null) {
            $targetAbilities = array_values(array_unique(array_intersect(
                (array) ($validated['abilities'] ?? []),
                ArchiveItemGrant::ABILITIES
            )));
            $currentActive = $item->activeGrants()
                ->where('user_id', $targetUser->id)
                ->pluck('ability')
                ->values()
                ->all();
            sort($currentActive);

            $addedSinceOpen = array_values(array_diff($currentActive, $knownActiveAbilities));
            $wouldSilentlyRevokeNew = array_values(array_diff($addedSinceOpen, $targetAbilities));

            // Jika bukan konflik dua tab (biarkan konflik ditolak 409 di bawah), cek apakah ada pencabutan hak aktif
            if (empty($wouldSilentlyRevokeNew)) {
                $willRevoke = array_values(array_diff($currentActive, $targetAbilities));
                if (! empty($willRevoke)) {
                    $effectiveAdded = array_values(array_filter(
                        array_diff($targetAbilities, $currentActive),
                        static fn (string $ab): bool => ! in_array($ab, $knownActiveAbilities, true)
                    ));
                    $keptAbilities = array_values(array_intersect($currentActive, $targetAbilities));
                    $addOnlyAbilities = array_values(array_unique(array_merge($currentActive, $effectiveAdded)));

                    return redirect()->back()->with('grant_review', [
                        'item_id' => (int) $item->id,
                        'register_no' => (string) $item->register_no,
                        'action_url' => route('elabel.dynamic.items.grants.sync', $item),
                        'unit_id' => (int) $unit->id,
                        'target_user_id' => (int) $targetUser->id,
                        'target_user_name' => (string) $targetUser->name,
                        'target_user_email' => (string) $targetUser->email,
                        'current_abilities' => $currentActive,
                        'added_abilities' => $effectiveAdded,
                        'revoked_abilities' => $willRevoke,
                        'kept_abilities' => $keptAbilities,
                        'target_abilities' => $targetAbilities,
                        'add_only_abilities' => $addOnlyAbilities,
                        'revoke_all' => $request->boolean('revoke_all') || empty($targetAbilities),
                        'grant_snapshot_token' => (string) ($validated['grant_snapshot_token'] ?? ''),
                        'known_active_present' => $request->boolean('known_active_present'),
                        'known_active_abilities' => $knownActiveAbilities,
                    ]);
                }
            }
        }

        try {
            $result = $this->grants->syncUserGrants(
                $item,
                $targetUser,
                $validated['abilities'],
                $request->user(),
                $validated['expires_at'] ?? null,
                $expiresAtProvided,
                $knownActiveAbilities
            );
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $result]);
        }

        $changed = ! empty($result['granted']) || ! empty($result['revoked']);
        $flashKey = $changed ? 'success' : 'warning';
        $flashMsg = $changed
            ? (Gate::forUser($request->user())->allows('viewMetadata', $item)
                ? 'Hak akses per objek berhasil diperbarui.'
                : "Hak akses untuk {$item->register_no} berhasil diperbarui.")
            : 'Tidak ada perubahan hak akses yang diterapkan. Muat ulang halaman untuk memastikan status izin terbaru.';

        if (Gate::forUser($request->user())->allows('viewMetadata', $item)) {
            return redirect()
                ->route('elabel.dynamic.catalog.show', $item)
                ->with($flashKey, $flashMsg);
        }

        if ($request->user()?->role === \App\Enums\UserRole::SUPERADMIN) {
            return redirect()
                ->route('elabel.dynamic.sensitive-grants.index')
                ->with($flashKey, $flashMsg);
        }

        return redirect()
            ->route('elabel.dynamic.catalog.index')
            ->with($flashKey, $flashMsg);
    }

    /**
     * Daftar pengguna yang memenuhi syarat menerima izin pada unit aktif
     * (Superadmin atau anggota unit yang belum dicabut: revoked_at IS NULL).
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function eligibleUnitMembers(ArchiveUnit $unit): \Illuminate\Support\Collection
    {
        return User::query()
            ->where(static function ($q) use ($unit): void {
                $q->where('role', \App\Enums\UserRole::SUPERADMIN->value)
                    ->orWhereHas('archiveUnitMemberships', static function ($m) use ($unit): void {
                        $m->where('unit_id', $unit->id)->active();
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
