# Integration tests

The suite runs against real WordPress, WooCommerce, WooCommerce Bookings and Product Add-Ons, and checks what is saved in the database. Its room factory in `fixtures.php` also seeds the E2E fixtures and the development site.

## Local run

You need the locked Composer dependencies, PHP with mysqli, `curl`, `svn`, `unzip` and a `gh` login that can read the Bookings and Product Add-Ons repositories. Use an empty directory and a dedicated database. WordPress replaces the test tables on every run: never point the suite at a store database.

```bash
export ACCOM_TEST_DB_NAME=accommodation_test_current
export ACCOM_TEST_DB_USER=root
export ACCOM_TEST_DB_PASSWORD=your_local_test_password
export ACCOM_TEST_DB_HOST=127.0.0.1:3306
./tests/bin/setup-integration.sh /tmp/accommodation-current 7.1 11.3.0 3.10.0 8.4.2
./tests/bin/run-integration.sh /tmp/accommodation-current
./tests/bin/run-integration.sh /tmp/accommodation-current --filter test_historical_migrations
```

- The database name must start with `accommodation_test_`; the setup script refuses any other. `ACCOM_TEST_DB_HOST` is `host[:port]` and defaults to `127.0.0.1`.
- The setup arguments are the directory, then the WordPress, WooCommerce, Bookings and Product Add-Ons versions. WooCommerce also takes `nightly`.
- The setup script refuses a directory that is not empty. Use a new directory and database for each combination of versions.
- Bookings must be at the plugin's minimum version or newer. Below it the plugin loads nothing, so the suite cannot run.
- The run script passes its other arguments to PHPUnit. The bootstrap prints the versions under test and stops when a plugin is missing.

## Other ways to run it

With an existing WordPress test installation, set `WP_TESTS_DIR`, `WC_DIR` (or `WC_CORE_DIR`), `BOOKINGS_DIR` and `ADDONS_DIR`, then run `composer test:php:integration`.

CI runs the same Composer script on pull requests from this repository and in Cron CI, on PHP 8.4 and on PHP 7.4 with the minimum WordPress and WooCommerce versions. The private plugins come from the private dependencies broker.

Coverage works as for the [default suite](../../README.md#php-tests); write the report to `coverage/integration`.

The default suite in `tests/phpunit/` covers a missing or outdated Bookings without private plugins.
