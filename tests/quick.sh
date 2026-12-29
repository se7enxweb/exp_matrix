#!/usr/bin/env bash
# What needs only PHP: the syntax of every file and locktest.php. bash tests/quick.sh [php]
# A line PHP calls deprecated is an error, in the syntax check and in the test.
set -u
cd "$(dirname "$0")/.." || exit 2
php=${1:-php}
failed=0
version=$("$php" -r 'echo PHP_VERSION;') || exit 2
while IFS= read -r -d '' file; do
    answer=$("$php" -d error_reporting=-1 -d display_errors=1 -l "$file" 2>&1)
    if [ $? != 0 ] || grep -qE '(Deprecated|Warning):' <<< "$answer"; then failed=1; echo "FAIL syntax: $answer"; fi
done < <(find . -name '*.php' -not -path './vendor/*' -print0)
[ $failed = 0 ] && echo "PASS syntax of every PHP file (PHP $version)"
answer=$("$php" -d error_reporting=-1 -d display_errors=1 tests/locktest.php 2>&1)
code=$?
if [ $code != 0 ] || ! grep -q '^PASS all ' <<< "$answer" || grep -qE '^(PHP )?(Deprecated|Warning|Notice):' <<< "$answer"; then
    failed=1
    echo "FAIL locktest (exit $code)"
    grep -E '^FAIL|(Deprecated|Warning|Notice|Fatal error):|Uncaught' <<< "$answer"
else
    grep '^PASS all ' <<< "$answer" | sed 's/^PASS all/PASS locktest, all/'
fi
exit $failed
