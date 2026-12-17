#!/usr/bin/env bash
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
if [[ "${2:-}" == --cpanel-deployment ]]; then
    [[ "$ROOT" == "$HOME/repositories/zynko" ]] || exit 2
    ROOT="$HOME/public_html/zynkocloud.app"
    [[ -d "$ROOT/storage" && -O "$ROOT" && ! -L "$ROOT" ]] || exit 2
fi
SERVER="$ROOT/websocket/server.php"
STORAGE="$ROOT/storage"
PID_FILE="$STORAGE/websocket.pid"
LOG_FILE="$STORAGE/logs/websocket.log"
MARKER="$STORAGE/websocket.restart.marker"
MANUAL_STOP="$STORAGE/websocket.manual-stop"
# The first controlled stop transfers future launches to the dedicated unit.
SYSTEMD=0
UNIT=zynko-websocket.service
TAKEOVER="$STORAGE/websocket.supervised"
if [[ -f "$STORAGE/websocket.systemd" ]]; then
    if [[ -f "$TAKEOVER" ]]; then
        SYSTEMD=1
    elif [[ "${2:-}" != --cpanel-deployment ]]; then
        echo 'ERROR supervisor-transition'; exit 2
    fi
    if [[ "${2:-}" == --cpanel-deployment ]]; then
        for attempt in {1..12}; do
            /usr/bin/systemctl is-active --quiet "$UNIT" && break
            sleep .35
        done
        /usr/bin/systemctl is-active --quiet "$UNIT" || { echo 'ERROR supervisor-inactive'; exit 2; }
    fi
fi
ACTION="${1:-status}"
case "$ACTION" in start|stop|restart|status) ;; *) echo 'ERROR Acción inválida'; exit 2;; esac

source "$ROOT/bin/zynko-php.sh"
PHP_CLI="$(zynko_php_cli "$ROOT")" || { echo 'ERROR PHP CLI 8.1+ con pdo_mysql y cURL no disponible'; exit 2; }
ENV_FILE="$("$PHP_CLI" -r 'require $argv[1]."/app/Support/Environment.php"; echo zynkoEnvFile($argv[1]);' "$ROOT")" || exit 2
[ -r "$ENV_FILE" ] || { echo 'ERROR Configuración externa no legible'; exit 2; }
bind="$("$PHP_CLI" -r '$e=parse_ini_file($argv[1],false,INI_SCANNER_RAW);if(!$e)exit(1);$h=$e["WS_HOST"]??"127.0.0.1";$p=filter_var($e["WS_PORT"]??8080,FILTER_VALIDATE_INT,["options"=>["min_range"=>1,"max_range"=>65535]]);if(!in_array($h,["127.0.0.1","localhost","::1"],true)||$p===false)exit(1);echo ($h==="localhost"?"127.0.0.1":$h)," ",$p;' "$ENV_FILE")" || { echo 'ERROR WS_HOST debe ser loopback y WS_PORT debe ser válido'; exit 2; }
read -r host port <<< "$bind"
mkdir -p "$STORAGE/logs" || exit 2

