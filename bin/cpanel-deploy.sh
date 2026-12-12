#!/usr/bin/env bash
set -euo pipefail
operation="${1:---deploy}"
if [[ "$operation" == --deploy ]]; then
    report_result() {
        local status=$?
        trap - EXIT
        if (( status != 0 )); then
            printf 'ZYNKO: publicación terminada con error (estado %s).\n' "$status" >&2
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
"$php" "$root/bin/cpanel-deploy.php" "$operation"
