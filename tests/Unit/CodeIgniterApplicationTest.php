<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Unit;

use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\CodeIgniterApplication;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\CodeIgniterException;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Tests\Integration\TestApplication;
use PHPUnit\Framework\TestCase;

final class CodeIgniterApplicationTest extends TestCase
{
    private TestApplication $app;

    protected function setUp(): void
    {
        $this->app = new TestApplication();
        $this->app->write('config/database.php', <<<'PHP'
            <?php
            defined('BASEPATH') OR exit('No direct script access allowed');
            $active_group = 'main';
            $query_builder = TRUE;
            $db['main'] = ['dbdriver' => 'mysqli', 'hostname' => 'main-host'];
            $db['reports'] = ['dbdriver' => 'postgre', 'hostname' => 'reports-host'];
            PHP);
    }

    protected function tearDown(): void
    {
        $this->app->remove();
    }

    public function testActiveGroupAndNamedGroup(): void
    {
        $app = CodeIgniterApplication::at($this->app->path, 'development');

        self::assertSame(['main', ['dbdriver' => 'mysqli', 'hostname' => 'main-host']], $app->databaseGroup());
        self::assertSame('reports-host', $app->databaseGroup('reports')[1]['hostname']);
    }

    public function testEnvironmentDatabaseFileReplacesTheMainOne(): void
    {
        $this->app->write('config/production/database.php', "<?php\n\$active_group = 'prod';\n\$db['prod'] = ['dbdriver' => 'sqlsrv', 'hostname' => 'prod-host'];\n");

        self::assertSame('main', CodeIgniterApplication::at($this->app->path, 'development')->databaseGroup()[0]);
        self::assertSame(['prod', ['dbdriver' => 'sqlsrv', 'hostname' => 'prod-host']], CodeIgniterApplication::at($this->app->path, 'production')->databaseGroup());
    }

    public function testEnvironmentConfigOverridesKeys(): void
    {
        $this->app->write('config/declarative_migrations.php', "<?php\n\$config['group'] = 'main';\n\$config['lock_timeout'] = 10;\n");
        $this->app->write('config/production/declarative_migrations.php', "<?php\n\$config['lock_timeout'] = 120;\n");

        self::assertSame(['group' => 'main', 'lock_timeout' => 10], CodeIgniterApplication::at($this->app->path, 'development')->config('declarative_migrations'));
        self::assertSame(['group' => 'main', 'lock_timeout' => 120], CodeIgniterApplication::at($this->app->path, 'production')->config('declarative_migrations'));
        self::assertNull(CodeIgniterApplication::at($this->app->path)->config('missing'));
    }

    public function testEnvironmentFromCiEnv(): void
    {
        putenv('CI_ENV=staging');

        try {
            $expected = defined('ENVIRONMENT') ? constant('ENVIRONMENT') : 'staging';
            self::assertSame($expected, CodeIgniterApplication::at($this->app->path)->environment);
        } finally {
            putenv('CI_ENV');
        }
    }

    public function testUnknownGroup(): void
    {
        $this->expectException(CodeIgniterException::class);
        $this->expectExceptionMessage('has no database group "nope"');

        CodeIgniterApplication::at($this->app->path)->databaseGroup('nope');
    }

    public function testNotAnApplication(): void
    {
        $this->expectException(CodeIgniterException::class);
        $this->expectExceptionMessage('No CodeIgniter 3 application found');

        CodeIgniterApplication::at(sys_get_temp_dir() . '/does-not-exist');
    }
}
