# Browser regressions

The existing Playwright runner now also checks saved accommodation data and two
independent customer sessions. The new journeys use classic and block checkout;
no customer is given administrator credentials. Their room factory comes from
`tests/integration/fixtures.php`.

Install Node 24, locked pnpm/Composer dependencies, Docker and access to the private
Bookings releases (tested with 3.10.0). Then run, from the checkout root:

```bash
pnpm run test:e2e:setup        # Once: package the plugin, download the Bookings plugins, start, reset and seed the browser test site
pnpm run test:e2e:regression:seed
pnpm run test:e2e:regression
pnpm run test:e2e:regression --grep 'independent customers'
```

After updating extension tooling, stop the browser test site with `pnpm run wp-env:e2e stop`, install the locked dependencies, and rerun `pnpm run test:e2e:setup` to refresh the marker mount.

The wp-env browser site mounts the local fixtures and log marker automatically.

Setup uses the browser test site (`.wp-env.e2e.json`, written by `bin/e2e.sh` from
`.wp-env.test.json`, port `$WP_ENV_TESTS_PORT`, default 8889). `bin/e2e.sh` finds its port, so
worktrees on other ports need no `WP_BASE_URL`. `bash ./bin/e2e.sh start` and `pnpm run env:test:e2e:seed`
bring a stopped site back. With an existing **dedicated test store**, enable
`ACCOM_E2E` in wp-config, activate WooCommerce/Bookings/Accommodation and Storefront,
copy `fixtures/local.php` into `wp-content/mu-plugins/accommodation-e2e.php`, and
run the seed command.
The `warnings` check, which runs last, also needs `WP_DEBUG` and `WP_DEBUG_LOG` set
to `true`, `WP_DEBUG_DISPLAY` set to `false`, and
`node_modules/@woocommerce/extension-tooling/bin/e2e-log-marker.php` copied into that site's
`wp-content/mu-plugins/`.
Whenever `fixtures/local.php` changes, copy it into the test store again before running.
For a native local WordPress server, set
`ACCOM_E2E_WP_PATH=/absolute/path/to/wordpress` and `WP_BASE_URL` before the seed, and
run Playwright directly (`ACCOM_E2E_REGRESSION=1 ./node_modules/.bin/playwright test --config tests/e2e/playwright.config.js`),
since `test:e2e:regression` targets the browser test site.
This switches only the WP-CLI transport; the browser and plugin paths are the same.

Every new test resets records owned by these fixtures: their products, resources,
bookings, tagged orders and pages. The seeded customer has the customer role.
Use a separate database and WordPress directory from the PHPUnit suite. No live
payments, emails, calendars or external HTTP services are used; email bodies are
captured at WordPress's mail boundary and checked against saved booking dates.

The full existing suite is `pnpm run test:e2e`; it also needs its existing email-log
plugin and admin/customer setup described in `bin/initialize.sh`. The focused
regression command keeps the same Playwright config but omits that suite's admin
login/API-key setup. Existing order and confirmation-email journeys remain intact.

Bookings reserves a room when it enters the first customer's cart. The second
session must see it unavailable and keep an empty cart. After the first customer
checks out and cancels through My Account, the second session reloads availability
and completes its own checkout. Assertions check both saved bookings/orders and
permit only one active booking. Boundary fixtures cross December/January and the
Europe/Berlin spring clock change, with distinct nightly rates.

The regression command also runs `admin-save-preservation.spec.js`, which submits the real WordPress product form as a shop manager and checks the person-batch guard: a later foreign person, a non-person record, or a person the manager cannot edit rejects the whole person batch and leaves every person record unchanged, while independently valid product fields still save. Each case owns and cleans its users, products, resources, people and journal.
