# Modern PHP and portable model deletion

The development package accepts PHP 8.4, 8.5 and 8.6 after verification on
8.4.28, 8.5.13 and 8.6.0 on Linux. Existing Composer identity, installation
directory and the conflict with `fuel/orm` remain unchanged. The current
default-branch fixes and tests described in
[the upstream review](UPSTREAM-REVIEW-2026-12-05.md) are preserved.

The additional PHP matrix found a null-key lookup when snapshotting a new
model's identity-cache state. Models without a complete primary key now bypass
that lookup, avoiding the PHP 8.5/8.6 deprecation while preserving existing
cached model identities.

Ordinary model deletion already restricts its query by every primary-key
column. Its redundant `LIMIT 1` has been removed so the generated DELETE is
portable to the remastered core's SQLite and PostgreSQL builders. A model's
declared primary key must identify a unique database row, as required for
updates and identity caching as well.

## Evidence

The complete `phpunit.remaster.xml` suite passed **106 tests / 520 assertions**
on each runtime, including real SQLite and MariaDB 11.8.9 through both PDO MySQL
and MySQLi, with no skipped tests, warnings or deprecations. The new regression
checks that inserting a new model after another identity is cached creates the
new identity only after successful persistence and retains the old one.

The core's separate `tools/verify-companions.php --group=orm` passed 14 real
MariaDB feature checks on each runtime: CRUD, generated IDs, eager has-many and
belongs-to relations, SQL punctuation as data, commit and rollback. Its Auth
groups additionally exercise real Ormauth metadata and group persistence.

Run this repository's suite with `FUEL_CORE_PATH` pointing at an installed
remastered core and the dedicated MySQL test variables documented in
`tests/remaster/MysqlIntegrationTest.php`. The core's
`docs/companion-acceptance.md` describes the production-bootstrap feature runner.

This matrix does not establish complete ORM PostgreSQL feature support,
database TLS deployment acceptance or every historical model behavior. Stable
release acceptance and application-specific migration remain separate work.
