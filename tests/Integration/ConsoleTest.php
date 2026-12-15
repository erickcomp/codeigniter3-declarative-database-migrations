<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Integration;

use Doctrine\DBAL\Connection;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Console\ConsoleApplication;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

final class ConsoleTest extends TestCase
{
    private TestApplication $app;

    private Connection $connection;

    /** @return iterable<string, array{string}> */
    public static function drivers(): iterable
    {
        yield 'CodeIgniter driver' => ['native'];
        yield 'pdo driver' => ['pdo'];
    }

    private function boot(string $driver): void
    {
        $this->app        = new TestApplication($driver);
        $this->connection = $this->app->connect();
        TestApplication::dropEverything($this->connection);

        $this->app->write('database/schema/tags.php', <<<'PHP'
            <?php
            use ErickComp\DeclarativeDatabaseMigrations\Definition\{Database, Table};

            return static function (Database $s): void {
                $s->table('tags', static function (Table $t): void {
                    $t->id();
                    $t->string('name', 80)->notNull();
                });
            };
            PHP);
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            TestApplication::dropEverything($this->connection);
            $this->connection->close();
            $this->app->remove();
        }
    }

    /** @param array<string, mixed> $input */
    private function ddm(array $input): ApplicationTester
    {
        $console = new ConsoleApplication();
        $console->setAutoExit(false);

        $tester = new ApplicationTester($console);
        $tester->run(['--application' => $this->app->path, ...$input], ['interactive' => false, 'capture_stderr_separately' => true]);

        return $tester;
    }

    /** @return list<string> */
    private function tableNames(): array
    {
        return array_map(strtolower(...), $this->connection->createSchemaManager()->listTableNames());
    }

    #[DataProvider('drivers')]
    public function testPlanThenApplyThroughTheApplicationsDatabaseConfig(string $driver): void
    {
        $this->boot($driver);

        $plan = $this->ddm(['command' => 'plan', '--exit-code' => true]);
        self::assertSame(2, $plan->getStatusCode(), $plan->getDisplay() . $plan->getErrorOutput());
        self::assertStringContainsString('create table tags', $plan->getDisplay());

        $apply = $this->ddm(['command' => 'apply', '--force' => true]);
        self::assertSame(0, $apply->getStatusCode(), $apply->getDisplay() . $apply->getErrorOutput());
        self::assertContains('tags', $this->tableNames());

        $again = $this->ddm(['command' => 'plan', '--exit-code' => true]);
        self::assertSame(0, $again->getStatusCode(), $again->getDisplay());

        $history = $this->ddm(['command' => 'history']);
        self::assertStringContainsString('applied', $history->getDisplay());
    }

    public function testSavedPlanHintNamesTheBinary(): void
    {
        $this->boot('native');
        $file = dirname($this->app->path) . '/plan.json';

        $plan = $this->ddm(['command' => 'plan', '--out' => $file]);
        self::assertSame(0, $plan->getStatusCode(), $plan->getErrorOutput());
        self::assertStringContainsString('ddm-ci3 apply ' . $file, $plan->getErrorOutput());

        $apply = $this->ddm(['command' => 'apply', 'plan' => $file]);
        self::assertSame(0, $apply->getStatusCode(), $apply->getDisplay() . $apply->getErrorOutput());
        self::assertContains('tags', $this->tableNames());
    }

    public function testCodeIgniterMigrationsTableIsLeftAlone(): void
    {
        $this->boot('native');
        $this->app->write('config/migration.php', "<?php\n\$config['migration_enabled'] = TRUE;\n\$config['migration_table'] = 'ci_migrations';\n");
        $this->connection->executeStatement('CREATE TABLE ci_migrations (version BIGINT NOT NULL)');
        $this->connection->executeStatement('CREATE TABLE legacy (id INT NOT NULL)');

        $plan = $this->ddm(['command' => 'plan']);
        self::assertSame(0, $plan->getStatusCode(), $plan->getErrorOutput());
        self::assertStringContainsString('legacy', $plan->getDisplay());
        self::assertStringNotContainsString('ci_migrations', $plan->getDisplay());
    }

    public function testSettingsFromTheEnvironmentDirectory(): void
    {
        $this->boot('native');
        $this->app->write('database/other/posts.php', <<<'PHP'
            <?php
            use ErickComp\DeclarativeDatabaseMigrations\Definition\{Database, Table};

            return static function (Database $s): void {
                $s->table('posts', static function (Table $t): void {
                    $t->id();
                });
            };
            PHP);
        $this->app->write('config/testing/declarative_migrations.php', "<?php\n\$config['paths'] = ['database/other'];\n");

        $development = $this->ddm(['command' => 'plan']);
        self::assertStringContainsString('create table tags', $development->getDisplay());

        $testing = $this->ddm(['command' => 'plan', '--env' => 'testing']);
        self::assertSame(0, $testing->getStatusCode(), $testing->getErrorOutput());
        self::assertStringContainsString('create table posts', $testing->getDisplay());
        self::assertStringNotContainsString('tags', $testing->getDisplay());
    }

    public function testSplitTablesCommands(): void
    {
        $this->boot('native');
        $this->app->write('database/schema/log.php', <<<'PHP'
            <?php
            use ErickComp\DeclarativeDatabaseMigrations\Definition\{Database, Table};

            return static function (Database $s): void {
                $s->splitTable('log', 'log_{year}', static function (Table $t): void {
                    $t->id();
                    $t->string('message', 200);
                })->ensureAhead(1);
            };
            PHP);

        $year   = (int) date('Y');
        $create = $this->ddm(['command' => 'split-tables:create']);
        self::assertSame(0, $create->getStatusCode(), $create->getDisplay() . $create->getErrorOutput());
        self::assertContains('log_' . $year, $this->tableNames());
        self::assertContains('log_' . ($year + 1), $this->tableNames());

        $list = $this->ddm(['command' => 'split-tables:list']);
        self::assertStringContainsString('log_' . $year, $list->getDisplay());
    }

    public function testMissingApplicationIsExplained(): void
    {
        $console = new ConsoleApplication();
        $console->setAutoExit(false);

        $tester = new ApplicationTester($console);
        $tester->run(['command' => 'plan', '--application' => '/nowhere/application'], ['capture_stderr_separately' => true]);

        self::assertNotSame(0, $tester->getStatusCode());
        self::assertStringContainsString('No CodeIgniter 3 application found at /nowhere/application', $tester->getErrorOutput());
    }
}
