Schema migrations for installs upgraded by uploading new files.

- File name: NNN_description.php (NNN = target schema version, e.g. 002_finance.php).
- Each file returns: static function (Migrator $m): void { ... }
  Use $m->exec() with {p} for the table prefix and $m->hasTable()/hasColumn()/columnType()
  to make every change idempotent (MySQL DDL auto-commits, so a step may be re-run).
- Bump Migrator::LATEST and update ../schema.sql (the full schema for NEW installs) in the
  same change. tests/install_test.sh installs v1 (tests/fixtures/schema-v1.sql) and v2 with data
  (tests/fixtures/schema-v2.sql + seed_v2.php), upgrades both through the web UI and compares the
  result with a fresh install. Freeze a copy of schema.sql as tests/fixtures/schema-vN.sql before
  starting the next version.
- Admins are sent to the upgrade screen automatically after login while a step is pending.
