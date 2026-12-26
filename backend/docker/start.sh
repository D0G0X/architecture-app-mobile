#!/usr/bin/env bash
set -euo pipefail

worker() {
    exec php artisan queue:work "$@" --queue=default,imports --sleep=1 --tries=2 --timeout=120 --backoff=5 --memory=160
}

case "${1:-web}" in
    worker) shift; worker "$@" ;;
    scheduler) exec php artisan schedule:work ;;
    web) ;;
    *) echo 'Modo de arranque desconocido.' >&2; exit 1 ;;
esac

# Render's free web service has no dedicated worker or persistent local filesystem.
export ARSIDEN_COMBINED="${ARSIDEN_COMBINED:-${RENDER:-false}}"
php artisan migrate --force
php artisan app:create-initial-architect
chown -R www-data:www-data storage bootstrap/cache
if [[ "${ARSIDEN_COMBINED:-false}" != true ]]; then
    exec apache2-foreground
fi

# Single-instance hosts may need to share one container. Restart the group on any failure.
apache2-foreground &
web_pid=$!
runuser -u www-data -- bash docker/start.sh worker &
queue_pid=$!
runuser -u www-data -- bash docker/start.sh scheduler &
schedule_pid=$!
stop_services() {
    kill -TERM "$web_pid" "$queue_pid" "$schedule_pid" 2>/dev/null || true
    wait || true
}
trap stop_services EXIT
trap 'exit 0' TERM INT
wait -n
exit 1
