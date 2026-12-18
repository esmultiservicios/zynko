#!/usr/bin/env bash
# Isolated procfs, systemd and PHP fixtures. No live service, port or signals.
set -euo pipefail
cd "$(dirname "$0")/.."
bash -n bin/manage-websocket.sh
bash -n bin/cpanel-deploy.sh
work="$(mktemp -d "$PWD/storage/tmp/release-supervisor.XXXXXXXX")"
[[ "$work" == "$PWD"/storage/tmp/release-supervisor.* ]] || exit 1
export HOME="$work"
dir="$work/credentials/zynko/releases"
repo="$work/repositories/zynko"
mkdir -p "$dir" "$repo/bin" "$work/proc/23/fd"
cleanup() {
    rm -f -- "$work"/{php,functions,websocket.manual-stop,websocket.lease.lock,main,signal,output,websocket.pid} \
        "$work"/proc/23/{exe,cgroup,cmdline,status,fd/9} "$repo"/bin/{cpanel-deploy.sh,zynko-php.sh} "$dir/launcher.jsonl"
    rmdir "$work/proc/23/fd" "$work/proc/23" "$work/proc" "$dir" "$work/credentials/zynko" "$work/credentials" "$repo/bin" "$repo" "$work/repositories" "$work"
}
trap cleanup EXIT
sed -n '/^owns_pid() {/,/^DEPLOY_CHECK=0/p' bin/manage-websocket.sh |
    sed 's@/usr/bin/systemctl@unit_fixture@g;s@/proc/@$work/proc/@g;s@/opt/cpanel/ea-php85/root/usr/bin/php@$work/php@g' > "$work/functions"
source "$work/functions"
STORAGE="$work"
PHP_CLI="$work/php"
SERVER="$work/server.php"
PID_FILE="$work/websocket.pid"
MANUAL_STOP="$work/websocket.manual-stop"
UNIT=zynko-websocket.service
SYSTEMD=1 DEPLOY_CHECK=1 ACTION=status host=127.0.0.1 port=8080
group_path=/system.slice/$UNIT
printf 'Uid: %s %s 0 0\n' "$UID" "$EUID" > "$work/proc/23/status"
printf '%s\0%s\0' "$PHP_CLI" "$SERVER" > "$work/proc/23/cmdline"
printf '0::%s\n' "$group_path" > "$work/proc/23/cgroup"
touch "$PHP_CLI" "$work/websocket.lease.lock"
ln "$PHP_CLI" "$work/proc/23/exe"
printf '23\n' > "$work/main"
unit_fixture() {
    [[ "$*" == "--no-pager show -p MainPID -p ActiveState -p ControlGroup $UNIT" && "$scenario" != query ]] || return 1
    printf 'ControlGroup=%s\nMainPID=%s\nActiveState=active\n' "$group_path" "$(<"$work/main")"
    if [[ "$scenario" == race ]]; then echo 24 > "$work/main"; fi
}
inspect() { pids=(23); if [[ "$scenario" == multiple ]]; then pids+=(24); fi; probe=authenticated; }
port_listens() { return 0; }
kill() {
    [[ "$1" == -0 ]] && return 0
    echo "$*" > "$work/signal"
    return 1
}
readlink() {
    if [[ "$1" == -f ]]; then echo "$2"; return; fi
    case "$scenario" in
        deleted) echo "$PHP_CLI (deleted)" ;;
        denied) return 1 ;;
        *) echo "$work/other-php" ;;
    esac
}
expect() {
    local status=0
    "${@:3}" > "$work/output" || status=$?
    if [[ "$status" != "$1" ]] || { [[ -n "$2" ]] && ! grep -Fq -- "$2" "$work/output"; }; then
        cat "$work/output"; echo "FAILED $scenario $3 exit $status"; exit 1
    fi
    echo "OK $scenario $3 exit $status ($2)"
}
if [[ "${1:-}" != --launcher-only ]]; then
scenario=normal
probe=authenticated
expect 0 '' is_supervised 23
printf '1:name=systemd:%s\n' "$group_path" > "$work/proc/23/cgroup"
scenario=v1
expect 0 '' is_supervised 23
scenario=query
expect 5 unit-query report
scenario=multiple
expect 5 multiple-owned-processes report
scenario=race
expect 5 main-pid stop_owned
[[ ! -e "$MANUAL_STOP" && ! -e "$work/signal" ]]
scenario=foreign
touch "$MANUAL_STOP"
expect 5 main-pid start_owned
[[ -e "$MANUAL_STOP" && ! -e "$work/signal" ]]
echo 23 > "$work/main"
echo '0::/system.slice/another.service' > "$work/proc/23/cgroup"
expect 5 unit-cgroup stop_owned
printf '0::%s\n' "$group_path" > "$work/proc/23/cgroup"
printf '%s\0%s\0' "$PHP_CLI" "$work/other.php" > "$work/proc/23/cmdline"
expect 5 process-changed report
printf '%s\0%s\0' "$PHP_CLI" "$SERVER" > "$work/proc/23/cmdline"
rm -f -- "$work/proc/23/exe"
expect 5 php-executable report
scenario=denied
expect 5 exe-unreadable report
scenario=deleted
expect 5 refresh-unverified report
ln "$work/websocket.lease.lock" "$work/proc/23/fd/9"
probe=unreachable
expect 5 refresh-unverified is_supervised 23
probe=authenticated
expect 0 runtime=refresh is_supervised 23
ACTION=start
expect 5 refresh-unverified start_owned
[[ -e "$MANUAL_STOP" && ! -e "$work/signal" ]]
fi

cp bin/cpanel-deploy.sh "$repo/bin/"
cat > "$repo/bin/zynko-php.sh" <<'FIXTURE'
zynko_php_cli() { echo fixture_php; }
fixture_php() {
    [[ "$2" == --deploy && "$#" == 2 ]] || return 2
    local sha=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa id=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
    echo "ZYNKO SHA=$sha id=$id operación=deploy esperando al ejecutor"
    case "$scenario" in
        missing) return 0 ;;
        wrong) id=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb ;;
        rejected) echo 'ZYNKO diagnóstico: supervisor-mismatch'; return 1 ;;
        interrupted) return 75 ;;
    esac
    echo "ZYNKO SHA=$sha id=$id resultado=0 operación=deploy"
}
FIXTURE
export scenario
scenario=manual-only
expect 2 '' bash "$repo/bin/cpanel-deploy.sh"
expect 2 '' bash "$repo/bin/cpanel-deploy.sh" --deploy
expect 2 '' bash "$repo/bin/cpanel-deploy.sh" --submit unexpected
[[ ! -e "$dir/launcher.jsonl" ]]
task='/bin/bash "$HOME/repositories/zynko/bin/cpanel-deploy.sh" --submit </dev/null || exit $?'
grep -Fxq "    - $task" .cpanel.yml
for scenario in accepted missing wrong rejected interrupted; do
    case "$scenario" in accepted) code=0 ;; rejected) code=1 ;; *) code=75 ;; esac
    # A subsequent successful wrapper command must not swallow an earlier rejection.
    expect "$code" "cPanel: resultado=$code" bash -c "$task; true"
    grep -q "\"exit\":$code,.*\"id\":\"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\"" "$dir/launcher.jsonl"
done
