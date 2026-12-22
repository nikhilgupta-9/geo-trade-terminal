#!/bin/sh
# Runs every PHP test file. Exit code is non-zero if any test fails.
set -e
cd "$(dirname "$0")/.."
for t in tests/*_test.php; do
  echo "== $t"
  php "$t"
done
