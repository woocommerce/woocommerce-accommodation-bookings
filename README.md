# woocommerce-accommodation-bookings

An accommodations add-on for the WooCommerce Bookings extension.

- [Product page](https://woocommerce.com/products/woocommerce-accommodation-bookings/)
- [Documentation](https://docs.woocommerce.com/document/woocommerce-accommodation-bookings/)

## Dependencies

- WooCommerce
- [WooCommerce Bookings](https://woocommerce.com/products/woocommerce-bookings/)

## Getting started

### Prerequisites

Use the Node.js version in `.nvmrc`, the pnpm version in `package.json`, PHP 8.4 and Composer 2. Install WP-CLI 2.12.0 on `PATH` for translations and `zip` for packaging. Start Docker before running wp-env. The plugin header gives the minimum PHP version for customer sites.

Install the Playwright browser with `pnpm run test:e2e:install`.

The E2E runner needs `unzip`.

### Quick start

Install the pnpm version pinned in `package.json`. With Corepack, run `corepack enable pnpm` after selecting the project’s Node version.

```bash
nvm use
pnpm install --frozen-lockfile
composer install
pnpm run build
```

### Shared tooling

`@woocommerce/extension-tooling` provides the shared build, lint, and environment commands. The CI and release workflows pin `woocommerce/.github`. `bash bin/woo-config.sh` validates `package.json`'s `config.woo` against the shared schema and prints the values with defaults applied. CI reads the configuration before installing plugin dependencies.

Update the fallback version and tarball SHA-512 in `bin/extension-tooling.sh` when changing the pinned `@woocommerce/extension-tooling` dependency. `pnpm run test:build` checks these against the manifest and lockfile.

## pnpm scripts

```bash
# Build
pnpm run build          # Build assets and translations from installed dependencies
pnpm run build:zip      # Package deploy/woocommerce-accommodation-bookings.zip

# Watch mode
pnpm run watch:build    # Rebuild JS/CSS on file changes

# Tests
pnpm run env:dev:start                      # Start the wp-env development site (see AGENTS.md for ports and worktrees)
pnpm run env:dev:seed                       # Seed it with a browsable store
pnpm run test:e2e:setup                     # Package the plugin, download the Bookings plugins, start and seed the browser test site
pnpm run test:e2e:with-env                  # Full Playwright E2E pipeline: set up, run, stop
E2E_FILTER=@foundational pnpm run test:e2e  # Run @foundational-tagged tests on a set-up site
pnpm run test:e2e:debug                     # Run E2E tests in debug mode
bash ./bin/e2e.sh help                      # All E2E subcommands and knobs

# Quality
pnpm run phpcompat      # Builds and checks the release ZIP
pnpm run lint:js        # Authored JavaScript and formatting (same as CI)
pnpm run lint:style     # Stylelint on CSS/SCSS
```

## PHP tests

The default suite checks dates, data stores and dependency handling with WordPress and WooCommerce. Each dependency state runs in its own WordPress request. No private plugins are required. After installing dependencies, choose a host or Docker run.

For a host run, use a dedicated database and disposable directories. The installer replaces the test files and database tables.

```bash
export WP_TESTS_DIR=/tmp/wordpress-tests-lib
bash bin/install.sh accommodation_test root password localhost
pnpm run test:php
composer test:php -- --filter testTimestampKeepsTheDate
```

Set `WC_CORE_DIR` to override the default `/tmp/woocommerce` directory. CI uses `test:php:unit` as an alias for `test:php`.

For Docker, run `pnpm run env:test:start`, then `pnpm run test:php:env`. The first run installs the test libraries. Use `pnpm run test:php:env:setup` to reinstall them and `pnpm run test:php:env:help` for version options.

`pnpm run test` runs the host suite, isolated tooling checks and build tests once each. Tests that need Bookings and Product Add-Ons use the [integration setup](tests/integration/README.md).

To collect local line and branch coverage, install a PHP-compatible Xdebug driver
and enable its coverage mode:

```bash
XDEBUG_MODE=coverage composer test:php -- --path-coverage --coverage-html coverage/unit --coverage-text
```

PCOV can collect line coverage with `php -d pcov.enabled=1 vendor/bin/phpunit
--coverage-html coverage/unit --coverage-text`; it does not provide branch coverage.
An absent or disabled driver produces PHPUnit's coverage-driver warning.
`coverage/unit/index.html` includes unexecuted PHP in `includes/` and the plugin
entry point. Tests, dependencies and generated files are outside its source
scope. Coverage is optional and does not change the normal test command.

## Read stay rules through WP-CLI

Run the WooCommerce product command as a user who can edit the accommodation product.

```bash
wp wc product get "$product_id" --fields=accommodation_stay_rules --format=json --user="$operator"
```

The field reports effective check-in and check-out, their sources, night limits, rates, and resources. A fixed time supplied by the existing product filter keeps its value when the store default changes. The product field is read-only.

WooCommerce 11.3 and 11.4 do not register `wp wc setting`. Use the authenticated WooCommerce REST API to read or update store defaults at `/wc/v3/settings/accommodation-bookings/check_in` and `/wc/v3/settings/accommodation-bookings/check_out`. Send a `value` such as `"16:00"` in a `PUT` request, then rerun the product command to verify the effective time. WP-CLI uses `--context` for its own bootstrap. The product command above works with its default REST context.

## Deployment

Run `Start Release` to prepare the release and `Publish release` to ship it.

Before starting a release, make sure that:

- Everything you want to ship has been merged into `trunk`, and each of those pull requests left a change file under [`changelog/`](https://github.com/woocommerce/woocommerce-accommodation-bookings/tree/trunk/changelog).
- An open [milestone](https://github.com/woocommerce/woocommerce-accommodation-bookings/milestones) titled after the version (e.g. `1.4.0`) exists. The workflow refuses to start without one.

To start the release, run the [Start Release workflow](https://github.com/woocommerce/woocommerce-accommodation-bookings/actions/workflows/release-start.yml) on `trunk` from the Actions tab. Enter the release version and optionally the WordPress and WooCommerce "tested up to" versions. Leave either optional field blank to keep its current value.

On a `release/X.Y.Z` branch, the workflow bumps the version and tested-up-to headers, compiles the change files under `changelog/` into `changelog.txt` and deletes the ones it consumed, copies the release's entries into the `readme.txt` changelog, then opens a pull request against `trunk`. It also posts a comment on the PR comparing the changelog entries with the issues in the milestone - review that comment to make sure nothing is missing.

A smoke test workflow runs on the release branch ([ci-release-smoke-test.yml](https://github.com/woocommerce/woocommerce-accommodation-bookings/blob/trunk/.github/workflows/ci-release-smoke-test.yml)). Review the release PR and wait for its required checks. Normal PRs can continue to merge into `trunk`. Assign changes merged after the branch cut to the next milestone that Start Release opens.

Run [Publish release](https://github.com/woocommerce/woocommerce-accommodation-bookings/actions/workflows/ci-release.yml) from `trunk` with the release branch name, or run:

```bash
gh workflow run ci-release.yml --ref trunk -f branch=release/X.Y.Z
```

The workflow tests, builds, and tags the branch head. It deploys the tested ZIP to WordPress.org, then merges the release PR. GitHub deletes the release branch after merging. The workflow also closes the shipped milestone and reports progress in `#team-somewherewarm-releases`.

If the deployment fails or GitHub blocks the merge, resolve the cause and re-run only the failed jobs. If the PR head changed or there is a conflict, finish the merge through the PR after checking the deployed tag and preserving new changelog fragments. If a release needs source changes after its version was tagged, coordinate recovery before starting another run. Keep the released tag and ZIP intact for any version that reached the store.

## AI code reviews

[CodeRabbit](https://docs.coderabbit.ai/platforms/github-com) requires its GitHub App
to have access to this repository. A WooCommerce organization owner must grant that
access; committing [`.coderabbit.yaml`](.coderabbit.yaml) does not install the app.

Once enabled, CodeRabbit reviews non-draft PRs targeting the default branch when
opened or marked ready, then reviews new commits. The configuration follows the
default branch if it is renamed. Reviews use the repository's agent guidance and
pause after five reviewed commits to limit repeated reviews.

Use these [PR comment commands](https://docs.coderabbit.ai/guides/commands):

- `@coderabbitai review`: review changes since the last review.
- `@coderabbitai full review`: review the whole PR again.
- `@coderabbitai pause`: pause automatic reviews.
- `@coderabbitai resume`: resume automatic reviews.

Add `@coderabbitai ignore` to the PR description to skip automatic reviews for that
PR. Human review and CI checks still apply.

## Compatibility

This extension is compatible with:

- [WooCommerce Blocks](https://woo.com/products/woocommerce-gutenberg-products-block/)
- [WooCommerce Payments](https://woocommerce.com/products/woopayments/)

### Database integration tests

See [the integration guide](tests/integration/README.md) for isolated setup,
selectable dependency versions, reset, full/focused runs and optional PHP coverage.
This suite uses real WordPress, WooCommerce, Bookings and Product Add-ons.

### Browser persistence regressions

See [tests/e2e/README.md](tests/e2e/README.md) for isolated setup, full and focused
commands, supported checkout modes and fixture reset.
