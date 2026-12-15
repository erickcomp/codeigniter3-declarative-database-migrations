<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\Console;

use Composer\InstalledVersions;
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\DeclarativeMigrations;
use ErickComp\DeclarativeDatabaseMigrations\Console\ApplyCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\ConfigFile;
use ErickComp\DeclarativeDatabaseMigrations\Console\HistoryCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\PatchesCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\PatchesMarkAppliedCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\PlanCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\SchemaFromDbCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\SplitTablesCreateCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\SplitTablesDropCommand;
use ErickComp\DeclarativeDatabaseMigrations\Console\SplitTablesListCommand;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * vendor/bin/ddm-ci3: the commands of the package, configured from the CodeIgniter 3
 * application in ./application (or --application, or DDM_CI3_APPLICATION).
 */
final class ConsoleApplication extends Application
{
    public const string BINARY = 'ddm-ci3';

    public function __construct()
    {
        parent::__construct(
            'Declarative Database Migrations for CodeIgniter 3',
            InstalledVersions::getPrettyVersion('erickcomp/codeigniter3-declarative-database-migrations') ?? 'unknown',
        );

        $loader = static fn (InputInterface $input): ConfigFile => DeclarativeMigrations::fromApplication(
            self::applicationPath($input),
            self::option($input, 'env'),
        )->configFile();

        $this->addCommands([
            new PlanCommand($loader, self::BINARY),
            new ApplyCommand($loader, self::BINARY),
            new HistoryCommand($loader, self::BINARY),
            new SchemaFromDbCommand($loader, self::BINARY),
            new PatchesCommand($loader, self::BINARY),
            new PatchesMarkAppliedCommand($loader, self::BINARY),
            new SplitTablesCreateCommand($loader, self::BINARY),
            new SplitTablesDropCommand($loader, self::BINARY),
            new SplitTablesListCommand($loader, self::BINARY),
        ]);
    }

    protected function getDefaultInputDefinition(): InputDefinition
    {
        $definition = parent::getDefaultInputDefinition();
        $definition->addOption(new InputOption('application', null, InputOption::VALUE_REQUIRED, 'The CodeIgniter application directory (default: DDM_CI3_APPLICATION, then ./application)'));
        $definition->addOption(new InputOption('env', null, InputOption::VALUE_REQUIRED, 'The CodeIgniter environment (default: CI_ENV, then "development")'));

        return $definition;
    }

    private static function applicationPath(InputInterface $input): string
    {
        $fromEnv = getenv('DDM_CI3_APPLICATION');

        return self::option($input, 'application')
            ?? (is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : getcwd() . '/application');
    }

    private static function option(InputInterface $input, string $name): ?string
    {
        if (! $input->hasOption($name)) {
            return null;
        }

        $value = $input->getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
