<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

abstract class ElabelBpkbTestCase extends TestCase
{
    use DatabaseTransactions;

    protected ElabelBpkb $bpkb;

    protected User $admin;

    protected const PDF = "%PDF-1.4\nexample\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => UserRole::SUPERADMIN]);
        $this->actingAs($this->admin);
        $box = ElabelBox::create(['box_code' => 'TEST-'.uniqid(), 'created_by' => $this->admin->id, 'vehicle_type' => 'R4']);
        $this->bpkb = ElabelBpkb::create([
            'input_by' => $this->admin->id,
            'plate_number' => 'TEST '.uniqid(), 'year' => 2025, 'vehicle_type' => 'R4',
            'box_id' => $box->id, 'status' => 'Tersedia', 'pdf_path' => 'elabel/bpkb/test.pdf',
        ]);
    }
}
