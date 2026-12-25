<?php

namespace App\Jobs\Elabel\Dynamic;

use App\Services\Elabel\Dynamic\ArchiveExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessArchiveExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $batchId) {}

    public function handle(ArchiveExportService $service): void
    {
        $service->executeExportBatch($this->batchId);
    }
}
