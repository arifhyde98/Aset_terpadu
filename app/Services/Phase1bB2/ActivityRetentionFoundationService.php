<?php

namespace App\Services\Phase1bB2;

use App\Models\ActivityRetentionCandidate;
use App\Models\ActivityRetentionHold;
use App\Models\ActivityRetentionPolicy;
use App\Models\ActivityRetentionRequest;
use App\Services\ActivityLogService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Prototipe Tahap 1B Paket B2.3 — Fondasi aturan retensi & penahanan riwayat.
 *
 * TANPA endpoint HTTP, TANPA jadwal otomatis, TANPA penghapusan data sumber.
 * Tanpa keputusan resmi pemilik sistem, kebijakan selalu non-aktif dan
 * seluruh data dipertahankan.
 */
class ActivityRetentionFoundationService
{
    /** @var array<int, string> */
    private const CONCRETE_RECORD_MODULES = [
        'erandis',
        'sipat',
        'elabel',
        'pemanfaatan',
    ];
    /**
     * Membuat versi kebijakan baru (default non-aktif & retention_days null).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createPolicyVersion(array $attributes): ActivityRetentionPolicy
    {
        return ActivityRetentionPolicy::query()->create([
            'policy_code' => (string) $attributes['policy_code'],
            'version' => (int) ($attributes['version'] ?? 1),
            'name' => (string) $attributes['name'],
            'module_key' => (string) ($attributes['module_key'] ?? 'all'),
            'retention_days' => $attributes['retention_days'] ?? null,
            'timezone' => (string) ($attributes['timezone'] ?? config('activity_b2.default_retention_timezone', 'Asia/Makassar')),
            'is_active' => (bool) ($attributes['is_active'] ?? false),
            'legal_basis_reference' => $attributes['legal_basis_reference'] ?? null,
            'created_by' => $attributes['created_by'] ?? null,
            'approved_by' => $attributes['approved_by'] ?? null,
            'effective_at' => $attributes['effective_at'] ?? null,
        ]);
    }

    /**
     * Membuat draf permohonan retensi (belum menyetujui atau menghapus apapun).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createRequest(ActivityRetentionPolicy $policy, int $requestedBy, array $attributes = []): ActivityRetentionRequest
    {
        return ActivityRetentionRequest::query()->create([
            'request_uuid' => (string) Str::uuid(),
            'policy_id' => $policy->id,
            'policy_version' => $policy->version,
            'module_key' => (string) ($attributes['module_key'] ?? $policy->module_key),
            'opd_id' => $attributes['opd_id'] ?? null,
            'cutoff_at' => $attributes['cutoff_at'] ?? null,
            'cutoff_timezone' => (string) ($attributes['cutoff_timezone'] ?? $policy->timezone),
            'status' => 'pending_approval',
            'requested_by' => $requestedBy,
            'approved_by' => null,
            'rejected_by' => null,
            'request_notes' => $attributes['request_notes'] ?? null,
            'decision_notes' => null,
            'requested_at' => Carbon::now('UTC'),
            'decided_at' => null,
        ]);
    }

    /**
     * Persetujuan dengan pemisahan tugas ketat (maker-checker).
     */
    public function approveRequest(ActivityRetentionRequest $request, int $approverId, ?string $notes = null): ActivityRetentionRequest
    {
        if ($approverId === (int) $request->requested_by) {
            throw new LogicException('Pemisahan tugas dilanggar: pemohon tidak boleh menyetujui permohonan retensi sendiri.');
        }

        $request->approved_by = $approverId;
        $request->status = 'approved';
        $request->decision_notes = $notes;
        $request->decided_at = Carbon::now('UTC');
        $request->save();

        return $request;
    }

