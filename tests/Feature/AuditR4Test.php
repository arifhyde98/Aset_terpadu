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
class AuditR4Test extends TestCase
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

    public function test_capacity_at_effective_date(): void
    {
        Carbon::setTestNow('2027-10-15');
        $land=AsetTanah::create(['kode_aset'=>'AUDIT-R4','nama_aset'=>'Tanah R4','luas'=>800,'opd_id'=>$this->opdA->id,'opd'=>$this->opdA->nama]);
        $parent=$this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI,'2025-01-01','2027-12-31',[
            ['jenis_aset'=>'tanah','aset_tanah_id'=>$land->id_aset,'lingkup_pemanfaatan'=>'sebagian','luas_dimanfaatkan_m2'=>600]
        ]);
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend',$parent),[
            'tanggal_permohonan_perpanjangan'=>'2027-10-01','alasan_perpanjangan'=>'Pelayanan publik','nomor_perjanjian'=>'EXT-4','tanggal_perjanjian'=>'2027-10-15','tanggal_mulai'=>'2028-01-01','tanggal_selesai'=>'2029-12-31'
        ])->assertSessionHasNoErrors();
        $next=PemanfaatanBmd::where('parent_id',$parent->id)->firstOrFail();
        $this->assertEquals(600,$next->objek()->firstOrFail()->luas_dimanfaatkan_m2);
        $land->update(['luas'=>400]);
        $this->assertEquals(400,$land->fresh()->luas);
        $this->artisan('pemanfaatan:activate-due-successors',['--date'=>'2028-01-01'])->assertSuccessful();
        $this->assertSame(StatusPemanfaatan::DISETUJUI,$next->fresh()->status);
    }

    private function activateManually($next) {
        return $this->put(route('pemanfaatan.update',$next),$next->only(['opd_id','mitra_id','judul_peruntukan','nomor_perjanjian','pola_pembayaran'])+[
            'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'pinjam_pakai','status'=>'aktif','tanggal_perjanjian'=>'2027-10-15','tanggal_mulai'=>'2028-01-01','tanggal_selesai'=>'2029-12-31',
            'objek'=>[['jenis_aset'=>'tanah','nama_objek_snapshot'=>'Tanah Uji','lingkup_pemanfaatan'=>'seluruhnya']]
        ]);
    }
    public function test_manual_cancelled_parent(): void {
        [$parent,$next]=$this->createParentAndSuccessorPair();
        $this->post(route('pemanfaatan.cancel',$parent),['cancel_reason'=>'Pembatalan uji'])->assertSessionHasNoErrors();
        $this->assertNotNull($parent->fresh()->cancelled_at);
        Carbon::setTestNow('2028-01-01');
        $this->activateManually($next)->assertSessionHasErrors('status');
    }
    public function test_manual_early(): void {
        [$parent,$next]=$this->createParentAndSuccessorPair();
        $this->activateManually($next);
        $this->assertSame(StatusPemanfaatan::DISETUJUI,$next->fresh()->status);
    }
    public function test_manual_due(): void {
        [$parent,$next]=$this->createParentAndSuccessorPair();
        Carbon::setTestNow('2028-01-01');
        $this->activateManually($next)->assertSessionHasNoErrors();
        $this->assertSame(StatusPemanfaatan::AKTIF,$next->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DIPERPANJANG,$parent->fresh()->status);
    }

    /**
     * R4-01: Aktivasi manual sebelum tanggal efektif maupun setelah kedaluwarsa ditolak tanpa mengubah status & histori.
     */
    public function test_manual_early_and_expired_preserve_status_and_history(): void
    {
        [$parent, $next] = $this->createParentAndSuccessorPair();
        $parentTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count();
        $nextTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count();

        // Sebelum tanggal efektif (2027-10-15) -> ditolak, status & histori tetap utuh
        Carbon::setTestNow('2027-10-15');
        $this->activateManually($next)->assertSessionHasErrors('status');
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $next->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $parent->fresh()->status);
        $this->assertSame($parentTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());

        // Sesudah kedaluwarsa (2030-01-01) -> ditolak, status & histori tetap utuh
        Carbon::setTestNow('2030-01-01');
        $this->activateManually($next)->assertSessionHasErrors('status');
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $next->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $parent->fresh()->status);
        $this->assertSame($parentTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());
    }

    /**
     * R4-02: Aktivasi manual pada tanggal efektif mencatat histori kedua pihak, membersihkan cache,
     * dan tidak digandakan oleh eksekusi scheduler berikutnya.
     */
    public function test_manual_due_updates_history_cache_and_scheduler_does_not_duplicate(): void
    {
        [$parent, $next] = $this->createParentAndSuccessorPair();
        $parentTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count();
        $nextTahapanBefore = PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count();

        $service = app(PemanfaatanService::class);
        $globalKey = $service->resolveCacheKey($this->admin);
        $opdKey = $service->resolveCacheKey($this->opdUserA);
        Cache::put($globalKey, ['stale' => true], 600);
        Cache::put($opdKey, ['stale' => true], 600);

        Carbon::setTestNow('2028-01-01');
        $this->activateManually($next)->assertSessionHasNoErrors();

        $this->assertSame(StatusPemanfaatan::AKTIF, $next->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parent->fresh()->status);
        $this->assertSame($parentTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());
        $this->assertFalse(Cache::has($globalKey));
        $this->assertFalse(Cache::has($opdKey));

        // Eksekusi scheduler setelah aktivasi manual tidak menduplikasi histori
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])->assertSuccessful();
        $this->assertSame($parentTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $parent->id)->count());
        $this->assertSame($nextTahapanBefore + 1, PemanfaatanTahapan::where('pemanfaatan_id', $next->id)->count());
    }

    /**
     * R4-03: Penahanan kapasitas tidak valid bersifat idempoten dan tidak menghalangi aktivasi pasangan sah lainnya.
     */
    public function test_invalid_capacity_hold_is_idempotent_and_does_not_block_other_valid_pair(): void
    {
        Carbon::setTestNow('2027-10-15');
        $landShrunk = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'AUDIT-R4-SHRUNK',
            'nama_aset' => 'Tanah R4 Menyusut',
            'luas' => 800,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        $parentBad = $this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI, '2025-01-01', '2027-12-31', [
            ['jenis_aset' => 'tanah', 'aset_tanah_id' => $landShrunk->id_aset, 'lingkup_pemanfaatan' => 'sebagian', 'luas_dimanfaatkan_m2' => 600],
        ]);
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parentBad), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Pelayanan publik',
            'nomor_perjanjian' => 'EXT-R4-BAD',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasNoErrors();
        $nextBad = PemanfaatanBmd::where('parent_id', $parentBad->id)->firstOrFail();

        // Pasangan kedua yang sepenuhnya sah
        [$parentGood, $nextGood] = $this->createParentAndSuccessorPair();

        // Susutkan luas master pasangan pertama menjadi 400 m² (< 600 m²)
        $landShrunk->update(['luas' => 400]);

        // Jalankan scheduler: pasangan pertama ditahan, pasangan kedua tetap aktif
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-01'])->assertSuccessful();

        $this->assertSame(StatusPemanfaatan::DISETUJUI, $nextBad->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $parentBad->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $nextGood->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parentGood->fresh()->status);

        $holdNotesCount = PemanfaatanTahapan::where('pemanfaatan_id', $nextBad->id)
            ->where('keterangan', 'like', '%TINJAUAN:kapasitas_atau_bentrok_objek%')
            ->count();
        $this->assertSame(1, $holdNotesCount);

        // Eksekusi ulang tidak menduplikasi catatan penahanan
        $this->artisan('pemanfaatan:activate-due-successors', ['--date' => '2028-01-02'])->assertSuccessful();
        $this->assertSame(1, PemanfaatanTahapan::where('pemanfaatan_id', $nextBad->id)
            ->where('keterangan', 'like', '%TINJAUAN:kapasitas_atau_bentrok_objek%')
            ->count());
    }
}
