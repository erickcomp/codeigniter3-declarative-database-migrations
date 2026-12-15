<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Unit;

use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\CodeIgniterException;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\ConnectionParameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectionParametersTest extends TestCase
{
    private const array SERVER = ['hostname' => 'db', 'username' => 'app', 'password' => 's3cret', 'database' => 'shop'];

    /** @return iterable<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function databaseGroups(): iterable
    {
        yield 'mysqli' => [
            [...self::SERVER, 'dbdriver' => 'mysqli', 'char_set' => 'utf8mb4', 'port' => 3307],
            ['driver' => 'mysqli', 'host' => 'db', 'port' => 3307, 'user' => 'app', 'password' => 's3cret', 'dbname' => 'shop', 'charset' => 'utf8mb4'],
        ];

        yield 'postgre' => [
            [...self::SERVER, 'dbdriver' => 'postgre', 'char_set' => 'utf8'],
            ['driver' => 'pgsql', 'host' => 'db', 'user' => 'app', 'password' => 's3cret', 'dbname' => 'shop'],
        ];

        yield 'postgre with a pg_connect string' => [
            ['dsn' => "host=pg port=5433 dbname='shop' user=app password=s3cret", 'dbdriver' => 'postgre'],
            ['driver' => 'pgsql', 'host' => 'pg', 'port' => 5433, 'user' => 'app', 'password' => 's3cret', 'dbname' => 'shop'],
        ];

        yield 'sqlite3' => [
            ['dbdriver' => 'sqlite3', 'database' => '/data/app.sqlite'],
            ['driver' => 'sqlite3', 'path' => '/data/app.sqlite'],
        ];

        yield 'sqlsrv with encrypt' => [
            [...self::SERVER, 'dbdriver' => 'sqlsrv', 'hostname' => 'sql\\EXPRESS', 'encrypt' => true, 'char_set' => 'UTF-8'],
            ['driver' => 'sqlsrv', 'host' => 'sql\\EXPRESS', 'user' => 'app', 'password' => 's3cret', 'dbname' => 'shop', 'driverOptions' => ['Encrypt' => 1]],
        ];

        yield 'URL in dsn' => [
            ['dsn' => 'mysqli://app:s%40cret@db:3307/shop?char_set=utf8mb4&dbprefix=x_', 'dbdriver' => 'postgre'],
            ['driver' => 'mysqli', 'host' => 'db', 'port' => 3307, 'user' => 'app', 'password' => 's@cret', 'dbname' => 'shop', 'charset' => 'utf8mb4'],
        ];

        yield 'pdo mysql' => [
            ['dsn' => 'mysql:host=db;port=3307;dbname=shop;charset=utf8mb4', 'dbdriver' => 'pdo', 'username' => 'app', 'password' => 's3cret', 'char_set' => 'latin1'],
            ['driver' => 'pdo_mysql', 'host' => 'db', 'port' => 3307, 'dbname' => 'shop', 'charset' => 'utf8mb4', 'user' => 'app', 'password' => 's3cret'],
        ];

        yield 'pdo pgsql' => [
            ['dsn' => 'pgsql:host=db;dbname=shop', 'dbdriver' => 'pdo', 'username' => 'app', 'password' => 's3cret'],
            ['driver' => 'pdo_pgsql', 'host' => 'db', 'dbname' => 'shop', 'user' => 'app', 'password' => 's3cret'],
        ];

        yield 'pdo sqlite' => [
            ['dsn' => 'sqlite:/data/app.sqlite', 'dbdriver' => 'pdo'],
            ['driver' => 'pdo_sqlite', 'path' => '/data/app.sqlite'],
        ];

        yield 'pdo sqlsrv' => [
            ['dsn' => 'sqlsrv:Server=tcp:db,1444;Database=shop;TrustServerCertificate=yes', 'dbdriver' => 'pdo', 'username' => 'app', 'password' => 's3cret'],
            ['driver' => 'pdo_sqlsrv', 'host' => 'db', 'port' => 1444, 'dbname' => 'shop', 'driverOptions' => ['TrustServerCertificate' => 1], 'user' => 'app', 'password' => 's3cret'],
        ];

        yield 'pdo with subdriver' => [
            [...self::SERVER, 'dbdriver' => 'pdo', 'subdriver' => 'pgsql'],
            ['driver' => 'pdo_pgsql', 'host' => 'db', 'user' => 'app', 'password' => 's3cret', 'dbname' => 'shop'],
        ];

        yield 'sqlite in memory' => [
            ['dbdriver' => 'sqlite3', 'database' => ':memory:'],
            ['driver' => 'sqlite3', 'memory' => true],
        ];
    }

    /**
     * @param array<string, mixed> $group
     * @param array<string, mixed> $expected
     */
    #[DataProvider('databaseGroups')]
    public function testGroups(array $group, array $expected): void
    {
        $actual = ConnectionParameters::fromGroup($group);
        ksort($actual);
        ksort($expected);

        self::assertSame($expected, $actual);
    }

    public function testUnsupportedDriver(): void
    {
        $this->expectException(CodeIgniterException::class);
        $this->expectExceptionMessage('Database group "legacy" uses the "oci8" driver');

        ConnectionParameters::fromGroup(['dbdriver' => 'oci8'], 'legacy');
    }

    public function testUnsupportedPdoPrefix(): void
    {
        $this->expectException(CodeIgniterException::class);
        $this->expectExceptionMessage('PDO DSN prefix "odbc"');

        ConnectionParameters::fromGroup(['dbdriver' => 'pdo', 'dsn' => 'odbc:shop']);
    }
}
