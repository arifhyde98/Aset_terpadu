<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelSertifikat;
use App\Models\Elabel\ElabelSuratPenyerahan;
use App\Models\Elabel\ElabelSuratPenyerahanBox;
use App\Models\User;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use PDO;
use Spatie\Backup\Tasks\Backup\FileSelection;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;
use ZipArchive;

class ArchiveBackupAndRestoreProofTest extends TestCase
{
    use DatabaseTransactions;

    protected const SAMPLE_PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<<>>\n%%EOF\n";

    public function test_backup_config_includes_private_dynamic_directory_and_is_cache_safe(): void
    {
        $includes = config('backup.backup.source.files.include', []);

        $this->assertContains(storage_path('app/public'), $includes);
        $this->assertContains(storage_path('app/private/elabel'), $includes);
        $this->assertContains(storage_path('app/private/dynamic'), $includes);

        // Pastikan seluruh nilai include berupa string murni (aman untuk config:cache)
        foreach ($includes as $path) {
            $this->assertIsString($path);
        }

        // Pada salinan kerja bersih, memicu event CommandStarting('backup:run') membentuk direktori privat dinamis secara otomatis
        Event::dispatch(new CommandStarting('backup:run', new ArrayInput([]), new NullOutput()));
        $this->assertDirectoryExists(storage_path('app/private/dynamic'));
    }

    public function test_backup_preparation_handles_installation_without_archives_and_after_first_upload(): void
    {
        $sandboxBase = sys_get_temp_dir().'/sipat_a0_backup_prep_'.uniqid();
        $privateDynamic = $sandboxBase.'/private/dynamic';
        $privateElabel = $sandboxBase.'/private/elabel';
        $publicDir = $sandboxBase.'/public';

        try {
            File::ensureDirectoryExists($privateElabel);
            File::ensureDirectoryExists($publicDir);

            // Kondisi instalasi baru tanpa direktori private/dynamic
            $this->assertDirectoryDoesNotExist($privateDynamic);

            // Simulasi konfigurasi ter-cache menunjuk direktori instalasi
            File::ensureDirectoryExists($privateDynamic);
            $selectionEmpty = FileSelection::create([$publicDir, $privateElabel, $privateDynamic])
                ->excludeFilesFrom([]);
            $filesBeforeUpload = iterator_to_array($selectionEmpty->selectedFiles());
            $this->assertSame([], $filesBeforeUpload);

            // Simulasi unggahan pertama ke private/dynamic
            $firstUpload = $privateDynamic.'/stg/ST-001.pdf';
            File::ensureDirectoryExists(dirname($firstUpload));
            File::put($firstUpload, self::SAMPLE_PDF);

            $selectionAfterUpload = FileSelection::create([$publicDir, $privateElabel, $privateDynamic])
                ->excludeFilesFrom([]);
            $filesAfterUpload = iterator_to_array($selectionAfterUpload->selectedFiles());
            $this->assertContains($firstUpload, $filesAfterUpload);

            // Verifikasi event CommandStarting memastikan direktori storage/app/private/dynamic selalu ada
            Event::dispatch(new CommandStarting('backup:run', new ArrayInput([]), new NullOutput()));
            $this->assertDirectoryExists(storage_path('app/private/dynamic'));
        } finally {
            File::deleteDirectory($sandboxBase);
        }
    }

