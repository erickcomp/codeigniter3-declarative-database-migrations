<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations;

/**
 * Doctrine DBAL connection parameters for a group of CodeIgniter's config/database.php.
 *
 * The DBAL driver uses the same PHP extension as CodeIgniter's driver, so nothing else needs to
 * be installed: mysqli → mysqli, postgre → pgsql, sqlite3 → sqlite3, sqlsrv → sqlsrv, and pdo →
 * pdo_mysql, pdo_pgsql, pdo_sqlite or pdo_sqlsrv, from the DSN prefix or "subdriver".
 */
final class ConnectionParameters
{
    /**
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    public static function fromGroup(array $group, string $name = 'default'): array
    {
        $group = self::withUrlDsn($group);
        $driver = strtolower(self::string($group, 'dbdriver'));

        $params = match ($driver) {
            'mysqli'  => ['driver' => 'mysqli', ...self::server($group)],
            'postgre' => ['driver' => 'pgsql', ...self::server($group), ...self::postgresDsn(self::string($group, 'dsn'))],
            'sqlite3' => ['driver' => 'sqlite3', ...self::sqlitePath(self::string($group, 'database'))],
            'sqlsrv'  => ['driver' => 'sqlsrv', ...self::server($group)],
            'pdo'     => self::pdo($group, $name),
            default   => throw new CodeIgniterException(sprintf(
                'Database group "%s" uses the "%s" driver; only mysqli, postgre, sqlite3, sqlsrv and pdo (mysql, pgsql, sqlite, sqlsrv) are supported.',
                $name,
                $driver,
            )),
        };

        if (in_array($params['driver'], ['mysqli', 'pdo_mysql'], true) && ! isset($params['charset']) && self::string($group, 'char_set') !== '') {
            $params['charset'] = self::string($group, 'char_set');
        }

        if (in_array($params['driver'], ['sqlsrv', 'pdo_sqlsrv'], true) && ($group['encrypt'] ?? false) !== false) {
            $params['driverOptions'] = ['Encrypt' => 1, ...(array) ($params['driverOptions'] ?? [])];
        }

        return array_filter($params, static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * "mysqli://user:secret@host:3306/app?char_set=utf8mb4" in "dsn", which CodeIgniter's DB()
     * expands into the group's keys.
     *
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    private static function withUrlDsn(array $group): array
    {
        $dsn = self::string($group, 'dsn');

        if (! str_contains($dsn, '://')) {
            return $group;
        }

        $url = parse_url($dsn);

        if ($url === false || ! isset($url['scheme'])) {
            throw new CodeIgniterException(sprintf('Invalid database DSN "%s".', $dsn));
        }

        $group = [
            ...$group,
            'dsn'      => '',
            'dbdriver' => $url['scheme'],
            'hostname' => isset($url['host']) ? rawurldecode($url['host']) : '',
            'port'     => $url['port'] ?? '',
            'username' => isset($url['user']) ? rawurldecode($url['user']) : '',
            'password' => isset($url['pass']) ? rawurldecode($url['pass']) : '',
            'database' => isset($url['path']) ? rawurldecode(substr($url['path'], 1)) : '',
        ];

        if (isset($url['query'])) {
            parse_str($url['query'], $extra);

            foreach ($extra as $key => $value) {
                $group[(string) $key] = match ($value) {
                    'TRUE', 'true' => true,
                    'FALSE', 'false' => false,
                    default => $value,
                };
            }
        }

        return $group;
    }

    /**
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    private static function server(array $group): array
    {
        return [
            'host'     => self::string($group, 'hostname'),
            'port'     => self::string($group, 'port') !== '' ? (int) self::string($group, 'port') : null,
            'user'     => self::string($group, 'username'),
            'password' => self::string($group, 'password'),
            'dbname'   => self::string($group, 'database'),
        ];
    }

    /**
     * The postgre driver also takes a pg_connect() string: "host=db port=5432 dbname=app".
     *
     * @return array<string, mixed>
     */
    private static function postgresDsn(string $dsn): array
    {
        $keys = ['host' => 'host', 'hostaddr' => 'host', 'port' => 'port', 'dbname' => 'dbname', 'user' => 'user', 'password' => 'password', 'sslmode' => 'sslmode'];

        $params = [];

        foreach (self::pairs($dsn, '/\s+/') as $key => $value) {
            if (isset($keys[$key])) {
                $params[$keys[$key]] = $key === 'port' ? (int) $value : $value;
            }
        }

        return $params;
    }

