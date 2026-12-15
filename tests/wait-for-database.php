<?php

declare(strict_types=1);

/**
 * Waits until the database in DDM_TEST_DATABASE_URL accepts connections (up to 120 s).
 * For SQL Server, also creates the database named in the URL, which the image does not do.
 */

use Doctrine\DBAL\DriverManager;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Integration\TestApplication;

require dirname(__DIR__) . '/vendor/autoload.php';

if ((string) getenv('DDM_TEST_DATABASE_URL') === '') {
    exit(0);
}

$params   = TestApplication::url();
$deadline = time() + 120;

while (true) {
    try {
        if ($params['driver'] === 'pdo_sqlsrv') {
            $database = (string) $params['dbname'];
            $master   = DriverManager::getConnection([...$params, 'dbname' => 'master', 'driverOptions' => ['TrustServerCertificate' => 1]]);
            $master->executeStatement(sprintf("IF DB_ID('%s') IS NULL CREATE DATABASE [%s]", $database, $database));
            $master->close();
        }

        $connection = DriverManager::getConnection([...$params, ...($params['driver'] === 'pdo_sqlsrv' ? ['driverOptions' => ['TrustServerCertificate' => 1]] : [])]);
        $connection->executeQuery('SELECT 1');
        echo "Database is ready.\n";
        exit(0);
    } catch (Throwable $e) {
        if (time() > $deadline) {
            fwrite(STDERR, 'The database is not ready: ' . $e->getMessage() . "\n");
            exit(1);
        }

        sleep(2);
    }
}
