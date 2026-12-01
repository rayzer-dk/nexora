#!/usr/bin/env bash
# CI-only profiling of a disposable local MySQL service. Never enable on a live shop.
set -euo pipefail
umask 077
[[ "${CI:-}" == 1 && "${NEXORA_DISPOSABLE_SCALE_DB:-}" == 1 ]] || { echo "Disposable CI database required" >&2; exit 2; }
[[ "${E2E_BASE_URL:-}" == http://127.0.0.1:8000 ]] || { echo "Loopback shop required" >&2; exit 2; }
[[ "${DATABASE_URL:-}" == mysql://nexora:nexora@127.0.0.1:3306/nexora_e2e?charset=utf8mb4 ]] || { echo "Unexpected database" >&2; exit 2; }
container=$(docker ps --filter ancestor=mysql:8.4 --format '{{.Names}}' | head -n 1)
[[ -n "$container" ]] || exit 2
mysql_ci() { docker exec "$container" mysql -uroot -proot -Nse "$1"; }
read -r old_on old_time old_noidx old_output old_file < <(mysql_ci 'SELECT @@GLOBAL.slow_query_log,@@GLOBAL.long_query_time,@@GLOBAL.log_queries_not_using_indexes,@@GLOBAL.log_output,@@GLOBAL.slow_query_log_file')
[[ "$old_on" =~ ^[01]$ && "$old_noidx" =~ ^[01]$ && "$old_time" =~ ^[0-9]+([.][0-9]+)?$ && "$old_output" =~ ^(FILE|TABLE|NONE|FILE,TABLE|TABLE,FILE)$ && "$old_file" =~ ^[a-zA-Z0-9_./-]+$ ]] || exit 2
raw=$(mktemp)
slow_file=/var/lib/mysql/nexora-ci-slow.log
restore() {
  mysql_ci "SET GLOBAL slow_query_log=OFF; SET GLOBAL long_query_time=$old_time; SET GLOBAL log_queries_not_using_indexes=$old_noidx; SET GLOBAL log_output='$old_output'; SET GLOBAL slow_query_log_file='$old_file'; SET GLOBAL slow_query_log=$old_on"
}
cleanup() {
  restore || echo 'ERROR: failed to restore disposable database settings' >&2
  rm -f "$raw"
  docker exec "$container" rm -f "$slow_file" || true
}
trap cleanup EXIT
mysql_ci "SET GLOBAL slow_query_log=OFF; SET GLOBAL log_output='FILE'; SET GLOBAL slow_query_log_file='$slow_file'; SET GLOBAL long_query_time=0.1; SET GLOBAL log_queries_not_using_indexes=ON; SET GLOBAL slow_query_log=ON"
product_path=$(python3 -c 'import json; print(json.load(open("var/catalog-plans.json"))["product_path"])')
status=0
timeout 150s docker run --rm --network host --user "$(id -u):$(id -g)" \
  -v "$PWD/qa/load:/scripts:ro" -v "$PWD/var:/report:rw" \
  -e BASE_URL="$E2E_BASE_URL" -e SEARCH_TERM=scaleitem -e FORUM_ENABLED=1 \
  -e PRODUCT_PATH="$product_path" -e VUS=10 -e DURATION=30s \
  grafana/k6:1.0.0 run --summary-export=/report/k6-summary.json /scripts/k6-storefront.js || status=$?
printf '%s\n' "$status" > var/k6-exit-code.txt
mysql_ci 'SET GLOBAL slow_query_log=OFF'
docker exec "$container" cat "$slow_file" > "$raw"
# Only normalized fingerprint profile is retained; raw queries are deleted.
if [[ -s "$raw" ]]; then
  pt-query-digest --limit 20 --report-format profile "$raw" > var/slow-query-profile.txt
else
  printf '%s\n' 'No slow/no-index queries captured in this bounded sample.' > var/slow-query-profile.txt
fi
# Fingerprints only; make the measured workload visible in job logs without exposing raw SQL.
cat var/slow-query-profile.txt
restore
exit "$status"
