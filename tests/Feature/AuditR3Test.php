<?php

namespace Tests\Feature;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\AsetTanah;
use App\Models\Bangunan;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use App\Models\Pemanfaatan\PemanfaatanTahapan;
use App\Models\User;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Tes regresi permanen hasil pembalikan ekspektasi & perluasan Audit R3
 * (docs/audit/pemanfaatan/r3/AUDIT-R3.md — R3-01 s/d R3-04).
 */
class AuditR3Test extends TestCase
{
    use DatabaseTransactions;

    private Opd $opdA;
    private Opd $opdB;
    private User $admin;
    private User $opdUserA;
    private PemanfaatanMitra $mitra;

    protected function setUp(): void
    {
        parent::setUp();

        $this->opdA = Opd::create(['nama' => 'Dinas Uji Pemanfaatan A', 'singkatan' => 'DUP-A', 'aktif' => true]);
        $this->opdB = Opd::create(['nama' => 'Dinas Uji Pemanfaatan B', 'singkatan' => 'DUP-B', 'aktif' => true]);

        $this->admin = User::create([
            'name' => 'Admin Uji Pemanfaatan',
            'email' => 'admin.auditr3@test.local',
            'password' => Hash::make('secret123'),
            'role' => UserRole::ADMIN,
        ]);

        $this->opdUserA = User::create([
            'name' => 'Operator OPD A',
            'email' => 'opda.auditr3@test.local',
            'password' => Hash::make('secret123'),
            'role' => UserRole::OPD,
            'opd_id' => $this->opdA->id,
        ]);

        $this->mitra = PemanfaatanMitra::create([
            'jenis_mitra' => 'swasta_badan_usaha',
            'nama_mitra' => 'PT Mitra Donggala Sejahtera',
            'aktif' => true,
            'created_by' => $this->admin->id,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createActiveContract(
        int $opdId,
        float $nilai,
        BentukPemanfaatan $bentuk = BentukPemanfaatan::SEWA,
        string $mulai = '2026-01-01',
        string $selesai = '2027-12-31',
        ?array $objekOverride = null
    ): PemanfaatanBmd {
        $service = app(PemanfaatanService::class);

        return $service->createPemanfaatan([
            'opd_id' => $opdId,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => $bentuk->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Kontrak Uji ' . $bentuk->shortLabel(),
            'nomor_perjanjian' => 'NO-UJI-' . random_int(1000, 9999),
            'tanggal_perjanjian' => $mulai,
            'tanggal_mulai' => $mulai,
            'tanggal_selesai' => $selesai,
            'nilai_sewa_atau_kontribusi' => $nilai,
            'pola_pembayaran' => $bentuk->hasImbalan() ? 'sekaligus' : 'tanpa_imbalan',
            'status' => StatusPemanfaatan::AKTIF->value,
        ], $objekOverride ?? [[
            'jenis_aset' => 'tanah',
            'nama_objek_snapshot' => 'Tanah Uji ' . random_int(100, 999),
            'lingkup_pemanfaatan' => 'seluruhnya',
        ]], $this->admin);
    }

    /**
     * @return array{0: PemanfaatanBmd, 1: PemanfaatanBmd}
     */
    private function createParentAndSuccessorPair(): array
    {
        Carbon::setTestNow('2027-10-15');
        $parent = $this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI, '2025-01-01', '2027-12-31');

        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Pelayanan publik',
            'nomor_perjanjian' => 'EXT-R3-' . random_int(100, 999),
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasNoErrors();

        return [$parent->fresh(), PemanfaatanBmd::where('parent_id', $parent->id)->firstOrFail()];
    }

    /**
     * R3-01 (pembalikan ekspektasi test_successor_edit_overlap + batas sehari sebelum, sama, sesudah, edit induk & histori).
     */
    public function test_successor_edit_overlap_and_parent_edit_boundaries(): void
    {
        Carbon::setTestNow('2027-10-15');
        $parent = $this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI, '2025-01-01', '2027-12-31');

        // 1. Perpanjangan: sehari sebelum akhir induk (2027-12-30) -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Uji sehari sebelum akhir induk',
            'nomor_perjanjian' => 'EXT-BEFORE',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2027-12-30',
            'tanggal_selesai' => '2029-12-30',
        ])->assertSessionHasErrors('tanggal_mulai');