    /** @return array<string, mixed> */
    private static function sqlitePath(string $path): array
    {
        return $path === '' || $path === ':memory:' ? ['memory' => true] : ['path' => $path];
    }

    /**
     * @param array<string, mixed> $group
     *
     * @return array<string, mixed>
     */
    private static function pdo(array $group, string $name): array
    {
        $dsn = self::string($group, 'dsn');

        if ($dsn === '') {
            $subdriver = strtolower(self::string($group, 'subdriver'));

            return match ($subdriver) {
                'mysql'  => ['driver' => 'pdo_mysql', ...self::server($group)],
                'pgsql'  => ['driver' => 'pdo_pgsql', ...self::server($group)],
                'sqlite' => ['driver' => 'pdo_sqlite', ...self::sqlitePath(self::string($group, 'database'))],
                'sqlsrv' => ['driver' => 'pdo_sqlsrv', ...self::server($group)],
                default  => throw new CodeIgniterException(sprintf('Database group "%s" uses pdo without a DSN nor a supported "subdriver".', $name)),
            };
        }

        [$prefix, $rest] = array_pad(explode(':', $dsn, 2), 2, '');
        $credentials     = ['user' => self::string($group, 'username'), 'password' => self::string($group, 'password')];
        $pairs           = self::pairs($rest, '/;/');

        return match (strtolower($prefix)) {
            'mysql' => [
                'driver'      => 'pdo_mysql',
                'host'        => $pairs['host'] ?? null,
                'port'        => isset($pairs['port']) ? (int) $pairs['port'] : null,
                'dbname'      => $pairs['dbname'] ?? null,
                'unix_socket' => $pairs['unix_socket'] ?? null,
                'charset'     => $pairs['charset'] ?? null,
                ...$credentials,
            ],
            'pgsql' => [
                'driver'  => 'pdo_pgsql',
                'host'    => $pairs['host'] ?? null,
                'port'    => isset($pairs['port']) ? (int) $pairs['port'] : null,
                'dbname'  => $pairs['dbname'] ?? null,
                'sslmode' => $pairs['sslmode'] ?? null,
                ...$credentials,
            ],
            'sqlite' => ['driver' => 'pdo_sqlite', ...self::sqlitePath($rest)],
            'sqlsrv' => self::pdoSqlsrv($pairs, $credentials),
            default  => throw new CodeIgniterException(sprintf('Database group "%s" uses the PDO DSN prefix "%s"; only mysql, pgsql, sqlite and sqlsrv are supported.', $name, $prefix)),
        };
    }

    /**
     * @param array<string, string> $pairs
     * @param array<string, string> $credentials
     *
     * @return array<string, mixed>
     */
    private static function pdoSqlsrv(array $pairs, array $credentials): array
    {
        $pairs  = array_change_key_case($pairs, CASE_LOWER);
        $server = $pairs['server'] ?? '';
        $port   = null;

        if (preg_match('/^(?:tcp:)?(.+),(\d+)$/i', $server, $m) === 1) {
            [$server, $port] = [$m[1], (int) $m[2]];
        }

        $options = [];

        foreach (['encrypt' => 'Encrypt', 'trustservercertificate' => 'TrustServerCertificate'] as $key => $option) {
            if (isset($pairs[$key])) {
                $options[$option] = in_array(strtolower($pairs[$key]), ['1', 'true', 'yes'], true) ? 1 : 0;
            }
        }

        return [
            'driver'        => 'pdo_sqlsrv',
            'host'          => $server,
            'port'          => $port,
            'dbname'        => $pairs['database'] ?? null,
            'driverOptions' => $options !== [] ? $options : null,
            ...$credentials,
        ];
    }

    /** @return array<string, string> "key=value" pairs split by $separator */
    private static function pairs(string $text, string $separator): array
    {
        $pairs = [];

        foreach (preg_split($separator, trim($text)) ?: [] as $pair) {
            if (str_contains($pair, '=')) {
                [$key, $value]                 = explode('=', $pair, 2);
                $pairs[strtolower(trim($key))] = trim($value, " \t'\"");
            }
        }

        return $pairs;
    }

    /** @param array<string, mixed> $group */
    private static function string(array $group, string $key): string
    {
        $value = $group[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }
}
