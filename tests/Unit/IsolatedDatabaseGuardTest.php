<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\IsolatedDatabaseGuard;

/**
 * Uji sintetis murni untuk IsolatedDatabaseGuard (R1.3 + R2.3 — tanpa menghubungi layanan DB aktif).
 */
class IsolatedDatabaseGuardTest extends TestCase
{
    private function validSqliteContext(): array
    {
        return [
            'app_env' => 'testing',
            'config_cached' => false,
            'cache_default' => 'array',
            'session_driver' => 'array',
            'queue_default' => 'sync',
            'connection_name' => 'sqlite',
            'driver' => 'sqlite',
            'configured_db' => ':memory:',
            'configured_url' => '',
            'env_db_url' => '',
            'parsed_driver' => 'sqlite',
            'parsed_db' => ':memory:',
            'parse_error' => null,
            'configured_socket' => '',
            'has_separate_read_config' => false,
            'has_separate_write_config' => false,
            'probe' => [
                'pragma_main_found' => true,
                'pragma_main_file' => '',
            ],
        ];
    }

    private function validMysqlContext(): array
    {
        return [
            'app_env' => 'testing',
            'config_cached' => false,
            'cache_default' => 'array',
            'session_driver' => 'array',
            'queue_default' => 'sync',
            'connection_name' => 'mysql',
            'driver' => 'mysql',
            'configured_db' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DB,
            'configured_url' => '',
            'env_db_url' => '',
            'parsed_driver' => 'mysql',
            'parsed_db' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DB,
            'parse_error' => null,
            'configured_socket' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DIR . 'mysqld.sock',
            'has_separate_read_config' => false,
            'has_separate_write_config' => false,
            'probe' => [
                'actual_db' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DB,
                'actual_socket' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DIR . 'mysqld.sock',
                'skip_networking' => 1,
                'datadir' => IsolatedDatabaseGuard::ALLOWED_ISOLATED_MYSQL_DIR . 'data/',
            ],
        ];
    }

    public function test_accepts_valid_in_memory_sqlite_and_private_mysql_contexts(): void
    {
        IsolatedDatabaseGuard::assertSafe($this->validSqliteContext());
        IsolatedDatabaseGuard::assertSafe($this->validSqliteContext(), requireInMemorySqliteForSchemaDrop: true);
        IsolatedDatabaseGuard::assertSafe($this->validMysqlContext());
        $this->assertTrue(true);
    }