    /**
     * Mengevaluasi kelayakan satu record secara fail-closed tanpa pernah menghapus sumber.
     *
     * @param  array<string, mixed>  $record
     */
    public function evaluateCandidate(ActivityRetentionRequest $request, array $record): ActivityRetentionCandidate
    {
        $sourceTable = strtolower(trim((string) ($record['source_table'] ?? '')));

        if ($sourceTable === 'activity_admin_journals') {
            throw new InvalidArgumentException('activity_admin_journals dikecualikan permanen dari kandidat retensi.');
        }

        $sourceId = $this->parseStrictPositiveInt($record['source_id'] ?? null, 'source_id');

        $policy = $request->policy()->firstOrFail();
        $moduleKey = isset($record['module_key']) ? strtolower(trim((string) $record['module_key'])) : null;
        $opdId = (array_key_exists('opd_id', $record) && $record['opd_id'] !== null)
            ? $this->parseStrictPositiveInt($record['opd_id'], 'opd_id')
            : null;
        $sourceCreatedAtRaw = $record['source_created_at'] ?? null;
        $sourceTimezone = (string) ($record['source_timezone'] ?? 'UTC');
        $sourceCreatedAt = $sourceCreatedAtRaw !== null ? Carbon::parse((string) $sourceCreatedAtRaw, $sourceTimezone) : null;

        [$status, $reason] = $this->classifyEligibility($policy, $request, $sourceTable, $sourceId, $moduleKey, $opdId, $sourceCreatedAt);

        return ActivityRetentionCandidate::query()->create([
            'request_id' => $request->id,
            'source_table' => $sourceTable,
            'source_id' => $sourceId,
            'module_key' => $moduleKey,
            'opd_id' => $opdId,
            'source_created_at' => $sourceCreatedAt,
            'eligibility_status' => $status,
            'exclusion_reason' => $reason,
            'evaluated_at' => Carbon::now('UTC'),
        ]);
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function classifyEligibility(
        ActivityRetentionPolicy $policy,
        ActivityRetentionRequest $request,
        string $sourceTable,
        int $sourceId,
        ?string $moduleKey,
        ?int $opdId,
        ?Carbon $sourceCreatedAt
    ): array {
        // 1. Kebijakan default tidak aktif -> pertahankan seluruh data.
        if (!$policy->is_active || $policy->retention_days === null) {
            return ['ineligible', 'policy_inactive'];
        }

        // 2. Sumber di luar daftar resmi -> lindungi (fail-closed).
        if (!in_array($sourceTable, ActivityLogService::ALLOWED_SOURCES, true)) {
            return ['protected', 'unknown_source_table'];
        }

        // 3. Timestamp tidak diketahui -> selalu dilindungi.
        if ($sourceCreatedAt === null) {
            return ['protected', 'null_timestamp'];
        }

        // 4. Klasifikasi modul rekaman wajib berupa modul konkret resmi (bukan 'all', 'other', kosong, atau tak dikenal).
        if ($moduleKey === null || $moduleKey === '' || $moduleKey === 'other' || $moduleKey === 'all') {
            return ['protected', 'ambiguous_module'];
        }
        if (!in_array($moduleKey, self::CONCRETE_RECORD_MODULES, true)) {
            return ['protected', 'unknown_module'];
        }

        // 5. Konsistensi sumber terhadap modul.
        if (
            ($sourceTable === ActivityLogService::SOURCE_AUDIT_LOGS && $moduleKey !== 'sipat')
            || ($sourceTable === ActivityLogService::SOURCE_ELABEL && $moduleKey !== 'elabel')
        ) {
            return ['protected', 'source_module_mismatch'];
        }

        // 6. Irisan cakupan modul kebijakan & permohonan.
        $policyModule = strtolower(trim((string) ($policy->module_key ?? 'all')));
        $requestModule = strtolower(trim((string) ($request->module_key ?? 'all')));
        if ($policyModule !== 'all' && $requestModule !== 'all' && $policyModule !== $requestModule) {
            return ['ineligible', 'policy_request_scope_conflict'];
        }
        if ($policyModule !== 'all' && $moduleKey !== $policyModule) {
            return ['ineligible', 'outside_module_scope'];
        }
        if ($requestModule !== 'all' && $moduleKey !== $requestModule) {
            return ['ineligible', 'outside_module_scope'];
        }

        // 7. Cakupan OPD permohonan (OPD asal kosong saat dibatasi OPD -> fail-closed protected).
        if ($request->opd_id !== null) {
            if ($opdId === null) {
                return ['protected', 'unknown_opd_origin'];
            }
            if ((int) $opdId !== (int) $request->opd_id) {
                return ['ineligible', 'outside_opd_scope'];
            }
        }

        // 8. Cek hold (fail-closed: status tak dikenal juga melindungi record).
        $holds = ActivityRetentionHold::query()->get();
        foreach ($holds as $hold) {
            if (!$this->holdAppliesTo($hold, $sourceTable, $sourceId, $moduleKey, $opdId)) {
                continue;
            }
            $holdStatus = strtolower(trim((string) $hold->status));
            if ($holdStatus === 'released') {
                continue;
            }
            if ($holdStatus === 'active') {
                return ['protected', 'active_hold'];
            }
            // Status tidak dikenal / korup -> fail-closed!
            return ['protected', 'unknown_hold_status'];
        }

        // 5. Evaluasi batas waktu (normalisasi timezone cutoff ke UTC).
        if ($request->cutoff_at === null) {
            return ['ineligible', 'cutoff_not_set'];
        }

        $cutoffUtc = Carbon::parse($request->cutoff_at->format('Y-m-d H:i:s'), $request->cutoff_timezone)->utc();
        $sourceUtc = $sourceCreatedAt->copy()->utc();

        if ($sourceUtc->greaterThanOrEqualTo($cutoffUtc)) {
            return ['ineligible', 'within_retention_window'];
        }

        return ['candidate', null];
    }

    private function holdAppliesTo(
        ActivityRetentionHold $hold,
        string $sourceTable,
        int $sourceId,
        ?string $moduleKey,
        ?int $opdId
    ): bool {
        return match (strtolower(trim((string) $hold->scope_type))) {
            'global' => true,
            'module' => $hold->module_key !== null && strtolower($hold->module_key) === $moduleKey,
            'opd' => $hold->opd_id !== null && $opdId !== null && (int) $hold->opd_id === $opdId,
            'record' => $hold->source_table === $sourceTable && (int) $hold->source_id === $sourceId,
            default => true, // Cakupan tak dikenal -> fail-closed!
        };
    }

    private function parseStrictPositiveInt(mixed $value, string $field): int
    {
        if (is_int($value)) {
            if ($value <= 0) {
                throw new InvalidArgumentException("{$field} harus berupa bilangan bulat positif.");
            }
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (preg_match('/^[1-9][0-9]*$/', $trimmed) === 1) {
                return (int) $trimmed;
            }
        }

        throw new InvalidArgumentException("{$field} tidak valid: harus berupa bilangan bulat positif murni.");
    }
}
