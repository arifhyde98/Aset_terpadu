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
 * Tes regresi hasil pembalikan ekspektasi Audit R2 (docs/audit/pemanfaatan/r2/AUDIT-R2.md).
 */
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

    /**
     * P1-07 R2: Validasi kapasitas luas pemanfaatan sebagian pada setiap irisan tanggal,
     * termasuk batas tepat 800 m², > 800 m², objek berulang dalam 1 pengajuan, dan periode terpisah.
     */
    public function test_partial_capacity(): void
    {
        $land = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'AUDIT-LAND-R2',
            'nama_aset' => 'Tanah Uji Kapasitas 800',
            'luas' => 800,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        // 1. Sewa sebagian pertama 600 m² (2026-2027) -> LULUS
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Sebagian 600',
            'nomor_perjanjian' => 'TEST-CAP-1',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 600,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 2. Sewa sebagian kedua 600 m² pada periode sama (total 1200 > 800) -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Sebagian Berlebih 600',
            'nomor_perjanjian' => 'TEST-CAP-2',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 600,
            ]],
        ])->assertSessionHasErrors('objek');

        // 3. Sewa sebagian tepat sisa 200 m² (600 + 200 = 800 tepat batas) -> LULUS
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Sebagian Tepat Batas 200',
            'nomor_perjanjian' => 'TEST-CAP-3',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 200,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 4. Periode terpisah (2028-2029) sebesar 700 m² -> LULUS
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Periode Terpisah 700',
            'nomor_perjanjian' => 'TEST-CAP-4',
            'tanggal_perjanjian' => '2028-01-01',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'sebagian',
                'luas_dimanfaatkan_m2' => 700,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        // 5. Objek berulang dalam 1 pengajuan melebihi 800 m² (500 + 400 = 900) pada periode 2030 -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Sewa Duplikat Internal 900',
            'nomor_perjanjian' => 'TEST-CAP-5',
            'tanggal_perjanjian' => '2030-01-01',
            'tanggal_mulai' => '2030-01-01',
            'tanggal_selesai' => '2030-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'status' => 'aktif',
            'objek' => [
                ['jenis_aset' => 'tanah', 'aset_tanah_id' => $land->id_aset, 'lingkup_pemanfaatan' => 'sebagian', 'luas_dimanfaatkan_m2' => 500],
                ['jenis_aset' => 'tanah', 'aset_tanah_id' => $land->id_aset, 'lingkup_pemanfaatan' => 'sebagian', 'luas_dimanfaatkan_m2' => 400],
            ],
        ])->assertSessionHasErrors('objek');
    }

    /**
     * P1-07 R2: Kontrak penerus tidak boleh tumpang tindih dengan induk,
     * dan pengalihan status terjadi pada tanggal efektif.
     */
    public function test_overlapping_successor(): void
    {
        $parent = $this->createActiveContract($this->opdA->id, 0, BentukPemanfaatan::PINJAM_PAKAI, '2025-01-01', '2027-12-31');

        // 1. Penerus mulai 2027-01-01 (sebelum akhir induk 2027-12-31) -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Kebutuhan instansi',
            'nomor_perjanjian' => 'EXT-OVERLAP',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2027-01-01',
            'tanggal_selesai' => '2028-12-31',
        ])->assertSessionHasErrors('tanggal_mulai');

        // 2. Penerus mulai 2028-01-01 (setelah akhir induk 2027-12-31) -> DITERIMA sebagai DISETUJUI, induk tetap AKTIF
        $this->actingAs($this->admin)->post(route('pemanfaatan.extend', $parent), [
            'tanggal_permohonan_perpanjangan' => '2027-10-01',
            'alasan_perpanjangan' => 'Kebutuhan instansi lanjutan',
            'nomor_perjanjian' => 'EXT-VALID-2028',
            'tanggal_perjanjian' => '2027-10-15',
            'tanggal_mulai' => '2028-01-01',
            'tanggal_selesai' => '2029-12-31',
        ])->assertSessionHasNoErrors();

        $next = PemanfaatanBmd::where('parent_id', $parent->id)->firstOrFail();
        $this->assertTrue($next->tanggal_mulai->gt($parent->tanggal_selesai));
        $this->assertSame(StatusPemanfaatan::AKTIF, $parent->fresh()->status);
        $this->assertSame(StatusPemanfaatan::DISETUJUI, $next->status);

        // 3. Pada tanggal efektif 2028-01-01, activateDueSuccessors mengalihkan status secara atomik
        $switched = app(PemanfaatanService::class)->activateDueSuccessors(Carbon::parse('2028-01-01'));
        $this->assertGreaterThanOrEqual(1, $switched);
        $this->assertSame(StatusPemanfaatan::DIPERPANJANG, $parent->fresh()->status);
        $this->assertSame(StatusPemanfaatan::AKTIF, $next->fresh()->status);
    }

    private function recordPayment(PemanfaatanBmd $parent, int $year, float $amount): PemanfaatanPembayaran
    {
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.store'), [
            'pemanfaatan_id' => $parent->id,
            'jenis_setoran' => 'sewa',
            'periode_tahun' => $year,
            'nominal_tagihan' => $amount,
            'nominal_terbayar' => $amount,
            'tanggal_bayar' => $year . '-04-01',
            'nomor_sts_ntpd' => 'STS-' . $year,
        ])->assertSessionHasNoErrors();

        $payment = $parent->pembayaran()->where('periode_tahun', $year)->firstOrFail();
        $this->post(route('pemanfaatan.pembayaran.verify', $payment))->assertSessionHasNoErrors();

        return $payment->fresh();
    }

    /**
     * P1-04 R2: Laporan tahun=2026 dan tahun_kas=2026 keduanya menghasilkan 200 (bukan 300),
     * dan kontrol tahun kontrak/kewajiban/kas terpisah jelas.
     */
    public function test_report_year(): void
    {
        $parent = $this->createActiveContract($this->opdA->id, 300, BentukPemanfaatan::SEWA, '2025-01-01', '2026-12-31');
        $this->recordPayment($parent, 2025, 100);
        $this->recordPayment($parent, 2026, 200);

        foreach (['tahun' => 200, 'tahun_kas' => 200] as $key => $expected) {
            $response = $this->actingAs($this->admin)
                ->get(route('pemanfaatan.laporan.index', [$key => 2026, 'opd_id' => $this->opdA->id]))
                ->assertOk();
            $this->assertEquals($expected, (float) $response->viewData('summary')['total_terbayar']);
        }
    }

    /**
     * P1-05 R2: Kontrak yang sudah dibatalkan menolak pencatatan setoran baru & verifikasi setoran baru,
     * sambil tetap mempertahankan histori setoran terverifikasi sebelum pembatalan.
     */
    public function test_cancelled_contract_rejects_new_payment(): void
    {
        $parent = $this->createActiveContract($this->opdA->id, 200);
        $preCancel = $this->recordPayment($parent, 2025, 50);

        // Buat juga 1 setoran pending sebelum pembatalan
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.store'), [
            'pemanfaatan_id' => $parent->id,
            'jenis_setoran' => 'sewa',
            'periode_tahun' => 2026,
            'nominal_tagihan' => 150,
            'nominal_terbayar' => 150,
            'tanggal_bayar' => '2026-03-01',
            'nomor_sts_ntpd' => 'STS-PENDING',
        ])->assertSessionHasNoErrors();
        $pending = $parent->pembayaran()->where('nomor_sts_ntpd', 'STS-PENDING')->firstOrFail();

        // Batalkan kontrak
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel', $parent), [
            'cancel_reason' => 'Pembatalan uji audit R2',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($parent->fresh()->cancelled_at);

        // 1. Setoran baru pada kontrak dibatalkan -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.store'), [
            'pemanfaatan_id' => $parent->id,
            'jenis_setoran' => 'sewa',
            'periode_tahun' => 2026,
            'nominal_tagihan' => 200,
            'nominal_terbayar' => 200,
            'tanggal_bayar' => '2026-04-01',
            'nomor_sts_ntpd' => 'STS-AFTER-CANCEL',
        ])->assertSessionHasErrors('pemanfaatan_id');

        $this->assertDatabaseMissing('pemanfaatan_pembayaran', ['nomor_sts_ntpd' => 'STS-AFTER-CANCEL']);

        // 2. Verifikasi setoran pending sesudah kontrak dibatalkan -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.pembayaran.verify', $pending))
            ->assertSessionHas('error');
        $this->assertNull($pending->fresh()->verified_at);

        // 3. Histori sah sebelum pembatalan tetap dipertahankan utuh
        $this->assertNotNull($preCancel->fresh()->verified_at);
    }

    /**
     * P1-03 R2: Aktivasi BGS/BSG wajib referensi Tanah KIB A valid (aset_tanah_id), bukan nama manual.
     */
    public function test_manual_bgs(): void
    {
        // 1. BGS aktif dengan nama tanah manual tanpa aset_tanah_id -> DITOLAK
        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => 'bgs',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Manual BGS Ditolak',
            'nomor_perjanjian' => 'BGS-MANUAL-1',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'tahunan',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'nama_objek_snapshot' => 'Tanah Manual',
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek');

        // 2. BGS aktif dengan aset_tanah_id KIB A valid -> DITERIMA
        $land = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'KIBA-BGS-VALID',
            'nama_aset' => 'Tanah KIB A Pasar',
            'luas' => 2500,
            'opd_id' => $this->opdA->id,
            'opd' => $this->opdA->nama,
        ]);

        $this->actingAs($this->admin)->post(route('pemanfaatan.store'), [
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengelola_barang',
            'bentuk_pemanfaatan' => 'bgs',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'BGS KIB A Valid',
            'nomor_perjanjian' => 'BGS-VALID-1',
            'tanggal_perjanjian' => '2026-01-01',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2027-12-31',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'tahunan',
            'status' => 'aktif',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    /**
     * P1-01 R2: OPD induk tidak boleh membuat usulan untuk Sub-OPD Dua menggunakan aset milik Sub-OPD Satu.
     */
    public function test_opd_subunit_consistency(): void
    {
        if (!Schema::hasTable('sub_opds') || !Schema::hasColumn('aset_tanah', 'sub_opd_id')) {
            $this->markTestSkipped('Tabel sub_opds atau kolom aset_tanah.sub_opd_id belum tersedia di database uji.');
        }

        $a = SubOpd::create(['opd_id' => $this->opdA->id, 'nama' => 'Satu']);
        $b = SubOpd::create(['opd_id' => $this->opdA->id, 'nama' => 'Dua']);
        $land = AsetTanah::withoutGlobalScopes()->create([
            'kode_aset' => 'AUDIT-SUB-R2',
            'nama_aset' => 'Tanah Unit Satu',
            'luas' => 800,
            'opd_id' => $this->opdA->id,
            'sub_opd_id' => $a->id,
            'opd' => $this->opdA->nama,
        ]);

        // Usulan OPD untuk Sub-OPD Dua dengan tanah milik Sub-OPD Satu -> DITOLAK
        $this->actingAs($this->opdUserA)->post(route('pemanfaatan.store'), [
            'sub_opd_id' => $b->id,
            'bentuk_pemanfaatan' => 'sewa',
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Subunit Tidak Konsisten',
            'nilai_sewa_atau_kontribusi' => 100,
            'pola_pembayaran' => 'sekaligus',
            'objek' => [[
                'jenis_aset' => 'tanah',
                'aset_tanah_id' => $land->id_aset,
                'lingkup_pemanfaatan' => 'seluruhnya',
            ]],
        ])->assertSessionHasErrors('objek.0.aset_tanah_id');

        $this->assertDatabaseMissing('pemanfaatan_bmd', [
            'judul_peruntukan' => 'Subunit Tidak Konsisten',
        ]);
    }
}
