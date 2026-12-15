# CodeIgniter 3 adapter for Declarative Database Migrations

CodeIgniter 3 integration for
[erickcomp/php-declarative-database-migrations](https://github.com/erickcomp/php-declarative-database-migrations):
describe the schema in PHP or DBML, review the plan with `ddm-ci3 plan`, apply it with
`ddm-ci3 apply`. The connection comes from the application's own `config/database.php`.

> Status: early development. Not on Packagist yet; install from GitHub.

Requires PHP 8.4+. CodeIgniter itself is never booted: the adapter only reads the
application's config files, so it does not depend on the framework's version.

## Installation

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/erickcomp/php-declarative-database-migrations" },
        { "type": "vcs", "url": "https://github.com/erickcomp/codeigniter3-declarative-database-migrations" }
    ],
    "require": {
        "erickcomp/codeigniter3-declarative-database-migrations": "dev-master"
    }
}
```

To use the runtime API inside the application, turn on Composer's autoloader in
`application/config/config.php` (`$config['composer_autoload'] = TRUE;` or the path to
`vendor/autoload.php`).

## Usage

Put definition files in `application/database/schema` (see the core package for the full API).
They can be PHP files or
[DBML files](https://github.com/erickcomp/php-declarative-database-migrations/blob/master/docs/dbml.md),
or both:

```php
// application/database/schema/users.php
use ErickComp\DeclarativeDatabaseMigrations\Definition\{Database, Table};

return static function (Database $s): void {
    $s->table('users', function (Table $t) {
        $t->id();
        $t->string('email', 190)->notNull()->unique();
        $t->string('name', 120);
        $t->dateTime('created_at')->notNull();
    });

    $s->splitTable('log', 'log_{year}', function (Table $t) {
        $t->id();
        $t->string('level', 10)->notNull();
        $t->text('message');
        $t->dateTime('created_at')->notNull();
    })->ensureAhead(1);
};
```

Run the commands from the project root (the directory that holds `index.php` and `application`):

```bash
vendor/bin/ddm-ci3 plan                       # what would change
vendor/bin/ddm-ci3 plan --exit-code           # exit 2 when there are changes (CI drift check)
vendor/bin/ddm-ci3 apply                      # asks for confirmation
vendor/bin/ddm-ci3 apply --force --allow-destructive
vendor/bin/ddm-ci3 apply --allow-destructive --skip-destructive=orders,users.legacy_hash  # leave these pending
vendor/bin/ddm-ci3 apply --skip-destructive-all   # destructive steps stay pending
vendor/bin/ddm-ci3 plan --out plan.json       # save the plan to review and apply later
vendor/bin/ddm-ci3 apply plan.json            # run a saved plan, only if it is still valid
vendor/bin/ddm-ci3 history                    # latest applies, from the state table
vendor/bin/ddm-ci3 patches                    # data patches: pending, applied, marked, changed
vendor/bin/ddm-ci3 patches:mark-applied 2026_12_11_split_full_name   # record without running
vendor/bin/ddm-ci3 schema-from-db             # write definition files from the existing database
vendor/bin/ddm-ci3 split-tables:create        # tables of split tables for the coming periods (cron)
```

These are the core package's commands (`vendor/bin/ddm`), with the same options; only the
configuration comes from the application. Two options are added to every command:

- `--application=path`: the application directory. Default: the `DDM_CI3_APPLICATION`
  environment variable, then `./application`.
- `--env=name`: the CodeIgniter environment, which picks `config/<env>/database.php` and
  `config/<env>/declarative_migrations.php`. Default: `CI_ENV`, then `development`, as in `index.php`.

```bash
CI_ENV=production vendor/bin/ddm-ci3 apply plan.json --force
vendor/bin/ddm-ci3 plan --application=apps/admin/application --env=testing
```

A typical deploy: CI runs `plan --out plan.json` against a copy of production and attaches the
file to the pull request; the deploy runs `apply plan.json --force`. If the database, the
definition or the data changed in between, the apply refuses and changes nothing. Every apply is
recorded in `ddm_schema_state`, and two applies never run at the same time on the same database.

### The database connection

The adapter reads the group of `config/database.php` (or `config/<env>/database.php`, which
replaces it, as in CodeIgniter) named by `$config['group']`, or `$active_group`. It opens its
own Doctrine DBAL connection, with the same PHP extension as CodeIgniter's driver:

| `dbdriver` | DBAL driver |
|---|---|
| `mysqli` | `mysqli` |
| `postgre` | `pgsql` (also with a `pg_connect()` string in `dsn`) |
| `sqlite3` | `sqlite3` |
| `sqlsrv` | `sqlsrv` |
| `pdo` | `pdo_mysql`, `pdo_pgsql`, `pdo_sqlite` or `pdo_sqlsrv`, from the DSN prefix or `subdriver` |

A URL in `dsn` (`mysqli://user:secret@host/app`) works too, as in CodeIgniter. `char_set`
is used for MySQL and MariaDB, and `encrypt` for SQL Server. For anything else, add DBAL
parameters with `$config['connection_params']`, for instance
`['driverOptions' => ['TrustServerCertificate' => 1]]` for SQL Server with a self-signed
certificate. `dbprefix` is not applied: definitions use the full table names.

