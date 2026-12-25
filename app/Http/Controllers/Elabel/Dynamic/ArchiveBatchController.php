<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Models\Elabel\Dynamic\ArchiveBatch;
use App\Models\Elabel\Dynamic\ArchiveBatchRow;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveBatchImportService;
use App\Services\Elabel\Dynamic\ArchiveBatchQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Controller Batch & Impor Massal Metadata Per Versi (Paket A7.1 - Menu 02).
 */
class ArchiveBatchController extends Controller
{
    public function __construct(
        private ArchiveBatchQuery $queries,
        private ArchiveBatchImportService $service
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveBatch::class, $unit]);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
        ];

        $batches = $this->queries->paginateImportBatchesForUnit($unit, $filters);
        $types = $this->queries->activeTypesForUnit($unit);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'total' => $batches->total(),
                'data' => collect($batches->items())->map(static fn (ArchiveBatch $b): array => [
                    'id' => $b->id,
                    'kode' => $b->kode,
                    'kind' => $b->kind,
                    'state' => $b->state,
                    'archive_type_id' => $b->archive_type_id,
                    'archive_type_name' => $b->archiveType?->nama,
                    'archive_type_version' => $b->typeVersion?->version,
                    'source_filename' => $b->source_filename,
                    'total_rows' => (int) $b->total_rows,
                    'valid_rows' => (int) $b->valid_rows,
                    'invalid_rows' => (int) $b->invalid_rows,
                    'processed_rows' => (int) $b->processed_rows,
                    'lock_version' => (int) $b->lock_version,
                    'committed_at_wita' => $b->committed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'actor_name' => $b->actor?->name,
                ])->values(),
            ]);
        }

        return view('elabel.dynamic.imports.index', [
            'unit' => $unit,
            'batches' => $batches,
            'types' => $types,
            'filters' => $filters,
        ]);
    }

    public function template(Request $request): StreamedResponse|BinaryFileResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveBatch::class, $unit]);

        $data = $request->validate([
            'archive_type_id' => ['required', 'integer', 'min:1'],
            'format' => ['nullable', 'string', 'in:csv,xlsx'],
        ]);

        return $this->service->downloadTemplate(
            $unit,
            (int) $data['archive_type_id'],
            (string) ($data['format'] ?? 'csv')
        );
    }

    public function preview(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveBatch::class, $unit]);

        $data = $request->validate([
            'archive_type_id' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:20480'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ]);

        $batch = $this->service->previewImport(
            $unit,
            (int) $data['archive_type_id'],
            $request->file('file'),
            $request->user(),
            $data['idempotency_key'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Pratinjau batch {$batch->kode} berhasil dibuat.",
                'data' => [
                    'id' => $batch->id,
                    'kode' => $batch->kode,
                    'state' => $batch->state,
                    'total_rows' => (int) $batch->total_rows,
                    'valid_rows' => (int) $batch->valid_rows,
                    'invalid_rows' => (int) $batch->invalid_rows,
                    'lock_version' => (int) $batch->lock_version,
                    'archive_type_version_id' => $batch->archive_type_version_id,
                ],
            ], $batch->wasRecentlyCreated ? 201 : 200);
        }

        return redirect()
            ->route('elabel.dynamic.batches.show', $batch)
            ->with('success', "Pratinjau impor {$batch->kode} selesai: {$batch->valid_rows} baris valid, {$batch->invalid_rows} baris bermasalah.");
    }

    public function show(Request $request, ArchiveBatch $batch): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $batch->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $batch->loadMissing(['unit', 'actor', 'archiveType', 'typeVersion']);
        Gate::authorize('view', $batch);

        $stateFilter = $request->query('row_state');
        $validStateFilter = is_string($stateFilter) && in_array($stateFilter, ArchiveBatchRow::STATES, true)
            ? $stateFilter
            : null;
        $rows = $this->queries->batchRows($batch, $validStateFilter);
        $actor = $request->user();

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'id' => $batch->id,
                    'kode' => $batch->kode,
                    'kind' => $batch->kind,
                    'state' => $batch->state,
                    'unit_id' => $batch->unit_id,
                    'archive_type_id' => $batch->archive_type_id,
                    'archive_type_name' => $batch->archiveType?->nama,
                    'archive_type_version' => $batch->typeVersion?->version,
                    'source_filename' => $batch->source_filename,
                    'source_checksum' => $batch->source_checksum,
                    'total_rows' => (int) $batch->total_rows,
                    'valid_rows' => (int) $batch->valid_rows,
                    'invalid_rows' => (int) $batch->invalid_rows,
                    'processed_rows' => (int) $batch->processed_rows,
                    'lock_version' => (int) $batch->lock_version,
                    'committed_at_wita' => $batch->committed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'expires_at_wita' => $batch->expires_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'rows' => collect($rows->items())->map(function (ArchiveBatchRow $r) use ($batch, $actor): array {
                        $allowed = $this->queries->canViewRowDetails($batch, $r, $actor);

                        if (! $allowed) {
                            return [
                                'id' => $r->id,
                                'row_no' => (int) $r->row_no,
                                'state' => $r->state,
                                'archive_item_id' => null,
                                'register_no' => null,
                                'raw_payload' => null,
                                'restricted' => true,
                                'errors' => [],
                            ];
                        }

                        return [
                            'id' => $r->id,
                            'row_no' => (int) $r->row_no,
                            'state' => $r->state,
                            'archive_item_id' => $r->archive_item_id,
                            'register_no' => $r->item?->register_no,
                            'raw_payload' => $r->raw_payload,
                            'restricted' => false,
                            'errors' => $r->errors ?? [],
                        ];
                    })->values(),
                ],
            ]);
        }

        $rowVisibility = [];
        foreach ($rows->items() as $r) {
            $rowVisibility[$r->id] = $this->queries->canViewRowDetails($batch, $r, $actor);
        }

        return view('elabel.dynamic.imports.show', [
            'unit' => $unit,
            'batch' => $batch,
            'rows' => $rows,
            'rowStateFilter' => $validStateFilter,
            'rowVisibility' => $rowVisibility,
        ]);
    }

    public function commit(Request $request, ArchiveBatch $batch): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $batch->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $batch->loadMissing('unit');
        Gate::authorize('commit', $batch);

        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $updated = $this->service->commitImport($unit, $batch, (int) $data['lock_version'], $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.batches.show', $batch)->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Commit batch {$updated->kode} selesai ({$updated->stateLabel()}).",
                'data' => [
                    'id' => $updated->id,
                    'kode' => $updated->kode,
                    'state' => $updated->state,
                    'processed_rows' => (int) $updated->processed_rows,
                    'lock_version' => (int) $updated->lock_version,
                    'committed_at_wita' => $updated->committed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.batches.show', $updated)
            ->with('success', "Commit impor {$updated->kode} selesai: {$updated->processed_rows} dokumen berhasil didaftarkan.");
    }

    public function retry(Request $request, ArchiveBatch $batch): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $batch->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $batch->loadMissing('unit');
        Gate::authorize('retry', $batch);

        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $updated = $this->service->retryBatch($unit, $batch, (int) $data['lock_version'], $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.batches.show', $batch)->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Ulangi baris gagal batch {$updated->kode} selesai.",
                'data' => [
                    'id' => $updated->id,
                    'kode' => $updated->kode,
                    'state' => $updated->state,
                    'processed_rows' => (int) $updated->processed_rows,
                    'lock_version' => (int) $updated->lock_version,
                    'committed_at_wita' => $updated->committed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.batches.show', $updated)
            ->with('success', "Pemrosesan ulang baris gagal {$updated->kode} selesai. Total berhasil: {$updated->processed_rows} dokumen.");
    }

    public function errors(Request $request, ArchiveBatch $batch): StreamedResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $batch->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $batch->loadMissing('unit');
        Gate::authorize('view', $batch);

        $actor = $request->user();

        if ($request->expectsJson()) {
            $rows = $this->queries->failedOrInvalidRows($batch)
                ->filter(fn (ArchiveBatchRow $r): bool => $this->queries->canViewRowDetails($batch, $r, $actor))
                ->values();

            return response()->json([
                'batch_id' => $batch->id,
                'kode' => $batch->kode,
                'data' => $rows->map(static fn (ArchiveBatchRow $r): array => [
                    'row_no' => (int) $r->row_no,
                    'state' => $r->state,
                    'raw_payload' => $r->raw_payload,
                    'errors' => $r->errors ?? [],
                ])->values(),
            ]);
        }

        return $this->service->exportErrorsCsv($batch, $actor);
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
