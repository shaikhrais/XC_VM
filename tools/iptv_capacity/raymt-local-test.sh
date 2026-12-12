#!/usr/bin/env bash
# Run from the checked-out repository in a dedicated Ubuntu 24.04 WSL2 distro.
# Test data only; never run on a production host.
set -euo pipefail
umask 077
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
[[ $(id -u) != 0 ]] || { echo 'Run as a normal user, not root.' >&2; exit 1; }
[[ -f /etc/os-release ]] || exit 1
. /etc/os-release
[[ $ID == ubuntu && $VERSION_ID == 24.04 ]] || { echo 'Ubuntu 24.04 required.' >&2; exit 1; }
[[ $# -le 1 ]] || { echo "Only one optional argument is supported." >&2; exit 1; }
if [[ ${1:-} == --prepare ]]; then
  sudo apt-get update
  sudo apt-get install -y git python3 php8.3-cli php8.3-sqlite3 php8.3-redis php8.3-mbstring php8.3-xml redis-server redis-tools ffmpeg
elif [[ $# != 0 ]]; then
  echo 'Usage: bash tools/iptv_capacity/raymt-local-test.sh [--prepare]' >&2; exit 1
fi
for c in python3 php redis-server redis-cli git; do command -v "$c" >/dev/null || { echo "Missing $c; run with --prepare." >&2; exit 1; }; done
php -r 'foreach (["redis","pdo_sqlite"] as $ext) {if (!extension_loaded($ext)) {fwrite(STDERR,"Missing $ext\n"); exit(1);}}'
# Explicitly clear inherited database and Redis connection settings.
unset XCVM_TEST_DB_DSN XCVM_TEST_DB_USER XCVM_TEST_DB_PASS IPTV_EXPLICIT_MARIADB_TEST IPTV_ISOLATED_REDIS_MARKER
export XCVM_IPTV_OPERATIONS_ENABLED=0 XCVM_IPTV_BILLING_MARIADB_SANDBOX=0 XCVM_IPTV_ROUTING_SHADOW=0 XCVM_IPTV_RESERVATION_STAGING=0
export IPTV_TEST_REDIS_PORT=16379 IPTV_EXPLICIT_ISOLATED_REDIS_TEST=1
# Refuse to use an existing service on the isolated test port.
python3 - <<'PY'
import socket
with socket.socket() as s:
    try: s.bind(('127.0.0.1', 16379))
    except OSError: raise SystemExit('Test port 16379 is already occupied. Stop here and inspect it.')
PY
out=$(mktemp -d "${HOME}/raymt-xcvm-test.XXXXXXXX")
exec > >(tee "$out/test.log") 2>&1
pid=''
cleanup(){ if [[ -n "$pid" ]]; then kill "$pid" 2>/dev/null || true; wait "$pid" 2>/dev/null || true; fi; }
trap cleanup EXIT
printf 'Commit: '; git rev-parse HEAD
printf 'Reports: %s\n' "$out"
for name in bandwidth_reservation phase2_operations network_analytics operations_insights sandbox_subscription sandbox_business stripe_sandbox_adapter sandbox_recovery security_boundaries; do
  php "tools/iptv_capacity/test_${name}.php"
done
redis-server --bind 127.0.0.1 --port "$IPTV_TEST_REDIS_PORT" --save '' --appendonly no --protected-mode yes --dir "$out" >"$out/redis.log" 2>&1 &
pid=$!
for i in {1..50}; do
  kill -0 "$pid" || exit 1
  if redis-cli -h 127.0.0.1 -p "$IPTV_TEST_REDIS_PORT" ping | grep -qx PONG; then break; fi
  sleep .2
done
redis-cli -h 127.0.0.1 -p "$IPTV_TEST_REDIS_PORT" ping | grep -qx PONG
export IPTV_ISOLATED_REDIS_MARKER=$(python3 -c 'import secrets; print(secrets.token_hex(24))')
redis-cli -h 127.0.0.1 -p "$IPTV_TEST_REDIS_PORT" SET xcvm:ci:owned-redis "$IPTV_ISOLATED_REDIS_MARKER" >/dev/null
python3 -m unittest discover -s tools/iptv_capacity -v
php tools/iptv_capacity/test_redis_adapter.php
php tools/iptv_capacity/test_redis_outage.php
wait "$pid"; pid=''
mkdir -p "$out/previews"
php tools/iptv_capacity/render_admin_dashboard.php tools/iptv_capacity/fixtures/operations_dashboard_demo.json > "$out/previews/index.html"
php tools/iptv_capacity/render_business_previews.php "$out/previews"
echo 'PASS: local regression checks and static previews (not a full panel installation).'
echo "Open the preview files locally: $out/previews"
