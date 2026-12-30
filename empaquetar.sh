#!/usr/bin/env bash
# Arma dist/lynoiz-bots.zip, el archivo que se sube en WordPress.
set -euo pipefail; cd "$(dirname "$0")"; mkdir -p dist; rm -f dist/lynoiz-bots.zip
for f in $(find plugin/lynoiz-bots -name '*.php'); do php -l "$f" >/dev/null; done
(cd plugin && zip -qrX ../dist/lynoiz-bots.zip lynoiz-bots -x '*/.*'); echo "dist/lynoiz-bots.zip $(du -h dist/lynoiz-bots.zip | cut -f1)"
