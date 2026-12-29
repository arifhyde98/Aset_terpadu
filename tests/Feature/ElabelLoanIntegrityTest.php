<?php

namespace Tests\Feature;

use App\Models\Elabel\ElabelLoan;
use App\Models\User;

class ElabelLoanIntegrityTest extends ElabelBpkbTestCase
{
    public function test_detail_identifies_the_admin_who_recorded_the_loan(): void
    {
        $this->post(route('elabel.peminjaman.store-manual'), [
            'loan_type' => 'pinjam_fisik',
            'bpkb_id' => $this->bpkb->id,
            'requester_name' => 'Pemohon fisik',
            'note' => 'Perpanjangan STNK',
        ])->assertSessionHas('success');

        $loan = $this->bpkb->loans()->sole();
        $loan->update(['approved_by' => User::factory()->create()->id]);

        $this->get(route('elabel.peminjaman.index'))->assertOk()->assertSeeInOrder([
            'id="loanDetail'.$loan->id.'"', 'Pemohon fisik', 'Admin penginput',
            e($this->admin->name), 'Instansi / OPD',
        ], false);
    }

    public function test_detail_does_not_attribute_legacy_input_to_the_approver(): void
    {
        $loan = $this->bpkb->loans()->create([
            'loan_type' => 'pinjam_fisik', 'requester_name' => 'Pemohon lama',
            'status' => 'Dipinjam', 'approved_by' => $this->admin->id,
        ]);

        $this->get(route('elabel.peminjaman.index'))->assertOk()->assertSeeInOrder([
            'id="loanDetail'.$loan->id.'"', 'Admin penginput', 'Tidak tercatat',
            'Admin pemroses', e($this->admin->name), 'Tanggal pinjam',
        ], false);
    }

    public function test_only_one_approval_and_return_is_allowed(): void
    {
        $input = ['loan_type' => 'pinjam_fisik', 'bpkb_id' => $this->bpkb->id, 'requester_name' => 'Penguji'];
        $first = ElabelLoan::create($input + ['status' => 'Menunggu']);
        $second = ElabelLoan::create($input + ['status' => 'Menunggu']);
        $this->post(route('elabel.peminjaman.approve', $first))->assertSessionHas('success');
        $this->post(route('elabel.peminjaman.approve', $second))->assertSessionHas('error');
        $this->post(route('elabel.peminjaman.store-manual'), $input)->assertSessionHas('error');
        $this->assertSame(1, $this->bpkb->loans()->where('status', 'Dipinjam')->count());
        $this->post(route('elabel.peminjaman.return', $first))->assertSessionHas('success');
        $this->post(route('elabel.peminjaman.return', $first))->assertSessionHas('error');
        $this->assertSame(2, $first->histories()->count());
    }

    public function test_detail_shows_full_purpose_and_separates_rejection_reason(): void
    {
        $purpose = 'Perpanjangan STNK kendaraan operasional untuk perjalanan dinas <uji> & verifikasi pajak';
        $physical = $this->bpkb->loans()->create([
            'requester_name' => 'Pemohon fisik', 'loan_type' => 'pinjam_fisik',
            'status' => 'Dipinjam', 'note' => $purpose,
        ]);
        $scan = $this->bpkb->loans()->create([
            'requester_name' => 'Pemohon scan', 'loan_type' => 'scan_digital',
            'status' => 'Ditolak', 'requester_note' => 'Verifikasi aset', 'note' => 'Dokumen kurang lengkap',
        ]);

        $page = $this->get(route('elabel.peminjaman.index'))->assertOk();
        $page->assertSee('data-detail-id="loanDetail'.$physical->id.'"', false)
            ->assertSee('data-detail-id="loanDetail'.$scan->id.'"', false)
            ->assertSee($purpose)->assertDontSee($purpose, false)
            ->assertSeeInOrder(['Keperluan permintaan scan', 'Verifikasi aset', 'Alasan penolakan', 'Dokumen kurang lengkap'])
            ->assertSee('Keperluan peminjaman');
        $this->assertSame(1, substr_count($page->getContent(), 'id="loanDetailModal"'));
    }
}
