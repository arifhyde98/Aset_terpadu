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

    public function test_admin_dapat_mengakses_halaman_utama_dan_lookup_aset(): void
    {
        $this->actingAs($this->admin)->get(route('pemanfaatan.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.jatuh-tempo'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.pembayaran.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.laporan.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.mitra.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('pemanfaatan.lookup-aset', ['jenis' => 'tanah']))->assertOk();
    }

    public function test_p1_01_isolasi_aset_opd_dan_penolakan_aset_instansi_lain(): void
    {
        $tanahOpdB = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'TANAH-OPD-B-9001',
            'nama_aset' => 'Tanah Khusus OPD B',
            'luas' => 1200,
            'opd_id' => $this->opdB->id,
            'opd' => $this->opdB->nama,
        ]);

        // OPD A mencoba menempelkan aset tanah milik OPD B -> harus ditolak!
        $this->actingAs($this->opdUserA)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Percobaan Ambil Tanah OPD B',
            'nilai_sewa_atau_kontribusi' => 5000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::DIUSULKAN->value,
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $tanahOpdB->id_aset,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek.0.aset_tanah_id');

        $this->assertDatabaseMissing('pemanfaatan_bmd', [
            'judul_peruntukan' => 'Percobaan Ambil Tanah OPD B',
        ]);
    }

    public function test_p1_02_opd_tidak_bisa_ubah_kontrak_aktif_dan_admin_wajib_alasan_koreksi(): void
    {
        $aktif = $this->createActiveContract($this->opdA->id, 70000000);

        // OPD A mencoba mengubah kontrak aktif dari 70.000.000 menjadi 1 -> harus ditolak 403!
        $this->actingAs($this->opdUserA)->put(route('pemanfaatan.update', $aktif), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Diubah Sepihak Oleh OPD',
            'nomor_perjanjian' => $aktif->nomor_perjanjian,
            'tanggal_perjanjian' => $aktif->tanggal_perjanjian->format('Y-m-d'),
            'tanggal_mulai' => $aktif->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $aktif->tanggal_selesai->format('Y-m-d'),
            'nilai_sewa_atau_kontribusi' => 1,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
        ])->assertForbidden();

        $aktif->refresh();
        $this->assertEquals(70000000.0, (float) $aktif->nilai_sewa_atau_kontribusi);

        // Admin mencoba mengoreksi kontrak aktif TANPA alasan_koreksi -> ditolak validasi!
        $this->actingAs($this->admin)->put(route('pemanfaatan.update', $aktif), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => $aktif->judul_peruntukan,
            'nomor_perjanjian' => $aktif->nomor_perjanjian,
            'tanggal_perjanjian' => $aktif->tanggal_perjanjian->format('Y-m-d'),
            'tanggal_mulai' => $aktif->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $aktif->tanggal_selesai->format('Y-m-d'),
            'nilai_sewa_atau_kontribusi' => 75000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
        ])->assertSessionHasErrors('alasan_koreksi');

        // Admin mengoreksi kontrak aktif DENGAN alasan_koreksi -> berhasil & tercatat di tahapan!
        $this->actingAs($this->admin)->put(route('pemanfaatan.update', $aktif), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => $aktif->judul_peruntukan,
            'nomor_perjanjian' => $aktif->nomor_perjanjian,
            'tanggal_perjanjian' => $aktif->tanggal_perjanjian->format('Y-m-d'),
            'tanggal_mulai' => $aktif->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $aktif->tanggal_selesai->format('Y-m-d'),
            'nilai_sewa_atau_kontribusi' => 75000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'alasan_koreksi' => 'Addendum penyesuaian nilai sewa sesuai Berita Acara BPKAD.',
        ])->assertRedirect();

        $this->assertEquals(75000000.0, (float) $aktif->fresh()->nilai_sewa_atau_kontribusi);
    }

    public function test_p1_03_tolak_kontrak_aktif_tanpa_objek_valid_atau_tanggal_dan_validasi_bgs_saat_edit(): void
    {
        // Kontrak aktif dengan objek kosong dan tanpa tanggal/nomor perjanjian -> ditolak!
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Kontrak Aktif Tidak Lengkap',
            'nilai_sewa_atau_kontribusi' => 1000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'tanah',
                'nama_objek_snapshot' => '',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors(['objek.0.nama_objek_snapshot', 'tanggal_mulai', 'tanggal_selesai', 'nomor_perjanjian']);

        // BGS tidak boleh diubah menjadi tanpa objek tanah saat edit
        $landBgs = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'TANAH-BGS-UJI-1',
            'nama_aset' => 'Tanah BGS Uji',
            'luas' => 1500,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);
        $bgs = $this->createActiveContract($this->opdA->id, 100000000, BentukPemanfaatan::BGS, '2026-01-01', '2027-12-31', $landBgs->id_aset);
        $this->actingAs($this->admin)->put(route('pemanfaatan.update', $bgs), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::BGS->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => $bgs->judul_peruntukan,
            'nomor_perjanjian' => $bgs->nomor_perjanjian,
            'tanggal_perjanjian' => $bgs->tanggal_perjanjian->format('Y-m-d'),
            'tanggal_mulai' => $bgs->tanggal_mulai->format('Y-m-d'),
            'tanggal_selesai' => $bgs->tanggal_selesai->format('Y-m-d'),
            'nilai_sewa_atau_kontribusi' => 100000000,
            'pola_pembayaran' => 'tahunan',
            'status' => StatusPemanfaatan::AKTIF->value,
            'alasan_koreksi' => 'Uji ganti objek non tanah pada BGS',
            'objek' => [[
                'jenis_aset' => 'bangunan',
                'nama_objek_snapshot' => 'Bangunan Saja',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek');
    }

    public function test_p1_04_dan_p1_05_realisasi_rkud_terverifikasi_dan_proteksi_hapus_pembatalan(): void
    {
        $kontrak = $this->createActiveContract($this->opdA->id, 700000);
        $service = app(PemanfaatanService::class);

        // 1. Setoran dicatat (belum diverifikasi) -> status otomatis menunggu_verifikasi & realisasi = 0
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.store'), [
            'pemanfaatan_id' => $kontrak->id,
            'jenis_setoran' => 'sewa',
            'periode_tahun' => now()->year - 1, // kewajiban tahun lalu
            'nominal_tagihan' => 700000,
            'nominal_terbayar' => 700000,
            'tanggal_bayar' => now()->toDateString(), // diterima di kas tahun berjalan
            'nomor_sts_ntpd' => 'STS-2026-001',
        ])->assertRedirect();

        $bayar = PemanfaatanPembayaran::where('pemanfaatan_id', $kontrak->id)->firstOrFail();
        $this->assertSame('menunggu_verifikasi', $bayar->status_bayar);
        $this->assertNull($bayar->verified_at);

        $service->invalidateDashboardCache($this->opdA->id);
        $statsBeforeVerify = $service->getDashboardStats($this->admin);
        $this->assertEquals(0.0, (float) $statsBeforeVerify['realisasi_tahun_ini']);

        // 2. Setelah Admin verifikasi -> status lunas & masuk realisasi tahun berjalan (berbasis tanggal bayar!)
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.verify', $bayar))->assertRedirect();
        $bayar->refresh();
        $this->assertSame('lunas', $bayar->status_bayar);
        $this->assertNotNull($bayar->verified_at);

        $statsAfterVerify = $service->getDashboardStats($this->admin);
        $this->assertEquals(700000.0, (float) $statsAfterVerify['realisasi_tahun_ini']);

        // 3. P1-05: Setoran terverifikasi TIDAK boleh dihapus permanen
        $this->actingAs($this->admin)->delete(route('pemanfaatan.pembayaran.destroy', $bayar))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pemanfaatan_pembayaran', ['id' => $bayar->id]);

        // 4. P1-05: Pembatalan ber-alasan mengecualikan dari realisasi tetapi mempertahankan catatan audit
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.cancel', $bayar), [
            'cancel_reason' => 'Koreksi salah input nomor STS ganda.',
        ])->assertRedirect();

        $bayar->refresh();
        $this->assertSame('dibatalkan', $bayar->status_bayar);
        $this->assertNotNull($bayar->cancelled_at);
        $this->assertSame($this->admin->id, $bayar->cancelled_by);

        $statsAfterCancel = $service->getDashboardStats($this->admin);
        $this->assertEquals(0.0, (float) $statsAfterCancel['realisasi_tahun_ini']);

        // 5. P1-05: Kontrak aktif tidak boleh dihapus lunak -> harus memakai pembatalan ber-alasan
        $this->actingAs($this->admin)->delete(route('pemanfaatan.destroy', $kontrak))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pemanfaatan_bmd', ['id' => $kontrak->id, 'deleted_at' => null]);
    }

    public function test_p1_06_pasal_155_permendagri_7_2024_tenggat_2_bulan_dan_perpanjangan_lanjutan(): void
    {
        // Pinjam Pakai berakhir pada 2026-12-31 -> batas pengajuan 2 bulan sebelumnya = 2026-10-31
        $pp = $this->createActiveContract(
            $this->opdA->id,
            0,
            BentukPemanfaatan::PINJAM_PAKAI,
            '2024-01-01',
            '2026-12-31'
        );

        // 1. Sehari sesudah tenggat (2026-11-01) -> DITOLAK (wajib prosedur baru Pasal 155)
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $pp), [
            'tanggal_permohonan_perpanjangan' => '2026-11-01',
            'alasan_perpanjangan' => 'Masih dibutuhkan instansi vertikal.',
            'nomor_perjanjian' => 'PP-LATE/2026',
            'tanggal_perjanjian' => '2026-11-05',
            'tanggal_mulai' => '2026-12-27',
            'tanggal_selesai' => '2028-12-26',
        ])->assertSessionHasErrors('tanggal_permohonan_perpanjangan');

        // 2. Tepat pada tenggat (2026-10-31) -> DITERIMA (perpanjangan ke-1, mulai SETELAH induk berakhir 2027-01-01)
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $pp), [
            'tanggal_permohonan_perpanjangan' => '2026-10-31',
            'alasan_perpanjangan' => 'Pelayanan publik instansi vertikal masih berjalan.',
            'nomor_perjanjian' => 'PP-EXT-01/2026',
            'tanggal_perjanjian' => '2026-11-10',
            'tanggal_mulai' => '2027-01-01',
            'tanggal_selesai' => '2028-12-31',
        ])->assertRedirect();

        $ext1 = PemanfaatanBmd::where('parent_id', $pp->id)->firstOrFail();
        $this->assertSame(1, $ext1->perpanjangan_ke);
        // P1-07: Karena tanggal_mulai 2027-01-01 di masa depan, induk tetap AKTIF & penerus DISETUJUI
        $this->assertSame(StatusPemanfaatan::AKTIF, $pp->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $ext1->status);

        // Aktifkan ext1 pada tanggal efektifnya (2027-01-01)
        app(PemanfaatanService::class)->activateDueSuccessors(Carbon::parse('2027-01-01'));
        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $pp->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $ext1->fresh()->status);
        $this->assertTrue($ext1->fresh()->dapatDiperpanjang());

        // 3. Perpanjangan lanjutan (ke-2) -> DITERIMA dengan pertimbangan sesuai Pasal 155 Permendagri 7/2024
        $batasExt1 = $ext1->batasPengajuanPerpanjangan();
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $ext1), [
            'tanggal_permohonan_perpanjangan' => $batasExt1->format('Y-m-d'),
            'alasan_perpanjangan' => 'Pertimbangan kebutuhan operasional pelayanan lanjutan.',
            'nomor_perjanjian' => 'PP-EXT-02/2028',
            'tanggal_perjanjian' => $batasExt1->format('Y-m-d'),
            'tanggal_mulai' => '2029-01-01',
            'tanggal_selesai' => '2030-12-31',
        ])->assertRedirect();

        $ext2 = PemanfaatanBmd::where('parent_id', $ext1->id)->firstOrFail();
        $this->assertSame(2, $ext2->perpanjangan_ke);

        // P1-07: Karena tanggal_mulai penerus di masa depan, kontrak lama TETAP AKTIF & penerus DISETUJUI!
        $this->assertSame(StatusPemanfaatan::AKTIF, $ext1->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $ext2->status);
    }

    public function test_p1_07_anti_bentrok_periode_objek_dan_p2_01_kode_atomik(): void
    {
        $tanahA = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'TANAH-OPD-A-7771',
            'nama_aset' => 'Tanah Strategis OPD A',
            'luas' => 800,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        // Kontrak aktif pertama pada tanahA (2026-01-01 s/d 2027-12-31, seluruhnya)
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Pertama Tanah Strategis',
            'nomor_perjanjian' => 'SEWA-001/2026',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 25000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $tanahA->id_aset,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertRedirect();

        // Kontrak kedua yang beririsan periode pada tanahA yang sama -> DITOLAK (P1-07)!
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Bentrok Tanah Strategis',
            'nomor_perjanjian' => 'SEWA-002/2026',
            'tanggal_perjanjian' => '2026-06-01',
            'tanggal_mulai' => '2026-06-01',
            'tanggal_selesai' => '2028-05-31',
            'nilai_sewa_atau_kontribusi' => 30000000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::AKTIF->value,
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $tanahA->id_aset,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek');

        // P2-01: Alokasi nomor atomik menghasilkan kode berurutan unik
        $service = app(PemanfaatanService::class);
        $k1 = $service->generateKode(BentukPemanfaatan::SEWA);
        $k2 = $service->generateKode(BentukPemanfaatan::SEWA);
        $this->assertNotSame($k1, $k2);
    }

    private function createActiveContract(
        int $opdId,
        float $nilai,
        BentukPemanfaatan $bentuk = BentukPemanfaatan::SEWA,
        string $mulai = '2026-01-01',
        string $selesai = '2027-12-31',
        ?int $asetTanahId = null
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
            'aset_tanah_id' => $asetTanahId,
            'nama_objek_snapshot' => 'Tanah Uji ' . random_int(100, 999),
            'lingkup_pemanfaatan' => 'seluruhnya',
        ]], $this->admin);
    }
}
