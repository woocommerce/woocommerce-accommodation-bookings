# AGENTS.md — WooCommerce Accommodation Bookings

The plugin adds an accommodation product type to WooCommerce Bookings: guests book by the night, with check-in and check-out times. The main class is `WC_Accommodation_Bookings_Plugin`, held in the global `$wc_accom_plugin`. Branch from `trunk` and merge by pull request. The plugin header gives the minimum PHP, WordPress and WooCommerce versions; `WC_Accommodation_Dependencies::check_dependencies()` gives the minimum Bookings version.

## Layout

- `woocommerce-accommodation-bookings.php` is the bootstrap. `includes/class-wc-accommodation-bookings-plugin.php` registers hooks and assets and holds `install()`.
- `includes/class-wc-product-accommodation-booking.php` is the product class, on top of `WC_Product_Booking`. `includes/admin/` holds the product editor and the check-in and check-out settings, `includes/integrations/` the Product Add-Ons integration.
- `src/js/` and `src/css/` are the asset sources. `build/` and `languages/` are generated: don't edit them.
- Storage: no tables or post types of its own. A product is a Bookings product of type `accommodation-booking`, with its settings in Bookings' `_wc_booking_*` post meta. Options: `wc_accommodation_bookings_version` and `woocommerce_accommodation_bookings_times_settings` (the store's check-in and check-out times).
- The text domain is `woocommerce-accommodation-bookings`.
- REST: no routes of its own. `includes/class-wc-accommodation-booking-stay-rest.php` adds the `accommodation-bookings` group to `/wc/v3/settings` and the read-only product field `accommodation_stay_rules`.
- Abilities: six under `woocommerce-accommodation-bookings/`, one definition class each, added through the `woocommerce_ability_definition_classes` filter in the plugin class.
- WP-CLI: `wp wc accommodation-bookings audit` and `minimum-stay`, in `includes/class-wc-accommodation-bookings-cli.php`.
- Tests: `tests/phpunit/` (no private plugins), `tests/integration/` (real Bookings and Product Add-Ons; most PHP tests), `tests/isolated/` (Composer only), `tests/e2e/` (Playwright), `tests/qit/` (the QIT package) and `tests/playground/` (the pull request preview).
- `tools/php-quality/` and `tools/php-stubs/` are separate Composer projects for the PHP checks and the PHPStan stubs.

## Commands

Setup: `nvm use && pnpm install --frozen-lockfile && composer install && pnpm run build`. Every script is in `package.json` and `composer.json`. The ones you need most:

| Task | Command |
| --- | --- |
| Build assets and translations | `pnpm run build` |
| PHP gate: syntax, and PHPCS against the baseline | `composer check:php` |
| JavaScript, styles and `package.json` | `pnpm run check:js` |
| PHPStan | `composer install --working-dir=tools/php-stubs`, then `composer phpstan` |
| PHPUnit, no private plugins | `pnpm run env:test:start`, then `pnpm run test:php:env` |
| Integration suite | [`tests/integration/README.md`](tests/integration/README.md) |
| E2E | `pnpm run test:e2e:setup`, then `pnpm run test:e2e` |
| Development site | `pnpm run env:dev:start`, then `pnpm run env:dev:seed` |

