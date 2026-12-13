#!/usr/bin/env bash
# QA GATE 7 — spike, then soak, on an isolated QA copy served by the php -S worker pool (never sis / sis.test).
#   bash scripts/quality/load/soak-spike.sh <out-dir> sis_e2e_qa_c [soak VUs=25] [soak windows=6] [window=5m]
# Spike: 5 → 100 VUs in 10s, held 60s, back to 5, 60s of recovery (sis-load.js SCENARIO=spike).
# Soak: N back-to-back windows at a constant load; after each window the php workers' memory and the QA database's
# connections are recorded, so a leak or a slow drift shows as a trend, not a single number.
set -uo pipefail
out=${1:?out dir}; db=${2:?database}; vus=${3:-25}; windows=${4:-6}; window=${5:-5m}
[[ $db == sis_e2e_qa* ]] || { echo "refused: $db is not a sis_e2e_qa* copy" >&2; exit 1; }
here="$(cd "$(dirname "$0")" && pwd)"
root="$(cd "$here/../../.." && pwd)"
script="$(cd "$here" && (pwd -W 2>/dev/null || pwd))/sis-load.js"
ports=8201,8202,8203,8204,8205,8206
mkdir -p "$out"
outw="$(cd "$out" && (pwd -W 2>/dev/null || pwd))"

sample() { # $1 = label: php workers' memory (KB) and the QA database's open connections
    local mem conns
    mem=$(tasklist //FI "IMAGENAME eq php.exe" //FO CSV //NH 2>/dev/null | awk -F'","' '{gsub(/[^0-9]/,"",$5); s+=$5; n++} END {print n" procs, "s" KB"}')
    conns=$(cd "$root" && DB_CONNECTION=pgsql DB_DATABASE="$db" CACHE_STORE=array SESSION_DRIVER=array \
        php artisan tinker --execute="echo DB::selectOne(\"select count(*) c from pg_stat_activity where datname = '$db'\")->c;" 2>/dev/null | tail -1)
    echo "$1 | php: $mem | $db connections: $conns" | tee -a "$out/samples.txt"
}

bash "$here/workers.sh" start "$db" 6
(cd "$root" && DB_CONNECTION=pgsql DB_DATABASE="$db" SESSION_DRIVER=file CACHE_STORE=array QA_SESSIONS=100 \
    QA_SESSIONS_OUT="$outw/sessions.json" php artisan tinker --execute="require 'scripts/quality/load/make-sessions.php';") | tail -1
sessions="$outw/sessions.json"

k6 run -q -e PORTS="$ports" -e SESSIONS_FILE="$sessions" -e VUS=2 -e DURATION=20s --summary-export "$outw/warmup.json" "$script" > /dev/null 2>&1 || true
sample "start"

echo "== spike"
if [[ -z ${SKIP_SPIKE:-} ]]; then # SKIP_SPIKE=1: the soak alone
    k6 run -q -e PORTS="$ports" -e SESSIONS_FILE="$sessions" -e SCENARIO=spike -e VUS=100 -e BASE_VUS=5 -e START_MS="$(date +%s%3N)" \
        --summary-export "$outw/spike.json" "$script" > "$out/spike.txt" 2>&1 || true
    sample "after spike"
fi

echo "== soak: $windows × $window at $vus VUs"
for i in $(seq 1 "$windows"); do
    k6 run -q -e PORTS="$ports" -e SESSIONS_FILE="$sessions" -e VUS="$vus" -e DURATION="$window" \
        --summary-export "$outw/soak-$i.json" "$script" > "$out/soak-$i.txt" 2>&1 || true
    sample "soak window $i"
done

bash "$here/workers.sh" stop
rm -f "$out/sessions.json"
echo "done"
