#!/bin/bash
# Runs the two processes of a role in one container. When either of them stops, the container stops,
# so that the host restarts it instead of leaving it half working.
set -u
role="${1:-}"
first_pid=''
second_pid=''
asked_to_stop=false

send() {
    # The process may already be gone, or not started yet.
    [ -z "$2" ] || kill "-$1" "$2" 2>/dev/null || true
}

is_running() { [ -n "$1" ] && kill -0 "$1" 2>/dev/null; }

# Asks again until the process is gone: one that has only just started can miss the first signal.
stop() {
    while is_running "$2"; do
        send "$1" "$2"
        sleep 0.5
    done
}

ask_to_stop() {
    case "$role" in
        # nginx first: it finishes its requests, and needs PHP for that.
        web) send QUIT "$first_pid" ;;
        worker) send TERM "$first_pid"; send TERM "$second_pid" ;;
    esac
}

trap 'asked_to_stop=true; ask_to_stop' TERM INT

case "$role" in
    web)
        first_name='nginx'
        second_name='PHP'
        php-fpm --nodaemonize --fpm-config /usr/local/etc/aether-php-fpm.conf &
        second_pid=$!
        # nginx would answer with errors until PHP listens.
        for _ in $(seq 100); do
            if [ -S /var/run/aether/php-fpm.sock ] || [ "$asked_to_stop" = true ] || ! is_running "$second_pid"; then break; fi
            sleep 0.1
        done
        if [ "$asked_to_stop" = false ] && is_running "$second_pid"; then
            nginx -e stderr -c /var/run/aether/nginx.conf &
            first_pid=$!
        fi
        ;;
    worker)
        first_name='The queue worker'
        second_name='The scheduler'
        php artisan queue:work database --queue=default --sleep=3 --tries=3 --timeout=60 --backoff=30 --no-interaction &
        first_pid=$!
        php artisan schedule:work --whisper --no-interaction &
        second_pid=$!
        ;;
    *)
        echo 'Unknown role.' >&2
        exit 1
        ;;
esac

# Goes on when one of them stops, or when the host asks the container to stop.
while [ "$asked_to_stop" = false ] && is_running "$first_pid" && is_running "$second_pid"; do
    wait -n
done

if [ "$asked_to_stop" = false ]; then
    [ -z "$first_pid" ] || is_running "$first_pid" || echo "$first_name stopped. Stopping the container." >&2
    is_running "$second_pid" || echo "$second_name stopped. Stopping the container." >&2
fi

# Hosts allow 120 seconds, then cut everything off.
(sleep 110; send KILL "$first_pid"; send KILL "$second_pid") >/dev/null 2>&1 &
ask_to_stop
stop_signal=TERM
[ "$role" = web ] && stop_signal=QUIT
stop "$stop_signal" "$first_pid"
stop "$stop_signal" "$second_pid"

[ "$asked_to_stop" = true ]
