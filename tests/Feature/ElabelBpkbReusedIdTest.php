<?php

namespace Tests\Feature;

use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

class ElabelBpkbReusedIdTest extends ElabelBpkbTestCase
{
    private function earlierSale(array $changes = []): ElabelBpkbDelete
    {
        $this->bpkb->update(['plate_number' => 'DN 1234 ZZ', 'no_bpkb' => 'BOOK1234',
            'no_rangka' => 'FRAME1234', 'no_mesin' => 'MOTOR1234']);
        Storage::disk('local')->put($this->bpkb->pdf_path, self::PDF);

        return ElabelBpkbDelete::create($changes + [
            'bpkb_id' => $this->bpkb->id, 'box_id' => $this->bpkb->box_id,
            'plate_number' => 'DN 5678 ZZ', 'year' => 2012, 'no_bpkb' => 'BOOK5678'.$this->bpkb->id,
            'no_rangka' => 'FRAME5678'.$this->bpkb->id, 'no_mesin' => 'MOTOR5678'.$this->bpkb->id, 'reason' => 'Penjualan',
            'deleted_by' => $this->admin->id, 'deleted_at' => now()->subMonth(),
            'pdf_path' => 'tg:old-document', 'support_doc_path' => 'tg:old-support',
        ]);
    }

    private function archiveCurrent(): TestResponse
    {
        return $this->post(route('elabel.bpkb.delete', $this->bpkb->id),
            ['delete_password' => 'password', 'reason' => 'Penjualan']);
    }

    public static function orders(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('orders')]
    public function test_both_restore_orders_preserve_each_vehicle(bool $oldFirst): void
    {
        $sale = $this->earlierSale();
        $this->archiveCurrent()->assertSessionHas('success');
        $this->archiveCurrent()->assertSessionHas('error');
        $recent = ElabelBpkbDelete::where('bpkb_id', $this->bpkb->id)->whereKeyNot($sale->id)->sole();
        foreach ([$sale, $recent] as $row) {
            $this->delete(route('elabel.bpkb-deleted.destroy', $row))->assertSessionHas('error');
            $this->assertModelExists($row);
        }
        foreach ($oldFirst ? [$sale, $recent] : [$recent, $sale] as $row) {
            $before = $this->bpkb->fresh()->getAttributes();
            $url = route('elabel.bpkb-deleted.restore', $row);
            $this->post($url)->assertSessionHas('success');
            $this->post($url)->assertSessionHas('error');
            if ($row->is($sale)) {
                $this->assertSame($before, $this->bpkb->fresh()->getAttributes());
            }
        }
        $old = ElabelBpkb::active()->samePlateYear($sale->plate_number, $sale->year)->sole();
        $this->assertNotEquals($this->bpkb->id, $old->id);
        $this->assertEquals($this->bpkb->id, $sale->fresh()->bpkb_id);
        $this->assertSame('tg:old-document', $old->pdf_path);
        $this->assertSame('tg:old-support', $sale->fresh()->support_doc_path);
        $this->assertSame('Tersedia', $this->bpkb->fresh()->status);
        $this->assertSame(self::PDF, Storage::disk('local')->get($this->bpkb->fresh()->pdf_path));
    }

    public function test_sale_alone_can_be_restored_without_touching_active_vehicle(): void
    {
        $sale = $this->earlierSale();
        $before = $this->bpkb->fresh()->getAttributes();
        $this->delete(route('elabel.bpkb-deleted.destroy', $sale))->assertSessionHas('error');
        $this->post(route('elabel.bpkb-deleted.restore', $sale))->assertSessionHas('success');
        $this->assertSame($before, $this->bpkb->fresh()->getAttributes());
        $this->assertTrue($sale->fresh()->isRestored());
        $this->assertTrue(ElabelBpkb::active()->samePlateYear($sale->plate_number, $sale->year)->exists());
    }

    public function test_two_pending_legacy_sales_are_not_resolved_automatically(): void
    {
        $sale = $this->earlierSale();
        $sale->replicate()->save();
        $this->archiveCurrent()->assertSessionHas('error');
        $this->post(route('elabel.bpkb-deleted.restore', $sale))->assertSessionHas('error');
        $this->assertFalse($sale->fresh()->isRestored());
    }

    public static function ambiguous(): array
    {
        return [
            [['no_bpkb' => 'book-1234']], [['no_rangka' => 'frame 1234']], [['no_mesin' => 'motor.1234']],
            [['no_rangka' => null]], [['no_mesin' => '000000']], [['no_bpkb' => 'N/A']],
            [['plate_number' => 'dn1234zz']], [['year' => 2025]], [['reason' => 'Lainnya']],
            [['deleted_at' => '2099-01-01']], [['deleted_at' => null]],
        ];
    }

    #[DataProvider('ambiguous')]
    public function test_uncertain_identity_blocks_all_actions(array $changes): void
    {
        $sale = $this->earlierSale($changes);
        $this->archiveCurrent()->assertSessionHas('error');
        $this->post(route('elabel.bpkb-deleted.restore', $sale))->assertSessionHas('error');
        $this->delete(route('elabel.bpkb-deleted.destroy', $sale))->assertSessionHas('error');
        $this->assertFalse($sale->fresh()->isRestored());
        $this->assertSame('Tersedia', $this->bpkb->fresh()->status);
    }

    public function test_another_catalog_entry_or_archive_with_matching_identifier_blocks_restore(): void
    {
        $sale = $this->earlierSale();
        $copy = $this->bpkb->replicate();
        $copy->plate_number = 'DN 9000 ZZ';
        $copy->no_rangka = 'frame-5678'.$this->bpkb->id;
        $copy->save();
        $url = route('elabel.bpkb-deleted.restore', $sale);
        $this->post($url)->assertSessionHas('error');
        $copy->update(['no_rangka' => 'FRAME9000']);
        $duplicate = $sale->replicate();
        $duplicate->bpkb_id = $copy->id;
        $duplicate->save();
        $this->post($url)->assertSessionHas('error');
        $this->assertFalse($sale->fresh()->isRestored());
        $this->assertFalse(ElabelBpkb::samePlateYear($sale->plate_number, $sale->year)->exists());
    }
}
