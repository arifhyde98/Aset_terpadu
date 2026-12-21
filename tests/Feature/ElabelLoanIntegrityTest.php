<?php

namespace Tests\Feature;

use App\Models\Elabel\ElabelLoan;

class ElabelLoanIntegrityTest extends ElabelBpkbTestCase
{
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
}
