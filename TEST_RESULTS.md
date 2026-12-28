# Test results

Verified on PHP 8.4.29 with PDO SQLite:
- PHP syntax lint: 4/4 source/test/CLI files passed.
- 19/19 assertions passed in tests/run.php.
- CLI: fresh database initialization, first snapshot applied, identical replay duplicate, older snapshot stale, final quantity 42 / revision 12 with one pending outbox message.

MariaDB 11.8 packages were available and initialized a temporary database directory, but the execution sandbox disallowed opening the local Unix socket. Live MariaDB tests are not claimed.
