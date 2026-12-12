#!/usr/bin/env bash
# QA load — start / stop a pool of php -S workers on an isolated QA database (never sis).
#   bash scripts/quality/load/workers.sh start sis_e2e_qa_c 6      # ports 8201..8206
#   bash scripts/quality/load/workers.sh stop
# php -S serves one request at a time per process; several processes on several ports stand in for a PHP-FPM pool.
set -euo pipefail
cmd=${1:?start|stop}
root=$(cd "$(dirname "$0")/../../.." && pwd)
pids="$root/storage/logs/qa-load-workers.pids"

if [[ $cmd == stop ]]; then
    [[ -f $pids ]] && while read -r pid; do kill "$pid" 2>/dev/null || true; done < "$pids"
    rm -f "$pids"
    # php -S on Windows can leave its child behind: stop any php listening on the QA ports.
    for port in $(seq 8201 8216); do
        for pid in $(netstat -ano 2>/dev/null | awk -v p=":$port" '$2 ~ p"$" && $4 == "LISTENING" {print $5}' | sort -u); do
            taskkill //F //PID "$pid" >/dev/null 2>&1 || true
        done
    done
    # The QA sessions (make-sessions.php and k6 sign-ins) live in the shared file store and are signed with the app key:
    # remove every session file whose origin is a QA worker (127.0.0.1). sis.test sessions are never touched.
    sessions="$root/storage/framework/sessions"
    removed=$(cd "$sessions" && grep -l "127.0.0.1" -- * 2>/dev/null | grep -v '^\.gitignore$' || true)
    if [[ -n $removed ]]; then
        (cd "$sessions" && printf '%s\n' "$removed" | xargs rm -f)
    fi
    echo "stopped; $(printf '%s' "$removed" | grep -c . || true) QA session files removed"
    exit 0
fi

db=${2:?database}
count=${3:-4}
[[ $db == sis_e2e_qa* ]] || { echo "refused: $db is not a sis_e2e_qa* database" >&2; exit 1; }
: > "$pids"
cd "$root/public"
for i in $(seq 1 "$count"); do
    port=$((8200 + i))
    DB_CONNECTION=pgsql DB_DATABASE=$db SESSION_DRIVER=file CACHE_STORE=database QUEUE_CONNECTION=sync MAIL_MAILER=log \
    LOG_LEVEL=error INERTIA_SSR_ENABLED=false \
        php -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d memory_limit=512M \
        -S "127.0.0.1:$port" "$root/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php" \
        > "$root/storage/logs/qa-load-$port.log" 2>&1 &
    echo $! >> "$pids"
done
sleep 3
echo "started $count workers on $db (ports 8201..$((8200 + count)))"
