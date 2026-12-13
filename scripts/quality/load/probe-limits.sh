#!/usr/bin/env bash
# QA — one page on a real php -S server (127.0.0.1:8126, a sis_e2e_qa* copy) at each PHP memory limit.
#   bash scripts/quality/load/probe-limits.sh <sis_e2e_qa_db> <sessions.json> <path> 128M 256M …
set -uo pipefail
db=${1:?database}; sessions=${2:?sessions file}; path=${3:?path}; shift 3
[[ $db == sis_e2e_qa* ]] || { echo "refused: $db is not a sis_e2e_qa* copy" >&2; exit 1; }
root=$(cd "$(dirname "$0")/../../.." && pwd)
probe="$(cd "$(dirname "$0")" && (pwd -W 2>/dev/null || pwd))/probe-page.mjs"
export MSYS_NO_PATHCONV=1
for mem in "$@"; do
    log="$root/storage/logs/qa-probe-8126.log"
    (cd "$root/public" && DB_CONNECTION=pgsql DB_DATABASE=$db SESSION_DRIVER=file CACHE_STORE=database QUEUE_CONNECTION=sync MAIL_MAILER=log \
        php -d memory_limit="$mem" -d max_execution_time=30 -d opcache.enable_cli=1 -S 127.0.0.1:8126 \
        ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php > "$log" 2>&1 &)
    sleep 3
    echo "== memory_limit=$mem"
    node "$probe" "$sessions" http://127.0.0.1:8126 /dashboard
    node "$probe" "$sessions" http://127.0.0.1:8126 "$path"
    node "$probe" "$sessions" http://127.0.0.1:8126 "$path"
    grep -o "Allowed memory size of [0-9]* bytes exhausted" "$log" | head -1
    # Every process on the port: php -S on Windows can leave a child listening after its parent is stopped.
    for pid in $(netstat -ano | awk '$2 ~ /:8126$/ && $4 == "LISTENING" {print $5}' | sort -u); do
        taskkill /F /PID "$pid" > /dev/null 2>&1  # MSYS_NO_PATHCONV=1 above: plain /F
    done
    rm -f "$log"
    sleep 1
done
