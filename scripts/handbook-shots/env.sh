# Gemeinsame Einstellungen, wird von run.sh eingelesen. Alles liegt in HANDBOOK_RUN, nichts im Projekt.
export HANDBOOK_RUN="${HANDBOOK_RUN:-$HOME/.cache/handbook-shots}"
export HANDBOOK_PORT="${HANDBOOK_PORT:-8791}"
export HANDBOOK_URL="http://127.0.0.1:$HANDBOOK_PORT"
mkdir -p "$HANDBOOK_RUN"/{tmp,files,storage/{app/temp,logs,framework/{cache/data,sessions,views}}}
export TMPDIR="$HANDBOOK_RUN/tmp"
export LARAVEL_STORAGE_PATH="$HANDBOOK_RUN/storage"
export APP_CONFIG_CACHE="$HANDBOOK_RUN/config-cache.php" APP_ROUTES_CACHE="$HANDBOOK_RUN/routes-cache.php"
export APP_SERVICES_CACHE="$HANDBOOK_RUN/services-cache.php" APP_PACKAGES_CACHE="$HANDBOOK_RUN/packages-cache.php"
