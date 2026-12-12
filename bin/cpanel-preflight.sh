#!/usr/bin/env bash
set -euo pipefail
source_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
live_path="${1:?Indica la ruta del DocumentRoot activo}"
[ -d "$live_path" ] || { echo 'No se pudo resolver el directorio activo.'; exit 2; }
live_root="$(cd "$live_path" && pwd -P)"
if [ "$source_root" = "$live_root" ] || [[ "$source_root/" == "$live_root/"* ]] || [[ "$live_root/" == "$source_root/"* ]]; then
    echo 'El checkout y el sitio activo deben estar en directorios separados. Usa una copia de staging.'
    exit 2
fi
git -C "$source_root" rev-parse --is-inside-work-tree >/dev/null
if [ -n "$(git -C "$source_root" status --porcelain --untracked-files=no)" ]; then
    echo 'El checkout candidato contiene cambios locales. Revísalos antes de preparar la versión.'
    exit 2
fi
if git -C "$source_root" ls-files -v -- .htaccess public/.htaccess | grep -qi '^s '; then
    echo 'Se encontró skip-worktree en .htaccess. Conserva y revisa el archivo antes de continuar.'
    exit 2
fi
source "$source_root/bin/zynko-php.sh"
php_cli="$(zynko_php_cli "$source_root")" || { echo 'ERROR PHP CLI no disponible para el preflight.'; exit 2; }
"$php_cli" "$source_root/bin/security-preflight.php" --runtime-only
echo 'Preflight del candidato aprobado. La activación requiere los comandos autorizados de la guía WEB01.'
