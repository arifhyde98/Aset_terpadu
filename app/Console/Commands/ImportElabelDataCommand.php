<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class ImportElabelDataCommand extends Command
{
    /** @var array<int, string> */
    private const FORBIDDEN_DBS = [
        'db_sipat_terpadu',
        'db_sipat_staging',
        'elabel',
        'e_randis_php_testing',
        'mysql',
        'information_schema',
        'performance_schema',
        'sys',
    ];

    private const ISOLATED_SOCKET_PREFIX = '/tmp/sipat_';
    private const ISOLATED_DB_PATTERN = '/^sipat_[a-z0-9_]*isolated[a-z0-9_]*$/i';
    private const SQL_IDENTIFIER_PATTERN = '/^[a-zA-Z0-9_]+$/';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'elabel:import-data
        {--allow-isolated-test-import : Izinkan eksekusi hanya pada lingkungan uji terisolasi}
        {--source-connection=mysql : Nama koneksi database sumber terisolasi}
        {--source-db=elabel : Nama database sumber terisolasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import legacy eLabel data (DIBLOKIR di production; hanya untuk uji terisolasi)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        try {
            [$sourceConnection, $sourceDb] = $this->guardIsolatedExecution();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info('Starting isolated eLabel Data Migration...');

        // 1. Build User Mapping Map (source user_id -> target user_id)
        $this->info('Mapping users...');
        $legacyUsers = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`users`");
        $defaultAdminId = DB::table('users')->value('id') ?? 1;
        $userMap = [];

        foreach ($legacyUsers as $lUser) {
            $matchedId = DB::table('users')
                ->where('email', $lUser->email)
                ->value('id');

            $userMap[$lUser->id] = $matchedId ?: $defaultAdminId;
        }

        $resolveUser = static function ($oldId) use ($userMap, $defaultAdminId) {
            if (!$oldId) {
                return $defaultAdminId;
            }
            return $userMap[$oldId] ?? $defaultAdminId;
        };

        // Disable Foreign Key checks temporarily for clean bulk insert
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');

        try {
            // 1. elabel_boxes
            $this->info('Migrating boxes...');
            DB::table('elabel_boxes')->truncate();
            $boxes = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`boxes`");
            foreach ($boxes as $row) {
                DB::table('elabel_boxes')->insert([
                    'id'           => $row->id,
                    'created_by'   => $resolveUser($row->created_by),
                    'created_at'   => $row->created_at,
                    'updated_at'   => $row->updated_at,
                    'box_code'     => $row->box_code,
                    'location'     => $row->location,
                    'vehicle_type' => $row->vehicle_type,
                ]);
            }
            $this->info('Migrated ' . count($boxes) . ' boxes.');

            // 2. elabel_box_years
            $this->info('Migrating box_years...');
            DB::table('elabel_box_years')->truncate();
            $boxYears = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`box_years`");
            foreach ($boxYears as $row) {
                DB::table('elabel_box_years')->insert([
                    'id'     => $row->id,
                    'box_id' => $row->box_id,
                    'year'   => $row->year,
                ]);
            }
            $this->info('Migrated ' . count($boxYears) . ' box_years.');

            // 3. elabel_bpkb
            $this->info('Migrating bpkb...');
            DB::table('elabel_bpkb')->truncate();
            $bpkbRows = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`bpkb`");
            foreach ($bpkbRows as $row) {
                $pdfPath = $row->pdf_path;
                if ($pdfPath && strpos($pdfPath, 'elabel/') !== 0) {
                    $pdfPath = 'elabel/' . ltrim($pdfPath, '/');
                }

                DB::table('elabel_bpkb')->insert([
                    'id'           => $row->id,
                    'box_id'       => $row->box_id,
                    'year'         => $row->year,
                    'vehicle_type' => $row->vehicle_type,
                    'plate_number' => $row->plate_number,
                    'no_bpkb'      => $row->no_bpkb,
                    'nibar'        => $row->nibar,
                    'no_rangka'    => $row->no_rangka,
                    'no_mesin'     => $row->no_mesin,
                    'merek'        => $row->merek,
                    'tipe'         => $row->tipe,
                    'isi_silinder' => $row->isi_silinder,
                    'warna'        => $row->warna,
                    'pengguna'     => $row->pengguna,
                    'status'       => $row->status,
                    'pdf_path'     => $pdfPath,
                    'input_by'     => $resolveUser($row->input_by),
                    'created_at'   => $row->created_at,
                    'updated_at'   => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($bpkbRows) . ' bpkb records.');

            // 4. elabel_bpkb_deletes
            $this->info('Migrating bpkb_deletes...');
            DB::table('elabel_bpkb_deletes')->truncate();
            $bpkbDeletes = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`bpkb_deletes`");
            foreach ($bpkbDeletes as $row) {
                $pdfPath = $row->pdf_path;
                if ($pdfPath && strpos($pdfPath, 'elabel/') !== 0) {
                    $pdfPath = 'elabel/' . ltrim($pdfPath, '/');
                }
                $docPath = $row->support_doc_path;
                if ($docPath && strpos($docPath, 'elabel/') !== 0) {
                    $docPath = 'elabel/' . ltrim($docPath, '/');
                }

                DB::table('elabel_bpkb_deletes')->insert([
                    'id'               => $row->id,
                    'bpkb_id'          => $row->bpkb_id,
                    'box_id'           => $row->box_id,
                    'box_code'         => $row->box_code,
                    'year'             => $row->year,
                    'vehicle_type'     => $row->vehicle_type,
                    'plate_number'     => $row->plate_number,
                    'no_bpkb'          => $row->no_bpkb,
                    'nibar'            => $row->nibar,
                    'no_rangka'        => $row->no_rangka,
                    'no_mesin'         => $row->no_mesin,
                    'merek'            => $row->merek,
                    'tipe'             => $row->tipe,
                    'isi_silinder'     => $row->isi_silinder,
                    'warna'            => $row->warna,
                    'pengguna'         => $row->pengguna,
                    'status'           => $row->status,
                    'pdf_path'         => $pdfPath,
                    'input_by'         => $row->input_by ? $resolveUser($row->input_by) : null,
                    'deleted_by'       => $resolveUser($row->deleted_by),
                    'deleted_at'       => $row->deleted_at,
                    'reason'           => $row->reason,
                    'reason_detail'    => $row->reason_detail,
                    'support_doc_path' => $docPath,
                ]);
            }
            $this->info('Migrated ' . count($bpkbDeletes) . ' bpkb_deletes records.');

            // 5. elabel_sertifikat_boxes
            $this->info('Migrating sertifikat_boxes...');
            DB::table('elabel_sertifikat_boxes')->truncate();
            $sertifikatBoxes = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`sertifikat_boxes`");
            foreach ($sertifikatBoxes as $row) {
                DB::table('elabel_sertifikat_boxes')->insert([
                    'id'         => $row->id,
                    'box_code'   => $row->box_code,
                    'lokasi'     => $row->lokasi,
                    'created_by' => $row->created_by ? $resolveUser($row->created_by) : null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($sertifikatBoxes) . ' sertifikat_boxes.');

            // 6. elabel_sertifikat_tanah
            $this->info('Migrating sertifikat_tanah...');
            DB::table('elabel_sertifikat_tanah')->truncate();
            $sertifikatRows = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`sertifikat_tanah`");
            foreach ($sertifikatRows as $row) {
                $pdfPath = $row->pdf_path;
                if ($pdfPath) {
                    $pdfPath = str_replace('uploads/', '', ltrim($pdfPath, '/'));
                    if (strpos($pdfPath, 'elabel/') !== 0) {
                        $pdfPath = 'elabel/' . $pdfPath;
                    }
                }

                DB::table('elabel_sertifikat_tanah')->insert([
                    'id'                => $row->id,
                    'no_sertipikat'     => $row->no_sertipikat,
                    'nibar'             => $row->nibar,
                    'status_penggunaan' => $row->status_penggunaan,
                    'spesifikasi'       => $row->spesifikasi,
                    'luas'              => $row->luas,
                    'tanggal_perolehan' => $row->tanggal_perolehan,
                    'nilai_perolehan'   => $row->nilai_perolehan,
                    'nama_pemilik'      => $row->nama_pemilik,
                    'cara_perolehan'    => $row->cara_perolehan,
                    'alamat'            => $row->alamat,
                    'lokasi'            => $row->lokasi,
                    'dinas'             => $row->dinas,
                    'sync_status'       => $row->sync_status,
                    'data_version'      => $row->data_version,
                    'box_id'            => $row->box_id,
                    'pdf_path'          => $pdfPath,
                    'created_at'        => $row->created_at,
                    'updated_at'        => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($sertifikatRows) . ' sertifikat_tanah.');

            // 7. elabel_surat_penyerahan_boxes
            $this->info('Migrating surat_penyerahan_boxes...');
            DB::table('elabel_surat_penyerahan_boxes')->truncate();
            $spBoxes = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`surat_penyerahan_boxes`");
            foreach ($spBoxes as $row) {
                DB::table('elabel_surat_penyerahan_boxes')->insert([
                    'id'         => $row->id,
                    'box_code'   => $row->box_code,
                    'lokasi'     => $row->lokasi,
                    'created_by' => $row->created_by ? $resolveUser($row->created_by) : null,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($spBoxes) . ' surat_penyerahan_boxes.');

            // 8. elabel_surat_penyerahan
            $this->info('Migrating surat_penyerahan...');
            DB::table('elabel_surat_penyerahan')->truncate();
            $spRows = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`surat_penyerahan`");
            foreach ($spRows as $row) {
                $pdfPath = $row->pdf_path;
                if ($pdfPath && strpos($pdfPath, 'elabel/') !== 0) {
                    $pdfPath = 'elabel/' . ltrim($pdfPath, '/');
                }

                DB::table('elabel_surat_penyerahan')->insert([
                    'id'                => $row->id,
                    'nibar'             => $row->nibar,
                    'no_surat'          => $row->no_surat,
                    'status_penggunaan' => $row->status_penggunaan,
                    'spesifikasi'       => $row->spesifikasi,
                    'jenis_penyerahan'  => $row->jenis_penyerahan,
                    'luas'              => $row->luas,
                    'tanggal_perolehan' => $row->tanggal_perolehan,
                    'alamat'            => $row->alamat,
                    'lokasi'            => $row->lokasi,
                    'dinas'             => $row->dinas,
                    'pemberi_hibah'     => $row->pemberi_hibah,
                    'pdf_path'          => $pdfPath,
                    'box_id'            => $row->box_id,
                    'created_at'        => $row->created_at,
                    'updated_at'        => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($spRows) . ' surat_penyerahan.');

            // 9. elabel_loans
            $this->info('Migrating loans...');
            DB::table('elabel_loans')->truncate();
            $loans = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`loans`");
            foreach ($loans as $row) {
                DB::table('elabel_loans')->insert([
                    'id'                => $row->id,
                    'bpkb_id'           => $row->bpkb_id,
                    'requester_id'      => $row->requester_id ? $resolveUser($row->requester_id) : null,
                    'requester_name'    => $row->requester_name,
                    'requester_phone'   => $row->requester_phone,
                    'requester_email'   => $row->requester_email,
                    'requester_org'     => $row->requester_org,
                    'requester_address' => $row->requester_address,
                    'requester_note'    => $row->requester_note,
                    'requested_at'      => $row->requested_at,
                    'approved_by'       => $row->approved_by ? $resolveUser($row->approved_by) : null,
                    'approved_at'       => $row->approved_at,
                    'status'            => $row->status,
                    'note'              => $row->note,
                    'created_at'        => $row->created_at,
                    'updated_at'        => $row->updated_at,
                ]);
            }
            $this->info('Migrated ' . count($loans) . ' loans.');

            // 10. elabel_loan_histories
            $this->info('Migrating loan_histories...');
            DB::table('elabel_loan_histories')->truncate();
            $histories = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`loan_histories`");
            foreach ($histories as $row) {
                DB::table('elabel_loan_histories')->insert([
                    'id'         => $row->id,
                    'loan_id'    => $row->loan_id,
                    'status'     => $row->status,
                    'changed_by' => $row->changed_by ? $resolveUser($row->changed_by) : null,
                    'changed_at' => $row->changed_at,
                    'note'       => $row->note,
                ]);
            }
            $this->info('Migrated ' . count($histories) . ' loan_histories.');

            // 11. elabel_activity_logs
            $this->info('Migrating activity_logs...');
            DB::table('elabel_activity_logs')->truncate();
            $activityLogs = DB::connection($sourceConnection)->select("SELECT * FROM `{$sourceDb}`.`activity_logs`");
            foreach ($activityLogs as $row) {
                DB::table('elabel_activity_logs')->insert([
                    'id'             => $row->id,
                    'user_id'        => $row->user_id ? $resolveUser($row->user_id) : null,
                    'action'         => $row->action,
                    'module'         => $row->module,
                    'description'    => $row->description,
                    'reference_type' => $row->reference_type,
                    'reference_id'   => $row->reference_id,
                    'ip_address'     => $row->ip_address,
                    'user_agent'     => $row->user_agent,
                    'created_at'     => $row->created_at,
                ]);
            }
            $this->info('Migrated ' . count($activityLogs) . ' activity_logs.');
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }

        $this->info('eLabel Data Migration Completed Successfully!');
        return self::SUCCESS;
    }

    /**
     * Validasi default-deny sebelum koneksi database pertama dibuka.
     *
     * @return array{0: string, 1: string}
     */
    private function guardIsolatedExecution(): array
    {
        $app = app();
        $targetConnection = (string) config('database.default', '');
        $targetConfig = (array) config("database.connections.{$targetConnection}", []);
        $sourceConnection = (string) $this->option('source-connection');
        $sourceConfig = (array) config("database.connections.{$sourceConnection}", []);
        $sourceDb = (string) $this->option('source-db');

        $envDbUrl = getenv('DB_URL');
        if ($envDbUrl === false) {
            $envDbUrl = $_ENV['DB_URL'] ?? ($_SERVER['DB_URL'] ?? '');
        }

        $parser = new ConfigurationUrlParser();
        $targetParsedDb = '';
        $sourceParsedDb = '';
        $targetParseError = null;
        $sourceParseError = null;

        try {
            $targetParsed = $parser->parseConfiguration($targetConfig);
            $targetParsedDb = (string) ($targetParsed['database'] ?? '');
        } catch (\Throwable $e) {
            $targetParseError = $e->getMessage();
        }

        try {
            $sourceParsed = $parser->parseConfiguration($sourceConfig);
            $sourceParsedDb = (string) ($sourceParsed['database'] ?? '');
        } catch (\Throwable $e) {
            $sourceParseError = $e->getMessage();
        }

        $context = [
            'app_env' => (string) config('app.env', ''),
            'config_cached' => method_exists($app, 'configurationIsCached') ? (bool) $app->configurationIsCached() : false,
            'allow_isolated_flag' => (bool) $this->option('allow-isolated-test-import'),
            'cache_default' => (string) config('cache.default', ''),
            'session_driver' => (string) config('session.driver', ''),
            'queue_default' => (string) config('queue.default', ''),
            'env_db_url' => is_string($envDbUrl) ? $envDbUrl : '',
            'target_connection' => $targetConnection,
            'target_driver' => (string) ($targetConfig['driver'] ?? ''),
            'target_url' => (string) ($targetConfig['url'] ?? ''),
            'target_has_rw_split' => !empty($targetConfig['read']) || !empty($targetConfig['write']),
            'target_socket' => (string) ($targetConfig['unix_socket'] ?? ''),
            'target_db' => (string) ($targetConfig['database'] ?? ''),
            'target_parsed_db' => $targetParsedDb,
            'target_parse_error' => $targetParseError,
            'source_connection' => $sourceConnection,
            'source_driver' => (string) ($sourceConfig['driver'] ?? ''),
            'source_url' => (string) ($sourceConfig['url'] ?? ''),
            'source_has_rw_split' => !empty($sourceConfig['read']) || !empty($sourceConfig['write']),
            'source_socket' => (string) ($sourceConfig['unix_socket'] ?? ''),
            'source_db' => $sourceDb,
            'source_parsed_db' => $sourceParsedDb,
            'source_parse_error' => $sourceParseError,
            'target_probe' => [],
            'source_probe' => [],
        ];

        // Tahap 1: tolak konfigurasi tidak aman SEBELUM membuka koneksi PDO mana pun.
        self::assertPreConnectionContext($context);

        // Tahap 2: verifikasi PDO tulis aktual untuk koneksi tujuan dan sumber.
        $targetPdo = DB::connection($targetConnection)->getPdo();
        $sourcePdo = DB::connection($sourceConnection)->getPdo();

        $context['target_probe'] = self::probeMysqlPdo($targetPdo);
        $context['source_probe'] = self::probeMysqlPdo($sourcePdo);

        self::assertIsolatedContext($context);

        return [$sourceConnection, $sourceDb];
    }

    /**
     * Evaluasi murni aturan isolasi (mudah diuji tanpa menyentuh database nyata).
     *
     * @param  array<string, mixed>  $context
     */
    public static function assertIsolatedContext(array $context): void
    {
        self::assertPreConnectionContext($context);

        $targetDb = (string) ($context['target_db'] ?? '');
        $targetSocket = (string) ($context['target_socket'] ?? '');
        $sourceDb = (string) ($context['source_db'] ?? '');
        $sourceSocket = (string) ($context['source_socket'] ?? '');

        $targetProbe = is_array($context['target_probe'] ?? null) ? $context['target_probe'] : [];
        $sourceProbe = is_array($context['source_probe'] ?? null) ? $context['source_probe'] : [];

        self::assertMysqlProbe('tujuan', $targetDb, $targetSocket, $targetProbe);
        self::assertMysqlProbe('sumber', $sourceDb, $sourceSocket, $sourceProbe, checkDbMatch: false);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function assertPreConnectionContext(array $context): void
    {
        $appEnv = (string) ($context['app_env'] ?? '');
        if ($appEnv !== 'testing') {
            throw new RuntimeException("IMPORT ABORT: elabel:import-data hanya boleh dijalankan pada APP_ENV=testing (ditemukan '{$appEnv}').");
        }

        if ((bool) ($context['config_cached'] ?? false)) {
            throw new RuntimeException('IMPORT ABORT: Configuration cache aktif; impor destruktif diblokir.');
        }

        if (!(bool) ($context['allow_isolated_flag'] ?? false)) {
            throw new RuntimeException('IMPORT ABORT: Flag --allow-isolated-test-import wajib diberikan secara eksplisit.');
        }

        if ((string) ($context['cache_default'] ?? '') !== 'array'
            || (string) ($context['session_driver'] ?? '') !== 'array'
            || (string) ($context['queue_default'] ?? '') !== 'sync') {
            throw new RuntimeException('IMPORT ABORT: Cache/session wajib array dan queue wajib sync pada lingkungan uji.');
        }

        if (trim((string) ($context['env_db_url'] ?? '')) !== '') {
            throw new RuntimeException('IMPORT ABORT: DB_URL terisi dan ditolak untuk mencegah pengalihan database.');
        }

        if (trim((string) ($context['target_url'] ?? '')) !== '' || trim((string) ($context['source_url'] ?? '')) !== '') {
            throw new RuntimeException('IMPORT ABORT: URL koneksi sumber/tujuan ditolak.');
        }

        if ((bool) ($context['target_has_rw_split'] ?? false) || (bool) ($context['source_has_rw_split'] ?? false)) {
            throw new RuntimeException('IMPORT ABORT: Konfigurasi read/write terpisah pada sumber/tujuan ditolak.');
        }

        if (!empty($context['target_parse_error']) || !empty($context['source_parse_error'])) {
            throw new RuntimeException('IMPORT ABORT: Gagal mem-parse konfigurasi koneksi sumber atau tujuan.');
        }

        $targetDriver = strtolower((string) ($context['target_driver'] ?? ''));
        $sourceDriver = strtolower((string) ($context['source_driver'] ?? ''));
        if ($targetDriver !== 'mysql' || $sourceDriver !== 'mysql') {
            throw new RuntimeException("IMPORT ABORT: Hanya driver mysql terisolasi yang diizinkan (tujuan='{$targetDriver}', sumber='{$sourceDriver}').");
        }

        $targetDb = (string) ($context['target_db'] ?? '');
        $sourceDb = (string) ($context['source_db'] ?? '');

        if (!preg_match(self::SQL_IDENTIFIER_PATTERN, $targetDb) || !preg_match(self::SQL_IDENTIFIER_PATTERN, $sourceDb)) {
            throw new RuntimeException('IMPORT ABORT: Nama database sumber/tujuan bukan identifier SQL yang valid.');
        }

        if (in_array(strtolower($targetDb), self::FORBIDDEN_DBS, true) || in_array(strtolower($sourceDb), self::FORBIDDEN_DBS, true)) {
            throw new RuntimeException("IMPORT ABORT: Database terlarang terdeteksi (tujuan='{$targetDb}', sumber='{$sourceDb}').");
        }

        if (!preg_match(self::ISOLATED_DB_PATTERN, $targetDb) || !preg_match(self::ISOLATED_DB_PATTERN, $sourceDb)) {
            throw new RuntimeException("IMPORT ABORT: Nama database sumber dan tujuan wajib mengikuti pola uji terisolasi (sipat_*isolated*).");
        }

        if (strtolower($targetDb) === strtolower($sourceDb)) {
            throw new RuntimeException('IMPORT ABORT: Database sumber dan tujuan tidak boleh sama.');
        }

        if (array_key_exists('target_parsed_db', $context) && $context['target_parsed_db'] !== '' && $context['target_parsed_db'] !== $targetDb) {
            throw new RuntimeException('IMPORT ABORT: Target database hasil parse tidak cocok.');
        }

        $targetSocket = (string) ($context['target_socket'] ?? '');
        $sourceSocket = (string) ($context['source_socket'] ?? '');
        if ($targetSocket === '' || !str_starts_with($targetSocket, self::ISOLATED_SOCKET_PREFIX)) {
            throw new RuntimeException("IMPORT ABORT: Socket tujuan '{$targetSocket}' wajib berada di dalam '" . self::ISOLATED_SOCKET_PREFIX . "*'.");
        }
        if ($sourceSocket === '' || !str_starts_with($sourceSocket, self::ISOLATED_SOCKET_PREFIX)) {
            throw new RuntimeException("IMPORT ABORT: Socket sumber '{$sourceSocket}' wajib berada di dalam '" . self::ISOLATED_SOCKET_PREFIX . "*'.");
        }
    }

    /**
     * @param  array<string, mixed>  $probe
     */
    private static function assertMysqlProbe(
        string $role,
        string $expectedDb,
        string $expectedSocket,
        array $probe,
        bool $checkDbMatch = true
    ): void {
        $actualDb = (string) ($probe['actual_db'] ?? '');
        $actualSocket = (string) ($probe['actual_socket'] ?? '');
        $skipNetworking = (int) ($probe['skip_networking'] ?? 0);
        $datadir = (string) ($probe['datadir'] ?? '');

        if ($checkDbMatch && $actualDb !== $expectedDb) {
            throw new RuntimeException("IMPORT ABORT: Probe PDO {$role} DATABASE() '{$actualDb}' tidak cocok dengan '{$expectedDb}'.");
        }

        if ($actualSocket === '' || $actualSocket !== $expectedSocket || !str_starts_with($actualSocket, self::ISOLATED_SOCKET_PREFIX)) {
            throw new RuntimeException("IMPORT ABORT: Probe PDO {$role} @@socket '{$actualSocket}' tidak terisolasi.");
        }

        if ($skipNetworking !== 1) {
            throw new RuntimeException("IMPORT ABORT: Instance MySQL {$role} wajib dijalankan dengan --skip-networking.");
        }

        if ($datadir === '' || !str_starts_with($datadir, self::ISOLATED_SOCKET_PREFIX)) {
            throw new RuntimeException("IMPORT ABORT: Probe PDO {$role} @@datadir '{$datadir}' tidak berada di direktori privat.");
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function probeMysqlPdo(PDO $pdo): array
    {
        $stmt = $pdo->query(
            'SELECT DATABASE() AS actual_db, @@socket AS actual_socket, @@skip_networking AS skip_networking, @@datadir AS datadir'
        );
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : [];

        return [
            'actual_db' => (string) ($row['actual_db'] ?? ''),
            'actual_socket' => (string) ($row['actual_socket'] ?? ''),
            'skip_networking' => (int) ($row['skip_networking'] ?? 0),
            'datadir' => (string) ($row['datadir'] ?? ''),
        ];
    }
}
