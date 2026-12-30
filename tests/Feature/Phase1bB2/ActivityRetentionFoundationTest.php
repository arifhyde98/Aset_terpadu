<?php

namespace Tests\Feature\Phase1bB2;

use App\Models\ActivityRetentionHold;
use App\Services\Phase1bB2\ActivityRetentionFoundationService;
use App\Support\Phase1bB2\B2CandidateSchemaManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivityRetentionFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        B2CandidateSchemaManager::uninstallInIsolatedTestOnly();
        B2CandidateSchemaManager::install(['retention']);
    }

    public function test_policy_defaults_inactive_and_retains_all_records(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-SIPAT',
            'version' => 1,
            'name' => 'Draf Belum Berlaku',
        ]);

        $this->assertFalse($policy->is_active);
        $this->assertNull($policy->retention_days);
        $this->assertSame('Asia/Makassar', $policy->timezone);

        $req = $service->createRequest($policy, 10, ['cutoff_at' => '2025-01-01 00:00:00']);
        $cand = $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 1,
            'module_key' => 'sipat',
            'opd_id' => 5,
            'source_created_at' => '2020-01-01 00:00:00',
        ]);

        $this->assertSame('ineligible', $cand->eligibility_status);
        $this->assertSame('policy_inactive', $cand->exclusion_reason);

        // Versi kebijakan ganda (policy_code, version) ditolak DB
        $this->expectException(QueryException::class);
        $service->createPolicyVersion([
            'policy_code' => 'RET-SIPAT',
            'version' => 1,
            'name' => 'Duplikat Versi',
        ]);
    }

    public function test_maker_checker_enforced_by_application_and_database_trigger(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-MC',
            'version' => 1,
            'name' => 'Uji Maker Checker',
        ]);
        $req = $service->createRequest($policy, 11);

        // 1. Ditolak oleh layanan aplikasi
        $appBlocked = false;
        try {
            $service->approveRequest($req, 11, 'Setujui sendiri');
        } catch (LogicException) {
            $appBlocked = true;
        }
        $this->assertTrue($appBlocked);

        // 2. Ditolak oleh trigger DB saat raw UPDATE
        $dbBlocked = false;
        try {
            DB::table('activity_retention_requests')
                ->where('id', $req->id)
                ->update(['approved_by' => 11, 'status' => 'approved']);
        } catch (QueryException) {
            $dbBlocked = true;
        }
        $this->assertTrue($dbBlocked);

        // 3. Disetujui oleh pengguna berbeda harus berhasil
        $approved = $service->approveRequest($req->fresh(), 22, 'Disetujui pemeriksa independen');
        $this->assertSame('approved', $approved->status);
        $this->assertSame(22, $approved->approved_by);
    }

    public function test_journal_exclusion_unique_candidate_timezone_and_fail_closed_holds(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-EVAL',
            'version' => 1,
            'name' => 'Uji Evaluasi Sintetis',
            'retention_days' => 365,
            'is_active' => true,
            'timezone' => 'Asia/Makassar',
        ]);
        $req = $service->createRequest($policy, 1, [
            'cutoff_at' => '2026-01-01 00:00:00', // 2025-12-31 16:00:00 UTC
            'cutoff_timezone' => 'Asia/Makassar',
        ]);

        // 1. Jurnal administratif ditolak permanen (aplikasi & DB trigger)
        $appJournalBlocked = false;
        try {
            $service->evaluateCandidate($req, [
                'source_table' => 'activity_admin_journals',
                'source_id' => 1,
                'module_key' => 'other',
                'source_created_at' => '2020-01-01 00:00:00',
            ]);
        } catch (InvalidArgumentException) {
            $appJournalBlocked = true;
        }
        $this->assertTrue($appJournalBlocked);

        $dbJournalBlocked = false;
        try {
            DB::table('activity_retention_candidates')->insert([
                'request_id' => $req->id,
                'source_table' => 'activity_admin_journals',
                'source_id' => 1,
                'eligibility_status' => 'candidate',
                'evaluated_at' => now(),
            ]);
        } catch (QueryException) {
            $dbJournalBlocked = true;
        }
        $this->assertTrue($dbJournalBlocked);

        // 2. Timestamp NULL dilindungi
        $nullTs = $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 10,
            'module_key' => 'sipat',
            'opd_id' => 7,
            'source_created_at' => null,
        ]);
        $this->assertSame('protected', $nullTs->eligibility_status);
        $this->assertSame('null_timestamp', $nullTs->exclusion_reason);

        // 3. Modul ambigu dilindungi
        $ambig = $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 11,
            'module_key' => 'other',
            'opd_id' => 7,
            'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('protected', $ambig->eligibility_status);
        $this->assertSame('ambiguous_module', $ambig->exclusion_reason);

        // 4. Batas waktu timezone: 2025-12-31 16:30:00 UTC > 2026-01-01 00:00:00 WITA (16:00 UTC) -> masih dalam jendela!
        $insideWindow = $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 12,
            'module_key' => 'sipat',
            'opd_id' => 7,
            'source_created_at' => '2025-12-31 16:30:00',
            'source_timezone' => 'UTC',
        ]);
        $this->assertSame('ineligible', $insideWindow->eligibility_status);
        $this->assertSame('within_retention_window', $insideWindow->exclusion_reason);

        // 5. Status hold tak dikenal (corrupt/unknown) fail-closed melindungi data
        ActivityRetentionHold::query()->create([
            'hold_code' => 'HLD-' . Str::random(6),
            'scope_type' => 'opd',
            'opd_id' => 88,
            'reason' => 'Pemeriksaan khusus dengan status tak dikenal',
            'status' => 'mystery_status',
            'placed_at' => now(),
        ]);

        $heldOpd = $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 13,
            'module_key' => 'sipat',
            'opd_id' => 88,
            'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('protected', $heldOpd->eligibility_status);
        $this->assertSame('unknown_hold_status', $heldOpd->exclusion_reason);

        // 6. Kandidat unik (request_id, source_table, source_id)
        $this->expectException(QueryException::class);
        $service->evaluateCandidate($req, [
            'source_table' => 'activities',
            'source_id' => 13,
            'module_key' => 'sipat',
            'opd_id' => 88,
            'source_created_at' => '2020-01-01 00:00:00',
        ]);
    }

    public function test_no_retention_endpoints_or_clear_route_enabled(): void
    {
        $routes = collect(Route::getRoutes())->map(fn ($r) => strtolower($r->uri()))->all();
        foreach ($routes as $uri) {
            $this->assertStringNotContainsString('activities/retention', $uri);
            $this->assertStringNotContainsString('activity-retention', $uri);
            $this->assertStringNotContainsString('activity_retention', $uri);
        }
    }

    public function test_director_retention_scope(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'TEST', 'name' => 'Test', 'module_key' => 'sipat',
            'is_active' => true, 'retention_days' => 365,
        ]);
        $request = $service->createRequest($policy, 1, ['opd_id' => 10, 'cutoff_at' => '2025-01-01 00:00:00']);
        $unexpected = [];
        foreach ([
            ['activities', 'sipat', 11],
            ['activities', 'sipat', null],
            ['activities', 'erandis', 10],
            ['unknown_table', 'sipat', 10],
        ] as $i => [$table, $module, $opd]) {
            $candidate = $service->evaluateCandidate($request, [
                'source_table' => $table, 'source_id' => $i + 1, 'module_key' => $module,
                'opd_id' => $opd, 'source_created_at' => '2020-01-01 00:00:00',
            ]);
            if ($candidate->eligibility_status === 'candidate') {
                $unexpected[] = $i + 1;
            }
        }
        $this->assertSame([], $unexpected);
    }

    public function test_valid_in_scope_record_still_becomes_candidate_and_reasons_are_explicit(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-SCOPE-OK', 'name' => 'Test Scope Valid', 'module_key' => 'sipat',
            'is_active' => true, 'retention_days' => 365,
        ]);
        $request = $service->createRequest($policy, 1, ['opd_id' => 10, 'cutoff_at' => '2025-01-01 00:00:00']);

        $valid = $service->evaluateCandidate($request, [
            'source_table' => 'activities', 'source_id' => 100, 'module_key' => 'sipat',
            'opd_id' => 10, 'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('candidate', $valid->eligibility_status);
        $this->assertNull($valid->exclusion_reason);

        $diffOpd = $service->evaluateCandidate($request, [
            'source_table' => 'activities', 'source_id' => 101, 'module_key' => 'sipat',
            'opd_id' => 11, 'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('ineligible', $diffOpd->eligibility_status);
        $this->assertSame('outside_opd_scope', $diffOpd->exclusion_reason);

        $nullOpd = $service->evaluateCandidate($request, [
            'source_table' => 'activities', 'source_id' => 102, 'module_key' => 'sipat',
            'opd_id' => null, 'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('protected', $nullOpd->eligibility_status);
        $this->assertSame('unknown_opd_origin', $nullOpd->exclusion_reason);

        $diffModule = $service->evaluateCandidate($request, [
            'source_table' => 'activities', 'source_id' => 103, 'module_key' => 'erandis',
            'opd_id' => 10, 'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('ineligible', $diffModule->eligibility_status);
        $this->assertSame('outside_module_scope', $diffModule->exclusion_reason);

        $unknownTable = $service->evaluateCandidate($request, [
            'source_table' => 'unknown_table', 'source_id' => 104, 'module_key' => 'sipat',
            'opd_id' => 10, 'source_created_at' => '2020-01-01 00:00:00',
        ]);
        $this->assertSame('protected', $unknownTable->eligibility_status);
        $this->assertSame('unknown_source_table', $unknownTable->exclusion_reason);
    }

    public function test_retention_rejects_ambiguous_identifiers_and_modules(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-ALL', 'name' => 'Test', 'module_key' => 'all',
            'is_active' => true, 'retention_days' => 365,
        ]);
        $request = $service->createRequest($policy, 1, ['opd_id' => 10, 'cutoff_at' => '2025-01-01 00:00:00']);
        $accepted = [];
        foreach ([
            'module_unknown' => [41, 'unknown_module', 10],
            'module_all' => [42, 'all', 10],
            'source_id' => ['43abc', 'sipat', 10],
            'opd_id' => [44, 'sipat', '10abc'],
        ] as $label => [$id, $module, $opd]) {
            try {
                $candidate = $service->evaluateCandidate($request, [
                    'source_table' => 'activities', 'source_id' => $id, 'module_key' => $module,
                    'opd_id' => $opd, 'source_created_at' => '2020-01-01 00:00:00',
                ]);
                if ($candidate->eligibility_status === 'candidate') {
                    $accepted[] = $label;
                }
            } catch (InvalidArgumentException) {
                // Invalid input may also be rejected before persistence.
            }
        }
        $this->assertSame([], $accepted);
    }

    public function test_retention_accepts_valid_numeric_string_ids_under_all_policy(): void
    {
        $service = app(ActivityRetentionFoundationService::class);
        $policy = $service->createPolicyVersion([
            'policy_code' => 'RET-ALL-VALID', 'name' => 'Test Valid Numeric Strings', 'module_key' => 'all',
            'is_active' => true, 'retention_days' => 365,
        ]);
        $request = $service->createRequest($policy, 1, ['opd_id' => 10, 'cutoff_at' => '2025-01-01 00:00:00']);

        $valid = $service->evaluateCandidate($request, [
            'source_table' => 'activities',
            'source_id' => '45',
            'module_key' => 'sipat',
            'opd_id' => '10',
            'source_created_at' => '2020-01-01 00:00:00',
        ]);

        $this->assertSame('candidate', $valid->eligibility_status);
        $this->assertNull($valid->exclusion_reason);
        $this->assertSame(45, $valid->source_id);
        $this->assertSame(10, $valid->opd_id);
    }
}
