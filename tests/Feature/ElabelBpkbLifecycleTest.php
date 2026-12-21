<?php

namespace Tests\Feature;

use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use Illuminate\Support\Facades\Storage;

class ElabelBpkbLifecycleTest extends ElabelBpkbTestCase
{
    public function test_return_archive_restore_twice_preserves_document_and_loan(): void
    {
        $id = $this->bpkb->id;
        $path = $this->bpkb->pdf_path;
        Storage::disk('local')->put($path, self::PDF);
        $archive = fn () => $this->post(route('elabel.bpkb.delete', $id), ['delete_password' => 'password', 'reason' => 'Penjualan']);
        $this->post(route('elabel.peminjaman.store-manual'), ['loan_type' => 'pinjam_fisik', 'bpkb_id' => $id, 'requester_name' => 'Penguji'])->assertSessionHas('success');
        $archive()->assertSessionHas('error');
        $loan = $this->bpkb->loans()->sole();
        $this->post(route('elabel.peminjaman.return', $loan->id))->assertSessionHas('success');
        foreach ([1, 2] as $cycle) {
            $archive()->assertSessionHas('success');
            $this->assertFalse(ElabelBpkb::active()->whereKey($id)->exists());
            $this->get(route('elabel.bpkb.view-pdf', $id))->assertRedirect();
            $this->get(route('elabel.bpkb.show', $id))->assertRedirect();
            $row = ElabelBpkbDelete::where('bpkb_id', $id)->whereNull('restored_at')->sole();
            $this->delete(route('elabel.bpkb-deleted.destroy', $row))->assertSessionHas('error');
            $this->post(route('elabel.bpkb-deleted.restore', $row))->assertSessionHas('success');
            $this->post(route('elabel.bpkb-deleted.restore', $row))->assertSessionHas('error');
            $this->get(route('elabel.bpkb.view-pdf', $id))->assertOk();
            $this->assertSame('Tersedia', $this->bpkb->fresh()->status);
            $this->assertSame($path, $this->bpkb->fresh()->pdf_path);
            $this->assertSame(self::PDF, Storage::disk('local')->get($path));
            $this->assertSame(2, $loan->histories()->count());
            $this->assertSame($cycle, ElabelBpkbDelete::where('bpkb_id', $id)->count());
        }
    }
}
