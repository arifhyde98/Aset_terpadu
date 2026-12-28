<?php

namespace Tests\Feature;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\AsetTanah;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use App\Models\Pemanfaatan\PemanfaatanPembayaran;
use App\Models\SubOpd;
use App\Models\User;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Karakterisasi R3. Lulus berarti perilaku yang diteliti teramati.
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
            'email' => 'admin.auditr2@test.local',
            'password' => Hash::make('secret123'),
            'role' => UserRole::ADMIN,
        ]);

        $this->opdUserA = User::create([
            'name' => 'Operator OPD A',
            'email' => 'opda.auditr2@test.local',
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

    private function createActiveContract(
        int $opdId,
        float $nilai,
        BentukPemanfaatan $bentuk = BentukPemanfaatan::SEWA,
        string $mulai = '2026-01-01',
        string $selesai = '2027-12-31'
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
        ], [[
            'jenis_aset' => 'tanah',
            'nama_objek_snapshot' => 'Tanah Uji ' . random_int(100, 999),
            'lingkup_pemanfaatan' => 'seluruhnya',
        ]], $this->admin);
    }
    private function pair(): array
    {
        Carbon::setTestNow('2027-10-15');
        $parent = $this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI, '2025-01-01', '2027-12-31');
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Pelayanan publik',
            'nomor_perjanjian' => 'EXT-R3',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasNoErrors();
        return [$parent, PemanfaatanBmd::where('parent_id', $parent->id)->firstOrFail()];
    }

    public function test_successor_edit_overlap(): void
    {
        [$parent, $next] = $this->pair();
        $data = $next->only(['opd_id','mitra_id','judul_peruntukan','nomor_perjanjian','pola_pembayaran']);
        $this->put(route('pemanfaatan.update', $next), $data + [
            'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'pinjam_pakai',
            'status'=>'disetujui','tanggal_perjanjian'=>'2027-10-15',
            'tanggal_mulai'=>'2027-12-01','tanggal_selesai'=>'2029-12-31',
            'objek'=>[['jenis_aset'=>'tanah','nama_objek_snapshot'=>'Tanah Uji','lingkup_pemanfaatan'=>'seluruhnya']]
        ])->assertSessionHasNoErrors();
        $this->assertTrue($next->fresh()->tanggal_mulai->lt($parent->tanggal_selesai));
    }

    public function test_cancelled_parent(): void
    {
        [$parent, $next] = $this->pair();
        $this->post(route('pemanfaatan.cancel', $parent), ['cancel_reason'=>'Pembatalan uji R3'])->assertSessionHasNoErrors();
        $this->assertNotNull($parent->fresh()->cancelled_at);
        app(PemanfaatanService::class)->activateDueSuccessors(Carbon::parse('2028-01-01'));
        $this->assertSame(StatusPemanfaatan::AKTIF, $next->fresh()->status);
    }

    public function test_unknown_capacity(): void
    {
        $land = AsetTanah::create(['kode_aset'=>'R3-LAND','nama_aset'=>'Tanah uji','luas'=>0,'opd_id'=>$this->opdA->id,'opd'=>$this->opdA->nama]);
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'),[
            'opd_id'=>$this->opdA->id,'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'sewa','mitra_id'=>$this->mitra->id,'judul_peruntukan'=>'R3 luas','nomor_perjanjian'=>'R3-1','tanggal_perjanjian'=>'2026-01-01','tanggal_mulai'=>'2026-01-01','tanggal_selesai'=>'2027-12-31','nilai_sewa_atau_kontribusi'=>100,'pola_pembayaran'=>'sekaligus','status'=>'aktif',
            'objek'=>[['jenis_aset'=>'tanah','aset_tanah_id'=>$land->id_aset,'lingkup_pemanfaatan'=>'sebagian','luas_dimanfaatkan_m2'=>600]]
        ])->assertSessionHasNoErrors();
        $this->assertEquals(600, PemanfaatanBmd::where('judul_peruntukan','R3 luas')->firstOrFail()->objek()->firstOrFail()->luas_dimanfaatkan_m2);
    }
}
