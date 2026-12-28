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
 * Tes regresi R6 untuk konsistensi status pembatalan.
 */
class AuditR6Test extends TestCase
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
    private function cancelledContractForAudit(): PemanfaatanBmd
    {
        $contract = $this->createActiveContract($this->opdA->id, 500000);
        $this->actingAs($this->admin)->post(route('pemanfaatan.cancel', $contract), [
            'cancel_reason' => 'Pembatalan resmi untuk uji',
        ])->assertSessionHasNoErrors();
        $this->assertNotNull($contract->fresh()->cancelled_at);
        return $contract->fresh();
    }

    public function test_cancellation_history_is_retained(): void
    {
        $contract = $this->cancelledContractForAudit();
        $history = $contract->tahapan()->where('tahap', 'pengakhiran')->firstOrFail();
        $this->delete(route('pemanfaatan.tahapan.destroy', [$contract, $history]));
        $this->assertDatabaseHas('pemanfaatan_tahapan', [
            'id' => $history->id, 'keterangan' => $history->keterangan,
        ]);
    }

    public function test_cancelled_contract_remains_in_register(): void
    {
        $contract = $this->cancelledContractForAudit();
        $this->delete(route('pemanfaatan.destroy', $contract));
        $this->assertDatabaseHas('pemanfaatan_bmd', [
            'id' => $contract->id, 'deleted_at' => null, 'status' => 'dibatalkan',
        ]);
    }

    /**
     * R6-01 & R6-02: Penghapusan draf yang sah (dan tahapannya) tetap berfungsi normal,
     * sementara tampilan show & index menyembunyikan tombol hapus/edit untuk kontrak dibatalkan.
     */
    public function test_valid_draft_deletion_and_cancelled_ui_protections(): void
    {
        $service = app(PemanfaatanService::class);
        $draft = $service->createPemanfaatan([
            'opd_id' => $this->opdA->id,
            'status_penguasaan' => 'pengguna_barang',
            'bentuk_pemanfaatan' => BentukPemanfaatan::SEWA->value,
            'mitra_id' => $this->mitra->id,
            'judul_peruntukan' => 'Draf Sah Untuk Dihapus R6',
            'nilai_sewa_atau_kontribusi' => 100000,
            'pola_pembayaran' => 'sekaligus',
            'status' => StatusPemanfaatan::DRAFT->value,
        ], [[
            'jenis_aset' => 'tanah',
            'nama_objek_snapshot' => 'Tanah Draf R6',
            'lingkup_pemanfaatan' => 'seluruhnya',
        ]], $this->admin);

        $draftHistory = $draft->tahapan()->firstOrFail();

        // Hapus tahapan pada draf sah -> DIIZINKAN
        $this->actingAs($this->admin)
            ->delete(route('pemanfaatan.tahapan.destroy', [$draft, $draftHistory]))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('pemanfaatan_tahapan', ['id' => $draftHistory->id]);

        // Hapus draf sah -> DIIZINKAN (soft delete)
        $this->actingAs($this->admin)
            ->delete(route('pemanfaatan.destroy', $draft))
            ->assertRedirect(route('pemanfaatan.index'))
            ->assertSessionHas('success');
        $this->assertSoftDeleted('pemanfaatan_bmd', ['id' => $draft->id]);

        // Kontrak dibatalkan menyembunyikan tombol hapus tahapan di show & tombol edit/hapus di index
        $cancelled = $this->cancelledContractForAudit();
        $cancelHistory = $cancelled->tahapan()->where('tahap', 'pengakhiran')->firstOrFail();

        $this->actingAs($this->admin)
            ->get(route('pemanfaatan.show', $cancelled))
            ->assertOk()
            ->assertDontSee(route('pemanfaatan.tahapan.destroy', [$cancelled, $cancelHistory]), false);

        $this->actingAs($this->admin)
            ->get(route('pemanfaatan.index', ['search' => $cancelled->kode_pemanfaatan]))
            ->assertOk()
            ->assertSee($cancelled->kode_pemanfaatan)
            ->assertDontSee(route('pemanfaatan.edit', $cancelled), false)
            ->assertDontSee('class="d-inline form-delete-pemanfaatan"', false);
    }
}