### Removing columns and tables

Nothing is dropped because it left the definition: drops are declared, and they need
`--allow-destructive`. When you believe a column or table is no longer used and want the package
to confirm it, add `requireEmpty: true`:

```php
$t->dropColumn('legacy_code');                     // dropped, whatever it holds
$t->dropColumn('old_hash', requireEmpty: true);    // only while every row holds NULL
$s->dropTable('old_sessions', requireEmpty: true); // only while the table has no rows
```

Details in the core package's README.

### Split tables (`log_{year}`)

`apply` creates the tables that `ensureAhead()` requires. Between deploys, these commands
create next period's tables, list them and drop old ones:

```bash
vendor/bin/ddm-ci3 split-tables:create               # missing tables of every split table
vendor/bin/ddm-ci3 split-tables:create log --ahead=2 # this time up to two periods ahead
vendor/bin/ddm-ci3 split-tables:list                 # current, missing, frozen, differing from the template
vendor/bin/ddm-ci3 split-tables:drop log 2019 2020   # shows row counts and asks for confirmation
```

Schedule the creation with cron so that next year's table exists before January 1st:

```cron
0 3 * * * cd /var/www/app && CI_ENV=production vendor/bin/ddm-ci3 split-tables:create -n
```

Applications that create tables on demand use the runtime API. Keep one instance per request,
in a library for instance, to reuse its connection and the loaded definition:

```php
// application/libraries/Ddm.php
use ErickComp\CodeIgniter3DeclarativeDatabaseMigrations\DeclarativeMigrations;

class Ddm
{
    private DeclarativeMigrations $ddm;

    public function __construct()
    {
        $this->ddm = DeclarativeMigrations::fromApplication(APPPATH);
    }

    public function logTable(DateTimeInterface $date): string
    {
        return $this->ddm->splitTables()->ensure('log', $date);   // "log_2026", created if missing
    }
}

// in a controller or model
$this->load->library('ddm');
$this->db->insert($this->ddm->logTable(new DateTimeImmutable()), [...]);
```

`DeclarativeMigrations` also gives `connection()`, `config()`, `database()` (the loaded
definition) and `migrator()` (plan and apply from PHP).

### Data patches

For data changes the schema cannot express (splitting a column, moving rows, removing
duplicates), put a file in `application/database/patches`. It runs once per database, inside
`apply`, and the file name is its id:

```php
// application/database/patches/2026_12_11_split_full_name.php
use Doctrine\DBAL\Connection;
use ErickComp\DeclarativeDatabaseMigrations\Patch\DataPatch;

return new class extends DataPatch {
    public function apply(Connection $db): void
    {
        $db->executeStatement("UPDATE users SET first_name = ..., last_name = ... WHERE first_name IS NULL");
    }
};
```

Patches receive the DBAL connection. CodeIgniter is not booted, so `get_instance()`, models and
libraries are not available inside them. See the core package's README for phases, dependencies
and failures.

### Alongside CodeIgniter migrations

CodeIgniter's migrations table (`migration_table` in `config/migration.php`, `migrations` by
default) is in the default `ignore` list, so existing migrations keep working while tables move
to declarative definitions.

### Adopting it in an existing project

`schema-from-db` writes the definition files for the tables that are not declared yet:

```bash
vendor/bin/ddm-ci3 schema-from-db                    # into application/database/schema
vendor/bin/ddm-ci3 schema-from-db --tables='users,orders_*' --dry-run
vendor/bin/ddm-ci3 schema-from-db --format=dbml --out application/database/schema/app.dbml
```

Right after it, `plan` shows no changes.

## Configuration

Every setting is optional. Copy
[config/declarative_migrations.php](config/declarative_migrations.php) to
`application/config/declarative_migrations.php` to change them: `group`, `connection_params`,
`paths`, `ignore`, `undeclared` (`report`, `fail` or `prune` per object kind), `state_table`,
`lock_timeout`, `patches`, `patches_table`, `php.nullable_by_default` and
`dbml.explicit_nullability`. As with any CodeIgniter config file,
`config/<env>/declarative_migrations.php` overrides the keys it sets. Relative paths are relative
to the application directory.

PHP definitions follow SQL's rule by default, as in the core package: columns are NULL unless
they say `notNull()`. Set `$config['php'] = ['nullable_by_default' => false];` for NOT NULL
unless `nullable()`. DBML files always follow DBML's rule.

## Development

```bash
composer install
vendor/bin/phpunit                                         # SQLite

DDM_TEST_DATABASE_URL=mysql://root:secret@127.0.0.1:3306/ddm php tests/wait-for-database.php
DDM_TEST_DATABASE_URL=mysql://root:secret@127.0.0.1:3306/ddm vendor/bin/phpunit
```

The integration tests write a throwaway CodeIgniter application whose `config/database.php`
points at that database, once with CodeIgniter's own driver (`mysqli`, `postgre`, `sqlite3`,
`sqlsrv`) and once with `pdo`. URLs: `mysql://` (MySQL and MariaDB), `pgsql://`, `sqlsrv://`.

## License

MIT