owns_pid() {
    local pid="$1" owner executable args
    [[ "$pid" =~ ^[1-9][0-9]*$ ]] || return 1
    if [[ -r "/proc/$pid/status" ]]; then
        local key real effective rest
        while read -r key real effective rest; do
            if [[ "$key" == Uid: ]]; then
                [[ "$real" == "$UID" ]] || return 1
                owner="$effective"
                break
            fi
        done < "/proc/$pid/status"
    else
        owner="$(ps -p "$pid" -o uid= 2>/dev/null | tr -d '[:space:]')"
    fi
    [[ "${owner:-}" == "$EUID" ]] || return 1
    if [ -r "/proc/$pid/cmdline" ]; then
        local command=() arg
        while IFS= read -r -d '' arg; do
            command+=("$arg")
            (( ${#command[@]} <= 2 )) || return 1
        done < "/proc/$pid/cmdline" || return 1
        [ "${#command[@]}" -eq 2 ] || return 1
        executable="${command[0]##*/}"
        args="${command[1]}"
    else
        read -r executable args < <(ps -ww -p "$pid" -o args= 2>/dev/null) || return 1
        executable="${executable##*/}"
    fi
    [[ "$executable" =~ ^(php|php-cgi|ea-php)([0-9.]*)$ && "$args" == "$SERVER" ]]
}

owned_pids() {
    local token
    if [ -r "$PID_FILE" ]; then
        read -r token < "$PID_FILE" || true
        if owns_pid "${token:-}"; then printf '%s\n' "$token"; fi
    fi
    if [[ -r /proc/self/status ]]; then
        local entry
        for entry in /proc/[0-9]*/status; do
            [[ -O "$entry" ]] || continue
            token=${entry%/status}
            token=${token##*/}
            if owns_pid "$token"; then printf '%s\n' "$token"; fi
        done
    else
        while read -r token; do
            if owns_pid "$token"; then printf '%s\n' "$token"; fi
        done < <(ps -u "$EUID" -o pid= 2>/dev/null)
    fi
}

inspect() {
    pids=()
    mapfile -t pids < <(owned_pids | sort -u)
    probe="$("$PHP_CLI" "$ROOT/bin/websocket-probe.php" 2>/dev/null || true)"
    if [[ "${DEPLOY_CHECK:-}" == 1 ]]; then
        local tcp=closed signal=unverified
        if port_listens; then tcp=open; fi
        if [[ "${#pids[@]}" == 1 ]]; then
            if kill -0 "${pids[0]}" 2>/dev/null; then signal=allowed; else signal=denied; fi
        fi
        printf 'CHECK tcp=%s owned=%s signal=%s probe=%s\n' "$tcp" "${#pids[@]}" "$signal" "${probe:-unknown}"
    fi
}

port_listens() {
    (exec 9<>"/dev/tcp/$host/$port") >/dev/null 2>&1
}

supervisor_conflict() {
    printf 'CONFLICT supervisor-mismatch reason=%s pid=%s main=%s\n' "$1" "$2" "$3"
    return 5
}

is_supervised() {
    local pid="$1" properties key value main=0 group='' state='' hierarchy controllers path member=0
    local exe expected argv0 pinned=/opt/cpanel/ea-php85/root/usr/bin/php
    runtime=current
    (( SYSTEMD == 0 )) && return 0
    # Read one snapshot. Older systemctl versions do not implement show --value.
    properties="$(/usr/bin/systemctl --no-pager show -p MainPID -p ActiveState -p ControlGroup "$UNIT")" ||
        { supervisor_conflict unit-query "$pid" 0; return 5; }
    while IFS='=' read -r key value; do
        case "$key" in
            MainPID) [[ "$value" =~ ^[1-9][0-9]*$ ]] && main="$value" ;;
            ControlGroup) group="$value" ;;
            ActiveState) state="$value" ;;
        esac
    done <<< "$properties"
    [[ "$state" == active && "$main" != 0 ]] || { supervisor_conflict unit-state "$pid" "$main"; return 5; }
    [[ "$pid" == "$main" ]] || { supervisor_conflict main-pid "$pid" "$main"; return 5; }
    if [[ "$group" == /*/"$UNIT" && -r "/proc/$pid/cgroup" ]]; then
        while IFS=: read -r hierarchy controllers path; do
            if [[ "$path" == "$group" && ( "$hierarchy:$controllers" == 0: || ",$controllers," == *,name=systemd,* ) ]]; then
                member=1
            fi
        done < "/proc/$pid/cgroup"
    fi
    (( member )) || { supervisor_conflict unit-cgroup "$pid" "$main"; return 5; }
    owns_pid "$pid" || { supervisor_conflict process-changed "$pid" "$main"; return 5; }
    [[ "/proc/$pid/exe" -ef "$PHP_CLI" ]] && return 0
    exe="$(readlink "/proc/$pid/exe")" || { supervisor_conflict exe-unreadable "$pid" "$main"; return 5; }
    expected="$(readlink -f "$pinned")" || { supervisor_conflict php-executable "$pid" "$main"; return 5; }
    # An EasyApache package update can unlink the running inode. Only the
    # authenticated, leased gate process may be drained, never adopted at start.
    if [[ "$exe" == "$expected (deleted)" && "$PHP_CLI" -ef "$pinned" ]]; then
        if [[ "$DEPLOY_CHECK" == 1 && ( "$ACTION" == status || "$ACTION" == stop ) &&
              "$probe" == authenticated && "/proc/$pid/fd/9" -ef "$STORAGE/websocket.lease.lock" &&
              ! -L "$STORAGE/websocket.lease.lock" ]] &&
              IFS= read -r -d '' argv0 < "/proc/$pid/cmdline" && [[ "$argv0" == "$pinned" ]]; then
            runtime=refresh
            echo 'CHECK runtime=refresh'
            return 0
        fi
        supervisor_conflict refresh-unverified "$pid" "$main"
        return 5
    fi
    supervisor_conflict php-executable "$pid" "$main"
}

report() {
    local pid daemon_php daemon_version
    inspect
    if [ "${#pids[@]}" -gt 1 ]; then
        echo "CONFLICT multiple-owned-processes host=$host port=$port"
        return 5
    fi
    if [ "${#pids[@]}" -eq 1 ]; then
        pid="${pids[0]}"
        is_supervised "$pid" || return 5
        kill -0 "$pid" 2>/dev/null || { echo 'ERROR signal-denied'; return 2; }
        if [ "$probe" = authenticated ] && port_listens; then
            daemon_php="$(readlink "/proc/$pid/exe" 2>/dev/null || true)"
            daemon_version=''
            if [[ "$runtime" == current && "/proc/$pid/exe" -ef "$PHP_CLI" ]]; then
                daemon_version="$("$PHP_CLI" -n -r 'echo PHP_VERSION;' 2>/dev/null || true)"
            elif [[ "$runtime" == refresh ]]; then
                daemon_php=refresh-required
            fi
            echo "RUNNING pid=$pid owner=$(id -un) host=$host port=$port php=${daemon_php:-unknown} php_version=${daemon_version:-unknown} uptime=$(ps -p "$pid" -o etime= | tr -d '[:space:]')"
            return 0
        fi
        echo "BROKEN pid=$pid host=$host port=$port reason=${probe:-unknown}"
        return 4
    fi
    if port_listens || [[ "$probe" != unreachable ]]; then
        echo "CONFLICT unidentified-listener host=$host port=$port probe=${probe:-unknown}"
        return 5
    fi
    if (( SYSTEMD )) && [[ ! -f "$MANUAL_STOP" ]]; then echo 'BUSY supervisor-starting'; return 6; fi
    echo "STOPPED host=$host port=$port"
    return 3
}

stop_owned() {
    local pid marked=0
    inspect
    if (( ${#pids[@]} > 1 )); then echo 'CONFLICT multiple-owned-processes'; return 5; fi
    if [ "${#pids[@]}" -eq 0 ] && { port_listens || [[ "$probe" != unreachable ]]; }; then
        echo 'CONFLICT El puerto pertenece a un proceso sin identidad comprobada'
        return 5
    fi
    if (( SYSTEMD )); then
        for pid in "${pids[@]}"; do is_supervised "$pid" || return 5; done
        if [[ ! -e "$MANUAL_STOP" ]]; then
            touch "$MANUAL_STOP" || return 4
            marked=1
        fi
    fi
    for pid in "${pids[@]}"; do
        if ! owns_pid "$pid" || ! is_supervised "$pid" || ! kill -TERM "$pid"; then
            if (( marked )); then rm -f -- "$MANUAL_STOP"; fi
            return 5
        fi
    done
    for attempt in 1 2 3 4 5 6 7 8 9 10; do
        local pending=0
        for pid in "${pids[@]}"; do if owns_pid "$pid"; then pending=1; fi; done
        if [ "$pending" -eq 0 ]; then
            if (( SYSTEMD )); then
                flock -w 3 "$STORAGE/websocket.lease.lock" /usr/bin/true || return 4
            fi
            rm -f -- "$PID_FILE"
            return 0
        fi
        sleep .25
    done
    echo 'BROKEN El proceso identificado no terminó con SIGTERM'
    return 4
}

start_owned() {
    local status
    if [[ -f "$STORAGE/websocket.systemd" ]] && (( ! SYSTEMD )); then
        if report >/dev/null; then return 0; else [[ $? == 3 ]] || return 5; fi
        touch "$TAKEOVER" || return 4
        SYSTEMD=1
    fi
    if (( SYSTEMD )); then
        report
        status=$?
        case "$status" in
            0) rm -f -- "$MANUAL_STOP"; return $? ;;
            3|4|6) ;;
            *) return "$status" ;;
        esac
        rm -f -- "$MANUAL_STOP" || return 4
        local deadline=$((SECONDS + 15))
        while ((SECONDS < deadline)); do
            if report; then
                (umask 077; printf '%s\n' "${pids[0]}" > "$PID_FILE") || return 4
                touch "$MARKER" || return 4
                return 0
            else
                status=$?
                case "$status" in 3|4|6) ;; *) return "$status" ;; esac
            fi
            sleep .35
        done
        touch "$MANUAL_STOP" || return 4
        echo 'ERROR supervisor-start'; return 4
    fi
    report
    status=$?
    [ "$status" -eq 0 ] && return 0
    [ "$status" -eq 3 ] || return "$status"
    if ! command -v nohup >/dev/null; then echo 'ERROR nohup no disponible'; return 2; fi
    # A supervisor or an older cron entry may still pass an open lock descriptor.
    nohup /bin/bash -c '
        for entry in /proc/self/fd/*; do
            fd=${entry##*/}
            if [[ "$fd" =~ ^[0-9]+$ ]] && (( fd > 2 )); then exec {fd}>&-; fi
        done
        exec "$@"
    ' zynko-daemon "$PHP_CLI" "$SERVER" </dev/null >>"$LOG_FILE" 2>&1 7>&- 8>&- &
    local started=$!
    local deadline=$((SECONDS + 12))
    while ((SECONDS < deadline)); do
        sleep .25
        if owns_pid "$started" && "$PHP_CLI" "$ROOT/bin/websocket-probe.php" >/dev/null; then
            (umask 077; printf '%s\n' "$started" > "$PID_FILE") || return 4
            touch "$MARKER"
            return 0
        fi
    done
    if owns_pid "$started"; then kill -TERM "$started" || return 4; fi
    echo 'BROKEN El daemon no completó el handshake. Consulta storage/logs/websocket.log.'
    return 4
}

DEPLOY_CHECK=0
if [[ "${2:-}" == --cpanel-deployment ]]; then
    DEPLOY_CHECK=1
    for tool in flock nohup sort tr sleep touch rm; do
        command -v "$tool" >/dev/null || { echo "ERROR missing-$tool"; exit 2; }
    done
    [[ -r /proc/self/status ]] || ps -p "$$" -o pid= >/dev/null 2>&1 || { echo 'ERROR process-visibility'; exit 2; }
    [[ -d /proc/self/fd ]] || { echo 'ERROR descriptor-visibility'; exit 2; }
    [[ "$PHP_CLI" -ef /opt/cpanel/ea-php85/root/usr/bin/php ]] || { echo 'ERROR php-cli'; exit 2; }
    [[ -w "$STORAGE/logs" && ( ! -e "$LOG_FILE" || -w "$LOG_FILE" ) ]] || { echo 'ERROR log-access'; exit 2; }
    exec 7<>"$STORAGE/deployment.orchestration.lock" || exit 2
    flock -ns -E 6 7
    [[ "$?" -eq 6 ]] || { echo 'ERROR orchestration-lock'; exit 2; }
fi
if [ "$ACTION" = status ]; then
    if command -v flock >/dev/null; then
        exec 8<>"$STORAGE/websocket.control.lock" || exit 2
        flock -ns 8 || { echo 'BUSY Hay otra operación de WebSocket en curso'; exit 6; }
    fi
    report
    exit $?
fi
command -v flock >/dev/null || { echo 'ERROR flock no disponible para exclusión mutua'; exit 2; }
if [[ "$DEPLOY_CHECK" == 0 ]]; then
    exec 7<>"$STORAGE/deployment.orchestration.lock" || exit 2
    flock -ns 7 || { echo 'BUSY Hay una publicación en curso'; exit 6; }
fi
exec 8<>"$STORAGE/websocket.control.lock" || exit 2
flock -n 8 || { echo 'BUSY Hay otra operación de WebSocket en curso'; exit 6; }
(umask 077; printf '%s\n' "$ACTION" > "$STORAGE/websocket.operation") || exit 2
trap 'rm -f -- "$STORAGE/websocket.operation"' EXIT
case "$ACTION" in
    start)
        start_owned || exit $?
        rm -f -- "$MANUAL_STOP"
        report;;
    stop)
        if [[ -f "$STORAGE/websocket.systemd" ]] && (( ! SYSTEMD )); then
            touch "$MANUAL_STOP" || exit 4
        fi
        stop_owned || exit $?
        touch "$MANUAL_STOP" || exit 4
        if [[ -f "$STORAGE/websocket.systemd" ]]; then touch "$TAKEOVER" || exit 4; fi
        echo "STOPPED host=$host port=$port note=manual-stop";;
    restart)
        stop_owned || exit $?
        start_owned || exit $?
        rm -f -- "$MANUAL_STOP"
        report;;
esac
