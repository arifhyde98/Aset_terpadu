<?php

namespace App\Services\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRetentionReview;
use App\Models\Elabel\Dynamic\ArchiveRetentionRule;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ArchiveRetentionService
{
    public function __construct(
        private ArchiveStorageService $storageSettings,
        private ArchiveEventLogger $events,
        private ArchiveCatalogQuery $catalog
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRule(ArchiveUnit $unit, User $actor, array $data): ArchiveRetentionRule
    {
        $type = ArchiveType::findOrFail((int) ($data['archive_type_id'] ?? 0));
        if ((int) $type->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $triggerEvent = (string) ($data['trigger_event'] ?? '');
        if (! in_array($triggerEvent, ArchiveRetentionRule::TRIGGER_EVENTS, true)) {
            throw ValidationException::withMessages([
                'trigger_event' => ['Pemicu retensi tidak valid.'],
            ]);
        }

        $disposition = (string) ($data['final_disposition'] ?? '');
        if (! in_array($disposition, ArchiveRetentionRule::FINAL_DISPOSITIONS, true)) {
            throw ValidationException::withMessages([
                'final_disposition' => ['Disposisi akhir tidak valid.'],
            ]);
        }

        return DB::transaction(function () use ($unit, $type, $actor, $data, $triggerEvent, $disposition): ArchiveRetentionRule {
            $maxVersion = (int) ArchiveRetentionRule::query()
                ->where('archive_type_id', $type->id)
                ->lockForUpdate()
                ->max('version');

            $canApprove = in_array($actor->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true);
            $approveNow = $canApprove && ! empty($data['approve_now']);

            $rule = ArchiveRetentionRule::create([
                'unit_id' => $unit->id,
                'archive_type_id' => $type->id,
                'version' => $maxVersion + 1,
                'basis' => trim((string) $data['basis']),
                'trigger_event' => $triggerEvent,
                'active_months' => (int) $data['active_months'],
                'inactive_months' => (int) $data['inactive_months'],
                'final_disposition' => $disposition,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                'approved_by' => $approveNow ? $actor->id : null,
                'approved_at' => $approveNow ? now()->utc() : null,
                'created_by' => $actor->id,
            ]);

            $this->events->log(
                action: 'retention_rule_created',
                subjectType: ArchiveRetentionRule::class,
                subjectId: $rule->id,
                unitId: $unit->id,
                oldData: null,
                newData: [
                    'archive_type_id' => $type->id,
                    'version' => $rule->version,
                    'approved' => $approveNow,
                ],
                actor: $actor
            );

            return $rule->fresh(['archiveType', 'approvedBy', 'createdBy']);
        });
    }

    public function approveRule(ArchiveUnit $unit, ArchiveRetentionRule $rule, User $actor): ArchiveRetentionRule
    {
        if ((int) $rule->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        if (! in_array($actor->role, [UserRole::SUPERADMIN, UserRole::ADMIN], true)) {
            abort(403, 'Hanya Superadmin atau Admin yang dapat mengesahkan aturan retensi.');
        }

        if ($rule->isApproved()) {
            return $rule;
        }

        $rule->update([
            'approved_by' => $actor->id,
            'approved_at' => now()->utc(),
        ]);

        $this->events->log(
            action: 'retention_rule_approved',
            subjectType: ArchiveRetentionRule::class,
            subjectId: $rule->id,
            unitId: $unit->id,
            oldData: ['approved_at' => null],
            newData: [
                'archive_type_id' => $rule->archive_type_id,
                'version' => $rule->version,
                'approved_by' => $actor->id,
            ],
            actor: $actor
        );

        return $rule->fresh(['archiveType', 'approvedBy', 'createdBy']);
    }

    /**
     * Evaluasi daftar tinjau unit berdasarkan aturan terbaru yang SUDAH DISAHKAN.
     * Tidak pernah menghapus atau memindahkan dokumen.
     *
     * @return array<string, int>
     */
    public function evaluateUnit(ArchiveUnit $unit, User $actor, ?int $archiveTypeId = null): array
    {
        $approvedRules = ArchiveRetentionRule::query()
            ->forUnit($unit->id)
            ->whereNotNull('approved_at')
            ->when($archiveTypeId !== null && $archiveTypeId > 0, static fn ($q) => $q->where('archive_type_id', $archiveTypeId))
            ->orderByDesc('version')
            ->get()
            ->unique('archive_type_id')
            ->keyBy('archive_type_id');

        $itemsQuery = $this->catalog->visibleTo($actor, $unit);
        if ($archiveTypeId !== null && $archiveTypeId > 0) {
            $itemsQuery->where('archive_type_id', $archiveTypeId);
        }
        $todayWita = now('Asia/Makassar')->startOfDay();
        return DB::transaction(function () use ($itemsQuery, $approvedRules, $todayWita, $unit, $actor): array {
            $created = 0;
            $updated = 0;
            $skippedNoRule = 0;
            $skippedNoTrigger = 0;
            $items = $itemsQuery->orderBy('id')->lockForUpdate()->get();

            $exitDatesByItem = ArchiveExit::query()
                ->whereIn('archive_item_id', $items->pluck('id'))
                ->orderByDesc('id')
                ->get(['archive_item_id', 'exited_at'])
                ->unique('archive_item_id')
                ->pluck('exited_at', 'archive_item_id');

            foreach ($items as $item) {
                /** @var ArchiveRetentionRule|null $rule */
                $rule = $approvedRules->get($item->archive_type_id);
                if (! $rule) {
                    $skippedNoRule++;

                    continue;
                }

                $triggerDate = $this->resolveTriggerDate($item, $rule->trigger_event, $exitDatesByItem->get($item->id));
                if (! $triggerDate) {
                    $skippedNoTrigger++;

                    continue;
                }

                $inactiveOn = $triggerDate->copy()->addMonthsNoOverflow($rule->active_months);
                $dueOn = $inactiveOn->copy()->addMonthsNoOverflow($rule->inactive_months);
                $computedStatus = $this->computeStatus($todayWita, $inactiveOn, $dueOn);

                $existing = ArchiveRetentionReview::query()
                    ->where('archive_item_id', $item->id)
                    ->where('rule_id', $rule->id)
                    ->lockForUpdate()->first();

                if ($existing) {
                    if ($existing->isHeld() || $existing->isDecided()) {
                        continue;
                    }

                    $existing->fill([
                        'trigger_date' => $triggerDate->toDateString(),
                        'inactive_on' => $inactiveOn->toDateString(),
                        'due_on' => $dueOn->toDateString(),
                        'status' => $computedStatus,
                    ]);
                    if ($existing->isDirty()) {
                        $existing->lock_version++;
                        $existing->save();
                        $updated++;
                    }
                } else {
                    ArchiveRetentionReview::create([
                        'unit_id' => $unit->id,
                        'archive_item_id' => $item->id,
                        'rule_id' => $rule->id,
                        'trigger_date' => $triggerDate->toDateString(),
                        'inactive_on' => $inactiveOn->toDateString(),
                        'due_on' => $dueOn->toDateString(),
                        'status' => $computedStatus,
                        'lock_version' => 1,
                    ]);
                    $created++;
                }
            }

            $summary = [
                'evaluated_total' => $items->count(),
                'created_count' => $created,
                'updated_count' => $updated,
                'skipped_no_rule' => $skippedNoRule,
                'skipped_no_trigger' => $skippedNoTrigger,
            ];

            $this->events->log(
                action: 'retention_evaluated',
                subjectType: ArchiveUnit::class,
                subjectId: $unit->id,
                unitId: $unit->id,
                oldData: null,
                newData: $summary,
                actor: $actor
            );

            return $summary;
        });
    }

    public function placeHold(ArchiveUnit $unit, ArchiveRetentionReview $review, User $actor, string $reason, int $lockVersion): ArchiveRetentionReview
    {
        $this->authorizeReviewItem($unit, $review, $actor);

        if ($lockVersion < 1) {
            throw ValidationException::withMessages(['lock_version' => ['Versi kunci tidak valid.']]);
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['hold_reason' => ['Alasan penahanan wajib diisi.']]);
        }

        return DB::transaction(function () use ($unit, $review, $actor, $reason, $lockVersion): ArchiveRetentionReview {
            ArchiveItem::whereKey($review->archive_item_id)->lockForUpdate()->firstOrFail();
            $locked = ArchiveRetentionReview::whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->lock_version !== $lockVersion) {
                throw new ConflictHttpException('Versi tinjauan retensi telah berubah. Muat ulang halaman sebelum melanjutkan.');
            }

            if ($locked->isDecided()) {
                throw ValidationException::withMessages(['review' => ['Tinjauan yang sudah diputuskan tidak dapat ditahan.']]);
            }

            $oldStatus = $locked->status;
            $locked->update([
                'status' => ArchiveRetentionReview::STATUS_DITAHAN,
                'hold_reason' => $reason,
                'held_by' => $actor->id,
                'held_at' => now()->utc(),
                'lock_version' => $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'retention_review_held',
                subjectType: ArchiveRetentionReview::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['status' => $oldStatus],
                newData: ['status' => ArchiveRetentionReview::STATUS_DITAHAN, 'lock_version' => $locked->lock_version],
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    public function releaseHold(ArchiveUnit $unit, ArchiveRetentionReview $review, User $actor, int $lockVersion): ArchiveRetentionReview
    {
        $this->authorizeReviewItem($unit, $review, $actor);

        if ($lockVersion < 1) {
            throw ValidationException::withMessages(['lock_version' => ['Versi kunci tidak valid.']]);
        }

        return DB::transaction(function () use ($unit, $review, $actor, $lockVersion): ArchiveRetentionReview {
            ArchiveItem::whereKey($review->archive_item_id)->lockForUpdate()->firstOrFail();
            $locked = ArchiveRetentionReview::whereKey($review->id)->lockForUpdate()->firstOrFail();

            if ((int) $locked->lock_version !== $lockVersion) {
                throw new ConflictHttpException('Versi tinjauan retensi telah berubah. Muat ulang halaman sebelum melanjutkan.');
            }

            if ($locked->status !== ArchiveRetentionReview::STATUS_DITAHAN) {
                throw ValidationException::withMessages(['review' => ['Tinjauan ini tidak sedang dalam status ditahan.']]);
            }

            $todayWita = now('Asia/Makassar')->startOfDay();
            $inactiveOn = Carbon::parse($locked->inactive_on->format('Y-m-d'), 'Asia/Makassar')->startOfDay();
            $dueOn = Carbon::parse($locked->due_on->format('Y-m-d'), 'Asia/Makassar')->startOfDay();
            $nextStatus = $this->computeStatus($todayWita, $inactiveOn, $dueOn);

            $locked->update([
                'status' => $nextStatus,
                'hold_reason' => null,
                'held_by' => null,
                'held_at' => null,
                'lock_version' => $locked->lock_version + 1,
            ]);

            $this->events->log(
                action: 'retention_review_hold_released',
                subjectType: ArchiveRetentionReview::class,
                subjectId: $locked->id,
                unitId: $unit->id,
                oldData: ['status' => ArchiveRetentionReview::STATUS_DITAHAN],
                newData: ['status' => $nextStatus, 'lock_version' => $locked->lock_version],
                actor: $actor
            );

            return $locked->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordDecision(
        ArchiveUnit $unit,
        ArchiveRetentionReview $review,
        User $actor,
        array $data,
        ?UploadedFile $evidence = null
    ): ArchiveRetentionReview {
        $this->authorizeReviewItem($unit, $review, $actor);

        $lockVersion = (int) ($data['lock_version'] ?? 0);
        if ($lockVersion < 1) {
            throw ValidationException::withMessages(['lock_version' => ['Versi kunci tidak valid.']]);
        }

        $decision = (string) ($data['decision'] ?? '');
        if (! in_array($decision, ArchiveRetentionReview::DECISIONS, true)) {
            throw ValidationException::withMessages(['decision' => ['Keputusan penyusutan tidak valid.']]);
        }

        $evidencePath = null;
        $evidenceName = null;
        if ($evidence !== null) {
            $ext = strtolower($evidence->getClientOriginalExtension());
            if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
                throw ValidationException::withMessages(['evidence' => ['Berkas bukti keputusan harus berformat PDF, JPG, atau PNG.']]);
            }

            $setting = $this->storageSettings->getSettingsForUnit($unit);
            $systemMax = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);
            $unitMax = (int) ($setting->max_upload_bytes ?? $systemMax);
            $effectiveMax = $unitMax > 0 ? min($systemMax, $unitMax) : $systemMax;
            if ((int) $evidence->getSize() > $effectiveMax) {
                throw ValidationException::withMessages(['evidence' => ['Ukuran berkas bukti melebihi batas maksimal unit/sistem.']]);
            }

            $evidencePath = "dynamic/{$unit->id}/retention-evidence/".Str::uuid().'.'.$ext;
            $evidenceName = Str::limit($evidence->getClientOriginalName(), 255, '');
            Storage::disk('local')->put($evidencePath, (string) file_get_contents((string) $evidence->getRealPath()));
        }

        try {
            return DB::transaction(function () use ($unit, $review, $actor, $data, $lockVersion, $decision, $evidencePath, $evidenceName): ArchiveRetentionReview {
                ArchiveItem::whereKey($review->archive_item_id)->lockForUpdate()->firstOrFail();
                $locked = ArchiveRetentionReview::whereKey($review->id)->with('rule')->lockForUpdate()->firstOrFail();

                if ((int) $locked->lock_version !== $lockVersion) {
                    throw new ConflictHttpException('Versi tinjauan retensi telah berubah. Muat ulang halaman sebelum melanjutkan.');
                }

                if (! $locked->rule || ! $locked->rule->isApproved()) {
                    throw ValidationException::withMessages(['rule' => ['Aturan retensi belum disahkan sehingga keputusan tidak dapat dicatat.']]);
                }

                if (ArchiveRetentionReview::where('archive_item_id', $locked->archive_item_id)
                    ->where('status', ArchiveRetentionReview::STATUS_DITAHAN)
                    ->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['review' => ['Tinjauan sedang dalam status Ditahan (Hold). Lepas penahanan terlebih dahulu sebelum mencatat keputusan.']]);
                }

                if ($locked->isDecided()) {
                    throw ValidationException::withMessages(['review' => ['Keputusan penyusutan sudah dicatat dan tidak dapat ditimpa.']]);
                }

                $oldStatus = $locked->status;
                $locked->update([
                    'status' => ArchiveRetentionReview::STATUS_DIPUTUSKAN,
                    'decision' => $decision,
                    'decision_notes' => isset($data['decision_notes']) && trim((string) $data['decision_notes']) !== ''
                        ? trim((string) $data['decision_notes'])
                        : null,
                    'decided_by' => $actor->id,
                    'decided_at' => now()->utc(),
                    'evidence_path' => $evidencePath ?? $locked->evidence_path,
                    'evidence_name' => $evidenceName ?? $locked->evidence_name,
                    'lock_version' => $locked->lock_version + 1,
                ]);

                $this->events->log(
                    action: 'retention_decision_recorded',
                    subjectType: ArchiveRetentionReview::class,
                    subjectId: $locked->id,
                    unitId: $unit->id,
                    oldData: ['status' => $oldStatus],
                    newData: [
                        'status' => ArchiveRetentionReview::STATUS_DIPUTUSKAN,
                        'decision' => $decision,
                        'has_evidence' => $evidencePath !== null,
                        'lock_version' => $locked->lock_version,
                    ],
                    actor: $actor
                );

                return $locked->fresh();
            });
        } catch (\Throwable $e) {
            if ($evidencePath !== null) {
                Storage::disk('local')->delete($evidencePath);
            }
            throw $e;
        }
    }

    public function authorizeReviewItem(ArchiveUnit $unit, ArchiveRetentionReview $review, User $actor): void
    {
        if ((int) $review->unit_id !== (int) $unit->id) {
            abort(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }

        $review->loadMissing(['item', 'item.unit']);
        if (! $review->item || ! Gate::forUser($actor)->allows('viewMetadata', $review->item)) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses dokumen ini.');
        }
    }

    private function resolveTriggerDate(ArchiveItem $item, string $triggerEvent, mixed $exitedAt): ?Carbon
    {
        if ($triggerEvent === ArchiveRetentionRule::TRIGGER_REGISTERED_AT) {
            $dt = $item->registered_at ?? $item->created_at;

            return $dt ? $dt->copy()->timezone('Asia/Makassar')->startOfDay() : null;
        }

        if ($triggerEvent === ArchiveRetentionRule::TRIGGER_TAHUN_DOKUMEN) {
            if (! $item->tahun_dokumen || (int) $item->tahun_dokumen < 1900) {
                return null;
            }

            return Carbon::create((int) $item->tahun_dokumen, 1, 1, 0, 0, 0, 'Asia/Makassar');
        }

        if ($triggerEvent === ArchiveRetentionRule::TRIGGER_EXITED_AT) {
            if ($item->lifecycle !== 'keluar' || ! $exitedAt) {
                return null;
            }

            return Carbon::parse($exitedAt)->timezone('Asia/Makassar')->startOfDay();
        }

        return null;
    }

    private function computeStatus(Carbon $todayWita, Carbon $inactiveOn, Carbon $dueOn): string
    {
        if ($todayWita->lt($inactiveOn)) {
            return ArchiveRetentionReview::STATUS_AKTIF;
        }

        if ($todayWita->lt($dueOn)) {
            return ArchiveRetentionReview::STATUS_INAKTIF;
        }

        return ArchiveRetentionReview::STATUS_USULAN;
    }
}
