#!/usr/bin/env bash
# Jalankan semua proses Quicklip untuk development: API, queue, scheduler, worker AI, dan web.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")" && pwd)"
pids=()
cleanup() { kill "${pids[@]}" 2>/dev/null || true; }
trap cleanup EXIT INT TERM

run() { local name=$1; shift; ( "$@" 2>&1 | sed -u "s/^/[$name] /" ) & pids+=($!); }

cd "$ROOT/api"
PHP_CLI_SERVER_WORKERS=4 run api php artisan serve --port=8000
run queue php artisan queue:work --sleep=1 --tries=1
run sched php artisan schedule:work
cd "$ROOT/worker"
run worker .venv/bin/python -m quicklip.main
cd "$ROOT/web"
run web npx nuxi dev --port 3000

wait
