# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package uses
[Semantic Versioning](https://semver.org).

## [1.0.0]

First stable release, for erickcomp/php-declarative-database-migrations 1.x.

### Added

- `vendor/bin/ddm-ci3` with the core commands, without booting CodeIgniter.
- Connection read from `application/config/database.php` (environment folders, the `group` setting or
  `active_group`), with CodeIgniter's own drivers (`mysqli`, `postgre`, `sqlite3`, `sqlsrv`)
  and `pdo`.
- Configuration in `application/config/declarative_migrations.php`.
- Runtime API: `DeclarativeMigrations::fromApplication(APPPATH)->splitTables()`.

[1.0.0]: https://github.com/erickcomp/codeigniter3-declarative-database-migrations/releases/tag/v1.0.0
