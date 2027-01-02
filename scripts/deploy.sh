#!/usr/bin/env bash
#
# Wolffiles CMS – Deploy-Skript
#
#   scripts/deploy.sh v1.1.0        # einen Release-Tag deployen
#   scripts/deploy.sh origin/main   # aktuellen main-Stand deployen
#
# Wird automatisch von GitHub Actions bei einem Release per SSH aufgerufen
# (siehe .github/workflows/deploy-on-release.yml). In authorized_keys ist der
# Schlüssel auf dieses Skript beschränkt; der Tag kommt dann über
# $SSH_ORIGINAL_COMMAND.
#
# Läuft als App-User (NICHT als root). Bei einem Fehler wird automatisch auf
# den vorherigen Stand zurückgerollt.

set -Eeuo pipefail   # -E: ERR-Trap (Rollback) greift auch in Funktionen

APP_DIR="${APP_DIR:-/var/www/vhosts/wolffiles.eu/httpdocs/wolffiles-app}"
PHP_BIN="${PHP_BIN:-/opt/plesk/php/8.3/bin/php}"
HEALTH_URL="${HEALTH_URL:-https://wolffiles.eu/up}"
SITE_URL="${SITE_URL:-${HEALTH_URL%/up}}"
LOG_FILE="$APP_DIR/storage/logs/deploy.log"

# --- Sich selbst nach /tmp kopieren: git reset überschreibt dieses Skript ---
if [ -z "${WF_DEPLOY_COPY:-}" ]; then
    tmp="$(mktemp /tmp/wolffiles-deploy.XXXXXX.sh)"
    cp "$0" "$tmp"
    chmod +x "$tmp"
    WF_DEPLOY_COPY=1 exec "$tmp" "$@"
fi
trap 'rm -f "$0"' EXIT

# --- Ziel bestimmen und prüfen ---------------------------------------------
REF="${1:-${SSH_ORIGINAL_COMMAND:-}}"
REF="${REF#deploy }"          # erlaubt auch: ssh host "deploy v1.2.3"
if [[ ! "$REF" =~ ^(v[0-9]+\.[0-9]+\.[0-9]+|origin/main)$ ]]; then
    echo "Usage: deploy.sh <vX.Y.Z|origin/main>   (bekommen: '$REF')" >&2
    exit 2
fi

if [ "$(id -u)" = "0" ]; then
    echo "Bitte nicht als root ausführen, sondern als App-User: sudo -u <user> $0 $REF" >&2
    exit 2
fi

cd "$APP_DIR"
mkdir -p "$(dirname "$LOG_FILE")"
exec > >(tee -a "$LOG_FILE") 2>&1

# Nur ein Deploy gleichzeitig
exec 9>/tmp/wolffiles-deploy.lock
flock -n 9 || { echo "Es läuft bereits ein Deploy."; exit 1; }

