# QIT browser tests

This package runs the existing Playwright specs in `tests/e2e` against a store managed by QIT. Set up the repository as documented in the root README and authenticate the QIT CLI. The QIT host needs Node.js, npm, Docker, `curl`, and `shasum`.

From the repository root, build a candidate ZIP and stage the test package:

```bash
pnpm install --frozen-lockfile
composer install
pnpm run build:zip
package=$(node tests/qit/build.cjs)
qit run:e2e woocommerce-accommodation-bookings \
    --zip=deploy/woocommerce-accommodation-bookings.zip \
    --test-package="$package" --php=8.4
```

QIT installs Bookings and Bookings Availability from Woo Marketplace. To use release ZIPs from a local machine, add `--plugin="woocommerce-bookings@/absolute/path/to/woocommerce-bookings.zip"` and `--plugin="woocommerce-bookings-availability@/absolute/path/to/woocommerce-bookings-availability.zip"`.

Add `--woo=nightly` to test a WooCommerce prerelease, or `--plugin="other-plugin@/absolute/path/to/other-plugin.zip"` to run alongside another extension.

Setup fetches a pinned public Dummy Gateway release and Email Log 2.64 from WordPress.org, because Email Log 2.65 shows a blank email body. The package downloads Chromium and writes its CTRF report to `results/ctrf.json` inside the package directory.

The [Publish release workflow](../../.github/workflows/ci-release.yml) tests the package against the release ZIP, publishes it under the plugin version after deployment to WordPress.org, and updates `:latest` while that version is live.

For a manual backfill, build a fresh package from the release source so the archive stays clear of runtime downloads and test results. Review the staged files, then use `qit package:publish "$package" <version>` with a QIT account that can publish `woocommerce-accommodation-bookings/e2e`.
