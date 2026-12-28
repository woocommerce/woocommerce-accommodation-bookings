FROM node:24.22.3-bookworm-slim@sha256:873f586f3794f52281bd039bf02c048a0be08fde619338f9941bad1eb6b34530 AS node
RUN npm install -g --no-audit --no-fund pnpm@12.22.0
FROM composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e AS composer
FROM wordpress:cli-php8.4@sha256:7da175c88b14338ff0ca9ae97171681b4c6254bec45a0c74fc8e939381835165 AS wpcli

FROM ubuntu:24.04@sha256:541f4bc68ba6724c7bbf055e3f8e9fd1be134f690a5521a22e7904249ed82f09
SHELL ["/bin/bash", "-o", "pipefail", "-c"]
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    ca-certificates curl git gpg jq libatomic1 libdigest-sha-perl mysql-client-core-8.0 \
    mysql-server-core-8.0 subversion unzip wget zip && \
    ppa_fingerprint=B8DC7E53946656EFBCE4C1DD71DAEAAB4AD4CAB6 && \
    curl -fsSL "https://keyserver.ubuntu.com/pks/lookup?op=get&search=0x${ppa_fingerprint}" | gpg --dearmor -o /etc/apt/keyrings/php.gpg && \
    test "$(gpg --show-keys --with-colons /etc/apt/keyrings/php.gpg | awk -F: '$1=="fpr"{print $10; exit}')" = "$ppa_fingerprint" && \
    echo 'deb [signed-by=/etc/apt/keyrings/php.gpg] https://ppa.launchpadcontent.net/ondrej/php/ubuntu noble main' > /etc/apt/sources.list.d/php.list && \
    rm -rf /var/lib/apt/lists/*

COPY --from=node /usr/local/bin/ /usr/local/bin/
COPY --from=node /usr/local/lib/node_modules/ /usr/local/lib/node_modules/
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY --from=wpcli /usr/local/bin/wp /usr/local/bin/wp
RUN useradd --create-home --shell /bin/bash local-ci && install -d -o local-ci -g local-ci /work

ARG PHP_VERSION
RUN apt-get update && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
    php${PHP_VERSION}-{cli,bcmath,curl,gd,intl,mbstring,mysql,soap,xml,zip} && \
    echo 'memory_limit = 512M' > "/etc/php/${PHP_VERSION}/cli/conf.d/99-local-ci.ini" && \
    rm -rf /var/lib/apt/lists/*
# Coupon Campaigns uses PHP 8.3 by default. The other plugins use 8.4.
RUN if [[ "$PHP_VERSION" == 8.[34] ]]; then \
      case "$(uname -m)" in \
        aarch64) sha=2ac5e37b3236b3c07dec5cdf1527acf143aec4674a6089b0bf424d021b35e099 ;; \
        x86_64) sha=93c301fd4120ff076e2cc2a6d6a61cab4a4bdb81899287c0938b452e56d1f454 ;; \
        *) exit 1 ;; \
      esac && \
      curl -fsSL --retry 3 "https://github.com/crate-ci/typos/releases/download/v1.51.1/typos-v1.51.1-$(uname -m)-unknown-linux-musl.tar.gz" -o /tmp/typos.tgz && \
      echo "$sha  /tmp/typos.tgz" | sha256sum -c - && \
      tar -xzf /tmp/typos.tgz -C /usr/local/bin ./typos && rm /tmp/typos.tgz && typos --version; \
    fi
USER local-ci
ENV HOME=/home/local-ci
WORKDIR /work
RUN php -r 'exit(PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION === $argv[1] ? 0 : 1);' "$PHP_VERSION" && \
    node --version && pnpm --version && composer --version && wp --version && mysqld --version
