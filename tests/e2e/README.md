# E2E tests

The Playwright specs in `specs/` run against the browser test site. [AGENTS.md](../../AGENTS.md#commands) describes the three wp-env sites, the ports and where the private Bookings ZIPs come from. [critical-flows.md](critical-flows.md) maps the critical flows to tests.

## Run

```bash
pnpm run test:e2e:install   # once: the browser
pnpm run test:e2e:setup     # package the plugin, fetch the Bookings ZIPs, start and seed the site
pnpm run test:e2e           # the whole suite
E2E_FILTER=@foundational pnpm run test:e2e
```

`bash ./bin/e2e.sh help` lists every subcommand and `E2E_*` variable. What it leaves out:

- `test:e2e` finds the port of the running site and sets `WP_BASE_URL` itself.
- `warnings.spec.js` runs last. It fails when the debug log holds a PHP error, warning, notice or deprecation from this plugin.
- After a change of the `@woocommerce/extension-tooling` version, run `pnpm run wp-env:e2e stop`, install the dependencies and run `pnpm run test:e2e:setup` again, so the site mounts the new log marker.
- Say which tests you ran. A `@foundational` or filtered run is not the whole suite.

## Another Bookings version

`test:e2e:setup` always downloads the latest releases. To test another one after a first setup, put its ZIP in `deploy/e2e-dependencies/` yourself, then start and reset the site without `setup`:

```bash
gh release download <tag> --repo woocommerce/woocommerce-bookings --pattern woocommerce-bookings.zip --dir deploy/e2e-dependencies --clobber
bash ./bin/e2e.sh start
pnpm run test:e2e:reset
```

Say which version you tested.

## Regression journeys

```bash
pnpm run test:e2e:regression
pnpm run test:e2e:regression --grep 'independent customers'
```

The command runs two specs and skips the suite's global setup, which saves the administrator and customer logins the other specs use.

- `persistence.spec.js`: stays that cross the year end and the Europe/Berlin spring clock change, in classic and block checkout, and two customers in separate sessions who compete for one room. It seeds its fixtures before each test; `pnpm run test:e2e:regression:seed` runs the same seed by hand.
- `admin-save-preservation.spec.js`: submits the real product form as a shop manager and checks that one invalid person record rejects the whole person batch, and that a valid form saves the guest type and the resource costs.

The fixtures reset only the records they own. They block external HTTP requests and capture email at `pre_wp_mail`, so no live service is used.

## A site outside wp-env

The fixtures stop without the `ACCOM_E2E` constant. Use a dedicated test store with its own database, never one with real data.

1. In the site's `wp-config.php`, set `ACCOM_E2E` to `true`. For the `warnings` check, also set `WP_DEBUG` and `WP_DEBUG_LOG` to `true` and `WP_DEBUG_DISPLAY` to `false`.
2. Activate WooCommerce, Bookings, this plugin and Storefront. The plugin must be this checkout, placed or linked in `wp-content/plugins/` under the checkout's folder name: the tests load the fixtures from there.
3. Copy `fixtures/local.php` to `wp-content/mu-plugins/accommodation-e2e.php`, again whenever it changes, and `node_modules/@woocommerce/extension-tooling/bin/e2e-log-marker.php` to the same folder.
4. Set `ACCOM_E2E_WP_PATH=/absolute/path/to/wordpress` and `WP_BASE_URL`. The URL must use `localhost` or `127.0.0.1` as its host: `persistence.spec.js` aborts every request to another host. Then run Playwright directly, because `test:e2e:regression` targets the browser test site:

```bash
ACCOM_E2E_REGRESSION=1 ./node_modules/.bin/playwright test --config tests/e2e/playwright.config.js
```

## Worktrees

Export the ports as [AGENTS.md](../../AGENTS.md#commands) says. Before you remove a worktree, destroy its three sites with the same ports exported. Use semicolons so that each command runs: the last one exits 1 when the browser test site was never set up.

```bash
pnpm run env:dev:destroy --force; pnpm run env:test:destroy --force; pnpm run wp-env:e2e destroy --force
```
