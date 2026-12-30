<?php

namespace Tests\Support;

use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Penjaga isolasi database pengujian (R1.3 + penguatan R2.3).
 *
 * Default-deny:
 * - Menolak URL koneksi (connections.*.url maupun env DB_URL) pada semua driver
 *   sebelum koneksi dibuka agar ConfigurationUrlParser tidak mengalihkan target.
 * - Menolak konfigurasi read/write terpisah pada semua driver.
 * - Memverifikasi PDO tulis aktual (getPdo()) — bukan jalur baca selectOne().
 */
final class IsolatedDatabaseGuard
{
    public const ALLOWED_ISOLATED_MYSQL_DB = 'sipat_1a_isolated_test';
    public const ALLOWED_ISOLATED_MYSQL_DIR = '/tmp/sipat_1a_mysql/';

    /** @var array<int, string> */
    private const FORBIDDEN_MYSQL_DBS = [
        'db_sipat_terpadu',
        'db_sipat_staging',
        'mysql',
        'information_schema',
        'performance_schema',
        'sys',
    ];

    /**
     * Memverifikasi konfigurasi efektif dan identitas PDO tulis aktif Laravel.
     */
    public static function assertCurrentConnectionSafe(bool $requireInMemorySqliteForSchemaDrop = false): void
    {
        $app = app();
        $defaultConnection = (string) config('database.default', '');
        $connConfig = (array) config("database.connections.{$defaultConnection}", []);

        $configuredUrl = $connConfig['url'] ?? null;
        $envDbUrl = getenv('DB_URL');
        if ($envDbUrl === false) {
            $envDbUrl = $_ENV['DB_URL'] ?? ($_SERVER['DB_URL'] ?? '');
        }

        $parsedDriver = '';
        $parsedDb = '';
        $parseError = null;
        try {
            $parsed = (new ConfigurationUrlParser())->parseConfiguration($connConfig);
            $parsedDriver = (string) ($parsed['driver'] ?? '');
            $parsedDb = (string) ($parsed['database'] ?? '');
        } catch (\Throwable $e) {
            $parseError = $e->getMessage();
        }

        $hasSeparateReadConfig = isset($connConfig['read']) && !empty($connConfig['read']);
        $hasSeparateWriteConfig = isset($connConfig['write']) && !empty($connConfig['write']);

        $context = [
            'app_env' => (string) config('app.env', ''),
            'config_cached' => method_exists($app, 'configurationIsCached') ? (bool) $app->configurationIsCached() : false,
            'cache_default' => (string) config('cache.default', ''),
            'session_driver' => (string) config('session.driver', ''),
            'queue_default' => (string) config('queue.default', ''),
            'connection_name' => $defaultConnection,
            'driver' => (string) ($connConfig['driver'] ?? ''),
            'configured_db' => (string) ($connConfig['database'] ?? ''),
            'configured_url' => $configuredUrl !== null ? (string) $configuredUrl : '',
            'env_db_url' => is_string($envDbUrl) ? $envDbUrl : '',
            'parsed_driver' => $parsedDriver,
            'parsed_db' => $parsedDb,
            'parse_error' => $parseError,
            'configured_socket' => (string) ($connConfig['unix_socket'] ?? ''),
            'has_separate_read_config' => $hasSeparateReadConfig,
            'has_separate_write_config' => $hasSeparateWriteConfig,
            'probe' => [],
        ];

        // Validasi pra-koneksi terlebih dahulu agar koneksi berisiko TIDAK PERNAH dibuka.
        self::assertPreConnectionContext($context, $requireInMemorySqliteForSchemaDrop);

        // Verifikasi PDO TULIS aktual (getPdo(), bukan selectOne() jalur baca).
        $writePdo = DB::connection($defaultConnection)->getPdo();
        $driver = strtolower($context['driver']);

        if ($driver === 'sqlite') {
            $stmt = $writePdo->query('PRAGMA database_list');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            $mainFile = null;
            foreach ($rows as $row) {
                if (($row['name'] ?? '') === 'main') {
                    $mainFile = (string) ($row['file'] ?? '');
                    break;
                }
            }
            $context['probe'] = [
                'pragma_main_found' => $mainFile !== null,
                'pragma_main_file' => $mainFile ?? '',
            ];
        } elseif ($driver === 'mysql') {
            $stmt = $writePdo->query(
                'SELECT DATABASE() AS actual_db, @@socket AS actual_socket, @@skip_networking AS skip_networking, @@datadir AS datadir'
            );
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : [];
            $context['probe'] = [
                'actual_db' => (string) ($row['actual_db'] ?? ''),
                'actual_socket' => (string) ($row['actual_socket'] ?? ''),
                'skip_networking' => (int) ($row['skip_networking'] ?? 0),
                'datadir' => (string) ($row['datadir'] ?? ''),
            ];
        }

        self::assertSafe($context, $requireInMemorySqliteForSchemaDrop);
    }

