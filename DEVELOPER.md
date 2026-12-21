# PHP checks

Install dependencies with `composer install` and
`composer --working-dir=tools/php-quality install` using PHP 8.4.
Run `composer check:php` for the PHP syntax and PHPCS checks used on PRs that change PHP. The tools use `jq` to read plugin settings. When the pnpm dependencies are absent, these checks and PHPStan fetch the pinned `@woocommerce/extension-tooling` tarball with `curl` and verify its digest with `shasum` before extracting it with `tar`. PHPUnit provisioning accepts `latest`, `nightly`, or a numeric WordPress release.
Owned production and authored test PHP are included; vendor code, generated files
and build tools are excluded. PHP compatibility remains a separate check.

`composer lint:php` shows the full inventory. The baseline compares findings by
file, line, sniff, message and severity; new errors and warnings fail the gate.
Run `composer lint:phpcs:baseline:update` only for a reviewed baseline change.
Do not regenerate it to hide new findings.

## Plugin Check

CI uses the pinned `wordpress/plugin-check-action` with warnings enabled and
`strict: true`, so every reported error or warning fails. It checks the verified production ZIP with the exclusions in `package.json` `config.woo.pluginCheck`.

The workflow lists specific ignored codes for existing findings and established
WooCommerce names and behavior. These exclusions also hide future occurrences of
the same codes; review them when changing affected code. No whole check category
is disabled. The action's result artifact contains all remaining findings.

## PHPStan

After `composer install`, run `composer phpstan`. CI runs the same command
on PHP, Composer and PHPStan configuration changes using PHP 8.4. PHPStan checks
owned production PHP at level 8 against the plugin's minimum PHP version.
WordPress and WooCommerce stubs supply core symbols. Vendor code, generated files,
tests and build tools are outside analysis.

The baseline records existing findings by message, rule, file and count. New
findings and unmatched baseline entries fail the check. Run
`composer lint:phpstan:baseline:update` only for a reviewed baseline change;
never regenerate it to hide new findings. PHPCS and PHPCompatibility remain separate checks.

## Production PHP compatibility

Use PHP 8.4 and the Node version in `.nvmrc`, install JavaScript dependencies with `pnpm install --frozen-lockfile`, then run `pnpm run phpcompat`. It builds the release ZIP, extracts it into a temporary directory and checks only its PHP files. The shared `plugin-build-zip.yml` workflow runs the same ruleset on the candidate ZIP. The checker and its dependencies are locked in `tools/php-quality/composer.lock`, using PHPCompatibility `10.0.0-alpha2`. The shared `phpcs-compat.xml.dist` keeps the PHP 7.4–8.5 range and WordPress polyfill exclusions.

Run `pnpm run phpcompat /absolute/path/production.zip` to check an existing release artifact without rebuilding it. The ZIP must contain the plugin directory named in `package.json`. The command uses the repository's release builder unchanged; builders based on `git archive HEAD` package committed PHP, so commit intended PHP changes before building those packages. The isolated checker does not change global Composer packages.

## Dependency advisories

Run `pnpm run audit:npm` and `pnpm run audit:composer` to check locked dependencies, including development ones, for high or critical advisories. CI does not run them. Instead, a scheduled run every Monday fails when the repository has open high or critical Dependabot alerts.

## Local CI (optional)

With a full checkout, use the Node.js version in `.nvmrc`, pnpm from `package.json`, PHP 8.4, Composer, `jq` and typos 1.51.1. Install [gh-local-ci](https://github.com/woocommerce/gh-local-ci) with `gh extension install woocommerce/gh-local-ci` or update it with `gh extension upgrade local-ci` (v0.5.3 or later).

Run `gh local-ci plan` to preview checks for committed changes against `trunk`. Authorized contributors can run `gh local-ci setup` to sign in and install the pre-push hook. Use `LOCAL_CI=0 git push` to skip it once.

GitHub Actions runs checks without a matching receipt and repeats 10% of eligible passing jobs to compare results. Workflow changes run entirely in Actions.
