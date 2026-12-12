#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MARK_BEGIN="# BEGIN ZYNKO SERVICE MONITOR"
MARK_END="# END ZYNKO SERVICE MONITOR"
LOG_DIR="$ROOT/storage/logs"
LOCK_FILE="$ROOT/storage/service-monitor.lock"

source "$ROOT/bin/zynko-php.sh"
PHP_BIN="$(zynko_php_cli "$ROOT")" || { echo 'ERROR PHP CLI no disponible para el monitor.' >&2; exit 2; }
FLOCK="$(command -v flock)" || { echo 'ERROR flock no disponible para el monitor.' >&2; exit 2; }
RUNNER="'$FLOCK' -n -o '$LOCK_FILE' '$PHP_BIN' '$ROOT/bin/service-monitor.php' >> '$LOG_DIR/service-monitor.log' 2>&1"
case "${1:---apply}" in
    --check) printf '* * * * * %s\n' "$RUNNER"; exit 0;;
    --apply) ;;
    *) echo 'Uso: install-service-monitor-cron.sh [--check|--apply]' >&2; exit 2;;
esac
command -v crontab >/dev/null || { echo 'ERROR crontab no disponible.' >&2; exit 2; }

if ! CURRENT="$(LC_ALL=C crontab -l 2>&1)"; then
    if [[ "$CURRENT" != 'no crontab for '* ]]; then
        echo 'ERROR No se pudo respaldar el crontab actual. No se aplicaron cambios.' >&2
        exit 2
    fi
    CURRENT=''
fi
CLEAN="$(printf '%s\n' "$CURRENT" | awk -v b="$MARK_BEGIN" -v e="$MARK_END" '
$0==b {if (skip || seen++) bad=1; skip=1; next}
$0==e {if (!skip) bad=1; skip=0; next}
!skip {print}
END {if (skip || bad) exit 1}
')"
if printf '%s\n' "$CLEAN" | grep -Eq '^[[:space:]]*[^#[:space:]].*bin/service-monitor\.php'; then
    echo 'ERROR Existe una tarea no administrada del monitor. Reemplázala o retírala en Cron Jobs antes de instalar el bloque.' >&2
    exit 2
fi
mkdir -p "$LOG_DIR"

{
    printf '%s\n' "$CLEAN"
    printf '%s\n' "$MARK_BEGIN"
    # Cada minuto: detecta cambios, envía correo y autorrecupera WebSocket si cae.
    printf '* * * * * %s\n' "$RUNNER"
    printf '%s\n' "$MARK_END"
} | sed '/^[[:space:]]*$/N;/^\n$/D' | crontab -

echo "OK Monitor automático ZYNKO instalado cada minuto."
