<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Imports\BpkbImport;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;

class ElabelBpkbImportTest extends ElabelBpkbTestCase
{
    private function row(string $plate, string $year = '2025', string $type = 'R4'): array
    {
        return ['1', $plate, 'bpkb-01', '00123', '', '', 'Honda', '', '', 'Hitam', 'Dinas', $year, $type];
    }

    private function csv(array ...$rows): UploadedFile
    {
        $lines = array_map(fn ($row) => implode(',', $row), [BpkbImport::HEADERS, ...$rows]);

        return UploadedFile::fake()->createWithContent('bpkb.csv', implode("\n", $lines));
    }

    public function test_downloaded_template_can_be_imported_and_logged(): void
    {
        $download = $this->get(route('elabel.bpkb.template', ['type' => 'r2']))->assertOk();
        $file = UploadedFile::fake()->createWithContent('bpkb.xlsx', $download->streamedContent());

        $this->post(route('elabel.bpkb.import'), ['import_file' => $file])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $record = ElabelBpkb::where('plate_number', 'DN 1234 AB')->sole();
        $this->assertSame('R2', $record->vehicle_type);
        $this->assertSame('R2', $record->box->vehicle_type);
        $this->assertSame($this->admin->id, $record->input_by);
        $this->assertDatabaseHas('elabel_activity_logs', [
            'reference_type' => 'bpkb', 'reference_id' => $record->id, 'action' => 'create',
        ]);
    }

    public function test_csv_normalizes_identity_and_falls_back_to_catalog_type(): void
    {
        $file = $this->csv($this->row(' dn 123 aa ', '2025', ''), $this->row('DN 456 BB'));
        $this->post(route('elabel.bpkb.import'), ['import_file' => $file, 'vehicle_type_context' => 'r2'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('elabel_bpkb', [
            'plate_number' => 'DN 123 AA', 'vehicle_type' => 'R2', 'no_bpkb' => 'BPKB-01',
            'nibar' => '00123', 'warna' => 'Hitam', 'status' => 'Tersedia',
        ]);
        $this->assertDatabaseHas('elabel_bpkb', ['plate_number' => 'DN 456 BB', 'vehicle_type' => 'R4']);
    }

    public function test_xls_is_accepted(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([BpkbImport::HEADERS, $this->row('DN 700 AA')]);
        $stream = fopen('php://memory', 'w+');
        (new Xls($book))->save($stream);
        rewind($stream);
        $file = UploadedFile::fake()->createWithContent('bpkb.xls', stream_get_contents($stream));
        fclose($stream);
        $book->disconnectWorksheets();

        $this->post(route('elabel.bpkb.import'), ['import_file' => $file])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('elabel_bpkb', ['plate_number' => 'DN 700 AA']);
    }

    public function test_duplicate_rolls_back_records_boxes_and_logs(): void
    {
        $counts = [ElabelBpkb::count(), ElabelBox::count(), ElabelActivityLog::count()];
        $file = $this->csv($this->row('DN 99 ZZ'), $this->row('dn 99 zz'));
        $this->post(route('elabel.bpkb.import'), ['import_file' => $file])
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'Baris 3'));
        $this->assertSame($counts, [ElabelBpkb::count(), ElabelBox::count(), ElabelActivityLog::count()]);
    }

    public function test_invalid_files_are_rejected_without_partial_inserts(): void
    {
        $count = ElabelBpkb::count();
        foreach ([
            $this->csv(),
            $this->csv($this->row('DN 101 AA'), $this->row('DN 102 AA', '1800')),
            $this->csv($this->row('=1+1')),
            $this->csv($this->row('DN 111 AA', '2025', 'R9')),
            UploadedFile::fake()->createWithContent('broken.csv', "plat,tahun\nDN 202 AA,2025"),
        ] as $file) {
            $this->post(route('elabel.bpkb.import'), ['import_file' => $file])->assertSessionHas('error');
            $this->assertSame($count, ElabelBpkb::count());
        }
    }

    public function test_existing_plate_and_year_cannot_be_overwritten(): void
    {
        $file = $this->csv($this->row($this->bpkb->plate_number));
        $this->post(route('elabel.bpkb.import'), ['import_file' => $file])
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'Baris 2'));
        $this->assertNull($this->bpkb->fresh()->no_bpkb);
    }

    public function test_out_of_bounds_uploads_are_rejected(): void
    {
        $this->post(route('elabel.bpkb.import'), [
            'import_file' => UploadedFile::fake()->create('data.csv', 5121, 'text/csv'),
        ])->assertSessionHasErrors('import_file');

        $file = $this->csv(...array_fill(0, BpkbImport::MAX_ROWS + 1, $this->row('DN 111 AA')));
        $this->post(route('elabel.bpkb.import'), ['import_file' => $file])
            ->assertSessionHas('error', fn ($error) => str_contains($error, 'Maksimal'));
    }

    public function test_opd_cannot_import(): void
    {
        $user = User::factory()->make(['id' => 999901, 'role' => UserRole::OPD]);
        $this->actingAs($user)->post(route('elabel.bpkb.import'), [
            'import_file' => $this->csv($this->row('DN 999 AA')),
        ])->assertRedirect(route('home'));
        $this->assertDatabaseMissing('elabel_bpkb', ['plate_number' => 'DN 999 AA']);
    }

    public function test_manual_entry_still_creates_a_record_and_rejects_duplicates(): void
    {
        $input = ['year' => 2024, 'vehicle_type' => 'motor', 'plate_number' => 'dn 42 bb', 'warna' => 'Biru'];
        $this->post(route('elabel.bpkb.store'), $input)
            ->assertRedirect(route('elabel.bpkb.index', ['type' => 'r2']))->assertSessionHas('success');
        $this->post(route('elabel.bpkb.store'), $input)->assertSessionHas('error');
        $this->assertSame('Biru', ElabelBpkb::where('plate_number', 'DN 42 BB')->sole()->warna);
    }
}