    /**
     * Evaluasi murni aturan isolasi tanpa menyentuh jaringan/database (mudah diuji sintetis).
     *
     * @param  array<string, mixed>  $context
     */
    public static function assertSafe(array $context, bool $requireInMemorySqliteForSchemaDrop = false): void
    {
        self::assertPreConnectionContext($context, $requireInMemorySqliteForSchemaDrop);

        $driver = strtolower((string) ($context['driver'] ?? ''));
        $probe = is_array($context['probe'] ?? null) ? $context['probe'] : [];

        if ($driver === 'sqlite') {
            $mainFound = (bool) ($probe['pragma_main_found'] ?? false);
            $mainFile = (string) ($probe['pragma_main_file'] ?? '');

            if (!$mainFound || $mainFile !== '') {
                throw new RuntimeException(
                    "ISOLATION ABORT: Probe PDO tulis SQLite PRAGMA database_list menunjukkan main file '{$mainFile}', bukan in-memory (:memory:)."
                );
            }

            return;
        }

        if ($driver === 'mysql') {
            $configuredDb = (string) ($context['configured_db'] ?? '');
            $configuredSocket = (string) ($context['configured_socket'] ?? '');

            $actualDb = (string) ($probe['actual_db'] ?? '');
            $actualSocket = (string) ($probe['actual_socket'] ?? '');
            $skipNetworking = (int) ($probe['skip_networking'] ?? 0);
            $datadir = (string) ($probe['datadir'] ?? '');

            if ($actualDb !== $configuredDb || $actualDb !== self::ALLOWED_ISOLATED_MYSQL_DB) {
                throw new RuntimeException(
                    "ISOLATION ABORT: Probe PDO tulis MySQL DATABASE() '{$actualDb}' tidak cocok dengan database terisolasi '" . self::ALLOWED_ISOLATED_MYSQL_DB . "'."
                );
            }

            if ($actualSocket === '' || $actualSocket !== $configuredSocket || !str_starts_with($actualSocket, self::ALLOWED_ISOLATED_MYSQL_DIR)) {
                throw new RuntimeException(
                    "ISOLATION ABORT: Probe PDO tulis MySQL @@socket '{$actualSocket}' tidak berada di direktori privat '" . self::ALLOWED_ISOLATED_MYSQL_DIR . "'."
                );
            }

            if ($skipNetworking !== 1) {
                throw new RuntimeException(
                    'ISOLATION ABORT: Instance MySQL uji wajib dijalankan dengan --skip-networking (@@skip_networking = 1).'
                );
            }

            if ($datadir === '' || !str_starts_with($datadir, self::ALLOWED_ISOLATED_MYSQL_DIR)) {
                throw new RuntimeException(
                    "ISOLATION ABORT: Probe PDO tulis MySQL @@datadir '{$datadir}' tidak berada di direktori privat '" . self::ALLOWED_ISOLATED_MYSQL_DIR . "'."
                );
            }
        }
    }

