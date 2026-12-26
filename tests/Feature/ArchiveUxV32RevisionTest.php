<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\ArchiveLocalNavigation;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ArchiveUxV32RevisionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
    }

    public function test_f05_r1_overdue_parameter_boolean_consistency_across_html_json_tabs_and_banners(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD V32 F05R1', 'singkatan' => 'V32-F05']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-V32-F05',
            'nama' => 'Bidang Aset V32 F05',
            'active' => true,
            'activated_at' => now()->utc(),
        ]);
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        $type = app(ArchiveTypeVersionService::class)->createType($unit, [
            'kode' => 'SK-V32-F05',
            'nama' => 'Surat Keputusan V32 F05',
            'schema_json' => ['fields' => []],
        ], $superadmin);

        $item = ArchiveItem::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'register_no' => 'REG-V32-F05-001',
            'nomor_dokumen' => 'SK/V32/001',
            'nama_dokumen' => 'Dokumen Permintaan Scan V32',
            'medium' => 'fisik',
            'lifecycle' => 'aktif',
            'access_level' => 'internal',
        ]);

        ArchiveLoan::create([
            'archive_item_id' => $item->id,
            'jenis_layanan' => 'scan_digital',
            'requester_user_id' => $superadmin->id,
            'requester_name' => $superadmin->name,
            'keperluan' => 'Permintaan scan tidak terlambat V32',
            'status_persetujuan' => 'pending',
        ]);

        $headers = ['X-Archive-Unit-Id' => (string) $unit->id];
        $overdueSubtitle = 'Daftar pinjaman fisik aktif yang melewati tanggal jatuh tempo hari ini (WITA) dan belum dikembalikan.';
        $overdueBanner = 'Hanya menampilkan pinjaman fisik aktif yang melewati jatuh tempo (WITA).';

        // 1. Nilai falsy: '', '0', 'false', 'off', 'no' harus setara filter mati (total = 1 scan)
        foreach (['', '0', 'false', 'off', 'no'] as $rawFalsy) {
            $query = ['overdue' => $rawFalsy];

            $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', $query))
                ->assertOk()
                ->assertJsonPath('total', 1);

            $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.services.index', $query))
                ->assertOk()
                ->assertSee('Permintaan Dokumen')
                ->assertSee('Permintaan scan tidak terlambat V32')
                ->assertDontSee('Pinjaman Fisik Terlambat (WITA)')
                ->assertDontSee($overdueSubtitle)
                ->assertDontSee($overdueBanner);

            $tabs = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id)['tabs'];
            $active = array_values(array_filter($tabs, static fn (array $t): bool => $t['active']));
            $this->assertCount(1, $active);
            $this->assertSame('Semua Permintaan', $active[0]['label'], "Tab mismatch for overdue={$rawFalsy}");
        }

        // 2. Nilai truthy: '1', 'true', 'yes', 'on' harus setara filter aktif (total = 0 terlambat)
        foreach (['1', 'true', 'yes', 'on'] as $rawTruthy) {
            $query = ['overdue' => $rawTruthy];

            $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', $query))
                ->assertOk()
                ->assertJsonPath('total', 0);

            $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.services.index', $query))
                ->assertOk()
                ->assertSee('Pinjaman Fisik Terlambat (WITA)')
                ->assertSee($overdueSubtitle)
                ->assertSee($overdueBanner)
                ->assertDontSee('Permintaan scan tidak terlambat V32');

            $tabs = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id)['tabs'];
            $active = array_values(array_filter($tabs, static fn (array $t): bool => $t['active']));
            $this->assertCount(1, $active);
            $this->assertSame('Sedang Dipinjam', $active[0]['label'], "Tab mismatch for overdue={$rawTruthy}");
        }

        // 3. Kombinasi dengan status=returned, jenis_layanan=scan_digital, rentang tanggal, dan alamat lama
        $comboCases = [
            [
                'query' => ['status' => 'returned', 'overdue' => 'false'],
                'expectedTotal' => 0,
                'title' => 'Arsip Dikembalikan',
                'activeTab' => 'Dikembalikan',
                'expectOverdueBanner' => false,
            ],
            [
                'query' => ['jenis_layanan' => 'scan_digital', 'overdue' => 'off'],
                'expectedTotal' => 1,
                'title' => 'Permintaan Scan Digital',
                'activeTab' => 'Semua Permintaan',
                'expectOverdueBanner' => false,
            ],
            [
                'query' => [
                    'jenis_layanan' => 'scan_digital',
                    'date_from' => now()->subDay()->toDateString(),
                    'date_to' => now()->addDay()->toDateString(),
                    'overdue' => 'no',
                ],
                'expectedTotal' => 1,
                'title' => 'Permintaan Scan Digital',
                'activeTab' => 'Semua Permintaan',
                'expectOverdueBanner' => false,
            ],
            [
                // Alamat lama dari dashboard widget
                'query' => ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => '1'],
                'expectedTotal' => 0,
                'title' => 'Pinjaman Fisik Terlambat (WITA)',
                'activeTab' => 'Sedang Dipinjam',
                'expectOverdueBanner' => true,
            ],
        ];

        foreach ($comboCases as $case) {
            $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->getJson(route('elabel.dynamic.services.index', $case['query']))
                ->assertOk()
                ->assertJsonPath('total', $case['expectedTotal']);

            $res = $this->actingAs($superadmin)
                ->withHeaders($headers)
                ->get(route('elabel.dynamic.services.index', $case['query']))
                ->assertOk()
                ->assertSee($case['title']);

            if ($case['expectOverdueBanner']) {
                $res->assertSee($overdueBanner);
            } else {
                $res->assertDontSee($overdueBanner);
                $res->assertDontSee('Pinjaman Fisik Terlambat (WITA)');
            }

            $tabs = app(ArchiveLocalNavigation::class)->forSection('services', request(), $unit->id)['tabs'];
            $active = array_values(array_filter($tabs, static fn (array $t): bool => $t['active']));
            $this->assertCount(1, $active);
            $this->assertSame($case['activeTab'], $active[0]['label'], 'Combo tab mismatch for '.json_encode($case['query']));
        }
    }
}
