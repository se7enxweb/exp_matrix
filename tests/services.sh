#!/usr/bin/env bash
# servicetest.php against real S3 compatible services on this machine, with keys made for the run.
#   bash tests/services.sh [seaweedfs] [minio]
# SeaweedFS runs in a container. MinIO is no longer maintained and has no images or programs to download: build its last release with
#   CGO_ENABLED=0 go install github.com/minio/minio@9e49d5e7a648f00e26f2246f4dc28e6b07f8c84a        (RELEASE.2025-10-15T17-29-55Z)
# and name the program in EXPMATRIX_MINIO. EXPMATRIX_PHP chooses the PHP, EXPMATRIX_DOCKER the program for containers (docker),
# EXPMATRIX_SERVICE_PORT the port. The versions are fixed: another version is another result.
set -u
cd "$(dirname "$0")/.." || exit 2
minio=${EXPMATRIX_MINIO:-minio}
seaweedfs=${EXPMATRIX_SEAWEEDFS:-docker.io/chrislusf/seaweedfs:4.59}
docker=${EXPMATRIX_DOCKER:-docker}
php=${EXPMATRIX_PHP:-php}
port=${EXPMATRIX_SERVICE_PORT:-18795}
export EXPMATRIX_SERVICE=http://127.0.0.1:$port EXPMATRIX_SERVICE_BUCKET=matrix-test
EXPMATRIX_SERVICE_KEY=matrix$(od -An -N6 -tx1 /dev/urandom | tr -d ' \n')
EXPMATRIX_SERVICE_SECRET=$(od -An -N20 -tx1 /dev/urandom | tr -d ' \n')
export EXPMATRIX_SERVICE_KEY EXPMATRIX_SERVICE_SECRET
services=("$@")
[ ${#services[@]} -gt 0 ] || services=(seaweedfs minio)
failed=0
name=
process=
work=$(mktemp -d) || exit 2
stop() {
    [ -n "$name" ] && "$docker" stop -t 5 "$name" > /dev/null 2>&1
    [ -n "$process" ] && kill "$process" 2> /dev/null && wait "$process" 2> /dev/null
    name=
    process=
}
trap stop EXIT
for service in "${services[@]}"; do
    case $service in
        minio)
            command -v "$minio" > /dev/null || { echo "FAIL minio: no program; see the head of this file"; failed=1; continue; }
            MINIO_ROOT_USER="$EXPMATRIX_SERVICE_KEY" MINIO_ROOT_PASSWORD="$EXPMATRIX_SERVICE_SECRET" "$minio" server --address "127.0.0.1:$port" --console-address "127.0.0.1:$((port + 1))" "$work/minio" > "$work/minio.log" 2>&1 < /dev/null &
            process=$! ;;
        seaweedfs)
            name=expmatrix-seaweedfs-$$
            "$docker" run -d --rm --name "$name" -p "127.0.0.1:$port:8333" -e AWS_ACCESS_KEY_ID="$EXPMATRIX_SERVICE_KEY" -e AWS_SECRET_ACCESS_KEY="$EXPMATRIX_SERVICE_SECRET" "$seaweedfs" server -s3 -dir=/data > /dev/null || { echo "FAIL seaweedfs did not start"; name=; failed=1; continue; } ;;
        *) echo "FAIL $service is not known here"; exit 2 ;;
    esac
    ready=
    for i in $(seq 60); do
        answer=$(curl -s -o /dev/null -w '%{http_code}' --max-time 5 --aws-sigv4 aws:amz:us-east-1:s3 -u "$EXPMATRIX_SERVICE_KEY:$EXPMATRIX_SERVICE_SECRET" -X PUT "$EXPMATRIX_SERVICE/$EXPMATRIX_SERVICE_BUCKET")
        [ "$answer" = 200 ] && { ready=1; break; }
        sleep 1
    done
    if [ -z "$ready" ]; then echo "FAIL $service made no bucket (HTTP $answer)"; if [ -n "$name" ]; then "$docker" logs "$name" 2>&1; else cat "$work/minio.log"; fi | tail -20; failed=1; stop; continue; fi
    answer=$("$php" -d error_reporting=-1 -d display_errors=1 -d memory_limit=512M tests/servicetest.php 2>&1)
    code=$?
    if [ $code = 0 ] && grep -q '^PASS all ' <<< "$answer" && ! grep -qE '^(PHP )?(Deprecated|Warning|Notice):' <<< "$answer"; then
        echo "PASS $service: $(grep '^PASS all ' <<< "$answer")"
    else
        failed=1
        echo "FAIL $service (exit $code)"
        grep -vE '^PASS ' <<< "$answer" | cut -c1-600
    fi
    grep '^NOT RUN' <<< "$answer"
    stop
done
exit $failed