        // 2. Perpanjangan: tanggal sama dengan akhir induk (2027-12-31) -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Uji tanggal sama dengan akhir induk',
            'nomor_perjanjian' => 'EXT-SAME',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2027-12-31',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasErrors('tanggal_mulai');

        // 3. Perpanjangan: sehari sesudah akhir induk (2028-01-01) -> DITERIMA
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Pelayanan publik',
            'nomor_perjanjian' => 'EXT-VALID-R3',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasNoErrors();

        $next = PemanfaatanBmd::where('parent_id', $parent->id)->firstOrFail();
        $nextTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count();
        $baseNextPayload = $next->only(['opd_id', 'mitra_id', 'judul_peruntukan', 'nomor_perjanjian', 'pola_pembayaran']) + [
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'pinjam_pakai',
            'status' => 'disetujui',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_selesai' => '2029-12-31',
            'objek' => [['jenis_aset' => 'tanah', 'nama_objek_snapshot' => 'Tanah Uji', 'lingkup_pemanfaatan' => 'seluruhnya']],
        ];

        // 4. Edit penerus: sehari sebelum (2027-12-30) & tanggal sama (2027-12-31) -> DITOLAK, data & histori tetap utuh
        foreach (['2027-12-01', '2027-12-30', '2027-12-31'] as $invalidStart) {
            $this->actingAs($this->admin)
                ->put(route('pemanfaatan.update', $next), $baseNextPayload + ['tanggal_mulai' => $invalidStart])
                ->assertSessionHasErrors('tanggal_mulai');

            $this->assertSame('2028-01-01', $next->fresh()->tanggal_mulai->toDateString());
            $this->assertSame($nextTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());
        }

        // 5. Edit penerus: sehari sesudah (2028-01-01) & lebih lambat (2028-01-02) -> DITERIMA
        $this->actingAs($this->admin)
            ->put(route('pemanfaatan.update', $next), $baseNextPayload + ['tanggal_mulai' => '2028-01-02'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2028-01-02', $next->fresh()->tanggal_mulai->toDateString());

        $this->actingAs($this->admin)
            ->put(route('pemanfaatan.update', $next), $baseNextPayload + ['tanggal_mulai' => '2028-01-01'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2028-01-01', $next->fresh()->tanggal_mulai->toDateString());

        // 6. Edit induk: memperpanjang akhir induk menabrak penerus (2028-01-01 sama / 2028-01-15 lewat) -> DITOLAK, data & histori utuh
        $parentTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count();
        $baseParentPayload = $parent->only(['opd_id', 'mitra_id', 'judul_peruntukan', 'nomor_perjanjian', 'pola_pembayaran']) + [
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'pinjam_pakai',
            'status' => 'aktif',
            'tanggal_perjanjian' => '2025-01-01',
            'tanggal_mulai' => '2025-01-01',
            'alasan_koreksi' => 'Uji koreksi tanggal akhir induk menabrak penerus',
            'objek' => [['jenis_aset' => 'tanah', 'nama_objek_snapshot' => 'Tanah Uji Induk', 'lingkup_pemanfaatan' => 'seluruhnya']],
        ];

        foreach (['2028-01-01', '2028-01-15'] as $collidingEnd) {
            $this->actingAs($this->admin)
                ->put(route('pemanfaatan.update', $parent), $baseParentPayload + ['tanggal_selesai' => $collidingEnd])
                ->assertSessionHasErrors('tanggal_selesai');

            $this->assertSame('2027-12-31', $parent->fresh()->tanggal_selesai->toDateString());
            $this->assertSame($parentTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        }

        // 7. Edit induk: memajukan akhir induk ke 2027-12-30 (masih sebelum mulai penerus 2028-01-01) -> DITERIMA
        $this->actingAs($this->admin)
            ->put(route('pemanfaatan.update', $parent), $baseParentPayload + ['tanggal_selesai' => '2027-12-30'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-12-30', $parent->fresh()->tanggal_selesai->toDateString());
        $this->assertSame($parentTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
    }

    /**
     * R3-02: Aktivasi melalui perintah Artisan aktual sebelum, tepat, sesudah tanggal efektif,
     * serta idempotensi eksekusi berulang dan invalidasi cache.
     */
    public function test_artisan_successor_activation_lifecycle_and_idempotency(): void
    {
        [$parent, $next] = $this->createParentAndSuccessorPair();

        // 1. Sebelum tanggal efektif (2027-12-31): tidak diaktifkan
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2027-12-31'])
            ->assertSuccessful();

        $this->assertSame(StatusPemanfaatan::AKTIF, $parent->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $next->fresh()->status);

        // Hangatkan cache dashboard untuk memverifikasi invalidasi cache saat aktivasi
        $service = app(PemanfaatanService::class);
        $globalKey = $service->resolveCacheKey($this->admin);
        $opdKey = $service->resolveCacheKey($this->opdUserA);
        Cache::put($globalKey, ['stale' => true], 600);
        Cache::put($opdKey, ['stale' => true], 600);

        $parentTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count();
        $nextTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count();

        // 2. Tepat pada tanggal efektif (2028-01-01): aktifkan secara atomik, catat histori sistem, bersihkan cache
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])
            ->assertSuccessful();

        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parent->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $next->fresh()->status);
        $this->assertSame($parentTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());
        $this->assertFalse(Cache::has($globalKey));
        $this->assertFalse(Cache::has($opdKey));

        // 3. Eksekusi berulang (2028-01-01 & 2028-01-05): idempoten, tidak menggandakan histori atau mengubah status
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])
            ->assertSuccessful();
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-05'])
            ->assertSuccessful();

        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parent->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $next->fresh()->status);
        $this->assertSame($parentTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());

        // 4. Kasus sesudah tanggal efektif (masih dalam periode efektif penerus): tetap dapat diaktifkan bila scheduler telat
        [$parentLate, $nextLate] = $this->createParentAndSuccessorPair();
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-02-15'])
            ->assertSuccessful();

        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parentLate->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $nextLate->fresh()->status);
    }

