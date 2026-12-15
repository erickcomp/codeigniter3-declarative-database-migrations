<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations;

use Doctrine\DBAL\Connection;
use ErickComp\DeclarativeDatabaseMigrations\Config\Config;
use ErickComp\DeclarativeDatabaseMigrations\Console\ConfigFile;
use ErickComp\DeclarativeDatabaseMigrations\Definition\Database;
use ErickComp\DeclarativeDatabaseMigrations\Execution\Migrator;
use ErickComp\DeclarativeDatabaseMigrations\Loader\DefinitionLoader;
use ErickComp\DeclarativeDatabaseMigrations\SplitTables\SplitTables;

/**
 * The package, configured from a CodeIgniter 3 application: the connection comes from
 * config/database.php and the settings from config/declarative_migrations.php (optional).
 *
 * In the application, for split tables at runtime:
 *
 *     $ddm   = DeclarativeMigrations::fromApplication(APPPATH);
 *     $table = $ddm->splitTables()->ensure('log', new DateTimeImmutable());   // "log_2026"
 *
 * Keep the instance (in a library, for instance) to reuse its connection and loaded definition.
 */
final class DeclarativeMigrations
{
    public const string CONFIG_FILE = 'declarative_migrations';

    private ?ConfigFile $configFile = null;

    private ?Connection $connection = null;

    private ?Database $database = null;

    private ?SplitTables $splitTables = null;

    public function __construct(public readonly CodeIgniterApplication $application)
    {
    }

    /**
     * @param string      $applicationPath The application directory (APPPATH)
     * @param string|null $environment     Null uses ENVIRONMENT, then CI_ENV, then "development"
     */
    public static function fromApplication(string $applicationPath, ?string $environment = null): self
    {
        return new self(CodeIgniterApplication::at($applicationPath, $environment));
    }

    /**
     * The settings, as a ddm.php file would give them. Relative paths are relative to the
     * application directory.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $settings = $this->application->config(self::CONFIG_FILE) ?? [];

        if (! array_key_exists('connection', $settings) || $settings['connection'] === null) {
            $group  = isset($settings['group']) && is_string($settings['group']) && $settings['group'] !== '' ? $settings['group'] : null;
            $extra  = (array) ($settings['connection_params'] ?? []);
            [$name, $values] = $this->application->databaseGroup($group);

            $settings['connection'] = array_replace_recursive(ConnectionParameters::fromGroup($values, $name), $extra);
        }

        $settings['paths'] ??= ['database/schema'];
        $settings['ignore'] ??= [$this->migrationTable()];

        unset($settings['group'], $settings['connection_params']);

        return $settings;
    }

    public function configFile(): ConfigFile
    {
        return $this->configFile ??= ConfigFile::fromArray(
            $this->settings(),
            $this->application->path,
            sprintf('The configuration of %s', $this->application->path),
        );
    }

    public function config(): Config
    {
        return $this->configFile()->config;
    }

    public function connection(): Connection
    {
        return $this->connection ??= $this->configFile()->connection();
    }

    /** The definition files, loaded once. */
    public function database(): Database
    {
        return $this->database ??= DefinitionLoader::for($this->config())->load($this->config()->paths);
    }

    public function migrator(): Migrator
    {
        return new Migrator($this->connection(), $this->config());
    }

    public function splitTables(): SplitTables
    {
        return $this->splitTables ??= new SplitTables($this->connection(), $this->database());
    }

    /** The table of CodeIgniter's own migrations (config/migration.php), left alone by default. */
    private function migrationTable(): string
    {
        $table = ($this->application->config('migration') ?? [])['migration_table'] ?? null;

        return is_string($table) && $table !== '' ? $table : 'migrations';
    }
}
