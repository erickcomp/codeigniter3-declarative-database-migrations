<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;

/**
 * A throwaway CodeIgniter "application" directory whose config/database.php points at the
 * database in DDM_TEST_DATABASE_URL (a SQLite file when it is not set).
 *
 * $driver "native" writes the group with CodeIgniter's own driver (mysqli, postgre, sqlite3,
 * sqlsrv); "pdo" writes it with the pdo driver and a PDO DSN.
 */
final class TestApplication
{
    public readonly string $path;

    public function __construct(public readonly string $driver = 'native')
    {
        $this->path = sys_get_temp_dir() . '/ddm-ci3-' . bin2hex(random_bytes(4)) . '/application';
        mkdir($this->path . '/config', 0o777, true);
        mkdir($this->path . '/database/schema', 0o777, true);

        $this->write('config/database.php', sprintf(
            "<?php\ndefined('BASEPATH') OR exit('No direct script access allowed');\n\$active_group = 'default';\n\$query_builder = TRUE;\n\$db['default'] = %s;\n",
            var_export($this->group(), true),
        ));

        if (self::url()['driver'] === 'pdo_sqlsrv') {
            $this->write('config/declarative_migrations.php', "<?php\n\$config['connection_params'] = ['driverOptions' => ['TrustServerCertificate' => 1]];\n");
        }
    }

    public function write(string $file, string $contents): void
    {
        if (! is_dir(dirname($this->path . '/' . $file))) {
            mkdir(dirname($this->path . '/' . $file), 0o777, true);
        }

        file_put_contents($this->path . '/' . $file, $contents);
    }

    public function remove(): void
    {
        $root  = dirname($this->path);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($root);
    }

    /** A DBAL connection to the same database, to check and clean it. */
    public function connect(): Connection
    {
        $params = self::url();

        if ($params['driver'] === 'pdo_sqlite') {
            $params['path'] = $this->sqlitePath();
        }

        if ($params['driver'] === 'pdo_sqlsrv') {
            $params['driverOptions'] = ['TrustServerCertificate' => 1];
        }

        return DriverManager::getConnection($params);
    }

    public static function dropEverything(Connection $connection): void
    {
        $tables = $connection->createSchemaManager()->introspectTables();

        foreach ((new Schema($tables))->toDropSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
    }

    /** @return array<string, mixed> */
    private function group(): array
    {
        $url  = self::url();
        $base = [
            'dsn'      => '',
            'hostname' => (string) ($url['host'] ?? ''),
            'username' => (string) ($url['user'] ?? ''),
            'password' => (string) ($url['password'] ?? ''),
            'database' => (string) ($url['dbname'] ?? ''),
            'dbprefix' => '',
            'pconnect' => false,
            'db_debug' => true,
            'char_set' => 'utf8mb4',
            'dbcollat' => 'utf8mb4_general_ci',
        ];

        if (isset($url['port'])) {
            $base['port'] = (int) $url['port'];
        }

        $host = (string) ($url['host'] ?? '');
        $port = isset($url['port']) ? (int) $url['port'] : null;

        return match ([$url['driver'], $this->driver]) {
            ['pdo_mysql', 'native']  => [...$base, 'dbdriver' => 'mysqli'],
            ['pdo_pgsql', 'native']  => [...$base, 'dbdriver' => 'postgre', 'char_set' => 'utf8'],
            ['pdo_sqlsrv', 'native'] => [...$base, 'dbdriver' => 'sqlsrv', 'char_set' => 'UTF-8'],
            ['pdo_sqlite', 'native'] => [...$base, 'dbdriver' => 'sqlite3', 'database' => $this->sqlitePath()],
            ['pdo_mysql', 'pdo']     => [...$base, 'dbdriver' => 'pdo', 'dsn' => sprintf('mysql:host=%s;%sdbname=%s', $host, $port !== null ? 'port=' . $port . ';' : '', $base['database'])],
            ['pdo_pgsql', 'pdo']     => [...$base, 'dbdriver' => 'pdo', 'dsn' => sprintf('pgsql:host=%s;%sdbname=%s', $host, $port !== null ? 'port=' . $port . ';' : '', $base['database'])],
            ['pdo_sqlsrv', 'pdo']    => [...$base, 'dbdriver' => 'pdo', 'dsn' => sprintf('sqlsrv:Server=%s%s;Database=%s', $host, $port !== null ? ',' . $port : '', $base['database'])],
            ['pdo_sqlite', 'pdo']    => [...$base, 'dbdriver' => 'pdo', 'dsn' => 'sqlite:' . $this->sqlitePath()],
        };
    }

    private function sqlitePath(): string
    {
        return dirname($this->path) . '/test.sqlite';
    }

    /** @return array<string, mixed> DBAL parameters of DDM_TEST_DATABASE_URL */
    public static function url(): array
    {
        $url = getenv('DDM_TEST_DATABASE_URL');

        if ($url === false || $url === '') {
            return ['driver' => 'pdo_sqlite'];
        }

        return (new DsnParser([
            'mysql'      => 'pdo_mysql',
            'mariadb'    => 'pdo_mysql',
            'postgres'   => 'pdo_pgsql',
            'postgresql' => 'pdo_pgsql',
            'pgsql'      => 'pdo_pgsql',
            'sqlsrv'     => 'pdo_sqlsrv',
            'mssql'      => 'pdo_sqlsrv',
        ]))->parse($url);
    }
}