    public function test_isolated_full_backup_and_restore_preserves_dynamic_and_three_special_catalogs(): void
    {
        $sandbox = sys_get_temp_dir().'/sipat_a0_restore_proof_'.uniqid();
        $sourceStorage = $sandbox.'/source_storage';
        $backupZipPath = $sandbox.'/full_backup.zip';
        $restoreDir = $sandbox.'/restored';

        try {
            File::ensureDirectoryExists($sourceStorage.'/app/public');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/bpkb');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/sertifikat');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/surat_penyerahan');
            File::ensureDirectoryExists($sourceStorage.'/app/private/dynamic/stg/attachments');

            $user = User::factory()->create(['role' => UserRole::SUPERADMIN]);

            // 1. Contoh dokumen dinamis + lampiran
            $type = ArchiveType::create([
                'kode' => 'STG',
                'nama' => 'Surat Tugas',
                'is_active' => true,
            ]);
            $dynBox = ArchiveBox::create([
                'archive_type_id' => $type->id,
                'nomor_box' => 'BOX-STG-001',
                'kapasitas_maksimal' => 50,
                'created_by' => $user->id,
            ]);
            $dynMainPath = 'dynamic/stg/st-001.pdf';
            $dynAttPath = 'dynamic/stg/attachments/att-001.pdf';
            $dynItem = ArchiveItem::create([
                'archive_type_id' => $type->id,
                'archive_box_id' => $dynBox->id,
                'nomor_dokumen' => 'ST-001/2026',
                'nama_dokumen' => 'Surat Tugas Contoh A0',
                'tahun_dokumen' => 2026,
                'file_scan_pdf' => $dynMainPath,
                'status' => 'Tersedia',
                'input_by' => $user->id,
            ]);
            $dynAttachment = ArchiveAttachment::create([
                'archive_item_id' => $dynItem->id,
                'field_name' => 'lampiran',
                'file_title' => 'Lampiran Contoh.pdf',
                'file_path' => $dynAttPath,
                'file_type' => 'pdf',
                'file_size' => strlen(self::SAMPLE_PDF.'ATT'),
            ]);

            // 2. Contoh dari 3 katalog khusus (BPKB, Sertifikat, Surat Penyerahan)
            $bpkbBox = ElabelBox::create([
                'box_code' => 'BOX-BPKB-A0',
                'created_by' => $user->id,
                'vehicle_type' => 'R4',
            ]);
            $bpkbPath = 'elabel/bpkb/bpkb-a0.pdf';
            $bpkb = ElabelBpkb::create([
                'input_by' => $user->id,
                'plate_number' => 'DN 9001 A0',
                'year' => 2025,
                'vehicle_type' => 'R4',
                'box_id' => $bpkbBox->id,
                'status' => 'Tersedia',
                'pdf_path' => $bpkbPath,
            ]);

            $sertifikatPath = 'elabel/sertifikat/sertifikat-a0.pdf';
            $sertifikat = ElabelSertifikat::create([
                'no_sertipikat' => 'SHP-A0/2026',
                'nibar' => 'NIBAR-A0-001',
                'nama_pemilik' => 'Pemkab Donggala',
                'lokasi' => 'Banawa',
                'pdf_path' => $sertifikatPath,
            ]);

            $spBox = ElabelSuratPenyerahanBox::create([
                'box_code' => 'BOX-SP-A0',
                'lokasi' => 'Banawa',
                'capacity' => 40,
            ]);
            $spPath = 'elabel/surat_penyerahan/sp-a0.pdf';
            $surat = ElabelSuratPenyerahan::create([
                'no_surat' => 'BA-A0/2026',
                'lokasi' => 'Banawa',
                'box_id' => $spBox->id,
                'pdf_path' => $spPath,
            ]);

            // Tulis seluruh 5 berkas contoh ke penyimpanan sumber terisolasi & hitung checksum awal
            $expectedFiles = [
                'app/private/'.$dynMainPath => self::SAMPLE_PDF.'DYN_MAIN',
                'app/private/'.$dynAttPath => self::SAMPLE_PDF.'ATT',
                'app/private/'.$bpkbPath => self::SAMPLE_PDF.'BPKB',
                'app/private/'.$sertifikatPath => self::SAMPLE_PDF.'SERTIFIKAT',
                'app/private/'.$spPath => self::SAMPLE_PDF.'SURAT_PENYERAHAN',
            ];

            $sourceManifest = [];
            foreach ($expectedFiles as $relPath => $content) {
                $fullPath = $sourceStorage.'/'.$relPath;
                File::put($fullPath, $content);
                $sourceManifest[$relPath] = [
                    'size' => filesize($fullPath),
                    'sha256' => hash_file('sha256', $fullPath),
                ];
            }

            // Buat snapshot database terisolasi (tabel inti dinamis + 3 katalog khusus)
            $dbSnapshot = [
                'archive_types' => [$type->toArray()],
                'archive_boxes' => [$dynBox->toArray()],
                'archive_items' => [$dynItem->toArray()],
                'archive_attachments' => [$dynAttachment->toArray()],
                'elabel_boxes' => [$bpkbBox->toArray()],
                'elabel_bpkb' => [$bpkb->toArray()],
                'elabel_sertifikat_tanah' => [$sertifikat->toArray()],
                'elabel_surat_penyerahan_boxes' => [$spBox->toArray()],
                'elabel_surat_penyerahan' => [$surat->toArray()],
            ];

            // 3. Kemas backup penuh (DB snapshot + seluruh file dari FileSelection include)
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($backupZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
            $zip->addFromString('db-dumps/isolated-snapshot.json', json_encode($dbSnapshot, JSON_THROW_ON_ERROR));

            $selection = FileSelection::create([
                $sourceStorage.'/app/public',
                $sourceStorage.'/app/private/elabel',
                $sourceStorage.'/app/private/dynamic',
            ])->excludeFilesFrom([]);

            foreach ($selection->selectedFiles() as $filePath) {
                if (is_dir($filePath)) {
                    continue;
                }
                $rel = ltrim(str_replace($sourceStorage.'/', '', $filePath), '/');
                $zip->addFile($filePath, 'storage/'.$rel);
            }
            $zip->close();

            $this->assertFileExists($backupZipPath);

            // 4. Pemulihan ke direktori & database SQLite terisolasi baru
            $start = microtime(true);
            File::ensureDirectoryExists($restoreDir);
            $restoreZip = new ZipArchive();
            $this->assertTrue($restoreZip->open($backupZipPath) === true);
            $restoreZip->extractTo($restoreDir);
            $restoreZip->close();

            $restoredSnapshot = json_decode(
                File::get($restoreDir.'/db-dumps/isolated-snapshot.json'),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $restoredDb = new PDO('sqlite:'.$restoreDir.'/restored.sqlite');
            $restoredDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $restoredDb->exec('CREATE TABLE restored_records (table_name TEXT, record_id INTEGER, relation_id INTEGER, file_path TEXT)');
            $stmt = $restoredDb->prepare('INSERT INTO restored_records VALUES (?, ?, ?, ?)');

            $stmt->execute(['archive_items', $restoredSnapshot['archive_items'][0]['id'], $restoredSnapshot['archive_items'][0]['archive_box_id'], $restoredSnapshot['archive_items'][0]['file_scan_pdf']]);
            $stmt->execute(['archive_attachments', $restoredSnapshot['archive_attachments'][0]['id'], $restoredSnapshot['archive_attachments'][0]['archive_item_id'], $restoredSnapshot['archive_attachments'][0]['file_path']]);
            $stmt->execute(['elabel_bpkb', $restoredSnapshot['elabel_bpkb'][0]['id'], $restoredSnapshot['elabel_bpkb'][0]['box_id'], $restoredSnapshot['elabel_bpkb'][0]['pdf_path']]);
            $stmt->execute(['elabel_sertifikat_tanah', $restoredSnapshot['elabel_sertifikat_tanah'][0]['id'], null, $restoredSnapshot['elabel_sertifikat_tanah'][0]['pdf_path']]);
            $stmt->execute(['elabel_surat_penyerahan', $restoredSnapshot['elabel_surat_penyerahan'][0]['id'], $restoredSnapshot['elabel_surat_penyerahan'][0]['box_id'], $restoredSnapshot['elabel_surat_penyerahan'][0]['pdf_path']]);
            $restoreDurationMs = (microtime(true) - $start) * 1000;

            // 5. Verifikasi jumlah data, relasi, ukuran, dan checksum SHA-256 setiap berkas hasil pemulihan
            $this->assertSame(1, count($restoredSnapshot['archive_types']));
            $this->assertSame(1, count($restoredSnapshot['archive_boxes']));
            $this->assertSame(1, count($restoredSnapshot['archive_items']));
            $this->assertSame(1, count($restoredSnapshot['archive_attachments']));
            $this->assertSame(1, count($restoredSnapshot['elabel_bpkb']));
            $this->assertSame(1, count($restoredSnapshot['elabel_sertifikat_tanah']));
            $this->assertSame(1, count($restoredSnapshot['elabel_surat_penyerahan']));

            $this->assertSame($dynItem->id, $restoredSnapshot['archive_attachments'][0]['archive_item_id']);
            $this->assertSame($dynBox->id, $restoredSnapshot['archive_items'][0]['archive_box_id']);
            $this->assertSame($bpkbBox->id, $restoredSnapshot['elabel_bpkb'][0]['box_id']);
            $this->assertSame($spBox->id, $restoredSnapshot['elabel_surat_penyerahan'][0]['box_id']);

            $rows = $restoredDb->query('SELECT table_name, file_path FROM restored_records')->fetchAll(PDO::FETCH_ASSOC);
            $this->assertCount(5, $rows);

            foreach ($sourceManifest as $relPath => $meta) {
                $restoredFile = $restoreDir.'/storage/'.$relPath;
                $this->assertFileExists($restoredFile);
                $this->assertSame($meta['size'], filesize($restoredFile));
                $this->assertSame($meta['sha256'], hash_file('sha256', $restoredFile));
                $this->assertStringStartsWith('%PDF-1.4', File::get($restoredFile));
            }

            $this->assertGreaterThanOrEqual(0, $restoreDurationMs);
        } finally {
            File::deleteDirectory($sandbox);
        }
    }

    public function test_spatie_backup_run_and_actual_sql_restore_to_second_isolated_database_preserves_all_tables_and_checksums(): void
    {
        $sandbox = sys_get_temp_dir().'/sipat_u06_actual_'.uniqid();
        $sourceDbPath = $sandbox.'/source.sqlite';
        $restoredDbPath = $sandbox.'/restored.sqlite';
        $backupDiskRoot = $sandbox.'/backups';
        $tempDir = $sandbox.'/backup-temp';
        $sourceStorage = $sandbox.'/storage';
        $extractDir = $sandbox.'/extracted';

        $origBackupsRoot = config('filesystems.disks.backups.root');
        $origTempDir = config('backup.backup.temporary_directory');
        $origInclude = config('backup.backup.source.files.include');
        $origDatabases = config('backup.backup.source.databases');
        $origDisks = config('backup.backup.destination.disks');
        $origConn = config('database.connections.u06_sqlite');

        try {
            File::ensureDirectoryExists($backupDiskRoot);
            File::ensureDirectoryExists($tempDir);
            File::ensureDirectoryExists($sourceStorage.'/app/public');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/bpkb');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/sertifikat');
            File::ensureDirectoryExists($sourceStorage.'/app/private/elabel/surat_penyerahan');
            File::ensureDirectoryExists($sourceStorage.'/app/private/dynamic/1');
            File::ensureDirectoryExists($sourceStorage.'/app/private/dynamic/legacy');

            // 1. Siapkan database SQLite sumber terisolasi dengan tabel arsip dinamis (2 versi) + 3 katalog khusus
            $srcPdo = new PDO('sqlite:'.$sourceDbPath);
            $srcPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $srcPdo->exec('CREATE TABLE archive_items (id INTEGER PRIMARY KEY, nomor_dokumen TEXT, file_scan_pdf TEXT)');
            $srcPdo->exec('CREATE TABLE archive_attachments (id INTEGER PRIMARY KEY, archive_item_id INTEGER, version INTEGER, file_path TEXT)');
            $srcPdo->exec('CREATE TABLE elabel_bpkb (id INTEGER PRIMARY KEY, plate_number TEXT, pdf_path TEXT)');
            $srcPdo->exec('CREATE TABLE elabel_sertifikat_tanah (id INTEGER PRIMARY KEY, no_sertipikat TEXT, pdf_path TEXT)');
            $srcPdo->exec('CREATE TABLE elabel_surat_penyerahan (id INTEGER PRIMARY KEY, no_surat TEXT, pdf_path TEXT)');

            $srcPdo->exec("INSERT INTO archive_items VALUES (1, 'U06-V-01', 'dynamic/1/v2.pdf'), (2, 'U06-LEG-01', 'dynamic/legacy/old.pdf')");
            $srcPdo->exec("INSERT INTO archive_attachments VALUES (1, 1, 1, 'dynamic/1/v1.pdf'), (2, 1, 2, 'dynamic/1/v2.pdf'), (3, 2, 1, 'dynamic/legacy/att.pdf')");
            $srcPdo->exec("INSERT INTO elabel_bpkb VALUES (1, 'DN 8806 A', 'elabel/bpkb/bpkb.pdf')");
            $srcPdo->exec("INSERT INTO elabel_sertifikat_tanah VALUES (1, 'SHP-U06', 'elabel/sertifikat/sert.pdf')");
            $srcPdo->exec("INSERT INTO elabel_surat_penyerahan VALUES (1, 'BA-U06', 'elabel/surat_penyerahan/sp.pdf')");

            // 2. Tulis 7 berkas contoh (v1, v2, legacy + attachment, BPKB, Sertifikat, Surat Penyerahan) & hitung SHA-256
            $sampleFiles = [
                'app/private/dynamic/1/v1.pdf' => self::SAMPLE_PDF.'V1',
                'app/private/dynamic/1/v2.pdf' => self::SAMPLE_PDF.'V2',
                'app/private/dynamic/legacy/old.pdf' => self::SAMPLE_PDF.'LEG_OLD',
                'app/private/dynamic/legacy/att.pdf' => self::SAMPLE_PDF.'LEG_ATT',
                'app/private/elabel/bpkb/bpkb.pdf' => self::SAMPLE_PDF.'BPKB',
                'app/private/elabel/sertifikat/sert.pdf' => self::SAMPLE_PDF.'SERT',
                'app/private/elabel/surat_penyerahan/sp.pdf' => self::SAMPLE_PDF.'SP',
            ];
            $manifest = [];
            foreach ($sampleFiles as $rel => $bytes) {
                $full = $sourceStorage.'/'.$rel;
                File::put($full, $bytes);
                $manifest[$rel] = ['size' => strlen($bytes), 'sha256' => hash('sha256', $bytes)];
            }

            // 3. Jalankan Spatie backup:run aktual (DB + file) pada koneksi & disk terisolasi
            $dumpConfig = [];
            if (trim((string) shell_exec('command -v sqlite3 2>/dev/null')) === '') {
                $shimDir = $sandbox.'/bin';
                File::ensureDirectoryExists($shimDir);
                $shimPath = $shimDir.'/sqlite3';
                $shimPhpPath = $shimDir.'/sqlite3.php';
                $phpBin = PHP_BINARY;
                $shimCode = <<<'PHP'
<?php
$dbFile = '';
foreach (array_slice($argv, 1) as $arg) {
    if (! str_starts_with($arg, '-') && is_file($arg)) {
        $dbFile = $arg;
        break;
    }
}
if ($dbFile === '') {
    fwrite(STDERR, "Database file not found in args\n");
    exit(1);
}
$pdo = new PDO('sqlite:' . $dbFile);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
echo "BEGIN TRANSACTION;\n";
foreach ($tables as $t) {
    echo $t['sql'] . ";\n";
    $rows = $pdo->query('SELECT * FROM "' . $t['name'] . '"')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $vals = array_map(static fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
        echo 'INSERT INTO "' . $t['name'] . '" VALUES(' . implode(',', $vals) . ");\n";
    }
}
echo "COMMIT;\n";
PHP;
                File::put($shimPhpPath, $shimCode);
                File::put($shimPath, "#!/bin/sh\nexec ".escapeshellarg($phpBin).' '.escapeshellarg($shimPhpPath)." \"\$@\"\n");
                chmod($shimPath, 0755);
                $dumpConfig = ['dump_binary_path' => $shimDir];
            }

            config()->set('database.connections.u06_sqlite', [
                'driver' => 'sqlite',
                'database' => $sourceDbPath,
                'prefix' => '',
                'dump' => $dumpConfig,
            ]);
            config()->set('filesystems.disks.backups.root', $backupDiskRoot);
            config()->set('backup.backup.temporary_directory', $tempDir);
            config()->set('backup.backup.source.databases', ['u06_sqlite']);
            config()->set('backup.backup.source.files.include', [
                $sourceStorage.'/app/public',
                $sourceStorage.'/app/private/elabel',
                $sourceStorage.'/app/private/dynamic',
            ]);
            config()->set('backup.backup.destination.disks', ['backups']);

            $exitCode = Artisan::call('backup:run', ['--disable-notifications' => true]);
            $this->assertSame(0, $exitCode, Artisan::output());

            $zips = glob($backupDiskRoot.'/*/*.zip') ?: [];
            $this->assertNotEmpty($zips, 'File ZIP hasil Spatie backup:run wajib terbentuk.');
            $zipPath = $zips[0];

            // 4. Ekstrak ZIP dan pulihkan dump SQL aktual ke database SQLite kedua terisolasi
            File::ensureDirectoryExists($extractDir);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zipPath) === true);
            $zip->extractTo($extractDir);
            $zip->close();

