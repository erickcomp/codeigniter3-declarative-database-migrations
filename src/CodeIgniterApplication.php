<?php

declare(strict_types=1);

namespace ErickComp\CodeIgniter3DeclarativeDatabaseMigrations;

/**
 * The "application" directory of a CodeIgniter 3 project, read without booting the framework:
 * config files are included as CodeIgniter would include them, environment directory included.
 */
final readonly class CodeIgniterApplication
{
    /** Absolute path of the application directory, without a trailing slash. */
    public string $path;

    private function __construct(string $path, public string $environment)
    {
        $this->path = rtrim($path, '/\\');
    }

    /**
     * @param string      $path        The application directory (APPPATH)
     * @param string|null $environment Null uses ENVIRONMENT when CodeIgniter is running, then CI_ENV, then "development", like index.php
     */
    public static function at(string $path, ?string $environment = null): self
    {
        $real = realpath($path);

        if ($real === false || ! is_dir($real . '/config')) {
            throw new CodeIgniterException(sprintf(
                'No CodeIgniter 3 application found at %s (it should hold config/database.php). Pass --application or set DDM_CI3_APPLICATION.',
                $path,
            ));
        }

        if ($environment === null || $environment === '') {
            $fromEnv     = getenv('CI_ENV');
            $environment = match (true) {
                defined('ENVIRONMENT')                => (string) constant('ENVIRONMENT'),
                is_string($fromEnv) && $fromEnv !== '' => $fromEnv,
                default                               => 'development',
            };
        }

        return new self($real, $environment);
    }

    /**
     * Values of a config file ($config[...] by default), merged with the ones of
     * config/<environment>/<name>.php, as CI_Config::load() does. Null when neither file exists.
     *
     * @return array<string, mixed>|null
     */
    public function config(string $name): ?array
    {
        $files = array_values(array_filter(
            [$this->path . '/config/' . $name . '.php', $this->path . '/config/' . $this->environment . '/' . $name . '.php'],
            is_file(...),
        ));

        if ($files === []) {
            return null;
        }

        $this->defineConstants();

        $values = (static function (array $__files): mixed {
            $config = [];

            foreach ($__files as $__file) {
                include $__file;
            }

            return $config;
        })($files);

        if (! is_array($values)) {
            throw new CodeIgniterException(sprintf('%s must fill the $config array.', end($files)));
        }

        /** @var array<string, mixed> $values */
        return $values;
    }

    /**
     * A group of config/database.php (or config/<environment>/database.php, which replaces it,
     * as in CodeIgniter). Null picks $active_group.
     *
     * @return array{0: string, 1: array<string, mixed>} the group name and its values
     */
    public function databaseGroup(?string $group = null): array
    {
        $file = $this->path . '/config/' . $this->environment . '/database.php';

        if (! is_file($file)) {
            $file = $this->path . '/config/database.php';
        }

        if (! is_file($file)) {
            throw new CodeIgniterException(sprintf('%s/config/database.php not found.', $this->path));
        }

        $this->defineConstants();

        [$db, $activeGroup] = (static function (string $__file): array {
            $db           = [];
            $active_group = 'default';
            $query_builder = true;

            include $__file;

            return [$db, $active_group];
        })($file);

        $group ??= is_string($activeGroup) ? $activeGroup : 'default';

        if (! is_array($db) || ! isset($db[$group]) || ! is_array($db[$group])) {
            throw new CodeIgniterException(sprintf('%s has no database group "%s".', $file, $group));
        }

        /** @var array<string, mixed> $values */
        $values = $db[$group];

        return [$group, $values];
    }

    /**
     * Config files start with defined('BASEPATH') OR exit(...) and often use APPPATH or FCPATH.
     * Outside CodeIgniter they are defined here, once per process.
     */
    private function defineConstants(): void
    {
        $front = dirname($this->path);

        foreach ([
            'ENVIRONMENT' => $this->environment,
            'APPPATH'     => $this->path . DIRECTORY_SEPARATOR,
            'FCPATH'      => $front . DIRECTORY_SEPARATOR,
            'BASEPATH'    => (is_dir($front . '/system') ? $front . '/system' : $this->path) . DIRECTORY_SEPARATOR,
            'VIEWPATH'    => $this->path . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR,
        ] as $name => $value) {
            if (! defined($name)) {
                define($name, $value);
            }
        }
    }
}
