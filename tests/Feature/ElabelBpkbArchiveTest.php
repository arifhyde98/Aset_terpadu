<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Erandis\VehicleController;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Opd;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Elabel\BpkbArchiveService;
use App\Services\UnifiedAssetSearchService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ElabelBpkbArchiveTest extends ElabelBpkbTestCase
{
    private function archive(): ElabelBpkbDelete
    {
        app(BpkbArchiveService::class)->archive($this->bpkb->id, 'Penjualan', null, null);

        return ElabelBpkbDelete::where('bpkb_id', $this->bpkb->id)->sole();
    }

    public function test_only_superadmin_can_purge_and_box_is_protected(): void
    {
        $row = $this->archive();
        $this->assertSame(0, app(UnifiedAssetSearchService::class)
            ->searchArchives(['doc_type' => 'bpkb', 'q' => $this->bpkb->plate_number])['count']);
        $this->assertTrue(ElabelBpkb::samePlateYear(strtolower($this->bpkb->plate_number), 2025)->exists());
        $this->delete(route('elabel.boxes.destroy', $this->bpkb->box_id))->assertSessionHas('error');
        $url = route('elabel.bpkb-deleted.destroy', $row);
        $this->actingAs(User::factory()->create(['role' => UserRole::ADMIN]))->delete($url)->assertRedirect(route('home'));
        $this->assertModelExists($row);
        $this->actingAs($this->admin)->delete($url)->assertSessionHas('success');
        $this->assertModelMissing($row);
        $this->assertModelMissing($this->bpkb);
    }

    public function test_shared_file_rolls_back_purge(): void
    {
        $row = $this->archive();
        $other = $this->bpkb->replicate();
        $other->plate_number = 'TEST SHARED';
        $other->save();
        $this->delete(route('elabel.bpkb-deleted.destroy', $row))->assertSessionHas('error');
        $this->assertModelExists($row);
        $this->assertModelExists($this->bpkb);
    }

    public function test_legacy_archive_restored_once(): void
    {
        Storage::disk('public')->put('elabel/bpkb_penjualan/legacy.pdf', self::PDF);
        $row = ElabelBpkbDelete::create(['bpkb_id' => 987654321, 'plate_number' => 'LEGACY TEST', 'year' => 2025,
            'reason' => 'Penjualan', 'deleted_by' => $this->admin->id, 'box_id' => $this->bpkb->box_id,
            'pdf_path' => 'elabel/bpkb_penjualan/legacy.pdf']);
        $this->post(route('elabel.bpkb-deleted.restore', $row))->assertSessionHas('success');
        $item = ElabelBpkb::active()->samePlateYear('LEGACY TEST', 2025)->sole();
        Storage::disk('local')->assertExists($item->pdf_path);
        $this->delete(route('elabel.bpkb-deleted.destroy', $row))->assertSessionHas('error');
        $this->assertModelExists($item);
    }

    public function test_vehicle_pdf_requires_same_opd_and_unambiguous_identifiers(): void
    {
        $opd = Opd::create(['nama' => 'OPD TEST '.uniqid()]);
        $vehicle = new Vehicle(['opd_id' => $opd->id, 'no_mesin' => 'ENG-123', 'no_rangka' => 'VIN456']);
        $this->bpkb->update(['no_mesin' => 'ENG123', 'no_rangka' => 'VIN456', 'sipat_opd_id' => $opd->id]);
        Storage::disk('local')->put($this->bpkb->pdf_path, self::PDF);
        $this->actingAs(User::factory()->make(['role' => UserRole::OPD, 'opd_id' => $opd->id]));
        $controller = app(VehicleController::class);
        $this->assertSame(200, $controller->viewBpkbPdf($vehicle)->getStatusCode());
        $duplicate = $this->bpkb->replicate();
        $duplicate->plate_number = 'TEST DUPLICATE';
        $duplicate->save();
        foreach ([true, false] as $ambiguous) {
            if (! $ambiguous) {
                $duplicate->update(['status' => 'Dihapus']);
                $this->bpkb->update(['sipat_opd_id' => null]);
            }
            try {
                $controller->viewBpkbPdf($vehicle);
                $this->fail('Akses PDF seharusnya ditolak.');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_invalid_legacy_reference_does_not_change_archive(): void
    {
        $row = $this->archive();
        $this->post(route('elabel.bpkb-deleted.restore', $row))->assertSessionHas('error');
        $this->assertFalse($row->fresh()->isRestored());
        $this->assertSame('Dihapus', $this->bpkb->fresh()->status);
    }

    public function test_box_merge_reserves_loan_space_and_keeps_original_archive_location(): void
    {
        $source = $this->bpkb->box;
        $target = $source->replicate();
        $target->box_code = 'DEST-'.uniqid();
        $target->save();
        foreach ([$source, $target] as $box) {
            $box->years()->create(['year' => 2025]);
        }
        $loan = $this->bpkb->replicate();
        $loan->plate_number = 'TEST ON LOAN';
        $loan->status = 'Dipinjam';
        $loan->save();
        $archive = $this->archive();
        $this->post(route('elabel.boxes.merge', $source), ['target_box_id' => $target->id])->assertSessionHas('success');
        $this->assertSame($source->id, $archive->fresh()->box_id);
        $this->assertSame($target->id, $loan->fresh()->box_id);
        $this->assertSame($target->id, $this->bpkb->fresh()->box_id);
        $this->assertModelMissing($source);
    }
}
