#!/usr/bin/env bash
# Thin launcher of the test suite (tests/run.php) for CI-like runners and deploy gates.
#
# PHP binary, in order of precedence:
#   1. $PHP_BIN
#   2. an executable "php" file in ${XDG_CONFIG_HOME:-$HOME/.config}/bitcoin-donations-php/
#      (optional local override, e.g. a wrapper that runs php elsewhere)
#   3. "php" from PATH
#
# Prints one line "[PASS] run-all" or "[FAIL] run-all" at the end; the exit code is that of the suite.
# Extra arguments are passed to tests/run.php (a file-name filter).

set -u

TESTS_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
LOCAL_PHP="${XDG_CONFIG_HOME:-$HOME/.config}/bitcoin-donations-php/php"

if [ -n "${PHP_BIN:-}" ]; then
    PHP="$PHP_BIN"
elif [ -x "$LOCAL_PHP" ]; then
    PHP="$LOCAL_PHP"
else
    PHP="php"
fi

REQUIRE_GMP="${REQUIRE_GMP:-1}" "$PHP" "$TESTS_DIR/run.php" "$@"
rc=$?

if [ "$rc" -eq 0 ]; then
    echo "[PASS] run-all"
else
    echo "[FAIL] run-all"
fi
exit "$rc"
