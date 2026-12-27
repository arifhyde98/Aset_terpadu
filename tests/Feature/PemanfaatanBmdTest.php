<?php

namespace Tests\Feature;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Enums\UserRole;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PemanfaatanBmdTest extends TestCase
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

    public function test_admin_dapat_mengakses_halaman_utama_modul_pemanfaatan(): void
    {
        $this->actingAs($this->admin)->get(route('pemanfaatan.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.jatuh-tempo'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.pembayaran.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.laporan.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.mitra.index'))->assertOk();
    }

    public function test_aturan_permendagri_pinjam_pakai_tanpa_imbalan_dan_maksimal_1_perpanjangan(): void
    {
        // 1. Pinjam Pakai melebihi 5 tahun ditolak
        $respInvalid = $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::PINJAM_PAKAI->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Pinjam Pakai Gedung Instansi Vertikal',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2033-01-01', // 7 tahun > 5 tahun
            'nilai_sewa_atau_kontribusi' => 50000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'nama_objek_snapshot' => 'Gedung Eks Kantor',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ]);
        $respInvalid->assertSessionHasErrors('tanggal_selesai');

        // 2. Pinjam Pakai valid (3 tahun) otomatis mengunci imbalan = 0
        $respValid = $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::PINJAM_PAKAI->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Pinjam Pakai Gedung KPU',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2029-01-01',
            'nilai_sewa_atau_kontribusi' => 9999999, // harus dipaksa jadi 0
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'nama_objek_snapshot' => 'Gedung Eks Dinas',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ]);
        $respValid->assertRedirect();

        $pmf = PemanfaatanBmd::where('judul_peruntukan', 'Pinjam Pakai Gedung KPU')->firstOrFail();
        $this->assertEquals(0.0, (float) $pmf->nilai_sewa_atau_kontribusi);
        $this->assertSame('tanpa_imbalan', $pmf->pola_pembayaran);
        $this->assertTrue($pmf->dapatDiperpanjang());

        // 3. Perpanjangan ke-1 berhasil
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $pmf), [
            'nomor_perjanjian' => 'PP-EXT-01/2029',
            'tanggal_perjanjian' => '2029-01-02',
            'tanggal_mulai' => '2029-01-02',
            'tanggal_selesai' => '2032-01-01',
        ])->assertRedirect();

        $ext1 = PemanfaatanBmd::where('parent_id', $pmf->id)->firstOrFail();
        $this->assertSame(1, $ext1->perpanjangan_ke);
        $this->assertFalse($ext1->dapatDiperpanjang());

        // 4. Perpanjangan ke-2 ditolak sesuai Permendagri
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $ext1), [
            'nomor_perjanjian' => 'PP-EXT-02/2032',
            'tanggal_perjanjian' => '2032-01-02',
            'tanggal_mulai' => '2032-01-02',
            'tanggal_selesai' => '2035-01-01',
        ])->assertSessionHasErrors('perpanjangan');
    }

    public function test_aturan_permendagri_bgs_wajib_tanah_dan_tidak_dapat_diperpanjang(): void
    {
        // BGS tanpa objek tanah ditolak
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::BGS->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'BGS Pasar Modern',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2046-01-01',
            'nilai_sewa_atau_kontribusi' => 250000000,
            'pola_pembayaran' => 'tahunan',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'nama_objek_snapshot' => 'Bangunan Eksisting',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek');

        // BGS dengan objek tanah diterima, tetapi tidak bisa diperpanjang
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::BGS->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'BGS Pasar Modern Valid',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2046-01-01',
            'nilai_sewa_atau_kontribusi' => 250000000,
            'pola_pembayaran' => 'tahunan',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'tanah',
                'nama_objek_snapshot' => 'Tanah Pasar Induk',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertRedirect();

        $bgs = PemanfaatanBmd::where('judul_peruntukan', 'BGS Pasar Modern Valid')->firstOrFail();
        $this->assertFalse($bgs->dapatDiperpanjang());
    }

    public function test_isolasi_multi_tenancy_opd_dan_penguncian_otorisasi(): void
    {
        $milikOpdB = PemanfaatanBmd::create([
            'kode_pemanfaatan' => 'PMF-SEWA-2026-9991',
            'opd_id' => $this->opdB->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Lahan OPD B',
            'status' => StatusPemanfaatan::AKTIF,
            'pola_pembayaran' => 'sekaligus',
            'nilai_sewa_atau_kontribusi' => 15000000,
        ]);

        // OPD A tidak dapat melihat data OPD B (TenantScope -> 404)
        $this->actingAs($this->opdUserA)
            ->get(route('pemanfaatan.show', $milikOpdB))
            ->assertNotFound();

        // OPD A tidak dapat mengakses Master Mitra (ditolak oleh middleware role:superadmin,admin -> 302/403)
        $mitraResp = $this->actingAs($this->opdUserA)->get(route('pemanfaatan.mitra.index'));
        $this->assertTrue(in_array($mitraResp->getStatusCode(), [302, 403], true));

        // OPD A mengajukan usulan: opd_id & status terkunci ke OPD A & DIUSULKAN meski mencoba spoofing
        $this->actingAs($this->opdUserA)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdB->id, // spoofing attempt
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Usulan Sewa Kios OPD A',
            'nilai_sewa_atau_kontribusi' => 10000000,
            'pola_pembayaran' => 'tahunan',
            'status' => StatusPemanfaatan::AKTIF->value, // spoofing attempt
            'objek' => [[
                'jenis_aset' => 'tanah',
                'nama_objek_snapshot' => 'Lahan Parkir OPD A',
                'lingkup_pemanfaatan' => 'sebagian',
            ]],
        ])->assertRedirect();

        $usulan = PemanfaatanBmd::withoutGlobalScopes()
            ->where('judul_peruntukan', 'Usulan Sewa Kios OPD A')
            ->firstOrFail();

        $this->assertSame($this->opdA->id, $usulan->opd_id);
        $this->assertSame(StatusPemanfaatan::DIUSULKAN, $usulan->status);

        // OPD A tidak boleh menghapus data miliknya sendiri (302/403 & data tetap ada)
        $delResp = $this->actingAs($this->opdUserA)->delete(route('pemanfaatan.destroy', $usulan));
        $this->assertTrue(in_array($delResp->getStatusCode(), [302, 403], true));
        $this->assertDatabaseHas('pemanfaatan_bmd', ['id' => $usulan->id, 'deleted_at' => null]);
    }
}
