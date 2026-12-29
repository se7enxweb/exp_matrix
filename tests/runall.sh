#!/usr/bin/env bash
# Every test file of Exponential Matrix in a throwaway site, one run for one database.
#
#   bash extension/exp_matrix/tests/runall.sh <sqlite|mysqli|postgresql> [test ...]
#
# Run it in the root of an Exponential that was unpacked for this and has no site: it writes settings with invented keys, makes a database
# and starts the web server of PHP and the stand-in for S3 on 127.0.0.1. No bucket is reached. An installation with a site is refused.
#
#   EXPMATRIX_PHP            the PHP to use, default php
#   EXPMATRIX_PORT           port of the site, the next one is the stand-in's; default 18791
#   EXPMATRIX_DB             an empty database of a server on this machine, with EXPMATRIX_DB_PORT, EXPMATRIX_DB_USER and EXPMATRIX_DB_PASSWORD
#
# It ends with an error when a test fails, when one does not reach its last line, or when PHP calls something in the extension deprecated.
set -u
kind=${1:-}
[ $# -gt 0 ] && shift
tests=("$@")
[ ${#tests[@]} -gt 0 ] || tests=(locktest pathtest sqltest migratetest accesstest paneltest filetest partstest inactivetest)
php=${EXPMATRIX_PHP:-php}
port=${EXPMATRIX_PORT:-18791}
fakeport=$((port + 1))
here=extension/exp_matrix/tests
[ -f "$here/makesite.php" ] || { echo "FAIL run it in the root of an Exponential with extension/exp_matrix"; exit 2; }
for p in "$port" "$fakeport"; do
    if (exec 3<> "/dev/tcp/127.0.0.1/$p") 2> /dev/null; then echo "FAIL port $p is in use"; exit 2; fi
done

run=$(date +%Y%m%d%H%M%S)-$$
work=$PWD/var/expmatrix-tests/$run
mkdir -p "$work/fake" "$work/tmp" || exit 2
export TMPDIR=$work/tmp
# E_ALL and no limit that belongs to the machine; a part of an upload has 8 MB
set_=(-d error_reporting=-1 -d memory_limit=1G -d upload_max_filesize=64M -d post_max_size=64M -d date.timezone=UTC -d session.save_handler=files -d "session.save_path=$work/tmp")
name=${EXPMATRIX_DB:-matrix_${run//-/_}}
"$php" "${set_[@]}" $here/makesite.php "$kind" "$port" "$fakeport" "$name" "${EXPMATRIX_DB_PORT:-}" || exit 2
if [ ! -e extension/matrixprobe ]; then cp -R $here/matrixprobe extension/matrixprobe || exit 2; fi
"$php" bin/php/ezpgenerateautoloads.php -e > "$work/autoloads.log" 2>&1 || { cat "$work/autoloads.log"; exit 2; }
"$php" bin/php/ezcache.php --clear-all --allow-root-user > "$work/cache.log" 2>&1 || { cat "$work/cache.log"; exit 2; }

# -n leaves out php.ini, and with it JSON where that is a module of its own (packages of PHP 7.4)
json=(); "$php" -n -r 'exit( function_exists( "json_encode" ) ? 0 : 1 );' || json=(-d extension=json)
EXPMATRIX_FAKE_DIR=$work/fake PHP_CLI_SERVER_WORKERS=1 "$php" -n ${json[@]+"${json[@]}"} -S "127.0.0.1:$fakeport" $here/fakes3.php > "$work/fake.log" 2>&1 < /dev/null &
fake=$!
# the web server of PHP does not end its workers with itself, so it gets a process group of its own
PHP_CLI_SERVER_WORKERS=4 setsid "$php" "${set_[@]}" -d display_errors=0 -d log_errors=1 -S "127.0.0.1:$port" -t "$PWD" $here/router.php > "$work/web.log" 2>&1 < /dev/null &
web=$!
stop() { kill -- "-$web" "$fake" 2> /dev/null; wait 2> /dev/null; }
trap stop EXIT
for i in $(seq 100); do
    (exec 3<> "/dev/tcp/127.0.0.1/$port") 2> /dev/null && (exec 3<> "/dev/tcp/127.0.0.1/$fakeport") 2> /dev/null && break
    [ "$i" = 100 ] && { echo "FAIL the web server or the stand-in did not start"; cat "$work/web.log" "$work/fake.log"; exit 2; }
    sleep 0.1
done

failed=0
for test in "${tests[@]}"; do
    timeout 1200 "$php" "${set_[@]}" "$here/$test.php" --throwaway --url="http://127.0.0.1:$port/index.php/matrixsite" --public-url="http://127.0.0.1:$port/index.php/matrixpublic" \
        --fake="$work/fake" --allow-root-user > "$work/$test.log" 2>&1
    code=$?
    last=$(grep -aE '^(PASS all|FAIL [0-9]+ of) ' "$work/$test.log" | tail -1)
    if [ $code = 0 ] && [[ $last == PASS\ all* ]] && ! grep -aqE '^(PHP )?(Deprecated|Warning|Notice|Fatal error):' "$work/$test.log"; then
        echo "PASS $kind $test: $last"
    else
        failed=1
        echo "FAIL $kind $test (exit $code): ${last:-it did not reach its end}"
        grep -aE '^FAIL|^(PHP )?(Deprecated|Warning|Notice|Fatal error):|Uncaught' "$work/$test.log" | cut -c1-600
        [ -n "$last" ] || tail -30 "$work/$test.log"
    fi
    grep -a '^NOT RUN' "$work/$test.log"
done

# what PHP calls deprecated in a web request goes to a log of Exponential
old=$(find var -name 'deprecated.log*' -newer "$work/autoloads.log" -exec grep -ah 'extension/exp_matrix/' {} + | sort -u)
if [ -n "$old" ]; then failed=1; echo "FAIL $kind PHP calls this deprecated:"; echo "$old" | head -20; else echo "PASS $kind nothing in the extension is deprecated in $("$php" -r 'echo PHP_VERSION;')"; fi
broken=$(grep -aE 'PHP (Fatal|Parse)|PHP Deprecated.*extension/exp_matrix/' "$work/web.log" | sort -u)
if [ -n "$broken" ]; then failed=1; echo "FAIL $kind in the web server:"; echo "$broken" | head -20; fi
echo "The logs are in ${work#"$PWD"/}"
exit $failed
