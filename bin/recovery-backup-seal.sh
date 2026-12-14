#!/usr/bin/env bash
# Package the completed native backup; this command does not run mysqldump or create a new schedule.
set -euo pipefail
umask 077
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd -P)"
[[ $# == 4 ]] || { echo 'Uso: recovery-backup-seal.sh RESPALDO_CPANEL CONFIG_SERVIDOR DIRECTORIO_PRIVADO HUELLA_GPG' >&2; exit 2; }
native="$(realpath -e -- "$1")"
server="$(realpath -e -- "$2")"
destination="$(realpath -e -- "$3")"
fingerprint="${4^^}"
[[ "$fingerprint" =~ ^([0-9A-F]{40}|[0-9A-F]{64})$ && -f "$native" && -f "$server" && -d "$destination" ]]
for location in "$native" "$server" "$destination"; do
    case "$location/" in "$root/"*|*/public_html/*|*/wwwroot/*|*/htdocs/*) echo 'Ubicación de respaldo no privada.' >&2; exit 2;; esac
done
source "$root/bin/zynko-php.sh"
php="$(zynko_php_cli "$root")"
config="$("$php" -r 'require $argv[1]."/app/Support/Environment.php"; echo zynkoEnvFile($argv[1]);' "$root")"
[[ -f "$config" && ! -L "$config" ]]
database="$("$php" -r '$e=parse_ini_file($argv[1],false,INI_SCANNER_RAW);$n=$e["DB_DATABASE"]??"";if(!preg_match("/^[a-zA-Z0-9_]+$/D",$n))exit(1);echo $n;' "$config")"
tar -tzf "$native" | awk -v db="$database" '
    /(^|\/)homedir\// { home=1 }
    { count=split($0,path,"/"); if(count>=2&&path[count-1]=="mysql"&&(path[count]==db".sql"||path[count]==db".sql.gz")) sql=1 }
    END { if(!home||!sql)exit 1 }
'
tar -tzf "$server" >/dev/null
created="$(stat -c '%Y' -- "$native")"
# Build on the same private filesystem and publish the directory only after successful encryption.
work="$(mktemp -d -- "$destination/.zynko-XXXXXXXX")"
trap 'rm -f -- "$work/account.gpg" "$work/configuration.gpg" "$work/server.gpg" "$work/backup.json"; rmdir -- "$work" 2>/dev/null || true' EXIT
seal(){ gpg --batch --no-tty --trust-model always --encrypt --recipient "$fingerprint" --output "$2" -- "$1"; }
seal "$native" "$work/account.gpg"
seal "$config" "$work/configuration.gpg"
seal "$server" "$work/server.gpg"
"$php" -r '
  $data=["created_at"=>(int)$argv[2],"sha256"=>[]];
  foreach(["account.gpg","configuration.gpg","server.gpg"] as $name){
     $hash=hash_file("sha256",$argv[1]."/".$name);if($hash===false)exit(1);
     $data["sha256"][$name]=$hash;
  }
  echo json_encode($data,JSON_THROW_ON_ERROR).PHP_EOL;
' "$work" "$created" > "$work/backup.json"
final="$destination/zynko-$created-${work##*-}"
mv -T -- "$work" "$final"
trap - EXIT
printf '%s\n' "$final"
