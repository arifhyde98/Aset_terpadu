<?php

namespace Tests\Feature;

use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Tests\Support\IsolatedDatabaseGuard;
use Tests\TestCase;

class ActivitySearchCollationTest extends TestCase
{
    public function test_search_handles_audit_json_with_mixed_mysql_collations(): void
    {
        IsolatedDatabaseGuard::assertCurrentConnectionSafe();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requires MySQL collation handling.');
        }

        // Shadow the migrated table for this connection only.
        DB::statement('CREATE TEMPORARY TABLE audit_logs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED,
            action VARCHAR(50), entity VARCHAR(50), entity_id INT,
            old_data TEXT, new_data TEXT, ip_address VARCHAR(45), user_agent TEXT, created_at DATETIME
        ) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
        try {
            DB::table('audit_logs')->insert([
                'action' => 'update',
                'entity' => 'aset_tanah',
                'entity_id' => 1,
                'new_data' => json_encode(['nama_aset' => 'GedungUji 100%']),
                'created_at' => now(),
            ]);

            $service = app(ActivityLogService::class);
            $service->resetSchemaCache();
            foreach (['gedunguji 100%' => 1, 'gedunguji 100X' => 0] as $term => $expected) {
                $result = $service->getPaginatedActivities('sipat', $term, 1, '/activities');
                $this->assertSame($expected, $result['counts']['sipat']);
                $this->assertCount($expected, $result['activities']->items());
            }
        } finally {
            DB::statement('DROP TEMPORARY TABLE audit_logs');
        }
    }
}
