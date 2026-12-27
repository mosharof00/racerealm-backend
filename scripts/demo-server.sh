#!/bin/bash
# Runs the client demo from this Mac: web server, queue, scheduler and ngrok.
# Settings and login accounts are in .env.demo (not in git).
#
#   scripts/demo-server.sh          start everything; Ctrl+C stops it
#   scripts/demo-server.sh --fresh  erase the demo database, seed it, then start
set -euo pipefail
cd "$(dirname "$0")/.."

export PATH="$(brew --prefix php@8.5)/bin:$PATH"
export APP_ENV=demo PHP_CLI_SERVER_WORKERS=6
PORT=8790

[ -f .env.demo ] || { echo "Missing .env.demo"; exit 1; }
if lsof -nP -iTCP:$PORT -sTCP:LISTEN >/dev/null; then
    echo "Port $PORT is in use. The demo may already be running."; exit 1
fi

if [ "${1:-}" = "--fresh" ]; then
    database=$(php artisan tinker --execute='echo config("database.connections.".config("database.default").".database");')
    [ "$database" = "race_realm_demo" ] || { echo "Refusing to erase '$database'."; exit 1; }
    php artisan migrate:fresh --force
    php artisan db:seed --class=ShowcaseDemoSeeder --force
else
    php artisan migrate --force
fi
[ -e public/storage ] || php artisan storage:link

# Job control gives each program its own process group, so stopping also
# reaches the PHP server's worker processes.
set -m
stop() {
    trap - EXIT INT TERM
    for pid in $(jobs -p); do kill -- "-$pid" 2>/dev/null || true; done
}
trap stop EXIT
trap 'exit 0' INT TERM

root=$PWD
(cd public && exec php -d upload_max_filesize=25M -d post_max_size=80M -d display_errors=0 -S 127.0.0.1:$PORT \
    "$root/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php") >storage/logs/demo-web.log 2>&1 &
# These two exit if the database restarts, so start them again when they do.
keep() { while true; do "$@" || true; sleep 3; done; }
keep php artisan queue:work --queue=high,default --tries=3 --sleep=2 >storage/logs/demo-queue.log 2>&1 &
keep php artisan schedule:work >storage/logs/demo-schedule.log 2>&1 &
ngrok http 127.0.0.1:$PORT --log=stdout >storage/logs/demo-ngrok.log 2>&1 &
# Keep the Mac awake while the demo is up.
caffeinate -is &

echo "Demo is running at $(sed -n 's/^APP_URL=//p' .env.demo). Press Ctrl+C to stop."
wait
