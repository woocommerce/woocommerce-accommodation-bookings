# woocommerce-accommodation-bookings

An accommodations add-on for the WooCommerce Bookings extension. It needs WooCommerce and [WooCommerce Bookings](https://woocommerce.com/products/woocommerce-bookings/).

- [Product page](https://woocommerce.com/products/woocommerce-accommodation-bookings/)
- [Documentation](https://docs.woocommerce.com/document/woocommerce-accommodation-bookings/)

## Read stay rules through WP-CLI

Run the WooCommerce product command as a user who can edit the accommodation product:

```bash
wp wc product get "$product_id" --fields=accommodation_stay_rules --format=json --user="$operator"
```

The read-only field reports the effective check-in and check-out times, their sources, night limits, rates and resources. Don't pass `--context`: WP-CLI keeps that flag for itself, and the default REST context returns the field.

WooCommerce registers no `wp wc setting` command. Read or change the store's default times through the REST API at `/wc/v3/settings/accommodation-bookings/check_in` and `/wc/v3/settings/accommodation-bookings/check_out`: send a `value` such as `"16:00"` in a `PUT` request, then run the product command again. A time that a product gets from the `woocommerce_accommodation_booking_get_check_times` filter does not follow the store default.

## Development

Use the Node.js version in `.nvmrc`, the pnpm version in `package.json` (with Corepack, `corepack enable pnpm`), PHP 8.4 and Composer 2. The build needs WP-CLI on `PATH` for the translation template; CI uses 2.12.0. The ZIP needs `zip` and `rsync`, and the Composer checks need `jq`. wp-env needs Docker. E2E also needs `unzip` and a `gh` login that can read the private Bookings repositories. The plugin header gives the minimum PHP version for stores.

### Quick start

```bash
nvm use
pnpm install --frozen-lockfile
composer install
pnpm run build       # assets and translations
pnpm run build:zip   # deploy/woocommerce-accommodation-bookings.zip
```

Commands, checks and the rules for changes are in [AGENTS.md](AGENTS.md). Each test suite beyond the default one has a guide: [integration](tests/integration/README.md), [E2E](tests/e2e/README.md), [QIT](tests/qit/README.md) and [Playground previews](tests/playground/README.md).

### PHP tests

The default suite needs WordPress and WooCommerce, and no private plugins. Run it in Docker with the commands in [AGENTS.md](AGENTS.md#commands), or on the host. A host run needs `git`, `svn` and a MySQL client. Use a dedicated database and disposable directories: the installer replaces the test files and the database tables.

```bash
export WP_TESTS_DIR=/tmp/wordpress-tests-lib
bash bin/install.sh accommodation_test root password localhost
composer test:php
composer test:php -- --filter testTimestampKeepsTheDate
```

WooCommerce goes to `/tmp/woocommerce` unless you set `WC_CORE_DIR`. For coverage, set `XDEBUG_MODE=coverage` and add `--coverage-html coverage/unit --path-coverage`; PCOV works without `--path-coverage`.

## Local CI (optional)

[gh-local-ci](https://github.com/woocommerce/gh-local-ci) runs some CI checks on your machine before a push. It needs a full checkout, the tools above and typos 1.51.1. Install it with `gh extension install woocommerce/gh-local-ci`, or update it with `gh extension upgrade local-ci`.

Run `gh local-ci plan` to preview checks for committed changes against `trunk`. Authorized contributors can run `gh local-ci setup` to sign in and install the pre-push hook. Use `LOCAL_CI=0 git push` to skip it once.

GitHub Actions runs checks without a matching receipt and repeats 10% of eligible passing jobs to compare results. Workflow changes run entirely in Actions.

Run `gh local-ci plan --docker --skip php-lint` to preview the PHPUnit matrix for committed changes. Use `gh local-ci run --docker --skip php-lint` to build the PHP images locally and run the eligible checks. PHP coding standards need full Git history, so run them natively or leave them to Actions. QIT package checks also work natively.

## Releasing

Two GitHub Actions workflows run on `trunk`. Work on `trunk` continues during a release.

1. Check that everything to ship is merged with its change file in `changelog/`, and that an open [milestone](https://github.com/woocommerce/woocommerce-accommodation-bookings/milestones) is named after the version. `Start Release` stops without one.
2. Run [Start Release](https://github.com/woocommerce/woocommerce-accommodation-bookings/actions/workflows/release-start.yml) with the version and, if they change, the WordPress and WooCommerce "tested up to" versions. It opens a `release/X.Y.Z` pull request with the version bump, the compiled `changelog.txt` and the release's entries in the `readme.txt` changelog, and comments on it with the changelog compared to the milestone. Read that comment.
3. Review the pull request and wait for its checks, the release smoke test included. Changes merged into `trunk` after the branch was cut belong to the next milestone, which `Start Release` opens.
4. Run [Publish release](https://github.com/woocommerce/woocommerce-accommodation-bookings/actions/workflows/ci-release.yml) from `trunk` with the release branch: `gh workflow run ci-release.yml --ref trunk -f branch=release/X.Y.Z`. It tests, builds and tags the branch head, deploys the tested ZIP to WordPress.org, merges the pull request, closes the milestone, publishes the [QIT test package](tests/qit/README.md) and reports in `#team-somewherewarm-releases`.

If a run fails:

- **Re-run only the failed jobs.** Once an attempt has pinned the release commit and ZIP, the workflow refuses to re-run all jobs.
- **WordPress.org does not offer the version after ten minutes.** The release is committed to SVN. If release confirmation is pending, confirm it from the email sent to the plugin committers, then re-run the failed jobs. The deploy finds the tag in place and does not upload again.
- **GitHub blocked the merge.** Fix the cause and re-run the failed jobs. If the pull request head changed or conflicts, finish the merge through the pull request after checking the deployed tag, and keep new change files.
- **The release needs source changes after it was tagged.** Coordinate before you start another run. Never alter the tag or ZIP of a version that reached WordPress.org.

## Maintainers

[`request-review.yml`](.github/workflows/request-review.yml) asks the `somewherewarm` team to review pull requests from outside the team. [CodeRabbit](https://docs.coderabbit.ai/platforms/github-com) reviews pull requests that are not drafts; [`.coderabbit.yaml`](.coderabbit.yaml) configures it, and its [comment commands](https://docs.coderabbit.ai/guides/commands) pause, resume or repeat a review.
