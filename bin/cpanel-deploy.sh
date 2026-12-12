#!/usr/bin/env bash
set -euo pipefail
export PATH=/usr/bin:/bin:/usr/local/cpanel/3rdparty/bin:/usr/local/bin
operation="${1:---deploy}"
if [[ "$operation" == --submit ]]; then operation=--deploy; fi
if [[ "$operation" == --deploy ]]; then
    report_result() {
        local status=$?
        trap - EXIT
        local journal="$HOME/credentials/zynko/releases"
        if [[ -d "$journal" && -O "$journal" && ! -L "$journal" && ! -L "$journal/launcher.jsonl" ]]; then
            (umask 077; printf '{"end":%s,"pid":%s,"exit":%s,"seconds":%s}\n' "$(date +%s)" "$$" "$status" "$SECONDS" >> "$journal/launcher.jsonl") || printf 'ZYNKO: no se pudo registrar el fin del lanzador.\n' >&2
        fi
        if (( status == 0 )); then
            printf 'ZYNKO cPanel: resultado=%s duración=%ss\n' "$status" "$SECONDS"
        else
            printf 'ZYNKO cPanel: resultado=%s duración=%ss\n' "$status" "$SECONDS" >&2
        fi
        exit "$status"
    }
    trap report_result EXIT
fi
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
source "$root/bin/zynko-php.sh"
php="$(zynko_php_cli "$root")" || { echo 'ERROR No está disponible el PHP de ZYNKO.' >&2; exit 2; }
if [[ "$operation" == --recover ]]; then
    exec "$php" "$root/bin/cpanel-deploy.php" "$operation"
fi
"$php" "$root/bin/cpanel-deploy.php" "$operation" "${@:2}"
