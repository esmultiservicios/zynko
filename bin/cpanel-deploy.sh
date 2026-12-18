#!/usr/bin/env bash
set -euo pipefail
export PATH=/usr/bin:/bin:/usr/local/cpanel/3rdparty/bin:/usr/local/bin
operation="${1:-}"
if [[ "$operation" == --submit && "$#" == 1 ]]; then
    operation=--deploy
elif [[ -z "$operation" || "$operation" == --deploy || "$operation" == --submit ]]; then
    echo 'Use Deploy HEAD Commit en cPanel.' >&2
    exit 2
fi
if [[ "$operation" == --deploy ]]; then
    request_sha=''
    request_id=''
    confirmed=0
    report_result() {
        local status=$?
        trap - EXIT
        if (( status == 0 && confirmed != 1 )); then
            status=75
            echo 'ZYNKO: sin confirmación del ejecutor. Verifica el recibo antes de reintentar.' >&2
        fi
        local journal="$HOME/credentials/zynko/releases"
        if [[ -d "$journal" && -O "$journal" && ! -L "$journal" && ! -L "$journal/launcher.jsonl" ]]; then
            (umask 077; printf '{"end":%s,"pid":%s,"exit":%s,"seconds":%s,"sha":"%s","id":"%s"}\n' "$(date +%s)" "$$" "$status" "$SECONDS" "$request_sha" "$request_id" >> "$journal/launcher.jsonl") || printf 'ZYNKO: no se pudo registrar el fin del lanzador.\n' >&2
        fi
        printf 'ZYNKO cPanel: resultado=%s duración=%ss SHA=%s id=%s\n' "$status" "$SECONDS" "${request_sha:-unknown}" "${request_id:-unknown}"
        exit "$status"
    }
    trap report_result EXIT
fi
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
source "$root/bin/zynko-php.sh"
php="$(zynko_php_cli "$root")" || { echo 'ERROR No está disponible el PHP de ZYNKO.' >&2; exit 2; }
if [[ "$operation" != --deploy ]]; then
    exec "$php" "$root/bin/cpanel-deploy.php" "$operation" "${@:2}"
fi
# Keep stdout live for cPanel. pipefail preserves PHP's nonzero exit, and
# lastpipe keeps the correlation fields in the launcher for its EXIT handler.
shopt -s lastpipe
"$php" "$root/bin/cpanel-deploy.php" --deploy | while IFS= read -r line; do
    printf '%s\n' "$line"
    if [[ "$line" =~ ^ZYNKO\ SHA=([a-f0-9]{40})\ id=([a-f0-9]{32})\ operación=deploy\ esperando\ al\ ejecutor$ ]]; then
        request_sha="${BASH_REMATCH[1]}"
        request_id="${BASH_REMATCH[2]}"
    elif [[ -n "$request_id" && "$line" == "ZYNKO SHA=$request_sha id=$request_id resultado=0 operación=deploy" ]]; then
        confirmed=1
    fi
done
