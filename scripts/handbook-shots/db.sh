#!/usr/bin/env bash
# Eigene Datenbank ohne Netzwerkanschluss, nur für die Demo.  db.sh start|stop
set -euo pipefail
. "$(dirname "$0")/env.sh"
SOCK="$HANDBOOK_RUN/db.sock"; PATH="$PATH:/usr/sbin"
if [ "${1:-start}" = stop ]; then
    if [ -f "$HANDBOOK_RUN/db.pid" ]; then kill "$(cat "$HANDBOOK_RUN/db.pid")"; fi
    exit 0
fi
[ -d "$HANDBOOK_RUN/db/mysql" ] || mariadb-install-db --no-defaults --datadir="$HANDBOOK_RUN/db" --auth-root-authentication-method=normal --skip-test-db >/dev/null
if ! mariadb-admin --no-defaults -S "$SOCK" -u root ping >/dev/null 2>&1; then
    nohup mariadbd --no-defaults --datadir="$HANDBOOK_RUN/db" --socket="$SOCK" --skip-networking --innodb-flush-log-at-trx-commit=0 --skip-innodb-doublewrite --pid-file="$HANDBOOK_RUN/db.pid" --tmpdir="$TMPDIR" >"$HANDBOOK_RUN/db.log" 2>&1 &
    for _ in $(seq 40); do mariadb-admin --no-defaults -S "$SOCK" -u root ping >/dev/null 2>&1 && break; sleep 0.5; done
fi
mariadb --no-defaults -S "$SOCK" -u root -e "drop database if exists handbook; create database handbook character set utf8mb4 collate utf8mb4_unicode_ci; create user if not exists '$(id -un)'@'localhost'; grant all on handbook.* to '$(id -un)'@'localhost'"
