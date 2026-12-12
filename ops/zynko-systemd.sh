#!/bin/bash
# Only run a root-owned copy pinned by its SHA256.
set -euo pipefail
export PATH=/usr/sbin:/usr/bin:/sbin:/bin
umask 022
cd /
[[ $EUID == 0 && $# == 1 && ( $1 == install || $1 == rollback ) ]]
user=esmultiservicios
base=/home/esmultiservicios
repo=$base/repositories/zynko
live=$base/public_html/zynkocloud.app
dir=$base/credentials/zynko/releases
php=/opt/cpanel/ea-php85/root/usr/bin/php
units=/etc/systemd/system
account(){ sudo -u esmultiservicios -H -- "$@"; }
[[ $(id -u "$user") != 0 && $(getent passwd "$user" | cut -d: -f6) == "$base" ]]
exec 8>/run/zynko-setup.lock
flock -n 8
work=$(mktemp -d /run/zynko-init.XXXXXXXX)
trap 'rm -f "$work"/zynko-{websocket.service,release.service,release.timer,gate.sh}; rmdir "$work"' EXIT
cat > "$work/zynko-gate.sh" <<'GATE'
#!/bin/bash
set -eu
# The previous release remains in charge until its first controlled stop.
while :; do
    if [[ -f storage/websocket.systemd && -f storage/websocket.supervised && ! -e storage/websocket.manual-stop ]]; then
        exec 9<>storage/websocket.lease.lock
        /usr/bin/flock -n 9 || exit 1
        if [[ ! -e storage/websocket.manual-stop && -f storage/websocket.systemd ]]; then
            printf '%s\n' "$$" > storage/websocket.pid
            touch storage/websocket.restart.marker
            exec /opt/cpanel/ea-php85/root/usr/bin/php /home/esmultiservicios/public_html/zynkocloud.app/websocket/server.php
        fi
        exec 9>&-
    fi
    sleep 1
done
GATE
common(){
cat <<'COMMON'
User=esmultiservicios
Environment=HOME=/home/esmultiservicios PATH=/usr/bin:/bin:/usr/local/cpanel/3rdparty/bin:/usr/local/bin ZYNKO_PHP_CLI=/opt/cpanel/ea-php85/root/usr/bin/php COMPOSER_CACHE_DIR=/tmp/zynko-composer
TimeoutStopSec=15
KillMode=control-group
UMask=0077
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=strict
COMMON
}
cat > "$work/zynko-websocket.service" <<WS
[Unit]
Description=ZYNKO WebSocket supervisor
After=network.target
StartLimitIntervalSec=0
[Service]
$(common)
WorkingDirectory=$live
ExecStart=/bin/bash $units/zynko-gate.sh
Restart=always
RestartSec=3
ReadWritePaths=$live/storage
[Install]
WantedBy=multi-user.target
WS
cat > "$work/zynko-release.service" <<JOB
[Unit]
Description=ZYNKO verified release or rescue
After=network.target zynko-websocket.service
Wants=zynko-websocket.service
ConditionPathExists=|$dir/check-supervisor
ConditionPathExists=|$dir/request.json
ConditionPathExists=|$dir/claimed.json
ConditionPathExists=|$dir/pending.json
[Service]
$(common)
Type=oneshot
WorkingDirectory=$repo
ExecStart=$php $repo/bin/cpanel-deploy.php --consume
TimeoutStartSec=25min
ReadWritePaths=$repo $dir $live
JOB
cat > "$work/zynko-release.timer" <<'TIMER'
[Unit]
Description=ZYNKO private request and recovery check
[Timer]
OnCalendar=*-*-* *:*:00/5
AccuracySec=1s
Unit=zynko-release.service
[Install]
WantedBy=timers.target
TIMER
files='zynko-websocket.service zynko-gate.sh zynko-release.service zynko-release.timer'
for name in $files; do
    path=$units/$name
    [[ ! -L $path && ! -e $path.d ]]
    if [[ -e $path ]]; then
        [[ $(stat -c %u:%a "$path") == 0:644 ]]
        cmp "$work/$name" "$path" || { echo "Conflicto $name"; exit 1; }
    fi
done
idle(){
    account /bin/bash -ec 'test -d "$1"; for n in request claimed pending; do test ! -e "$1/$n.json"; done' _ "$dir"
}
idle
if [[ $1 == rollback ]]; then
    if [[ -f $units/zynko-release.timer ]]; then systemctl disable --now zynko-release.timer; fi
    case $(systemctl show -p ActiveState --value zynko-release.service) in inactive|failed) ;; *) exit 1;; esac
    idle
    if [[ -f $units/zynko-websocket.service ]]; then systemctl disable --now zynko-websocket.service; fi
    account /bin/rm -f -- "$live/storage/websocket.systemd" "$live/storage/websocket.supervised"
    if account /usr/bin/test -f "$dir/executor.key"; then
        account /bin/mv "$dir/executor.key" "$dir/executor.retired.$(date +%s)"
    fi
    for name in $files; do rm -f -- "$units/$name"; done
    systemctl daemon-reload
    account /bin/bash -ec 'cd "$1"; if [[ ! -e storage/websocket.manual-stop ]]; then /bin/bash bin/manage-websocket.sh start; fi' _ "$live"
    echo "OK supervisor anterior. Publicaciones automáticas suspendidas."
    exit
fi
account "$php" -r 'if(PHP_VERSION_ID<80513 || PHP_VERSION_ID>=80600 || !extension_loaded("posix"))exit(1); echo PHP_VERSION,PHP_EOL;'
account "$php" -r 'umask(0077);$p=$argv[1];if(!file_exists($p)){ $f=fopen($p,"xb");if(!$f||fwrite($f,bin2hex(random_bytes(32)))!==64)exit(1);fclose($f);}' "$dir/executor.key"
account "$php" "$repo/bin/cpanel-deploy.php" --check-executor
account /bin/bash "$live/bin/manage-websocket.sh" status
account "$php" "$live/bin/websocket-probe.php"
for name in $files; do
    if [[ ! -e $units/$name ]]; then install -o root -g root -m 0644 "$work/$name" "$units/$name"; fi
done
systemctl daemon-reload
systemd-analyze verify "$units/zynko-websocket.service" "$units/zynko-release.service" "$units/zynko-release.timer"
systemctl enable --now zynko-websocket.service
account /usr/bin/touch "$live/storage/websocket.systemd"
# Exercise the actual release service, including its filesystem restrictions.
account /usr/bin/touch "$dir/check-supervisor"
if ! systemctl start zynko-release.service || ! account /usr/bin/test ! -e "$dir/check-supervisor"; then
    account /bin/rm -f -- "$dir/check-supervisor"
    echo "Error en verificación. Consulta journalctl -u zynko-release.service -n 20" >&2
    exit 1
fi
systemctl enable --now zynko-release.timer
systemctl is-active zynko-websocket.service
systemctl is-active zynko-release.timer
account "$php" "$live/bin/websocket-probe.php"
echo "OK ZYNKO. La transición del daemon se hará durante la ventana de publicación."