    public function test_rejects_conflicting_url_and_read_write_configs_on_all_drivers(): void
    {
        // SQLite :memory: tetapi connections.sqlite.url menunjuk berkas dummy
        $sqliteUrl = $this->validSqliteContext();
        $sqliteUrl['configured_url'] = 'sqlite:///tmp/dummy-target.sqlite';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteUrl, true), 'URL koneksi');

        // SQLite dengan env DB_URL terisi
        $sqliteEnvUrl = $this->validSqliteContext();
        $sqliteEnvUrl['env_db_url'] = 'mysql://root@127.0.0.1/db_sipat_terpadu';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteEnvUrl), 'DB_URL');

        // SQLite dengan read/write terpisah
        $sqliteReadSplit = $this->validSqliteContext();
        $sqliteReadSplit['has_separate_read_config'] = true;
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteReadSplit), 'read/write');

        $sqliteWriteSplit = $this->validSqliteContext();
        $sqliteWriteSplit['has_separate_write_config'] = true;
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteWriteSplit), 'read/write');

        // SQLite hasil parse berbeda dari konfigurasi mentah
        $sqliteParsedMismatch = $this->validSqliteContext();
        $sqliteParsedMismatch['parsed_db'] = '/tmp/override.sqlite';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteParsedMismatch), 'hasil parse');

        // SQLite PDO probe PRAGMA database_list bukan in-memory
        $sqliteFileProbe = $this->validSqliteContext();
        $sqliteFileProbe['probe']['pragma_main_file'] = '/tmp/real-file.sqlite';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($sqliteFileProbe, true), 'PRAGMA database_list');

        // MySQL dengan URL terisi atau read/write terpisah
        $mysqlUrl = $this->validMysqlContext();
        $mysqlUrl['configured_url'] = 'mysql://root@127.0.0.1/db_sipat_terpadu';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($mysqlUrl), 'URL koneksi');

        $mysqlReadSplit = $this->validMysqlContext();
        $mysqlReadSplit['has_separate_read_config'] = true;
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($mysqlReadSplit), 'read/write');
    }

    public function test_rejects_production_mysql_and_suffix_testing_name_without_private_instance(): void
    {
        $prod = $this->validMysqlContext();
        $prod['configured_db'] = 'db_sipat_terpadu';
        $prod['parsed_db'] = 'db_sipat_terpadu';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($prod), 'db_sipat_terpadu');

        $staging = $this->validMysqlContext();
        $staging['configured_db'] = 'db_sipat_staging';
        $staging['parsed_db'] = 'db_sipat_staging';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($staging), 'db_sipat_staging');

        $testingNameOnly = $this->validMysqlContext();
        $testingNameOnly['configured_db'] = 'e_randis_php_testing';
        $testingNameOnly['parsed_db'] = 'e_randis_php_testing';
        $testingNameOnly['configured_socket'] = '';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($testingNameOnly), 'e_randis_php_testing');

        $noSkipNet = $this->validMysqlContext();
        $noSkipNet['probe']['skip_networking'] = 0;
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($noSkipNet), 'skip-networking');

        $badDatadir = $this->validMysqlContext();
        $badDatadir['probe']['datadir'] = '/var/lib/mysql/';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badDatadir), 'datadir');

        $badSocket = $this->validMysqlContext();
        $badSocket['configured_socket'] = '/var/run/mysqld/mysqld.sock';
        $badSocket['probe']['actual_socket'] = '/var/run/mysqld/mysqld.sock';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badSocket), 'Socket MySQL');

        $mismatchDb = $this->validMysqlContext();
        $mismatchDb['probe']['actual_db'] = 'other_db';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($mismatchDb), 'DATABASE()');
    }

    public function test_rejects_file_based_sqlite_including_tmp_and_drop_on_mysql(): void
    {
        $tmpSqlite = $this->validSqliteContext();
        $tmpSqlite['configured_db'] = '/tmp/sembarang.sqlite';
        $tmpSqlite['parsed_db'] = '/tmp/sembarang.sqlite';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($tmpSqlite), ':memory:');

        $defaultSqlite = $this->validSqliteContext();
        $defaultSqlite['configured_db'] = '/home/arif/Projek/SIPAT_Terpadu/database/database.sqlite';
        $defaultSqlite['parsed_db'] = '/home/arif/Projek/SIPAT_Terpadu/database/database.sqlite';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($defaultSqlite), ':memory:');

        $this->assertThrows(
            fn () => IsolatedDatabaseGuard::assertSafe($this->validMysqlContext(), requireInMemorySqliteForSchemaDrop: true),
            'drop tabel'
        );
    }

    public function test_rejects_unknown_drivers_and_unsafe_runtime_settings(): void
    {
        foreach (['pgsql', 'mariadb', 'sqlsrv', 'custom', ''] as $driver) {
            $ctx = $this->validSqliteContext();
            $ctx['driver'] = $driver;
            $ctx['parsed_driver'] = $driver;
            $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($ctx), 'tidak diizinkan');
        }

        $badEnv = $this->validSqliteContext();
        $badEnv['app_env'] = 'production';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badEnv), 'APP_ENV');

        $cached = $this->validSqliteContext();
        $cached['config_cached'] = true;
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($cached), 'Configuration cache');

        $badCache = $this->validSqliteContext();
        $badCache['cache_default'] = 'database';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badCache), 'CACHE_STORE');

        $badSession = $this->validSqliteContext();
        $badSession['session_driver'] = 'database';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badSession), 'SESSION_DRIVER');

        $badQueue = $this->validSqliteContext();
        $badQueue['queue_default'] = 'database';
        $this->assertThrows(fn () => IsolatedDatabaseGuard::assertSafe($badQueue), 'QUEUE_CONNECTION');
    }

    private function assertThrows(callable $fn, string $expectedSubstring): void
    {
        try {
            $fn();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($expectedSubstring, $e->getMessage());
            return;
        }

        $this->fail("Diharapkan melempar RuntimeException mengandung '{$expectedSubstring}'.");
    }
}
