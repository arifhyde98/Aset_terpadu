<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveRetentionQuery;
use App\Services\Elabel\Dynamic\ArchiveRetentionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Controller Retensi & Tinjauan Penyusutan Arsip JRA (Paket A8).
 */
class ArchiveRetentionController extends Controller
{
    public function __construct(
        private ArchiveRetentionQuery $queries,
        private ArchiveRetentionService $service
    ) {}

    public function rulesIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveRetentionRule::class, $unit]);

        $rules = $this->queries->rulesForUnit($unit);
        $types = $this->queries->activeTypesForUnit($unit);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'data' => $rules->map(static fn (ArchiveRetentionRule $r): array => [
                    'id' => $r->id,
                    'archive_type_id' => $r->archive_type_id,
                    'archive_type_name' => $r->archiveType?->nama,
                    'version' => (int) $r->version,
                    'basis' => $r->basis,
                    'trigger_event' => $r->trigger_event,
                    'active_months' => (int) $r->active_months,
                    'inactive_months' => (int) $r->inactive_months,
                    'final_disposition' => $r->final_disposition,
                    'is_approved' => $r->isApproved(),
                    'approved_at_wita' => $r->approved_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'approved_by' => $r->approvedBy?->name,
                ])->values(),
            ]);
        }

        return view('elabel.dynamic.retentions.rules', [
            'unit' => $unit,
            'rules' => $rules,
            'types' => $types,
        ]);
    }

    public function storeRule(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('createRule', [ArchiveRetentionRule::class, $unit]);

        $data = $request->validate([
            'archive_type_id' => ['required', 'integer', 'min:1'],
            'basis' => ['required', 'string', 'max:255'],
            'trigger_event' => ['required', 'string', 'in:registered_at,tahun_dokumen,exited_at'],
            'active_months' => ['required', 'integer', 'min:0', 'max:1200'],
            'inactive_months' => ['required', 'integer', 'min:0', 'max:1200'],
            'final_disposition' => ['required', 'string', 'in:permanen,musnah,dinilai_kembali'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'approve_now' => ['nullable', 'boolean'],
        ]);

        $rule = $this->service->createRule($unit, $request->user(), $data);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Aturan retensi v{$rule->version} berhasil dibuat.",
                'data' => [
                    'id' => $rule->id,
                    'version' => (int) $rule->version,
                    'is_approved' => $rule->isApproved(),
                ],
            ], 201);
        }

        return redirect()
            ->route('elabel.dynamic.retention-rules.index')
            ->with('success', "Aturan retensi versi {$rule->version} berhasil disimpan.");
    }

    public function approveRule(Request $request, ArchiveRetentionRule $rule): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $rule->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $rule->loadMissing('unit');
        Gate::authorize('approveRule', $rule);

        $approved = $this->service->approveRule($unit, $rule, $request->user());

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Aturan retensi v{$approved->version} berhasil disahkan.",
                'data' => [
                    'id' => $approved->id,
                    'is_approved' => $approved->isApproved(),
                    'approved_at_wita' => $approved->approved_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.retention-rules.index')
            ->with('success', "Aturan retensi v{$approved->version} berhasil disahkan.");
    }

    public function reviewsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveRetentionReview::class, $unit]);

        $filters = $request->only(['status', 'archive_type_id', 'q']);
        $result = $this->queries->reviewsForUnit($request->user(), $unit, $filters);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'counts' => $result['counts'],
                'data' => collect($result['rows']->items())->map(static fn (ArchiveRetentionReview $rev): array => [
                    'id' => $rev->id,
                    'archive_item_id' => $rev->archive_item_id,
                    'register_no' => $rev->item?->register_no,
                    'nomor_dokumen' => $rev->item?->nomor_dokumen,
                    'nama_dokumen' => $rev->item?->nama_dokumen,
                    'archive_type_name' => $rev->item?->archiveType?->nama,
                    'rule_version' => $rev->rule?->version,
                    'trigger_date' => $rev->trigger_date?->format('Y-m-d'),
                    'inactive_on' => $rev->inactive_on?->format('Y-m-d'),
                    'due_on' => $rev->due_on?->format('Y-m-d'),
                    'status' => $rev->status,
                    'hold_reason' => $rev->hold_reason,
                    'held_at_wita' => $rev->held_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'decision' => $rev->decision,
                    'decided_at_wita' => $rev->decided_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'has_evidence' => ! empty($rev->evidence_path),
                    'lock_version' => (int) $rev->lock_version,
                ])->values(),
            ]);
        }

        $types = $this->queries->activeTypesForUnit($unit);

        return view('elabel.dynamic.retentions.reviews', [
            'unit' => $unit,
            'counts' => $result['counts'],
            'reviews' => $result['rows'],
            'types' => $types,
            'filters' => $filters,
        ]);
    }

    public function evaluate(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('decide', [ArchiveRetentionReview::class, $unit]);

        $typeId = $request->integer('archive_type_id') ?: null;
        $summary = $this->service->evaluateUnit($unit, $request->user(), $typeId);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Evaluasi daftar tinjau retensi selesai.',
                'summary' => $summary,
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.retention-reviews.index')
            ->with('success', "Evaluasi retensi selesai: {$summary['created_count']} baru, {$summary['updated_count']} diperbarui, {$summary['skipped_no_rule']} tanpa aturan sah, {$summary['skipped_no_trigger']} tanpa tanggal pemicu.");
    }

    public function hold(Request $request, ArchiveRetentionReview $review): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $review->loadMissing('unit');
        Gate::authorize('decide', $review);

        $data = $request->validate([
            'hold_reason' => ['required', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $updated = $this->service->placeHold($unit, $review, $request->user(), (string) $data['hold_reason'], (int) $data['lock_version']);
        } catch (ConflictHttpException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect()->route('elabel.dynamic.retention-reviews.index')->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Dokumen berhasil ditahan (Hold).',
                'data' => [
                    'id' => $updated->id,
                    'status' => $updated->status,
                    'lock_version' => (int) $updated->lock_version,
                    'held_at_wita' => $updated->held_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return redirect()->route('elabel.dynamic.retention-reviews.index')->with('success', 'Dokumen berhasil ditandai Ditahan (Hold).');
    }

    public function releaseHold(Request $request, ArchiveRetentionReview $review): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $review->loadMissing('unit');
        Gate::authorize('decide', $review);

        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $updated = $this->service->releaseHold($unit, $review, $request->user(), (int) $data['lock_version']);
        } catch (ConflictHttpException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect()->route('elabel.dynamic.retention-reviews.index')->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Penahanan dokumen berhasil dilepas.',
                'data' => [
                    'id' => $updated->id,
                    'status' => $updated->status,
                    'lock_version' => (int) $updated->lock_version,
                ],
            ]);
        }

        return redirect()->route('elabel.dynamic.retention-reviews.index')->with('success', 'Penahanan dokumen berhasil dilepas.');
    }

    public function decision(Request $request, ArchiveRetentionReview $review): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $review->loadMissing('unit');
        Gate::authorize('decide', $review);

        $data = $request->validate([
            'decision' => ['required', 'string', 'in:pertahankan,permanen,usulkan_musnah,dinilai_kembali'],
            'decision_notes' => ['nullable', 'string', 'max:2000'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'evidence' => ['nullable', 'file'],
        ]);

        try {
            $updated = $this->service->recordDecision($unit, $review, $request->user(), $data, $request->file('evidence'));
        } catch (ConflictHttpException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect()->route('elabel.dynamic.retention-reviews.index')->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Keputusan penyusutan berhasil dicatat.',
                'data' => [
                    'id' => $updated->id,
                    'status' => $updated->status,
                    'decision' => $updated->decision,
                    'lock_version' => (int) $updated->lock_version,
                    'decided_at_wita' => $updated->decided_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'has_evidence' => ! empty($updated->evidence_path),
                ],
            ]);
        }

        return redirect()->route('elabel.dynamic.retention-reviews.index')->with('success', 'Keputusan penyusutan berhasil dicatat.');
    }

    public function downloadEvidence(Request $request, ArchiveRetentionReview $review): StreamedResponse|BinaryFileResponse
    {
        $unit = $this->activeUnit($request);
        $review->loadMissing('unit');
        Gate::authorize('decide', $review);

        $this->service->authorizeReviewItem($unit, $review, $request->user());

        if (! $review->evidence_path || ! Storage::disk('local')->exists($review->evidence_path)) {
            abort(404, 'Berkas bukti keputusan tidak ditemukan.');
        }

        return Storage::disk('local')->download(
            $review->evidence_path,
            $review->evidence_name ?: ('bukti-retensi-'.$review->id.'.pdf')
        );
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
