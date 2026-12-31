#!/usr/bin/env bash
# php -l on every PHP file in the repository (excluding .git). Exit 1 on any syntax error.
set -uo pipefail
cd "$(dirname "$0")/.."
echo "Linting with PHP $(php -r 'echo PHP_VERSION;')"
fails=0; count=0
while IFS= read -r -d '' f; do
  count=$((count + 1))
  out=$(php -l "$f" 2>&1) || { echo "$out"; fails=$((fails + 1)); }
done < <(find . -name '*.php' -not -path './.git/*' -not -path './config/config.php' -print0)
echo "$count files checked, $fails with errors"
[[ $fails -eq 0 ]]
