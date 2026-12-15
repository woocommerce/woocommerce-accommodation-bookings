#!/usr/bin/env bash
# Called by bin/e2e.sh prepare: downloads the latest WooCommerce Bookings and Bookings Availability
# release ZIPs into deploy/e2e-dependencies/, which bin/link_plugins.js mounts for
# tests/e2e/bin/initialize.sh. Use broker ZIPs when CI provides them. Other runs use the
# GitHub CLI login.
set -euo pipefail

cd "$(dirname "$0")/../.."

if [[ -z "${WOO_PRIVATE_PLUGIN_ZIPS_DIR:-}" ]] && ! gh auth status > /dev/null 2>&1; then
	echo "Log in with 'gh auth login' as a user who can read the private plugin repositories." >&2
	exit 1
fi

mkdir -p deploy/e2e-dependencies
for plugin in woocommerce-bookings woocommerce-bookings-availability; do
	if [[ -n "${WOO_PRIVATE_PLUGIN_ZIPS_DIR:-}" ]]; then
		cp -- "$WOO_PRIVATE_PLUGIN_ZIPS_DIR/$plugin.zip" deploy/e2e-dependencies/
	else
		gh release download --repo "woocommerce/$plugin" --pattern "$plugin.zip" --dir deploy/e2e-dependencies --clobber
	fi
	echo "Prepared deploy/e2e-dependencies/$plugin.zip"
done
