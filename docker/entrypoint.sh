#!/bin/sh
set -eu
umask 077

fail() { printf 'Aether startup failed: %s\n' "$1" >&2; exit 1; }

# Prints what a command said only when it fails. Aether's own errors name a file and line, never a value.
prepare() {
    output=$(php artisan "$@" --no-interaction 2>&1) || { printf '%s\n' "$output" >&2; fail "$1"; }
}

[ "$#" -eq 1 ] || fail 'give exactly one role: web, worker or release'
case "$1" in web|worker|release) ;; *) fail 'the role must be web, worker or release' ;; esac
port="${PORT:-10000}"
case "$port" in *[!0-9]*|??????*) fail 'PORT must be a number' ;; esac
[ "$port" -ge 1024 ] && [ "$port" -le 65535 ] || fail 'PORT must be from 1024 to 65535'

cd /var/www/html
prepare deployment:check
prepare package:discover
prepare config:cache
prepare route:cache
prepare view:cache

case "$1" in
    web)
        # Left over when the same container is started again.
        rm -f /var/run/aether/php-fpm.sock
        sed "s/__PORT__/$port/" /etc/nginx/aether.conf > /var/run/aether/nginx.conf
        exec run-role.sh web
        ;;
    worker) exec run-role.sh worker ;;
    # Only when someone starts this role by hand. No other role changes the database structure.
    release) exec php artisan migrate --force --no-interaction ;;
esac