Before you push, run `pnpm run lint`, `composer phpstan` and the tests for what you changed. The PHP gate is `composer check:php`; `composer lint:php` lists every finding, the baselined ones too. Host PHPUnit setup is in the [README](README.md#php-tests), E2E detail in [`tests/e2e/README.md`](tests/e2e/README.md).

What the scripts don't tell you:

- wp-env runs three sites. The development site (`.wp-env.json`, port `WP_ENV_PORT`, default 8888) and the tests site (`.wp-env.test.json`, port `WP_ENV_TESTS_PORT`, default 8889) run this checkout. E2E uses the browser test site, `.wp-env.e2e.json`, which `bin/e2e.sh prepare` writes from the tests config: same port, the packaged plugin from `deploy/e2e-plugin/`, and the only site with the E2E mu-plugins.
- In a git worktree, export other ports in every shell before any `env:*` or `test:e2e:*` command: `export WP_ENV_PORT=8890 WP_ENV_TESTS_PORT=8891`. Destroy the three sites before you remove the worktree; the [E2E guide](tests/e2e/README.md) has the command.
- `test:e2e:setup` downloads the latest `woocommerce-bookings.zip` and `woocommerce-bookings-availability.zip` into `deploy/e2e-dependencies/` with your `gh` login (`bin/hooks/e2e-prepare.sh`). CI takes them from the private dependencies broker. The E2E seed fails without them.
- The development seed runs once. It adds Bookings and the "Sea View Room" product only when `woocommerce-bookings.zip` is in `deploy/e2e-dependencies/` or the checkout root. Logins: `admin` / `password`, `customer` / `password`.
- PHPStan runs at level 8, set in the tooling package. `tools/php-stubs/composer.lock` is not committed, so CI installs the newest stubs; `composer update --working-dir=tools/php-stubs` gets them locally.
- Change `phpcs.baseline` or `phpstan-baseline.neon` only for a reviewed change (`composer lint:phpcs:baseline:update`, `composer lint:phpstan:baseline:update`), never to hide a new finding.
- `pnpm run phpcompat` checks the PHP of the built ZIP, as CI does. Pass a ZIP path to check an existing one.
- Plugin Check runs in CI with `strict: true`: any error or warning fails. `config.woo.pluginCheck.ignoreCodes` in `package.json` lists the ignored codes, which hide new findings too.
- Pull request CI is `.github/workflows/test-the-build.yml`, which holds the `Validate @version Tag` and `Required checks` jobs, plus `check-changelog.yml`. Nothing runs on push to `trunk`.
- On a draft, PHPUnit (except the isolated suite), the integration suite, the ZIP, Plugin Check and E2E are skipped and `Required checks` fails on purpose. Pull requests from forks skip the integration suite and E2E, which need private plugins.
- Cron CI (Mondays) repeats the checks, runs QIT on the stable versions and fails on open high or critical Dependabot alerts. Cron QIT (Wednesdays) runs QIT and the `tests/qit` package on pre-release versions.

## Contracts specific to WooCommerce Accommodation Bookings

- **The `accommodation-booking` product type slug** is the largest contract. It is stored as the `product_type` term of every accommodation product. The data store key `product-accommodation-booking`, the hook `woocommerce_accommodation-booking_add_to_cart` and the type checks that gate most callbacks derive from it. Renaming it orphans the products on every site.
- **Product editor fields** are posted as `_wc_accommodation_booking_*`, and `WC_Accommodation_Booking_REST_And_Admin::save_product_data()` stores them as Bookings' `_wc_booking_*` post meta. Keep both sets of names.
- **Also contracts:** the public and protected methods of the global `WC_Accommodation_*` and `WC_Product_Accommodation_Booking*` classes, the `woocommerce_accommodation_booking_*` and `woocommerce_accommodation_bookings_*` hooks, and the handles `wc-accommodation-bookings-form`, `wc-accommodation-bookings-styles` and `wc_accommodation_bookings_writepanel_js`.
- **The plugin is a guest inside WooCommerce Bookings.** It subclasses `WC_Product_Booking` and `WC_Product_Booking_Resource`, hooks about twenty Bookings filters and actions, and writes to Bookings' `wc_booking_relationships` table. Those contracts belong to Bookings: check behavior against the installed version.
- **Without Bookings at the minimum version, the plugin only shows an admin notice.** It loads nothing else and does not hook `install()`. Keep it so: `install()` would store the current version and skip pending data updates for good.
- **Raising the minimum Bookings version** locks out the merchants below it, so it is a breaking change. It touches `WC_Accommodation_Dependencies::check_dependencies()`, the notice text in `WC_Accommodation_Bookings_Plugin::dependency_notice()`, `tests/phpunit/test-dependencies.php`, `tests/playground/comment.md` and the Bookings stub pin in `phpstan.neon.dist`. The PHPStan job runs the stub package's `check-pins.php` and fails until the pin matches.
- **`WC_Product_Accommodation_Booking::get_check_times()`** returns the `woocommerce_accommodation_booking_get_check_times` filter result when it is empty or a valid `H:i` or `H:i:s` time, and the store's time otherwise. Handle an empty value: it means no time is set.
- **Migrations.** `WC_Accommodation_Bookings_Plugin::install()` runs on `shutdown` of every request: admin, front end, REST, CLI and cron. It gates each data update with `version_compare()` on the `wc_accommodation_bookings_version` option, runs them all when the option is missing, then stores the current version. Gate a new update on the version it ships in.
- **A second migration has no version gate.** `WC_Accommodation_Booking_Admin_Product_Settings::maybe_migrate()` runs on admin requests and moves the two legacy check-in and check-out options into `woocommerce_accommodation_bookings_times_settings`.

## Rules for every change

Updates land on live stores with years of data and other people's code attached. Anything reachable from outside the plugin is a contract: public and protected methods, hooks with their arguments and timing, templates and their variables, script and style handles, CSS classes, REST routes and schemas, and option, meta, table and scheduled action names.

- **Add, don't change.** Never rename or remove a contract in place. Add the new one, mark the old one `@deprecated` and keep both working. Retire hooks with `do_action_deprecated()` or `apply_filters_deprecated()`. Append hook arguments; never reorder or remove them. To rename a script or style handle, keep the old one as an alias that depends on the new one.
- **Types break callers.** Don't add parameter or return types, `strict_types`, `===` or a strict `instanceof` to code that has shipped: meta and options arrive as `''`, `false` and numeric strings. Never type the parameters of a hook callback or the return of a filter callback. Check the value in the body and pass on unchanged what you don't recognize.
- **Keep overridable methods running.** A fast path that skips a public or protected method switches off third-party subclasses.
- **A new method on an interface that others implement is breaking.** Put it on the concrete class or on a new interface.
- **Check what filters return** before you index it or pass it on, and fall back to a real default, not `0`, `''` or `[]`. `WP_Error` is truthy, so use `is_wp_error()`.
- **Guard optional APIs** with `method_exists()`, `function_exists()` or `class_exists()`. WooCommerce classes differ between the versions the plugin supports.
- **When you remove a filter for a moment,** check `has_filter()` first, then restore the same callback and priority, and only if you removed it.
- **Assume no context.** Code runs in admin, REST, CLI, cron and AJAX, where `$post`, the cart and the session may not exist. Multisite, subdirectory installs and a relocated `wp-content` must keep working: build paths and URLs with WordPress functions.
- **Stored data needs a migration** that existing sites reach: gated on the stored version with a new version key, safe to run twice, and batched when the data can be large. Read old and new formats until it finishes. The previous release must still run on migrated data. Never change a default on existing sites or rename a cron hook or scheduled action. An option or meta key you stop using stays in the database: keep reading it or migrate it.
- **Use core APIs:** CRUD objects and `wc_get_orders()` (direct order SQL breaks HPOS), `wc_get_template()`, Action Scheduler, `wp_remote_get()`, `wc_price()`. Look for an existing helper before you write one.
- **Security:** a capability check and a nonce on every state change, `$wpdb->prepare()` for SQL, `wp_unslash()` then sanitize on input, escape at output, a real `permission_callback` on REST routes, `wp_safe_redirect()`. No `unserialize()` on input, no secrets or personal data in logs.
- **Performance:** no unbounded queries, no queries in loops, no heavy work on `init` or `plugins_loaded`.
- **Tests:** cover the branches you add, including empty, error and old-format input. A test that still passes with the fix reverted proves nothing. Say what is untested rather than write a hollow test.
- **Strings:** translate what people see, ability labels and REST error messages included, with the plugin's text domain. Text that only developers or agents read (ability and schema descriptions, WP-CLI output, `_doing_it_wrong()` and deprecation notices) stays in English, without translation functions.
- **DocBlocks:** `@version x.x.x` on the docblock of any class, trait or interface you modify, `@since x.x.x` on new methods and hooks. `x.x.x` is literal: the release replaces it. CI checks it.
- **Scope:** change what the task needs. No drive-by refactors, renames or reformatting.

If a change touches a contract, say so in the pull request: what changed, who could depend on it, and why it is safe. If you can't tell, stop and ask.

## Admin UI and design system

New admin screens and changes to existing ones follow the WordPress Design System (WPDS), so merchants meet the same controls and patterns here as in WordPress and WooCommerce.

- Start from existing WordPress and WooCommerce patterns. In React screens, use `@wordpress/ui` or `@wordpress/components`. The [`@wordpress/ui` agent skill](https://github.com/WordPress/gutenberg/blob/trunk/packages/ui/skills/wp-package-ui/SKILL.md) ships with the package.
- On PHP screens, use standard WordPress admin markup and classes for controls, such as `button`, `form-table`, `notice` and `widefat`. Don't restyle core controls in plugin CSS. When you change a screen, remove the plugin rules that override core control styling.
- Keep any interim styling in a thin, separate layer that is easy to remove. Use WPDS design tokens once they are available. They are expected from WordPress 7.3, and their names may still change.
- When a shared component or pattern doesn't fit, say so and explain the fallback. Don't override the component without saying why.
- Check both appearance and behavior, and make sure the hooks other plugins use to add fields to the screen still work.
- References: [wordpress.org/design](https://wordpress.org/design), the [WordPress Storybook](https://wordpress.github.io/gutenberg/?path=/docs/introduction--page) and the [WooCommerce extension UX guidelines](https://developer.woocommerce.com/docs/extensions/ux-guidelines-extensions/).

## Changelog and release

- A user-visible change needs one change file in `changelog/`, committed with the pull request. `pnpm run changelog add` writes it and `pnpm run changelog:check` is what CI runs. CI reads commits, so an uncommitted file does not count.
- The file has `Significance: patch|minor|major`, `Type: add|fix|tweak|dev`, a blank line, then one line of text. A second line would be read as another entry: put extra detail in a `Comment:` header.
- CI, tooling and docs changes need no entry. The pull request gets the `no changelog` label instead.
- Never edit `changelog.txt` or the changelog in `readme.txt`. The release compiles the first from the change files and copies the release's entries into the second.
- The pull request template has no milestone box, and nothing assigns the milestone for you.
- Releases run from the `Start Release` and `Publish release` workflows ([steps](README.md#releasing)). Never push to `trunk` or start a release yourself.
- `Publish release` deploys to WordPress.org. In `package.json`, keep `config.woo.release.wpOrgSlug` and the top-level `config.wp_org_slug` equal: the deploy stops when they differ.

## Shared tooling

The workflows in `.github/workflows/` call pinned workflows in [`woocommerce/.github`](https://github.com/woocommerce/.github), and most `bin/` scripts are launchers for `@woocommerce/extension-tooling`. Change shared behavior there, not here. This repository owns:

- `config.woo` in `package.json`: capabilities, ZIP settings, version patterns, the Plugin Check lists, the integration legs, private plugins and the release target. `bash bin/woo-config.sh` validates it and prints it with defaults.
- `exclude.lst`: paths left out of the ZIP, one `zip -x` pattern per line. A leading `/` anchors a pattern at the plugin folder.
- `bin/hooks/e2e-prepare.sh`, the only hook here, and `bin/link_plugins.js`, which sets what the browser test site mounts.
- The script names the workflows call: `build`, `build:zip`, `check:js`, `lint:md:docs`, `test:build`, `test:e2e`, `test:e2e:install`, `wp-env:e2e` and `env:test:e2e:seed`, plus Composer's `check:php`, `phpstan`, `test:php:unit`, `test:php:isolated` and `test:php:integration`. Don't rename them.
- When you change the `@woocommerce/extension-tooling` version, update the fallback version and SHA-512 in `bin/extension-tooling.sh` too. `pnpm run test:build` compares them.
