<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\RegisterArchiveItemRequest;
use App\Http\Requests\Elabel\Dynamic\SyncArchiveItemGrantsRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveItemRequest;
use App\Http\Requests\Elabel\Dynamic\UploadArchiveVersionRequest;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveCatalogQuery;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveFileService;
use App\Services\Elabel\Dynamic\ArchiveGrantService;
use App\Services\Elabel\Dynamic\ArchiveRegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        private ArchiveEventLogger $events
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

        return view('elabel.dynamic.catalog.index', [
            'unit' => $unit,
            'items' => $items,
            'types' => $types,
            'filters' => $filters,
            'catalogQuery' => $this->catalog,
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

    public function create(Request $request): View
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)->active()->with('latestVersion')->orderBy('nama')->get();
        $boxes = ArchiveBox::forUnit($unit->id)->where('active', true)->with('activeFolders')->orderBy('nomor_box')->get();
        $opds = Opd::orderBy('nama')->get(['id', 'nama']);

        return view('elabel.dynamic.catalog.create', compact('unit', 'types', 'boxes', 'opds'));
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

        if ($request->expectsJson()) {
            return response()->json(['data' => $item], 201);
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $item)
            ->with('success', "Dokumen {$item->register_no} berhasil didaftarkan.");
    }

    public function show(Request $request, ArchiveItem $item): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('viewMetadata', $item);

        $item->load(['archiveType', 'typeVersion', 'box', 'folder', 'opd', 'primaryVersions', 'attachments']);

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

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $item,
                'digital_condition' => $this->catalog->digitalCondition($item),
            ]);
        }

        return view('elabel.dynamic.catalog.show', [
            'unit' => $unit,
            'item' => $item,
            'digitalCondition' => $this->catalog->digitalCondition($item),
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
        $attachment = $this->files->uploadVersion(
            $item,
            $unit,
            $request->file('file'),
            $request->user(),
            (string) ($validated['kind'] ?? 'primary'),
            (string) ($validated['logical_key'] ?? 'main')
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $attachment], 201);
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $item)
            ->with('success', "Versi berkas v{$attachment->version} berhasil diunggah.");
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

    public function syncGrants(SyncArchiveItemGrantsRequest $request, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $item->unit_id !== (int) $unit->id) {
            abort(403, 'Dokumen berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageGrants', $item);

        $validated = $request->validated();
        $targetUser = User::findOrFail((int) $validated['user_id']);
        $result = $this->grants->syncUserGrants(
            $item,
            $targetUser,
            $validated['abilities'],
            $request->user(),
            $validated['expires_at'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $result]);
        }

        return redirect()
            ->route('elabel.dynamic.catalog.show', $item)
            ->with('success', 'Hak akses per objek berhasil diperbarui.');
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
