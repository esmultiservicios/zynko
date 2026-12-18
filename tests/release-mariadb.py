"""Disposable Windows MariaDB only. Never connects to a configured instance."""
import argparse, os, secrets, socket, subprocess, tempfile, time
from pathlib import Path

root = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument("--bin", type=Path, required=True)
parser.add_argument("--php", type=Path, required=True)
args = parser.parse_args()
engine = args.bin.resolve()

with tempfile.TemporaryDirectory(prefix="zynko-mdb-") as tmp:
    work = Path(tmp)
    assert not work.is_relative_to(root)
    password = secrets.token_hex(24)
    database = "zynko_lab_" + secrets.token_hex(6)
    data = work / "data"
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    def call(program, *args, payload=b"", check=True):
        result = subprocess.run([engine / (program+".exe"), *args], input=payload, capture_output=True, cwd=work, timeout=100)
        if check and result.returncode:
            raise RuntimeError(program+" "+result.stderr.decode(errors="replace").replace(password,"***")[-400:])
        return result
    call("mariadb-install-db", "--datadir="+str(data), "--password="+password, "--port="+str(port), "--silent")
    ini = work / "client.cnf"
    ini.write_text(f"[client]\nhost=127.0.0.1\nport={port}\nuser=root\npassword={password}\nprotocol=tcp\n")
    cfg = "--defaults-file="+str(ini)
    env = work / ".env"
    env.write_text(f"DB_HOST=127.0.0.1\nDB_PORT={port}\nDB_USERNAME=root\nDB_PASSWORD={password}\nDB_DATABASE={database}\n")
    def sql(statement, name=None):
        return call("mariadb", cfg, "--default-character-set=utf8mb4", "-BN", *([name] if name else []),payload=statement).stdout.strip()
    server = subprocess.Popen([engine/"mariadbd.exe","--no-defaults","--datadir="+str(data),"--port="+str(port),
        "--bind-address=127.0.0.1","--skip-log-bin","--innodb-buffer-pool-size=64M","--console"],
        cwd=work,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
    try:
        for _ in range(80):
            if server.poll() is not None: raise RuntimeError("MariaDB startup")
            if not call("mariadb",cfg,"-e","SELECT 1",check=False).returncode: break
            time.sleep(.25)
        location,version=sql(b"SELECT @@datadir,VERSION()").decode().split("\t")
        assert Path(location.replace("\\\\","\\")).resolve()==data.resolve()
        print("OK isolated",version,flush=True)
        def install(content,name):
            lines=content.splitlines()
            assert lines[0].startswith(b"CREATE DATABASE IF NOT EXISTS zynko ") and lines[1]==b"USE zynko;"
            sql(b"CREATE DATABASE "+name.encode()+b" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;")
            sql(b"\n".join(lines[2:]),name)
        install((root/"database/schema.sql").read_bytes(),database+"_fresh")
        previous=work/"previous"/"database"
        previous.mkdir(parents=True)
        for f in ["schema.sql","upgrade-omnichannel.sql","deployment-migrations.json"]:
            (previous/f).write_bytes(subprocess.check_output(["git","show","8acdcde4d8ccdd9ae4c0b2c5e0961a61bf9e1c69:database/"+f],cwd=root))
        install((previous/"schema.sql").read_bytes(),database)
        sql(b"INSERT INTO tenants (uuid,name,slug) VALUES (UUID(),'QA','qa')",database)
        upgrade=(root/"database/upgrade-omnichannel.sql").read_bytes()
        for _ in range(2): sql(upgrade,database)
        assert sql(b"SELECT name FROM tenants",database)==b"QA"
        print("OK clean install, upgrade from 8acdcde, replay, preservation",flush=True)
        backup=call("mariadb-dump",cfg,"--single-transaction","--quick","--hex-blob",database).stdout
        assert len(backup)>10000
        sql(b"CREATE DATABASE "+database.encode()+b"_restore")
        sql(backup,database+"_restore")
        assert sql(b"SELECT name FROM tenants",database+"_restore")==b"QA"
        print("OK private backup restored",flush=True)
        subprocess.run([args.php,"tests/release-mariadb.php"],cwd=root,check=True,timeout=100,
            env={**os.environ,"ZYNKO_ENV_FILE":str(env)})
        candidate=work/"candidate"/"database"
        install((candidate/"schema.sql").read_bytes(),database+"_new")
        for _ in range(2): sql((candidate/"upgrade-omnichannel.sql").read_bytes(),database+"_restore")
        for name in [database+"_new",database+"_restore"]:
            assert sql(b"SELECT COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenants' AND INDEX_NAME='qa_idx'",name)==b"qa_field"
        print("OK generated install and official SQL suffix replay")
        assert sql(b"SELECT name FROM tenants",database)==b"QA"
    finally:
        if server.poll() is None:
            try:
                call("mariadb-admin",cfg,"shutdown",check=False)
                server.wait(timeout=15)
            finally:
                if server.poll() is None:
                    server.terminate()
                    server.wait(timeout=15)
print("OK disposable instance removed")