    /**
     * R3-02 (pembalikan ekspektasi test_cancelled_parent + induk dihapus/hilang, periode induk belum selesai & penerus kedaluwarsa).
     */
    public function test_cancelled_deleted_missing_parent_and_expired_successor_are_held(): void
    {
        // 1. Induk dibatalkan -> penerus DITAHAN (bukan AKTIF) & histori tinjauan dicatat idempoten
        [$parentCancelled, $nextCancelled] = $this->createParentAndSuccessorPair();
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel', $parentCancelled), [
            'cancel_reason' => 'Pembatalan uji R3',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($parentCancelled->fresh()->cancelled_at);

        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])
            ->assertSuccessful();
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $nextCancelled->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DIBATALKAN, $parentCancelled->fresh()->status);

        $holdNotesCount = PemanfaatanTahapan::where('pemanfaatan_id', $nextCancelled->id)
            ->where('keterangan', 'like', '%TINJAUAN:induk_dibatalkan%')
            ->count();
        $this->assertSame(1, $holdNotesCount);

        // Eksekusi ulang tidak menduplikasi catatan penahanan
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-02'])
            ->assertSuccessful();
        $this->assertSame(1, PemanfaatanTahapan::where('pemanfaatan_id', $nextCancelled->id)
            ->where('keterangan', 'like', '%TINJAUAN:induk_dibatalkan%')
            ->count());

        // 2. Induk dihapus (soft-delete) -> penerus DITAHAN
        [$parentDeleted, $nextDeleted] = $this->createParentAndSuccessorPair();
        $parentDeleted->delete();

        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])
            ->assertSuccessful();
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $nextDeleted->fresh()->status);
        $this->assertSame(1, PemanfaatanTahapan::where('pemanfaatan_id', $nextDeleted->id)
            ->where('keterangan', 'like', '%TINJAUAN:induk_dihapus%')
            ->count());

        // 3. Induk hilang -> penerus DITAHAN
        [$parentMissing, $nextMissing] = $this->createParentAndSuccessorPair();
        DB::table('pemanfaatan_bmd')->where('id', $nextMissing->id)->update(['parent_id' => 99999999]);

        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])
            ->assertSuccessful();
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $nextMissing->fresh()->status);
        $this->assertSame(1, PemanfaatanTahapan::where('pemanfaatan_id', $nextMissing->id)
            ->where('keterangan', 'like', '%TINJAUAN:induk_hilang%')
            ->count());

        // 4. Penerus kedaluwarsa (tanggal bisnis melewati tanggal_selesai penerus 2029-12-31) -> DITAHAN
        [$parentExpired, $nextExpired] = $this->createParentAndSuccessorPair();
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2030-01-01'])
            ->assertSuccessful();
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $nextExpired->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $parentExpired->fresh()->status);
        $this->assertSame(1, PemanfaatanTahapan::where('pemanfaatan_id', $nextExpired->id)
            ->where('keterangan', 'like', '%TINJAUAN:penerus_kedaluwarsa%')
            ->count());
    }

    /**
     * R3-03 (pembalikan ekspektasi test_unknown_capacity + bangunan, null/0/negatif, luas eksplisit, draft, edit & perpanjangan).
     */
    public function test_unknown_capacity_and_explicit_partial_area_rules(): void
    {
        // A. Tanah dengan kapasitas master 0 -> DITOLAK pada status aktif & disetujui
        $landZero = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'R3-LAND-0',
            'nama_aset' => 'Tanah Luas Nol',
            'luas' => 0,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        foreach (['aktif', 'disetujui'] as $status) {
            $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
                'opd_id' => $this->opdA->id,
                'status_penguasaan' => 'pengguna_barang',
                'bentuk_pemanfaatan' => 'sewa',
                'mitra_id' => $this->mitra->id,
                'judul_peruntukan' => 'R3 Tanah Nol ' . $status,
                'nomor_perjanjian' => 'R3-ZERO-' . $status,
                'tanggal_perjanjian' => '2026-01-01',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_selesai' => '2027-12-31',
                'nilai_sewa_atau_kontribusi' => 100,
                'pola_pembayaran' => 'sekaligus',
                'status' => $status,
                'objek' => [[
                    'jenis_aset' => 'tanah',
                    'aset_tanah_id' => $landZero->id_aset,
                    'lingkup_pemanfaatan' => 'sebagian',
                    'luas_dimanfaatkan_m2' => 600,
                ]],
            ])->assertSessionHasErrors('objek');
        }

        // B. Tanah dengan kapasitas master null / negatif -> DITOLAK
        $landNull = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'R3-LAND-NULL',
            'nama_aset' => 'Tanah Luas Kosong',
            'luas' => null,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'R3 Tanah Null',
            'nomor_perjanjian' => 'R3-NULL-1',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $landNull->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 100,
            ]],
        ])->assertSessionHasErrors('objek');

        // C. Bangunan dengan kapasitas master 0 -> DITOLAK; kapasitas valid (500 m²) uji 0, null, tepat batas, berlebih, non-irisan
        $bangunanZero = Bangunan::create([
            'kode_bangunan' => 'R3-BGN-0',
            'nama_bangunan' => 'Gedung Luas Nol',
            'luas_lantai' => 0,
            'opd_id' => $this->opdA->id,
        ]);

        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'R3 Bangunan Nol',
            'nomor_perjanjian' => 'R3-BGN-ZERO',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'aset_bangunan_id' => $bangunanZero->id,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 50,
            ]],
        ])->assertSessionHasErrors('objek');

        $bangunanValid = Bangunan::create([
            'kode_bangunan' => 'R3-BGN-500',
            'nama_bangunan' => 'Gedung Uji 500',
            'luas_lantai' => 500,
            'opd_id' => $this->opdA->id,
        ]);

        // D. Luas dimanfaatkan null atau 0 untuk sebagian pada master valid -> DITOLAK (tidak diganti diam-diam dengan 500!)
        foreach ([null, 0] as $invalidArea) {
            $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
                'opd_id' => $this->opdA->id,
                'status_penguasaan' => 'pengguna_barang',
                'bentuk_pemanfaatan' => 'sewa',
                'mitra_id' => $this->mitra->id,
                'judul_peruntukan' => 'R3 Sebagian Tanpa Luas',
                'nomor_perjanjian' => 'R3-NOAREA-' . ($invalidArea === null ? 'NULL' : 'ZERO'),
                'tanggal_perjanjian' => '2026-01-01',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_selesai' => '2027-12-31',
                'nilai_sewa_atau_kontribusi' => 100,
                'pola_pembayaran' => 'sekaligus',
                'status' => 'aktif',
                'objek' => [[
                    'jenis_aset' => 'bangunan',
                    'aset_bangunan_id' => $bangunanValid->id,
                    'lingkup_pemanfaatan' => 'sebagian',
                    'luas_dimanfaatkan_m2' => $invalidArea,
                ]],
            ])->assertSessionHasErrors('objek');
        }

        // E. Alur DRAFT tetap diizinkan meskipun luas sebagian kosong dan kapasitas master 0, namun ditolak saat edit ke AKTIF
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'R3 Draft Sebagian',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'draft',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $landZero->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => null,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $draft = PemanfaatanBmd::where('judul_peruntukan', 'R3 Draft Sebagian')->firstOrFail();
        $this->assertNull($draft->objek()->firstOrFail()->luas_dimanfaatkan_m2);

        // Promosi draft ke aktif tanpa melengkapi luas -> DITOLAK
        $this->actingAs($this->admin)->put(route('pemanfaatan.update', $draft), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'R3 Draft Sebagian',
            'nomor_perjanjian' => 'R3-DRAFT-ACT',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $landZero->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 50,
            ]],
        ])->assertSessionHasErrors('objek');

        // F. Bangunan 500 m²: 300 + 200 (tepat batas) LULUS, +50 (kelebihan) DITOLAK, periode tak beririsan 450 LULUS
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Bangunan Sebagian 300',
            'nomor_perjanjian' => 'R3-BGN-300',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'aset_bangunan_id' => $bangunanValid->id,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 300,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Bangunan Sebagian 200 Tepat Batas',
            'nomor_perjanjian' => 'R3-BGN-200',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'aset_bangunan_id' => $bangunanValid->id,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 200,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Bangunan Sebagian Kelebihan',
            'nomor_perjanjian' => 'R3-BGN-OVER',
            'tanggal_perjanjian' => '2026-06-01',
            'tanggal_mulai' => '2026-06-01',
            'tanggal_selesai' => '2026-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'aset_bangunan_id' => $bangunanValid->id,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 10,
            ]],
        ])->assertSessionHasErrors('objek');

        // Periode tidak beririsan (2028-2029) 450 m² -> LULUS
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Bangunan Periode Terpisah 450',
            'nomor_perjanjian' => 'R3-BGN-2028',
            'tanggal_perjanjian' => '2028-01-01',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'aset_bangunan_id' => $bangunanValid->id,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 450,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        // G. Perpanjangan kontrak sebagian saat kapasitas master diubah menjadi 0 -> DITOLAK
        $contract300 = PemanfaatanBmd::where('nomor_perjanjian', 'R3-BGN-300')->firstOrFail();
        $bangunanValid->update(['luas_lantai' => 0]);

        Carbon::setTestNow('2027-10-15');
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $contract300), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Uji perpanjangan kapasitas master 0',
            'nomor_perjanjian' => 'R3-EXT-ZERO',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasErrors('objek');
    }

    /**
     * R3-04: Alokasi kode atomik mempertahankan format, keunikan, dan kesinambungan dari nomor lama.
     */
    public function test_atomic_sequence_preserves_format_and_continuity(): void
    {
        $tahun = Carbon::now(config('app.timezone', 'Asia/Makassar'))->format('Y');
        $prefix = "PMF-BGS-{$tahun}-";

        DB::table('pemanfaatan_sequences')->where('prefix', $prefix)->delete();

        // Simulasikan nomor legacy PMF-BGS-{TAHUN}-0042 sudah ada di pemanfaatan_bmd
        PemanfaatanBmd::create([
            'kode_pemanfaatan' => $prefix . '0042',
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::BGS->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Kontrak Legacy Sequence',
            'nilai_sewa_atau_kontribusi' => 1000,
            'pola_pembayaran' => 'tahunan',
            'status' => StatusPemanfaatan::DRAFT->value,
            'created_by' => $this->admin->id,
        ]);

        $service = app(PemanfaatanService::class);
        $kode1 = $service->generateKode(BentukPemanfaatan::BGS);
        $kode2 = $service->generateKode(BentukPemanfaatan::BGS);

        $this->assertSame($prefix . '0043', $kode1);
        $this->assertSame($prefix . '0044', $kode2);
    }
}
