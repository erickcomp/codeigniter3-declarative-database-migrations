<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Integration;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\DeclarativeMigrations;
use PHPUnit\Framework\TestCase;

final class RuntimeTest extends TestCase
{
    private TestApplication $app;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->app        = new TestApplication();
        $this->connection = $this->app->connect();
        TestApplication::dropEverything($this->connection);

        $this->app->write('database/schema/log.php', <<<'PHP'
            <?php
            use ErickComp\DeclarativeDatabaseMigrations\Definition\{Database, Table};

            return static function (Database $s): void {
                $s->splitTable('log', 'log_{year}', static function (Table $t): void {
                    $t->id();
                    $t->string('message', 200);
                });
            };
            PHP);
    }

    protected function tearDown(): void
    {
        TestApplication::dropEverything($this->connection);
        $this->connection->close();
        $this->app->remove();
    }

    public function testSplitTablesFromTheApplication(): void
    {
        $ddm = DeclarativeMigrations::fromApplication($this->app->path . '/');

        self::assertSame('log_2031', $ddm->splitTables()->tableFor('log', new DateTimeImmutable('2031-05-01')));
        self::assertSame('log_2031', $ddm->splitTables()->ensure('log', new DateTimeImmutable('2031-05-01')));
        self::assertContains('log_2031', array_map(strtolower(...), $this->connection->createSchemaManager()->listTableNames()));
        self::assertSame($ddm->splitTables(), $ddm->splitTables());
    }

    public function testMigratorPlansTheDeclaredSchema(): void
    {
        $ddm = DeclarativeMigrations::fromApplication($this->app->path);

        self::assertTrue($ddm->migrator()->plan($ddm->database())->isEmpty());
        self::assertContains('migrations', $ddm->config()->ignore->patterns);
    }
}
