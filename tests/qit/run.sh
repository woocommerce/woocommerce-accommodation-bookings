#!/usr/bin/env bash
set -euo pipefail

export PATH="$PWD/shim:$PATH"
npm ci --ignore-scripts --no-audit --no-fund
node node_modules/@playwright/test/cli.js install chromium

if [[ -f ./run-env.sh ]]; then
    source ./run-env.sh
fi

export CI=1
exec node node_modules/@playwright/test/cli.js test --config tests/e2e/playwright.qit.config.cjs "$@"
