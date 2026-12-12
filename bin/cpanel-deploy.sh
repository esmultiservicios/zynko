#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
source "$root/bin/zynko-php.sh"
php="$(zynko_php_cli "$root")" || { echo 'ERROR No está disponible el PHP de ZYNKO.' >&2; exit 2; }
exec "$php" "$root/bin/cpanel-deploy.php" "${1:---deploy}"
