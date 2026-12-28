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
 * Tes regresi R5 untuk konsistensi status pembatalan.
 */
class AuditR5Test extends TestCase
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

    private function activateManually($next) {
        return $this->put(route('pemanfaatan.update',$next),$next->only(['opd_id','mitra_id','judul_peruntukan','nomor_perjanjian','pola_pembayaran'])+[
            'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'pinjam_pakai','status'=>'aktif','tanggal_perjanjian'=>'2027-10-15','tanggal_mulai'=>'2028-01-01','tanggal_selesai'=>'2029-12-31',
            'objek'=>[['jenis_aset'=>'tanah','nama_objek_snapshot'=>'Tanah Uji','lingkup_pemanfaatan'=>'seluruhnya']]
        ]);
    }
    public function test_cancelled_successor_cannot_be_reactivated_via_edit(): void
    {
        [$parent, $next] = $this->createParentAndSuccessorPair();
        $this->post(route('pemanfaatan.cancel', $next), ['cancel_reason' => 'Pembatalan penerus uji'])->assertSessionHasNoErrors();
        $this->assertSame(StatusPemanfaatan::DIBATALKAN, $next->fresh()->status);
        $this->assertNotNull($next->fresh()->cancelled_at);
        Carbon::setTestNow('2028-01-01');
        $this->activateManually($next);
        $this->assertNotNull($next->fresh()->cancelled_at);
        $this->assertSame(StatusPemanfaatan::DIBATALKAN, $next->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $parent->fresh()->status);
    }

    public function test_cancellation_requires_reason_on_edit(): void
    {
        [$parent, $next] = $this->createParentAndSuccessorPair();
        $this->put(route('pemanfaatan.update',$next),$next->only(['opd_id','mitra_id','judul_peruntukan','nomor_perjanjian','pola_pembayaran'])+[
            'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'pinjam_pakai','status'=>'dibatalkan','tanggal_perjanjian'=>'2027-10-15','tanggal_mulai'=>'2028-01-01','tanggal_selesai'=>'2029-12-31',
            'objek'=>[['jenis_aset'=>'tanah','nama_objek_snapshot'=>'Tanah Uji','lingkup_pemanfaatan'=>'seluruhnya']]
        ]);
        $this->assertNull($next->fresh()->cancelled_at);
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $next->fresh()->status);
    }

    /**
     * R5-02: CRUD tambah menolak status dibatalkan dan formulir tambah/edit tidak menampilkan opsi dibatalkan.
     */
    public function test_create_cannot_set_dibatalkan_and_forms_hide_dibatalkan_option(): void
    {
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Kontrak Langsung Dibatalkan',
            'nilai_sewa_atau_kontribusi' => 1000,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'dibatalkan',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'nama_objek_snapshot' => 'Tanah Uji R5',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('pemanfaatan_bmd', [
            'judul_peruntukan' => 'Kontrak Langsung Dibatalkan',
        ]);

        // Opsi dibatalkan tidak tampil di form create maupun edit
        $this->actingAs($this->admin)->get(route('pemanfaatan.create'))
            ->assertOk()
            ->assertDontSee('value="dibatalkan"', false);

        $contract = $this->createActiveContract($this->opdA->id, 1000);
        $this->actingAs($this->admin)->get(route('pemanfaatan.edit', $contract))
            ->assertOk()
            ->assertDontSee('value="dibatalkan"', false);
    }

    /**
     * R5-01 & R5-02: Pembatalan resmi tidak boleh ditimpa oleh pembatalan berulang,
     * dan kontrak yang sudah dibatalkan terlindungi dari edit maupun terminasi.
     */
    public function test_repeated_cancellation_preserves_initial_audit_and_blocks_edit_or_terminate(): void
    {
        $contract = $this->createActiveContract($this->opdA->id, 500000);

        Carbon::setTestNow('2026-06-01 10:00:00');
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel', $contract), [
            'cancel_reason' => 'Alasan pembatalan resmi pertama',
        ])->assertSessionHasNoErrors();

        $cancelled = $contract->fresh();
        $initialCancelledAt = $cancelled->cancelled_at?->toDateTimeString();
        $tahapanCountAfterFirstCancel = PemanfaatanTahapan::where('pemanfaatan_id', $contract->id)->count();

        $this->assertSame(StatusPemanfaatan::DIBATALKAN, $cancelled->status);
        $this->assertSame($this->admin->id, $cancelled->cancelled_by);
        $this->assertSame('Alasan pembatalan resmi pertama', $cancelled->cancel_reason);
        $this->assertNotNull($initialCancelledAt);

        // Pembatalan kedua tidak boleh menimpa alasan, waktu, pelaku, maupun menambah histori pembatalan ganda
        Carbon::setTestNow('2026-06-02 12:00:00');
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel', $contract), [
            'cancel_reason' => 'Alasan pembatalan kedua yang mencoba menimpa',
        ])->assertSessionHasErrors('cancel_reason');

        $afterSecond = $contract->fresh();
        $this->assertSame('Alasan pembatalan resmi pertama', $afterSecond->cancel_reason);
        $this->assertSame($initialCancelledAt, $afterSecond->cancelled_at?->toDateTimeString());
        $this->assertSame($tahapanCountAfterFirstCancel, PemanfaatanTahapan::where('pemanfaatan_id', $contract->id)->count());

        // Halaman edit pada kontrak dibatalkan dialihkan kembali ke show
        $this->actingAs($this->admin)->get(route('pemanfaatan.edit', $contract))
            ->assertRedirect(route('pemanfaatan.show', $contract))
            ->assertSessionHas('error');

        // Aksi terminate pada kontrak dibatalkan ditolak
        $this->actingAs($this->admin)->post(route('pemanfaatan.terminate', $contract), [
            'nomor_bast_kembali' => 'BAST-INVALID-R5',
            'tanggal_bast_kembali' => '2026-06-03',
        ])->assertSessionHasErrors('status');

        $this->assertSame(StatusPemanfaatan::DIBATALKAN, $contract->fresh()->status);
    }
}
