<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
 | Copy this file to application/config/declarative_migrations.php. Every key is optional.
 | As with any CodeIgniter config file, config/<environment>/declarative_migrations.php
 | overrides the keys it sets.
 */

/*
 | Group of config/database.php to manage. null uses $active_group.
 */
$config['group'] = null;

/*
 | Extra Doctrine DBAL connection parameters, merged over the ones built from the group, e.g.
 | ['driverOptions' => ['TrustServerCertificate' => 1]] for SQL Server with a self-signed certificate.
 */
$config['connection_params'] = [];

/*
 | Directories (or files) with schema definitions (.php or .dbml), loaded in path order.
 | Relative paths are relative to the application directory.
 */
$config['paths'] = [APPPATH . 'database/schema'];

/*
 | Tables (and "table.column" names) the package never touches nor reports: exact names,
 | globs ("ci_sessions*") or regexes ("/^tmp_\d+$/"). The default is CodeIgniter's own
 | migrations table (migration_table in config/migration.php).
 */
$config['ignore'] = ['migrations'];

/*
 | What to do with objects that exist in the database but are not declared:
 | "report" (warning), "fail" (refuse to plan) or "prune" (drop; tables and columns
 | then need --allow-destructive).
 */
$config['undeclared'] = [
    'tables'       => 'report',
    'columns'      => 'report',
    'indexes'      => 'prune',
    'foreign_keys' => 'prune',
];

/*
 | Table where every apply is recorded. Created on the first apply and never part of the plan.
 */
$config['state_table'] = 'ddm_schema_state';

/*
 | Seconds apply waits for another apply on the same database before giving up.
 */
$config['lock_timeout'] = 60;

/*
 | Data patches: PHP files that return a DataPatch and run once per database, inside apply.
 | The default is APPPATH.'database/patches' when the directory exists.
 */
// $config['patches'] = [APPPATH . 'database/patches'];

/*
 | Table where the data patches that ran are recorded. Never part of the plan.
 */
$config['patches_table'] = 'ddm_data_patches';

/*
 | PHP definition files: true is SQL's and DBML's rule (columns are NULL unless they say
 | notNull()); false makes them NOT NULL unless they say nullable().
 */
$config['php'] = ['nullable_by_default' => true];

/*
 | DBML files: columns are nullable unless they say "not null", as in every DBML tool.
 | With explicit_nullability, every column must say "null" or "not null".
 */
$config['dbml'] = ['explicit_nullability' => false];
