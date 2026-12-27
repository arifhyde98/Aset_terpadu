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
use App\Models\User;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuditR2Test extends TestCase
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
            'email' => 'admin.pemanfaatan@test.local',
            'password' => Hash::make('secret123'),
            'role' => UserRole::ADMIN,
        ]);

        $this->opdUserA = User::create([
            'name' => 'Operator OPD A',
            'email' => 'opda.pemanfaatan@test.local',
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
    public function test_partial_capacity(): void {
        $land=AsetTanah::create(['kode_aset'=>'AUDIT-LAND','nama_aset'=>'Uji','luas'=>800,'opd_id'=>$this->opdA->id,'opd'=>$this->opdA->nama]);
        foreach([1,2] as $i){
            $this->actingAs($this->admin)->post(route('pemanfaatan.store'),[
                'opd_id'=>$this->opdA->id,'status_penguasaan'=>'pengguna_barang','bentuk_pemanfaatan'=>'sewa','mitra_id'=>$this->mitra->id,'judul_peruntukan'=>'Audit '.$i,'nomor_perjanjian'=>'TEST-'.$i,'tanggal_perjanjian'=>'2026-01-01','tanggal_mulai'=>'2026-01-01','tanggal_selesai'=>'2027-12-31','nilai_sewa_atau_kontribusi'=>100,'pola_pembayaran'=>'sekaligus','status'=>'aktif',
                'objek'=>[['jenis_aset'=>'tanah','aset_tanah_id'=>$land->id_aset,'lingkup_pemanfaatan'=>'sebagian','luas_dimanfaatkan_m2'=>600]]
            ])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->assertEquals(1200,\DB::table('pemanfaatan_objek')->where('aset_tanah_id',$land->id_aset)->sum('luas_dimanfaatkan_m2'));
    }
    public function test_overlapping_successor(): void {
        $parent=$this->createActiveContract($this->opdA->id,0,BentukPemanfaatan::PINJAM_PAKAI,'2025-01-01','2027-12-31');
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend',$parent),[
            'tanggal_permohonan_perpanjangan'=>'2026-10-01','alasan_perpanjangan'=>'Kebutuhan instansi','nomor_perjanjian'=>'EXT-TEST','tanggal_perjanjian'=>'2026-11-01','tanggal_mulai'=>'2027-01-01','tanggal_selesai'=>'2028-12-31'
        ])->assertSessionHasNoErrors();
        $next=PemanfaatanBmd::where('parent_id',$parent->id)->firstOrFail();
        $this->assertTrue($next->tanggal_mulai->lt($parent->tanggal_selesai));
    }
    private function recordPayment($parent,$year,$amount) {
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.store'),[
            'pemanfaatan_id'=>$parent->id,'jenis_setoran'=>'sewa','periode_tahun'=>$year,'nominal_tagihan'=>$amount,'nominal_terbayar'=>$amount,'tanggal_bayar'=>$year.'-04-01','nomor_sts_ntpd'=>'STS-'.$year
        ])->assertSessionHasNoErrors();
        $payment=$parent->pembayaran()->where('periode_tahun',$year)->firstOrFail();
        $this->post(route('pemanfaatan.pembayaran.verify',$payment))->assertSessionHasNoErrors();
        return $payment->fresh();
    }
    public function test_report_year(): void {
        $parent=$this->createActiveContract($this->opdA->id,300,BentukPemanfaatan::SEWA,'2025-01-01','2026-12-31');
        $this->recordPayment($parent,2025,100);
        $this->recordPayment($parent,2026,200);
        foreach(['tahun'=>300,'tahun_kas'=>200] as $key=>$expected){
            $response=$this->get(route('pemanfaatan.laporan.index',[$key=>2026]))->assertOk();
            $this->assertEquals($expected,$response->viewData('summary')['total_terbayar']);
        }
    }
    public function test_cancelled_contract_accepts_new_payment(): void {
        $parent=$this->createActiveContract($this->opdA->id,200);
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel',$parent),['cancel_reason'=>'Pembatalan uji'])->assertSessionHasNoErrors();
        $this->assertNotNull($parent->fresh()->cancelled_at);
        $this->assertNotNull($this->recordPayment($parent,2026,200)->verified_at);
    }
    public function test_manual_bgs(): void {
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'),[
            'opd_id'=>$this->opdA->id,'status_penguasaan'=>'pengelola_barang','bentuk_pemanfaatan'=>'bgs','mitra_id'=>$this->mitra->id,'judul_peruntukan'=>'Manual BGS','nomor_perjanjian'=>'BGS-1','tanggal_perjanjian'=>'2026-01-01','tanggal_mulai'=>'2026-01-01','tanggal_selesai'=>'2027-12-31','nilai_sewa_atau_kontribusi'=>100,'pola_pembayaran'=>'tahunan','status'=>'aktif',
            'objek'=>[['jenis_aset'=>'tanah','nama_objek_snapshot'=>'Tanah Manual','lingkup_pemanfaatan'=>'seluruhnya']]
        ])->assertSessionHasNoErrors();
        $p=PemanfaatanBmd::where('judul_peruntukan','Manual BGS')->firstOrFail();
        $this->assertSame('aktif',$p->status->value);
        $this->assertNull($p->objek()->firstOrFail()->aset_tanah_id);
    }
    public function test_opd_subunit_consistency(): void {
        $a=\App\Models\SubOpd::create(['opd_id'=>$this->opdA->id,'nama'=>'Satu']);
        $b=\App\Models\SubOpd::create(['opd_id'=>$this->opdA->id,'nama'=>'Dua']);
        $land=AsetTanah::create(['kode_aset'=>'AUDIT-SUB','nama_aset'=>'Tanah Unit Satu','luas'=>800,'opd_id'=>$this->opdA->id,'sub_opd_id'=>$a->id,'opd'=>$this->opdA->nama]);
        $this->assertEquals($a->id,$land->fresh()->sub_opd_id);
        $this->actingAs($this->opdUserA)->post(route('pemanfaatan.store'),[
            'sub_opd_id'=>$b->id,'bentuk_pemanfaatan'=>'sewa','mitra_id'=>$this->mitra->id,'judul_peruntukan'=>'Subunit','nilai_sewa_atau_kontribusi'=>100,'pola_pembayaran'=>'sekaligus',
            'objek'=>[['jenis_aset'=>'tanah','aset_tanah_id'=>$land->id_aset,'lingkup_pemanfaatan'=>'seluruhnya']]
        ])->assertSessionHasNoErrors();
        $p=PemanfaatanBmd::where('judul_peruntukan','Subunit')->firstOrFail();
        $this->assertEquals($b->id,$p->sub_opd_id);
        $this->assertEquals($land->id_aset,$p->objek()->firstOrFail()->aset_tanah_id);
    }
}
