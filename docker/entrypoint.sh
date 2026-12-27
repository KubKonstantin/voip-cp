#!/bin/sh
# Entrypoint for voip-opensips-cp: php-fpm + nginx, single container.
# Both processes are supervised by this shell: if either dies, the container
# exits non-zero so docker restart:always recreates it (no half-broken state
# where nginx serves 502 because fpm died silently).
set -e

# Validate database settings only when the container starts. Never print values.
: "${MYSQL_HOST:?Set MYSQL_HOST at deployment}"
: "${MYSQL_USER:?Set MYSQL_USER at deployment}"
: "${MYSQL_PASSWORD:?Set MYSQL_PASSWORD at deployment}"
: "${MYSQL_DATABASE:?Set MYSQL_DATABASE at deployment}"

# Kaniko or runtime mounts may leave the system CA bundle missing.
CA_BUNDLE=/etc/ssl/certs/ca-certificates.crt
if [ ! -s "$CA_BUNDLE" ] || ! runuser -u www-data -- test -r "$CA_BUNDLE"; then
    echo "CA bundle missing or unreadable; rebuilding..." >&2
    mkdir -p /etc/ssl/certs
    chmod 0755 /etc/ssl/certs
    update-ca-certificates --fresh
    test -s "$CA_BUNDLE"
    chmod 0644 "$CA_BUNDLE"
fi
if [ ! -s "$CA_BUNDLE" ] || ! runuser -u www-data -- test -r "$CA_BUNDLE"; then
    echo "FATAL: system CA bundle unavailable to PHP-FPM" >&2
    exit 1
fi

mkdir -p /run/php

/usr/sbin/php-fpm8.4 --nodaemonize &
FPM_PID=$!

# wait for the fpm socket so nginx never serves 502 on boot
i=0
while [ ! -S /run/php/ocp-fpm.sock ] && [ "$i" -lt 30 ]; do
    sleep 0.5
    i=$((i + 1))
done
if ! kill -0 "$FPM_PID" 2>/dev/null || [ ! -S /run/php/ocp-fpm.sock ]; then
    echo "FATAL: php-fpm failed to start" >&2
    exit 1
fi

/usr/sbin/nginx -g 'daemon off;' &
NGINX_PID=$!

# supervise: exit (and let the container restart) if either process dies
while kill -0 "$FPM_PID" 2>/dev/null && kill -0 "$NGINX_PID" 2>/dev/null; do
    sleep 1
done

echo "FATAL: fpm or nginx exited unexpectedly — stopping container" >&2
kill "$FPM_PID" "$NGINX_PID" 2>/dev/null || true
exit 1
