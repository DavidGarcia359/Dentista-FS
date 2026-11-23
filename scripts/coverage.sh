#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP_BIN="${PHP_BIN:-/opt/lampp/bin/php}"
PHPUNIT_BIN="${PHPUNIT_BIN:-$ROOT/vendor/bin/phpunit}"
PCOV_INI="${PCOV_INI:-$ROOT/tools/php/pcov.ini}"
PCOV_SO="${PCOV_SO:-$ROOT/tools/php/pcov.so}"

if [[ ! -x "$PHP_BIN" ]]; then
  echo "No se encontró PHP en $PHP_BIN" >&2
  exit 1
fi

if [[ ! -f "$PHPUNIT_BIN" ]]; then
  echo "No se encontró PHPUnit en $PHPUNIT_BIN. Ejecuta: $PHP_BIN /tmp/composer.phar install" >&2
  exit 1
fi

if [[ ! -f "$PCOV_SO" ]]; then
  echo "No se encontró PCOV en $PCOV_SO" >&2
  exit 1
fi

mkdir -p "$ROOT/coverage"

exec "$PHP_BIN" \
  -c "$PCOV_INI" \
  -d "extension=$PCOV_SO" \
  -d pcov.enabled=1 \
  -d "pcov.directory=$ROOT/src" \
  "$PHPUNIT_BIN" \
  --coverage-text="$ROOT/coverage/coverage.txt" \
  --coverage-html "$ROOT/coverage/html" \
  --coverage-clover "$ROOT/coverage/clover.xml" \
  "$@"
