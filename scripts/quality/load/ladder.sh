#!/usr/bin/env bash
# QA load ladder: warm-up, then one constant-VU run per level; one k6 summary JSON per level.
#   bash scripts/quality/load/ladder.sh <out-dir> <sessions-file> "5 10 25 50" [duration] [ports]
# <sessions-file>: scripts/quality/load/make-sessions.php output (one signed-in session per VU).
set -euo pipefail
out=${1:?out dir}; sessions=${2:?sessions file}; levels=${3:-"5 10 25 50"}; duration=${4:-45s}
ports=${5:-8201,8202,8203,8204,8205,8206}
script="$(cd "$(dirname "$0")" && (pwd -W 2>/dev/null || pwd))/sis-load.js"
mkdir -p "$out"
k6 run -q -e PORTS="$ports" -e SESSIONS_FILE="$sessions" -e VUS=2 -e DURATION=20s \
    --summary-export "$out/warmup.json" "$script" > /dev/null 2>&1 || true
for vus in $levels; do
    k6 run -q -e PORTS="$ports" -e SESSIONS_FILE="$sessions" -e VUS="$vus" -e DURATION="$duration" \
        --summary-export "$out/vus-$vus.json" "$script" > "$out/vus-$vus.txt" 2>&1 || true
    echo "done $vus"
done
