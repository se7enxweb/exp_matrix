#!/usr/bin/env bash
# servicetest.php against real S3 compatible services on this machine, one after the other, with keys made for the run.
#   bash tests/services.sh [seaweedfs] [garage] [rustfs] [versitygw] [cloudserver] [minio]
# All but MinIO run in a container; the versions are fixed by digest: another version is another result.
# MinIO is no longer maintained and has no images or programs to download: build its last release with
#   CGO_ENABLED=0 go install github.com/minio/minio@9e49d5e7a648f00e26f2246f4dc28e6b07f8c84a        (RELEASE.2025-10-15T17-29-55Z)
# and name the program in EXPMATRIX_MINIO. EXPMATRIX_PHP chooses the PHP, EXPMATRIX_DOCKER the program for containers (docker),
# EXPMATRIX_DOCKER_OPTIONS more options for its run, EXPMATRIX_SERVICE_PORT the port. EXPMATRIX_ISOLATED=1 (root only): the containers
# have no network at all, and the test goes into the one that is there.
#
# known(): what a service cannot do, as it was found; doc/compatibility.md says what that means. Such a line is KNOWN and no failure.
# When it passes one day, that is a failure: the page has to be corrected.
set -u
cd "$(dirname "$0")/.." || exit 2
minio=${EXPMATRIX_MINIO:-minio}
docker=${EXPMATRIX_DOCKER:-docker}
php=${EXPMATRIX_PHP:-php}
port=${EXPMATRIX_SERVICE_PORT:-18795}
isolated=${EXPMATRIX_ISOLATED:-}
read -r -a options <<< "${EXPMATRIX_DOCKER_OPTIONS:-}"
export EXPMATRIX_SERVICE EXPMATRIX_SERVICE_BUCKET=matrix-test EXPMATRIX_SERVICE_KEY EXPMATRIX_SERVICE_SECRET EXPMATRIX_SERVICE_KNOWN
random() { od -An -N"$1" -tx1 /dev/urandom | tr -d ' \n'; }
services=("$@")
[ ${#services[@]} -gt 0 ] || services=(seaweedfs garage rustfs versitygw cloudserver minio)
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
known() {
    case $1 in
        garage)         # no conditions at all, by design: of two writes at the same moment the later one wins
            echo '~8 processes write one name at the same moment: one of them gets it, and it is its file'
            echo 'exp:matrix:check: the condition of put is honoured'
            echo 'exp:matrix:check: the condition of copy is honoured'
            echo 'exp:matrix:check: the condition of parts is honoured'
            echo 'exp:matrix:check: the condition of delete is honoured' ;;
        cloudserver)    # no conditions; a copy with the condition is refused even when the name is free; no uploads from a form
            echo 'a copy: content, type and a mark of its own'
            echo '... a copy of the copy, from a name with other letters'
            echo '~8 processes write one name at the same moment: one of them gets it, and it is its file'
            echo 'a signed form: the file arrives with the mark'
            echo 'exp:matrix:check: the condition of put is honoured'
            echo 'exp:matrix:check: the condition of parts is honoured'
            echo 'exp:matrix:check: the condition of delete is honoured' ;;
        minio)          # the condition counts for uploads and parts, not for a copy (rename, move) and not for a delete
            echo 'exp:matrix:check: the condition of copy is honoured'
            echo 'exp:matrix:check: the condition of delete is honoured' ;;
    esac
}
# container <port inside> <options ... image command ...>
container() {
    local inside=$1
    shift
    name=expmatrix-$service-$$
    local network=(-p "127.0.0.1:$port:$inside")
    [ -z "$isolated" ] || network=(--network none)
    "$docker" run -d --rm --name "$name" ${options[@]+"${options[@]}"} "${network[@]}" "$@" > /dev/null || { echo "FAIL $service did not start"; name=; failed=1; return 1; }
    [ -z "$isolated" ] || { into=(nsenter -t "$("$docker" inspect -f '{{.State.Pid}}' "$name")" -n); EXPMATRIX_SERVICE=http://127.0.0.1:$inside; }
}
for service in "${services[@]}"; do
    into=()
    EXPMATRIX_SERVICE=http://127.0.0.1:$port
    EXPMATRIX_SERVICE_KEY=GK$(random 16)
    EXPMATRIX_SERVICE_SECRET=$(random 32)
    EXPMATRIX_SERVICE_KNOWN=$(known "$service")
    case $service in
        minio)
            command -v "$minio" > /dev/null || { echo "FAIL minio: no program; see the head of this file"; failed=1; continue; }
            MINIO_ROOT_USER="$EXPMATRIX_SERVICE_KEY" MINIO_ROOT_PASSWORD="$EXPMATRIX_SERVICE_SECRET" "$minio" server --address "127.0.0.1:$port" --console-address "127.0.0.1:$((port + 1))" "$work/minio" > "$work/minio.log" 2>&1 < /dev/null &
            process=$! ;;
        seaweedfs)
            container 8333 -e AWS_ACCESS_KEY_ID="$EXPMATRIX_SERVICE_KEY" -e AWS_SECRET_ACCESS_KEY="$EXPMATRIX_SERVICE_SECRET" \
                docker.io/chrislusf/seaweedfs:4.59@sha256:99e4fa17c0e5e449e75faa67957a6216b4c342f9c5ab868474c25d5f028c3aef server -s3 -dir=/data || continue ;;
        garage)
            printf '%s\n' 'metadata_dir = "/tmp/meta"' 'data_dir = "/tmp/data"' 'db_engine = "sqlite"' 'replication_factor = 1' 'rpc_bind_addr = "[::]:3901"' 'rpc_public_addr = "127.0.0.1:3901"' \
                "rpc_secret = \"$(random 32)\"" '[s3_api]' 's3_region = "us-east-1"' 'api_bind_addr = "[::]:3900"' > "$work/garage.toml"
            container 3900 --tmpfs /tmp -v "$work/garage.toml:/etc/garage.toml:ro,Z" -e GARAGE_DEFAULT_ACCESS_KEY="$EXPMATRIX_SERVICE_KEY" -e GARAGE_DEFAULT_SECRET_KEY="$EXPMATRIX_SERVICE_SECRET" -e GARAGE_DEFAULT_BUCKET=another \
                docker.io/dxflrs/garage:v2.6.0@sha256:4b5a318fc9fe2fbec5d3af590eeafe05d83492e6411266fa0b9e215c20264013 /garage server --single-node --default-bucket || continue ;;
        rustfs)
            container 9000 -e RUSTFS_ACCESS_KEY="$EXPMATRIX_SERVICE_KEY" -e RUSTFS_SECRET_KEY="$EXPMATRIX_SERVICE_SECRET" \
                docker.io/rustfs/rustfs:1.1.0@sha256:2b7ab5b97481d4670de29826b09999ec809ad94e1825cec39642023477742620 || continue ;;
        versitygw)
            container 7070 -v /data/s3 -e ROOT_ACCESS_KEY="$EXPMATRIX_SERVICE_KEY" -e ROOT_SECRET_KEY="$EXPMATRIX_SERVICE_SECRET" -e VGW_BACKEND=posix -e VGW_BACKEND_ARGS=/data/s3 \
                docker.io/versity/versitygw:v1.12.0@sha256:6c597c8e9f7aa4ea25ebc1c414349949d1b385a08eac84705e1ec2a876bb8158 || continue ;;
        cloudserver)
            container 8000 -e SCALITY_ACCESS_KEY_ID="$EXPMATRIX_SERVICE_KEY" -e SCALITY_SECRET_ACCESS_KEY="$EXPMATRIX_SERVICE_SECRET" -e S3BACKEND=mem \
                ghcr.io/scality/cloudserver:9.7.2@sha256:d69d8def6b15e92e5cfc798ad7edea80d3738cd7582f525e8cc6c3057025e722 || continue ;;
        *) echo "FAIL $service is not known here"; exit 2 ;;
    esac
    ready=
    for i in $(seq 60); do
        answer=$(${into[@]+"${into[@]}"} "$php" tests/servicetest.php --bucket 2>&1)
        [ "$answer" = MADE ] && { ready=1; break; }
        sleep 1
    done
    if [ -z "$ready" ]; then echo "FAIL $service made no bucket: $answer"; if [ -n "$name" ]; then "$docker" logs "$name" 2>&1; else cat "$work/minio.log"; fi | tail -20; failed=1; stop; continue; fi
    answer=$(${into[@]+"${into[@]}"} "$php" -d error_reporting=-1 -d display_errors=1 -d memory_limit=512M tests/servicetest.php 2>&1)
    code=$?
    if [ $code = 0 ] && grep -qE '^PASS (all )?[0-9]+ .*\(PHP ' <<< "$answer" && ! grep -qE '^(PHP )?(Deprecated|Warning|Notice):' <<< "$answer"; then
        echo "PASS $service: $(grep -E '^PASS (all )?[0-9]+ .*\(PHP ' <<< "$answer" | cut -c6-)"
        grep '^KNOWN ' <<< "$answer" | cut -c1-300
    else
        failed=1
        echo "FAIL $service (exit $code)"
        grep -vE '^PASS ' <<< "$answer" | cut -c1-600
    fi
    grep '^CONDITIONS ' <<< "$answer"
    stop
done
exit $failed
