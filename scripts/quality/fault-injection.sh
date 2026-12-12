#!/usr/bin/env bash
# QA GATE 7 — application-side fault injection on a sis_e2e_qa* copy (127.0.0.1:8128). PostgreSQL itself is never
# stopped or touched: it also hosts the live database. Each scenario starts its own php -S with the fault in its env.
#   bash scripts/quality/fault-injection.sh sis_e2e_qa_c <sessions.json>
set -uo pipefail
db=${1:?database}; sessions=${2:?sessions file}
[[ $db == sis_e2e_qa* ]] || { echo "refused: $db is not a sis_e2e_qa* copy" >&2; exit 1; }
root=$(cd "$(dirname "$0")/../.." && pwd)
probe="$(cd "$(dirname "$0")" && (pwd -W 2>/dev/null || pwd))/load/probe-page.mjs"
export MSYS_NO_PATHCONV=1
port=8128

serve() { # $@ = extra env assignments
    (cd "$root/public" && env DB_CONNECTION=pgsql DB_DATABASE="$db" SESSION_DRIVER=file CACHE_STORE=database QUEUE_CONNECTION=sync \
        MAIL_MAILER=log "$@" php -S 127.0.0.1:$port ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php \
        > "$root/storage/logs/qa-fault-$port.log" 2>&1 &)
    sleep 3
}
stop() {
    for pid in $(netstat -ano | awk -v p=":$port" '$2 ~ p"$" && $4 == "LISTENING" {print $5}' | sort -u); do taskkill //F //PID "$pid" > /dev/null 2>&1; done
    sleep 1
}
leaks() { # a page body must not show credentials, SQL or a stack trace
    node -e "fetch('http://127.0.0.1:$port$1',{headers:{Cookie:'$2'},redirect:'manual'}).then(async r=>{const b=await r.text();const l=/DB_PASSWORD|password=|SQLSTATE|Stack trace|vendor[\\\\/]laravel/.test(b);console.log('   body discloses internals:', l?'YES':'no', '('+b.length+' bytes)')})"
}

echo "== 1. baseline (no fault)"
serve; node "$probe" "$sessions" http://127.0.0.1:$port /students; stop

echo "== 2. Redis unreachable as cache store (127.0.0.1:6390 — nothing listens)"
serve CACHE_STORE=redis REDIS_HOST=127.0.0.1 REDIS_PORT=6390
node "$probe" "$sessions" http://127.0.0.1:$port /students; leaks /students ""; stop

echo "== 3. Redis unreachable as session store"
serve SESSION_DRIVER=redis REDIS_HOST=127.0.0.1 REDIS_PORT=6390
node "$probe" "$sessions" http://127.0.0.1:$port /login; leaks /login ""; stop

echo "== 4. Redis unreachable as queue (a page that dispatches nothing still works?)"
serve QUEUE_CONNECTION=redis REDIS_HOST=127.0.0.1 REDIS_PORT=6390
node "$probe" "$sessions" http://127.0.0.1:$port /students; stop

echo "== 5. database unreachable (wrong port)"
serve DB_PORT=5499
node "$probe" "$sessions" http://127.0.0.1:$port /students; leaks /students ""; leaks /login ""; stop

echo "== 6. expired / tampered / foreign session cookie"
serve
node -e "
const tries={'garbage':'sis-session=garbage','tampered':'sis-session=eyJpdiI6IkFBQUEiLCJ2YWx1ZSI6IkJCQkIiLCJtYWMiOiJDQ0NDIn0%3D','empty':'sis-session='};
(async()=>{for(const [k,c] of Object.entries(tries)){const r=await fetch('http://127.0.0.1:$port/students',{headers:{Cookie:c},redirect:'manual'});console.log('  ',k,'→',r.status,r.headers.get('location')??'')}})()"
stop
rm -f "$root/storage/logs/qa-fault-$port.log"
