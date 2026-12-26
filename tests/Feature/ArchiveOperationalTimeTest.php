<?php

namespace Tests\Feature;

use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveItemGrant;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveTypeVersion;
use App\Models\Elabel\Dynamic\ArchiveUnitUser;
use Tests\TestCase;

class ArchiveOperationalTimeTest extends TestCase
{
    public function test_operational_times_cross_midnight_in_wita_without_shifting_business_dates(): void
    {
        config(['app.timezone' => 'Asia/Makassar']);
        foreach ([
            ArchiveItem::class => ['registered_at'],
            ArchiveAttachment::class => ['verified_at'],
            ArchiveItemGrant::class => ['revoked_at', 'expires_at'],
            ArchiveExit::class => ['exited_at', 'restored_at'],
            ArchiveLoan::class => ['approved_at', 'returned_at'],
            ArchiveMovement::class => ['moved_at'],
            ArchiveUnitUser::class => ['assigned_at', 'revoked_at'],
            ArchiveTypeVersion::class => ['published_at'],
        ] as $class => $fields) {
            foreach ($fields as $field) {
                $model = new $class;
                $model->setRawAttributes([$field => '2026-12-25 16:15:00']);
                $this->assertSame('2026-12-26 00:15', $model->{$field}->timezone('Asia/Makassar')->format('Y-m-d H:i'));
                $model->{$field} = '2026-12-26 00:30:00';
                $this->assertSame('2026-12-25 16:30:00', $model->getAttributes()[$field]);
            }
        }

        $loan = new ArchiveLoan;
        $loan->setRawAttributes(['due_on' => '2026-12-25']);
        $this->assertSame('2026-12-25', $loan->due_on->toDateString());
    }
}