    /**
     * Pemeriksaan pra-koneksi sebelum PDO dibuka.
     *
     * @param  array<string, mixed>  $context
     */
    private static function assertPreConnectionContext(array $context, bool $requireInMemorySqliteForSchemaDrop): void
    {
        $appEnv = (string) ($context['app_env'] ?? '');
        if ($appEnv !== 'testing') {
            throw new RuntimeException("ISOLATION ABORT: APP_ENV harus 'testing', ditemukan '{$appEnv}'.");
        }

        if ((bool) ($context['config_cached'] ?? false)) {
            throw new RuntimeException('ISOLATION ABORT: Configuration cache aktif; pengujian tulis diblokir untuk mencegah target DB salah.');
        }

        if ((string) ($context['cache_default'] ?? '') !== 'array') {
            throw new RuntimeException('ISOLATION ABORT: CACHE_STORE pengujian wajib array.');
        }

        if ((string) ($context['session_driver'] ?? '') !== 'array') {
            throw new RuntimeException('ISOLATION ABORT: SESSION_DRIVER pengujian wajib array.');
        }

        if ((string) ($context['queue_default'] ?? '') !== 'sync') {
            throw new RuntimeException('ISOLATION ABORT: QUEUE_CONNECTION pengujian wajib sync.');
        }

        // Tolak URL koneksi pada semua driver sebelum koneksi dibuka (R2.3).
        $configuredUrl = trim((string) ($context['configured_url'] ?? ''));
        if ($configuredUrl !== '') {
            throw new RuntimeException('ISOLATION ABORT: URL koneksi (connections.*.url) terisi dan ditolak untuk mencegah pengalihan target database.');
        }

        $envDbUrl = trim((string) ($context['env_db_url'] ?? ''));
        if ($envDbUrl !== '') {
            throw new RuntimeException('ISOLATION ABORT: Variabel lingkungan DB_URL terisi dan ditolak untuk mencegah pengalihan target database.');
        }

        // Tolak konfigurasi read/write terpisah pada semua driver (R2.3).
        if ((bool) ($context['has_separate_read_config'] ?? false) || (bool) ($context['has_separate_write_config'] ?? false)) {
            throw new RuntimeException('ISOLATION ABORT: Konfigurasi koneksi read/write terpisah ditolak pada semua driver pengujian.');
        }

        if (!empty($context['parse_error'])) {
            throw new RuntimeException('ISOLATION ABORT: Gagal mem-parse konfigurasi koneksi database secara aman.');
        }

        $driver = strtolower((string) ($context['driver'] ?? ''));
        if (!in_array($driver, ['sqlite', 'mysql'], true)) {
            throw new RuntimeException("ISOLATION ABORT: Driver database '{$driver}' tidak diizinkan (default-deny).");
        }

        $parsedDriver = strtolower((string) ($context['parsed_driver'] ?? $driver));
        if ($parsedDriver !== $driver) {
            throw new RuntimeException("ISOLATION ABORT: Driver hasil parse '{$parsedDriver}' tidak cocok dengan driver '{$driver}'.");
        }

        $configuredDb = (string) ($context['configured_db'] ?? '');
        $parsedDb = (string) ($context['parsed_db'] ?? $configuredDb);
        if ($parsedDb !== $configuredDb) {
            throw new RuntimeException("ISOLATION ABORT: Database hasil parse '{$parsedDb}' tidak cocok dengan database '{$configuredDb}'.");
        }

        if ($requireInMemorySqliteForSchemaDrop && !($driver === 'sqlite' && $configuredDb === ':memory:')) {
            throw new RuntimeException('ISOLATION ABORT: Pengujian drop tabel hanya diizinkan pada SQLite :memory:.');
        }

        if ($driver === 'sqlite') {
            if ($configuredDb !== ':memory:') {
                throw new RuntimeException("ISOLATION ABORT: Pengujian SQLite hanya mengizinkan ':memory:', ditemukan '{$configuredDb}'.");
            }
            return;
        }

        // Driver MySQL
        if (in_array(strtolower($configuredDb), self::FORBIDDEN_MYSQL_DBS, true)) {
            throw new RuntimeException("ISOLATION ABORT: Database MySQL terlarang terdeteksi: '{$configuredDb}'.");
        }

        if ($configuredDb !== self::ALLOWED_ISOLATED_MYSQL_DB) {
            throw new RuntimeException(
                "ISOLATION ABORT: Database MySQL '{$configuredDb}' tidak diizinkan. Hanya instance privat '" . self::ALLOWED_ISOLATED_MYSQL_DB . "' yang diterima."
            );
        }

        $socket = (string) ($context['configured_socket'] ?? '');
        if ($socket === '' || !str_starts_with($socket, self::ALLOWED_ISOLATED_MYSQL_DIR)) {
            throw new RuntimeException(
                "ISOLATION ABORT: Socket MySQL '{$socket}' wajib berada di dalam '" . self::ALLOWED_ISOLATED_MYSQL_DIR . "'."
            );
        }
    }
}
