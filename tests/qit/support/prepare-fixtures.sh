#!/usr/bin/env bash
set -euo pipefail

# Fetch the test gateway on the host so the test site can stay offline.
mkdir -p downloads
curl -fsSL --max-time 60 \
    https://github.com/woocommerce/woocommerce-gateway-dummy/releases/download/2.0.0/woocommerce-gateway-dummy.zip \
    -o downloads/woocommerce-gateway-dummy.zip
printf '%s  %s\n' 781b4d7031fc3f5acaad61ef542895248c8fab0407802d2996278b6a7722a802 downloads/woocommerce-gateway-dummy.zip | shasum -a 256 -c

# Email Log 2.65 shows a blank email body. QIT manifests cannot pin plugin versions.
curl -fsSL --max-time 60 \
    https://downloads.wordpress.org/plugin/email-log.2.64.zip \
    -o downloads/email-log.zip