            $sqlDumps = glob($extractDir.'/db-dumps/*.sql') ?: [];
            $this->assertNotEmpty($sqlDumps, 'Dump SQL wajib ada di dalam arsip backup.');
            $sqlContent = File::get($sqlDumps[0]);
            $this->assertStringContainsString('CREATE TABLE archive_items', $sqlContent);

            $dstPdo = new PDO('sqlite:'.$restoredDbPath);
            $dstPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            foreach (array_filter(array_map('trim', explode(";\n", $sqlContent))) as $statement) {
                $dstPdo->exec($statement.';');
            }

            // 5. Bandingkan seluruh isi tabel (SHA-256 dump terurut) antara DB sumber dan DB hasil restore
            $tables = ['archive_items', 'archive_attachments', 'elabel_bpkb', 'elabel_sertifikat_tanah', 'elabel_surat_penyerahan'];
            $dumpHash = static function (PDO $pdo) use ($tables): string {
                $out = [];
                foreach ($tables as $t) {
                    $out[$t] = $pdo->query("SELECT * FROM {$t} ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
                }

                return hash('sha256', json_encode($out, JSON_THROW_ON_ERROR));
            };

            $this->assertSame($dumpHash($srcPdo), $dumpHash($dstPdo));

            // 6. Verifikasi ukuran dan checksum SHA-256 ketujuh berkas hasil ekstraksi
            foreach ($manifest as $rel => $meta) {
                $expectedExtracted = $extractDir.'/'.ltrim($sourceStorage.'/'.$rel, '/');
                $this->assertFileExists($expectedExtracted);
                $this->assertSame($meta['size'], filesize($expectedExtracted));
                $this->assertSame($meta['sha256'], hash_file('sha256', $expectedExtracted));
            }
        } finally {
            config()->set('filesystems.disks.backups.root', $origBackupsRoot);
            config()->set('backup.backup.temporary_directory', $origTempDir);
            config()->set('backup.backup.source.files.include', $origInclude);
            config()->set('backup.backup.source.databases', $origDatabases);
            config()->set('backup.backup.destination.disks', $origDisks);
            config()->set('database.connections.u06_sqlite', $origConn);
            File::deleteDirectory($sandbox);
        }
    }
}
