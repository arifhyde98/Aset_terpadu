<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchivePilotUnitGateTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('archives.enabled', true);
        config()->set('archives.pilot_unit_ids', []);
    }

    public function test_create_unit_never_sets_activated_at_and_preparation_works_before_activation(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);

        // createUnit mengabaikan activated_at meskipun dikirimkan dalam payload
        $unit = app(ArchiveUnitService::class)->createUnit([
            'opd_id' => $opd->id,
            'kode' => 'BID-ASET',
            'nama' => 'Bidang Aset',
            'active' => true,
            'activated_at' => now()->toIso8601String(),
        ], $superadmin);

        $this->assertNull($unit->fresh()->activated_at);

        // Superadmin dapat menyelesaikan persiapan (ubah unit & tugaskan anggota) sebelum aktivasi
        $this->actingAs($superadmin)
            ->patchJson(route('elabel.dynamic.units.update', $unit), [
                'nama' => 'Bidang Aset Daerah',
                'activated_at' => now()->toIso8601String(),
            ])
            ->assertOk();

        $this->assertNull($unit->fresh()->activated_at);

        $this->actingAs($superadmin)
            ->putJson(route('elabel.dynamic.units.members.sync', $unit), [
                'user_ids' => [$petugas->id],
            ])
            ->assertOk();

        // Membuka dashboard & katalog tidak pernah mengisi activated_at secara otomatis
        config()->set('archives.pilot_unit_ids', [$unit->id]);

        $this->actingAs($petugas)
            ->get(route('elabel.dashboard'))
            ->assertOk()
            ->assertSee('Belum Ada Penugasan Unit Pengelola Arsip');

        $this->actingAs($petugas)
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();

        // Web request ke katalog dialihkan ke dashboard (tanpa redirect loop)
        $this->actingAs($petugas)
            ->get(route('elabel.dynamic.catalog.index'))
            ->assertRedirect(route('elabel.dashboard'));

        $this->assertNull($unit->fresh()->activated_at);
    }

    public function test_explicit_superadmin_activation_is_authorized_idempotent_and_logged_once(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $adminArsip = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);
        $unit = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'BID-ASET', 'nama' => 'Bidang Aset', 'active' => true]);

        // Non-Superadmin tidak boleh mengaktivasi unit
        $this->actingAs($admin)->post(route('elabel.dynamic.units.activate', $unit))->assertRedirect(route('home'));
        $this->actingAs($adminArsip)->post(route('elabel.dynamic.units.activate', $unit))->assertForbidden();
        $this->assertNull($unit->fresh()->activated_at);

        // Aktivasi eksplisit pertama oleh Superadmin
        $first = $this->actingAs($superadmin)
            ->postJson(route('elabel.dynamic.units.activate', $unit))
            ->assertOk()
            ->assertJsonPath('already_activated', false);

        $firstActivatedAt = $unit->fresh()->activated_at;
        $this->assertNotNull($firstActivatedAt);
        $this->assertSame(1, ArchiveEvent::where('action', 'unit_activated')->where('subject_id', $unit->id)->count());

        // Aktivasi ulang bersifat idempoten: timestamp tetap sama & tidak ada event ganda
        $this->actingAs($superadmin)
            ->postJson(route('elabel.dynamic.units.activate', $unit))
            ->assertOk()
            ->assertJsonPath('already_activated', true);

        $this->assertTrue($firstActivatedAt->equalTo($unit->fresh()->activated_at));
        $this->assertSame(1, ArchiveEvent::where('action', 'unit_activated')->where('subject_id', $unit->id)->count());

        // Mematikan sakelar fitur tidak menghapus activated_at
        config()->set('archives.enabled', false);
        $this->assertNotNull($unit->fresh()->activated_at);
    }

    public function test_empty_pilot_list_non_pilot_unit_and_revoked_session_are_blocked(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugasA = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD', 'singkatan' => 'BPKAD']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-A', 'nama' => 'Unit A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'UNIT-B', 'nama' => 'Unit B', 'active' => true, 'activated_at' => now()->utc()]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugasA->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugasA->id], $superadmin);

        // 1. Daftar pilot kosong menutup akses baru walau sakelar global hidup & unit sudah diaktivasi
        config()->set('archives.pilot_unit_ids', []);
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.index'))->assertForbidden();
        $this->actingAs($petugasA)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])->assertForbidden();
        $this->assertTrue(ArchiveEvent::where('action', 'pilot_unit_denied')->where('actor_id', $petugasA->id)->exists());

        // 2. Hanya Unit A masuk pilot: Unit A lulus 200, Unit B ditolak 403
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        $this->actingAs($petugasA)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])->assertOk();
        $this->actingAs($petugasA)->getJson(route('elabel.dynamic.catalog.index'))->assertOk();
        $this->actingAs($petugasA)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])->assertForbidden();

        // 3. Jika Unit A dicabut dari daftar pilot, sesi yang masih memegang Unit A langsung ditolak
        config()->set('archives.pilot_unit_ids', [$unitB->id]);
        $this->actingAs($petugasA)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();

        // 4. Kembalikan Unit A ke pilot lalu cabut penugasan petugasA -> langsung ditolak
        config()->set('archives.pilot_unit_ids', [$unitA->id]);
        $unitService->syncMembers($unitA, [], $superadmin);
        $this->actingAs($petugasA)
            ->withSession([ArchiveUnitContext::SESSION_KEY => $unitA->id])
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();
    }

    public function test_f1_stale_form_rejected_after_pilot_removal_without_silently_saving_to_another_unit(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD F1', 'singkatan' => 'BF1']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'F1-A', 'nama' => 'Unit F1 A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'F1-B', 'nama' => 'Unit F1 B', 'active' => true, 'activated_at' => now()->utc()]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugas->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugas->id], $superadmin);

        // Kedua unit masuk pilot, petugas memilih Unit A dan membuka halaman formulir ruangan
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertOk();

        $this->actingAs($petugas)
            ->get(route('elabel.dynamic.rooms.index'))
            ->assertOk()
            ->assertSee('name="_archive_unit_id" value="'.$unitA->id.'"', false);

        // Unit A dikeluarkan dari daftar pilot; hanya Unit B yang tersisa
        config()->set('archives.pilot_unit_ids', [$unitB->id]);

        // Katalog ditolak dan tidak boleh otomatis berpindah ke Unit B
        $this->actingAs($petugas)
            ->getJson(route('elabel.dynamic.catalog.index'))
            ->assertForbidden();

        // Pengiriman formulir lama DENGAN _archive_unit_id=UnitA ditolak tanpa menulis ke Unit B
        $this->actingAs($petugas)
            ->post(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitA->id,
                'kode' => 'R-STALE-1',
                'nama' => 'Ruang Stale 1',
            ])
            ->assertRedirect(route('elabel.dashboard'))
            ->assertSessionHas('error');

        // Pengiriman formulir lama TANPA _archive_unit_id sekalipun tetap ditolak karena sesi wajib pilih ulang
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                'kode' => 'R-STALE-2',
                'nama' => 'Ruang Stale 2',
            ])
            ->assertForbidden();

        $this->assertSame(0, ArchiveRoom::whereIn('unit_id', [$unitA->id, $unitB->id])->count());

        // Setelah petugas secara eksplisit memilih ulang Unit B, formulir baru pada Unit B berhasil disimpan
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])
            ->assertOk();

        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitB->id,
                'kode' => 'R-UNIT-B',
                'nama' => 'Ruang Resmi B',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('archive_rooms', [
            'unit_id' => $unitB->id,
            'kode' => 'R-UNIT-B',
        ]);
        $this->assertDatabaseMissing('archive_rooms', [
            'unit_id' => $unitA->id,
        ]);
    }

    public function test_f1_two_browser_tabs_unit_switch_tampering_and_revocation_reject_stale_writes(): void
    {
        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD Tab', 'singkatan' => 'BTB']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'TAB-A', 'nama' => 'Unit Tab A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'TAB-B', 'nama' => 'Unit Tab B', 'active' => true, 'activated_at' => now()->utc()]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugas->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugas->id], $superadmin);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        // Tab 1 aktif di Unit A
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])
            ->assertOk();

        // Tab 2 memindahkan sesi aktif ke Unit B
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])
            ->assertOk();

        // Tab 1 mengirim formulir lama (_archive_unit_id = Unit A) -> ditolak 409 Conflict (JSON) & redirect error (Web)
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitA->id,
                'kode' => 'R-TAB1-JSON',
                'nama' => 'Ruang Tab 1 JSON',
            ])
            ->assertStatus(409);

        $this->actingAs($petugas)
            ->post(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitA->id,
                'kode' => 'R-TAB1-WEB',
                'nama' => 'Ruang Tab 1 Web',
            ])
            ->assertRedirect(route('elabel.dashboard'))
            ->assertSessionHas('error');

        // Header X-Archive-Unit-Id yang dimanipulasi ke Unit A juga ditolak 409
        $this->actingAs($petugas)
            ->withHeader('X-Archive-Unit-Id', (string) $unitA->id)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                'kode' => 'R-HDR',
                'nama' => 'Ruang Header Manipulasi',
            ])
            ->assertStatus(409);

        $this->assertSame(0, ArchiveRoom::whereIn('unit_id', [$unitA->id, $unitB->id])->count());
        $this->assertTrue(ArchiveEvent::where('action', 'stale_unit_context_denied')->where('actor_id', $petugas->id)->exists());

        // Pencabutan penugasan Unit B -> penulisan berikutnya ditolak 403 tanpa fallback otomatis ke Unit A
        $unitService->syncMembers($unitB, [], $superadmin);

        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitB->id,
                'kode' => 'R-REVOKED',
                'nama' => 'Ruang Dicabut',
            ])
            ->assertForbidden();

        $this->assertSame(0, ArchiveRoom::whereIn('unit_id', [$unitA->id, $unitB->id])->count());
    }

    public function test_f1_missing_invalid_and_conflicting_unit_context_are_rejected_without_saving_data_or_files(): void
    {
        Storage::fake('local');

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $petugas = User::factory()->create(['role' => UserRole::ADMIN_ARSIP]);
        $opd = Opd::create(['nama' => 'BPKAD F1 Strict', 'singkatan' => 'BF1S']);

        $unitA = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'STR-A', 'nama' => 'Unit Strict A', 'active' => true, 'activated_at' => now()->utc()]);
        $unitB = ArchiveUnit::create(['opd_id' => $opd->id, 'kode' => 'STR-B', 'nama' => 'Unit Strict B', 'active' => true, 'activated_at' => now()->utc()]);

        $unitService = app(ArchiveUnitService::class);
        $unitService->syncMembers($unitA, [$petugas->id], $superadmin);
        $unitService->syncMembers($unitB, [$petugas->id], $superadmin);
        config()->set('archives.pilot_unit_ids', [$unitA->id, $unitB->id]);

        $typeB = app(ArchiveTypeVersionService::class)->createType($unitB, [
            'kode' => 'STR-DOC',
            'nama' => 'Dokumen Strict',
            'schema_fields' => [],
        ], $petugas);

        // Tab 1 aktif di Unit A, lalu Tab 2 berpindah ke Unit B
        $this->actingAs($petugas)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitA->id])->assertOk();
        $this->actingAs($petugas)->postJson(route('elabel.dynamic.active-unit'), ['unit_id' => $unitB->id])->assertOk();

        // 1. Formulir lama TANPA penanda unit (JSON & Web) WAJIB ditolak 409/redirect tanpa menulis ke Unit B
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                'kode' => 'R-MISSING-JSON',
                'nama' => 'Ruang Tanpa Penanda JSON',
            ])
            ->assertStatus(409);

        $this->actingAs($petugas)
            ->post(route('elabel.dynamic.rooms.store'), [
                'kode' => 'R-MISSING-WEB',
                'nama' => 'Ruang Tanpa Penanda Web',
            ])
            ->assertRedirect(route('elabel.dashboard'))
            ->assertSessionHas('error');

        // 2. Penanda kosong atau tidak valid (0, negatif, string non-angka) ditolak 409
        foreach (['', '0', '-3', 'abc'] as $invalidValue) {
            $this->actingAs($petugas)
                ->postJson(route('elabel.dynamic.rooms.store'), [
                    '_archive_unit_id' => $invalidValue,
                    'kode' => 'R-INV-'.md5($invalidValue),
                    'nama' => 'Ruang Invalid',
                ])
                ->assertStatus(409);
        }

        // 3. Body dan header saling bertentangan ditolak 409
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitB->id,
                'kode' => 'R-CONFLICT',
                'nama' => 'Ruang Konflik Header Body',
            ], ['X-Archive-Unit-Id' => (string) $unitA->id])
            ->assertStatus(409);

        // 4. Unggahan file tanpa penanda unit ditolak 409 tanpa membuat baris maupun menyimpan file
        $this->actingAs($petugas)
            ->post(route('elabel.dynamic.register.store'), [
                'archive_type_id' => $typeB->id,
                'medium' => 'elektronik',
                'nomor_dokumen' => 'NO-CTX-001',
                'nama_dokumen' => 'Dokumen Tanpa Konteks',
                'file' => UploadedFile::fake()->createWithContent('no-ctx.pdf', "%PDF-1.4\nTEST\n%%EOF\n"),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409);

        $this->assertSame(0, ArchiveRoom::whereIn('unit_id', [$unitA->id, $unitB->id])->count());
        $this->assertSame(0, ArchiveItem::whereIn('unit_id', [$unitA->id, $unitB->id])->count());
        $this->assertSame([], Storage::disk('local')->allFiles("dynamic/{$unitA->id}"));
        $this->assertSame([], Storage::disk('local')->allFiles("dynamic/{$unitB->id}"));

        // 5. Kiriman dengan penanda Unit B yang valid berhasil tersimpan ke Unit B
        $this->actingAs($petugas)
            ->postJson(route('elabel.dynamic.rooms.store'), [
                '_archive_unit_id' => $unitB->id,
                'kode' => 'R-VALID-B',
                'nama' => 'Ruang Valid Unit B',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('archive_rooms', ['unit_id' => $unitB->id, 'kode' => 'R-VALID-B']);
        $this->assertDatabaseMissing('archive_rooms', ['unit_id' => $unitA->id]);
    }

    public function test_f3_activation_timestamp_is_consistent_across_utc_storage_json_events_and_wita_view(): void
    {
        $this->assertSame('Asia/Makassar', config('app.timezone'));

        $superadmin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $opd = Opd::create(['nama' => 'BPKAD TZ', 'singkatan' => 'BTZ']);
        $unit = ArchiveUnit::create([
            'opd_id' => $opd->id,
            'kode' => 'UNIT-TZ',
            'nama' => 'Unit Uji Waktu',
            'active' => true,
        ]);

        try {
            // Simulasi batas pergantian tanggal WITA: 22 Des 2026 01:30 WITA = 21 Des 2026 17:30 UTC
            Carbon::setTestNow(Carbon::create(2026, 12, 22, 1, 30, 0, 'Asia/Makassar'));

            $response = $this->actingAs($superadmin)
                ->postJson(route('elabel.dynamic.units.activate', $unit))
                ->assertOk()
                ->assertJsonPath('already_activated', false);

            // 1. Nilai mentah di database tersimpan dalam UTC
            $rawActivatedAt = DB::table('archive_units')->where('id', $unit->id)->value('activated_at');
            $this->assertSame('2026-12-21 17:30:00', $rawActivatedAt);

            // 2. Pembacaan model mengembalikan instant UTC yang akurat & konversi WITA tepat 22/12/2026 01:30
            $freshUnit = $unit->fresh();
            $this->assertSame('2026-12-21 17:30:00', $freshUnit->activated_at->copy()->utc()->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-22 01:30:00', $freshUnit->activated_at->copy()->timezone('Asia/Makassar')->format('Y-m-d H:i:s'));

            // 3. JSON response konsisten dengan UTC
            $jsonActivatedAt = $response->json('data.activated_at');
            $this->assertSame('2026-12-21 17:30:00', Carbon::parse($jsonActivatedAt)->utc()->format('Y-m-d H:i:s'));

            // 4. archive_events konsisten dengan UTC
            $event = ArchiveEvent::where('action', 'unit_activated')->where('subject_id', $unit->id)->firstOrFail();
            $this->assertSame('2026-12-21 17:30:00', Carbon::parse($event->new_data['activated_at'])->utc()->format('Y-m-d H:i:s'));
            $this->assertSame('2026-12-21 17:30:00', $event->occurred_at->copy()->utc()->format('Y-m-d H:i:s'));

            // 5. Tampilan Menu 29 (WITA) menampilkan 22/12/2026, bukan 21/12/2026
            $this->actingAs($superadmin)
                ->get(route('elabel.dynamic.units.index'))
                ->assertOk()
                ->assertSee('Diaktivasi 22/12/2026')
                ->assertDontSee('Diaktivasi 21/12/2026');

            // 6. Aktivasi ulang 2 jam kemudian mempertahankan waktu asli dan tidak membuat event baru
            Carbon::setTestNow(Carbon::create(2026, 12, 22, 3, 30, 0, 'Asia/Makassar'));
            $this->actingAs($superadmin)
                ->postJson(route('elabel.dynamic.units.activate', $unit))
                ->assertOk()
                ->assertJsonPath('already_activated', true);

            $this->assertSame('2026-12-21 17:30:00', $unit->fresh()->activated_at->copy()->utc()->format('Y-m-d H:i:s'));
            $this->assertSame(1, ArchiveEvent::where('action', 'unit_activated')->where('subject_id', $unit->id)->count());
        } finally {
            Carbon::setTestNow();
        }
    }
}