# Nicht-interaktive SSH-Sitzung: übliche Plesk-/nvm-Pfade ergänzen
for d in /opt/plesk/node/*/bin /usr/local/bin "$HOME/.local/bin"; do
    [ -d "$d" ] && PATH="$d:$PATH"
done
# shellcheck disable=SC1091
[ -s "$HOME/.nvm/nvm.sh" ] && . "$HOME/.nvm/nvm.sh" >/dev/null 2>&1 || true
export PATH

# Composer als .phar finden und mit $PHP_BIN starten. Achtung: `command -v composer`
# liefert auf Plesk ein Shell-Wrapper-Skript; "php <wrapper>" gibt das Skript nur
# aus statt Composer zu starten (so lief bis 1.1.8 nie ein composer install).
COMPOSER_BIN=""
for c in "$APP_DIR/composer.phar" /usr/local/psa/var/modules/composer/composer.phar "$(command -v composer || true)"; do
    [ -n "$c" ] && [ -f "$c" ] || continue
    if "$PHP_BIN" "$c" --version 2>/dev/null | grep -q '^Composer'; then COMPOSER_BIN="$c"; break; fi
done
[ -z "$COMPOSER_BIN" ] && { echo "composer (phar) nicht gefunden"; exit 1; }
echo "Composer: $COMPOSER_BIN"

artisan() { "$PHP_BIN" artisan "$@"; }
composer_install() { "$PHP_BIN" "$COMPOSER_BIN" install --no-dev --no-interaction --prefer-dist --optimize-autoloader; }
build_assets() {   # $1 = "ci" -> vorher npm ci
    if command -v npm >/dev/null 2>&1; then
        if [ "${1:-}" = "ci" ] || [ ! -d node_modules ]; then
            npm ci --no-audit --no-fund --loglevel=error
        fi
        # Ohne Zwischenspeicher in /tmp: liegt dort eine Datei eines anderen Benutzers, bricht der Build ab
        JITI_CACHE=false npm run build
    else
        echo "WARNUNG: npm nicht gefunden – Frontend-Assets nicht neu gebaut"
    fi
}

echo
echo "=== Deploy $REF – $(date -Iseconds) – $(whoami) ==="
PREV="$(git rev-parse HEAD)"
echo "Vorher: $(git describe --tags --always "$PREV")"

git fetch --tags --force --prune origin
TARGET="$(git rev-parse "$REF^{commit}")"
echo "Ziel:   $(git describe --tags --always "$TARGET") ($TARGET)"

if [ "$PREV" = "$TARGET" ]; then
    if "$PHP_BIN" "$COMPOSER_BIN" install --dry-run --no-dev --no-interaction 2>&1 | grep -q 'Nothing to install, update or remove'; then
        echo "Bereits auf diesem Stand – nichts zu tun."
        exit 0
    fi
    echo "Code ist aktuell, aber vendor/ passt nicht zu composer.lock – Deploy läuft trotzdem."
fi

# Wichtige Seiten noch während der Wartung einmal aufrufen (am Wartungsmodus vorbei), damit nicht der erste Besucher
# auf kalte Caches wartet. Nur Zugabe: Fehler und Zeitüberschreitungen halten den Deploy nicht auf.
warm_pages() {
    local jar page pids=()
    jar="$(mktemp /tmp/wolffiles-warm.XXXXXX)" || return 0
    if curl -fsS -o /dev/null --max-time 10 -c "$jar" "$SITE_URL/$WARM_SECRET"; then
        for page in / /files /forum /statistics /tracker; do
            curl -sS -o /dev/null --max-time 20 -b "$jar" -w "    $page: %{http_code}, %{time_total} s\n" "$SITE_URL$page" &
            pids+=("$!")
        done
        wait "${pids[@]}"   # nie ohne Nummern: sonst wartet es auch auf das tee der Logdatei
    fi
    rm -f "$jar"
}

rollback() {
    echo "!!! Fehler – Rollback auf $PREV"
    git reset --hard "$PREV"
    composer_install || true
    build_assets ci || true
    artisan optimize:clear || true
    artisan optimize || true
    artisan queue:restart || true
    artisan up || true
    echo "!!! Rollback abgeschlossen. Deploy von $REF FEHLGESCHLAGEN."
    exit 1
}
trap rollback ERR

# Nur ausführen, was sich geändert hat -> kürzere Wartungszeit (503)
CHANGED="$(git diff --name-only "$PREV" "$TARGET")"
# here-string statt Pipe: mit pipefail könnte printf durch SIGPIPE (grep -q) "falsch" melden
changed() { grep -qE "$1" <<<"$CHANGED"; }

# Eigene Update-Seite statt „503 Service Unavailable“; fehlt sie, gilt die normale Wartungsseite
WARM_SECRET="$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')"
artisan down --retry=15 --render="errors::503" --secret="$WARM_SECRET" >/dev/null || artisan down --retry=15 --refresh=15 || true

git reset --hard "$TARGET"

# Immer ausführen: bei unverändertem Lock dauert das nur Sekunden und stellt sicher,
# dass vendor/ wirklich zum composer.lock passt.
echo "--- composer install"
composer_install
"$PHP_BIN" "$COMPOSER_BIN" install --dry-run --no-dev --no-interaction 2>&1 | grep -q 'Nothing to install, update or remove' \
    || { echo "FEHLER: vendor/ passt nicht zu composer.lock"; exit 1; }

if changed '^package(-lock)?\.json$'; then
    build_assets ci
elif changed '^(resources/|vite\.(admin\.)?config|tailwind\.config|postcss\.config|composer\.lock|app/Filament/|app/Providers/Filament/)' \
    || [ ! -f public/build/manifest.json ] || [ ! -f public/build-admin/manifest.json ]; then
    build_assets
else
    echo "--- Assets: keine Änderungen, übersprungen"
fi

echo "--- Migrationen"
artisan migrate --force

echo "--- Caches"
artisan optimize:clear
# Blade-Dateien einzeln übersetzen: „optimize“ meldet auch dann Erfolg, wenn genau das scheitert, und dann wartet
# der erste Besucher jeder Seite darauf. Ohne fertige Ansichten läuft die Website trotzdem, darum kein Abbruch.
artisan optimize --except=views
artisan view:cache || echo "WARNUNG: Blade-Dateien nicht vorab übersetzt – erste Aufrufe werden langsam"
artisan queue:restart

# Tracker-Listener (systemd) neu starten. Erlaubt über /etc/sudoers.d/wolffiles-deploy:
#   <app-user> ALL=(root) NOPASSWD: /usr/bin/systemctl restart wolffiles-tracker-listener.service
# Ohne diese Regel wird nur ein Hinweis ausgegeben, der Deploy läuft weiter.
if sudo -n /usr/bin/systemctl restart wolffiles-tracker-listener.service 2>/dev/null; then
    echo "--- tracker-listener neu gestartet"
else
    echo "HINWEIS: tracker-listener nicht neu gestartet (sudo-Regel fehlt, siehe DEPLOY.md)"
fi

echo "--- Seiten vorwärmen"
warm_pages || true

artisan up

echo "--- Health-Check $HEALTH_URL"
ok=0
for _ in 1 2 3 4 5 6; do
    if curl -fsS -o /dev/null --max-time 15 "$HEALTH_URL"; then ok=1; break; fi
    sleep 5
done
[ "$ok" = 1 ] || false   # löst Rollback aus

trap - ERR

# /sitemap.xml baut nichts selbst. Erst jetzt, damit die Wartung nicht länger dauert; sonst holt es der stündliche Lauf nach
artisan sitemap:build || echo "WARNUNG: Sitemap nicht gebaut – folgt mit dem stündlichen Lauf"

echo "=== Deploy $REF erfolgreich – jetzt: $(git describe --tags --always HEAD) ==="
