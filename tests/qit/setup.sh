#!/usr/bin/env bash
set -euo pipefail

source ./provision.sh

if ! wp plugin is-active woocommerce-gateway-dummy; then
    wp plugin install "$package_dir/downloads/woocommerce-gateway-dummy.zip" --activate
fi
wp plugin install "$package_dir/downloads/email-log.zip" --activate

mkdir -p wp-content/e2e-fixtures/e2e wp-content/e2e-fixtures/integration
cp -R "$package_dir/tests/e2e/fixtures" wp-content/e2e-fixtures/e2e/
cp "$package_dir/tests/integration/fixtures.php" wp-content/e2e-fixtures/integration/
cp "$package_dir/tests/e2e/fixtures/local.php" wp-content/mu-plugins/accommodation-e2e.php
cp "$package_dir/tooling/e2e-log-marker.php" wp-content/mu-plugins/e2e-log-marker.php
bash "$package_dir/tests/e2e/bin/initialize.sh" --installed-dependencies
