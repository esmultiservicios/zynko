#!/usr/bin/env bash
# Bootstrap with a working CLI, then resolve the project's private setting.
zynko_php_cli() {
    local root="$1" candidate
    for candidate in "${ZYNKO_PHP_CLI:-}" /opt/cpanel/ea-php85/root/usr/bin/php "$(command -v php || true)" /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php /usr/local/bin/php /usr/bin/php; do
        [[ -n "$candidate" && -x "$candidate" ]] || continue
        if "$candidate" -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80100 ? 0 : 1);' >/dev/null 2>&1; then
            "$candidate" -r '
                require $argv[1]."/app/Support/RuntimeRequirements.php";
                $file = zynkoEnvFile($argv[1]);
                $env = is_file($file) ? parse_ini_file($file, false, INI_SCANNER_RAW) : [];
                if (!is_array($env) || !($php = ZynkoRuntimeRequirements::cliBinary($env))) exit(1);
                echo $php;
            ' "$root"
            return $?
        fi
    done
    return 1
}
