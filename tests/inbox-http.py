"""Authenticated Inbox regression on a disposable loopback database and PHP server."""

import argparse
import hashlib
import hmac
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request


ROOT = Path(__file__).resolve().parent.parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", required=True)
    parser.add_argument("--mysql", required=True, help="MySQL or MariaDB command-line client")
    parser.add_argument("--port", required=True, type=int, help="Port of the isolated database server")
    parser.add_argument("--baseline", help="Git revision supplying the original installation schema")
    parser.add_argument("--revision", help="Serve this Git revision for reproducing a historical failure")
    parser.add_argument("--expect-failure", action="store_true")
    parser.add_argument("--edge", help="Edge executable for full browser checks")
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    db_name = f"zynko_inbox_{secrets.token_hex(6)}_lab"
    db_user = os.environ.get("ZYNKO_TEST_DB_USER", "root")
    db_pass = os.environ.get("ZYNKO_TEST_DB_PASS", "")
    mysql_env = dict(os.environ, MYSQL_PWD=db_pass)
    mysql = [args.mysql, "--no-defaults", "--protocol=TCP", "-h127.0.0.1", f"-P{args.port}",
             "-u" + db_user, "--default-character-set=utf8mb4", "--batch", "--skip-column-names"]

    def sql(query, database=True):
        return subprocess.run(mysql + ([db_name] if database else []), env=mysql_env,
                              input=query.encode(), stdout=subprocess.PIPE, check=True).stdout.decode().strip()

    def revision_file(revision, file):
        return subprocess.check_output(["git", "show", f"{revision}:{file}"], cwd=ROOT).decode()

    password = secrets.token_urlsafe(22)
    password_hash = subprocess.check_output([args.php, "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);",
                                             password]).decode()
    secret = secrets.token_hex(32)
    print("Database:", sql("SELECT VERSION();", False), flush=True)
    print("PHP:", subprocess.check_output([args.php, "-r", "echo PHP_VERSION;"]).decode(), flush=True)
    sql(f"CREATE DATABASE {db_name} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;", False)
    try:
        schema = (revision_file(args.baseline, "database/schema.sql") if args.baseline
                  else (ROOT / "database/schema.sql").read_text(encoding="utf-8"))
        schema = re.sub(r"(?im)^(?:CREATE DATABASE IF NOT EXISTS zynko [^;]+|USE zynko);\s*", "", schema)
        sql(schema)
        sql(f"""
            INSERT INTO tenants(id,uuid,name,slug,status) VALUES
              (1,UUID(),'Inbox QA','inbox-qa','active'),(2,UUID(),'Private Tenant QA','private-qa','active');
            INSERT INTO users(id,uuid,name,email,password_hash,email_verified_at)
              VALUES (1,UUID(),'Inbox QA','inbox@example.invalid','{password_hash}',NOW());
            INSERT INTO tenant_users(tenant_id,user_id,role_code) VALUES (1,1,'admin');
            INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
              SELECT 1,id,'active',NOW() FROM subscription_plans WHERE code='pro';
            INSERT INTO channels(id,tenant_id,uuid,type,name,status,external_account_id,external_phone_id,settings_json) VALUES
              (1,1,UUID(),'whatsapp','WhatsApp QA','connected','100000001','100000002',
                  JSON_OBJECT('provider_mode','meta_coexistence','attention_mode','human')),
              (2,1,UUID(),'webchat','NIVO QA','connected',NULL,NULL,JSON_OBJECT('attention_mode','human')),
              (3,2,UUID(),'webchat','Private QA','connected',NULL,NULL,NULL);
            INSERT INTO contacts(id,tenant_id,uuid,name,phone) VALUES
              (1,1,UUID(),'QA WhatsApp','15555550102'),(2,1,UUID(),'QA Web Chat',NULL),(3,2,UUID(),'Private QA',NULL);
            INSERT INTO conversations(id,tenant_id,uuid,channel_id,contact_id,status,last_message_at) VALUES
              (1,1,UUID(),1,1,'open',NOW()),(2,1,UUID(),2,2,'open',NOW()),(3,2,UUID(),3,3,'open',NOW());
            INSERT INTO messages(id,tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,body,status,sent_at) VALUES
              (1,1,1,UUID(),'wamid.qa_direct','in','contact','QA mensaje previo','received',NOW()-INTERVAL 3 MINUTE),
              (2,1,1,UUID(),NULL,'out','system','QA mensaje por recibo','delivered',NOW()-INTERVAL 2 MINUTE),
              (3,1,1,UUID(),'wamid.qa_quote','in','contact','QA mensaje citado','received',NOW()-INTERVAL 1 MINUTE),
              (4,1,2,UUID(),NULL,'in','contact','QA otro hilo','received',NOW()),
              (5,2,3,UUID(),NULL,'in','contact','QA secreto ajeno','received',NOW()),
              (6,1,1,UUID(),'wamid.qa_second_quote','in','contact','QA segunda cita','received',NOW());
        """)
        if args.baseline:
            delta = (ROOT / "database/upgrade-omnichannel.sql").read_text(encoding="utf-8")
            sql(delta)
            sql(delta)
            assert sql("SELECT COUNT(*) FROM messages WHERE id BETWEEN 1 AND 6;") == "6"
        sql("""
            INSERT INTO channel_message_receipts(channel_id,tenant_id,provider_key,provider_id,message_id)
              VALUES(1,1,SHA2('wamid.qa_receipt',256),'wamid.qa_receipt',2);
            INSERT INTO inbox_message_trace(tenant_id,message_id,sent_utc,origin,quoted_provider_id) VALUES
              (1,3,UTC_TIMESTAMP()-INTERVAL 1 MINUTE,'whatsapp_live','wamid.qa_receipt'),
              (1,6,UTC_TIMESTAMP(),'whatsapp_live','wamid.qa_direct');
            INSERT INTO inbox_message_delivery(tenant_id,message_id,status,observed_utc)
              VALUES(1,2,'delivered',UTC_TIMESTAMP());
        """)
        with tempfile.TemporaryDirectory(prefix="zynko-inbox-") as temporary:
            path = Path(temporary)
            app = path / "app-copy"
            if args.revision:
                app.mkdir()
                archive = path / "revision.tar"
                subprocess.run(["git", "archive", "-o", str(archive), args.revision], cwd=ROOT, check=True)
                shutil.unpack_archive(archive, app)
            else:
                for directory in ["app", "public", "docs"]:
                    shutil.copytree(ROOT / directory, app / directory)
            if (ROOT / "vendor").is_dir() and not (app / "vendor").exists():
                shutil.copytree(ROOT / "vendor", app / "vendor")
            (app / "storage").mkdir(exist_ok=True)
            (app / "storage/installed.lock").touch()
            (path / "sessions").mkdir()
            if args.expect_failure:
                subprocess.run([args.php, "-r", """
                    require 'app/Support/Realtime.php';
                    $db=new PDO(getenv('QA_DSN'),getenv('QA_USER'),getenv('QA_PASS'));
                    $db->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
                    try { zynkoInboxMessages($db,1,1,1); }
                    catch(PDOException $e) { echo $e->getMessage(),PHP_EOL; exit(0); }
                    exit(1);
                    """], cwd=app, check=True, env=dict(os.environ,
                        QA_DSN=f"mysql:host=127.0.0.1;port={args.port};dbname={db_name}",
                        QA_USER=db_user, QA_PASS=db_pass))
            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                address = f"127.0.0.1:{sock.getsockname()[1]}"
            origin = f"http://{address}/"
            env_file = path / "qa.env"
            app_key = secrets.token_hex(32)
            env_file.write_text(
                f'APP_KEY="{app_key}"\nAPP_URL="{origin}"\n'
                f'DB_HOST="127.0.0.1"\nDB_PORT="{args.port}"\nDB_DATABASE="{db_name}"\n'
                f'DB_USERNAME="{db_user}"\nDB_PASSWORD="{db_pass}"\nMETA_APP_SECRET="{secret}"\n'
                'ZYNKO_TRUSTED_HTTPS_PROXIES="127.0.0.1"\n',
                encoding="utf-8")
            env_file.chmod(0o600)
            router = path / "router.php"
            router.write_text(
                "<?php\nsession_save_path(__DIR__.'/sessions');\n"
                "ini_set('error_log', __DIR__.'/php.log');\nerror_reporting(E_ALL);\nreturn false;\n",
                encoding="utf-8")
            with (path / "server.log").open("w+") as log:
                server = subprocess.Popen(
                    [args.php, "-d", "display_errors=0", "-d", "log_errors=1",
                     "-S", address, "-t", str(app / "public"), str(router)],
                    cwd=app, env=dict(os.environ, ZYNKO_ENV_FILE=str(env_file)),
                    stdout=log, stderr=subprocess.STDOUT)
                completed = False
                try:
                    exercise(origin, password, secret, app_key, args, sql)
                    assert sql("SELECT body FROM messages WHERE tenant_id=2 AND id=5;") == "QA secreto ajeno"
                    completed = True
                finally:
                    server.terminate()
                    server.wait(timeout=10)
                    log.seek(0)
                    php_log = path / "php.log"
                    lines = log.read().splitlines()
                    if php_log.exists():
                        lines.extend(php_log.read_text(encoding="utf-8", errors="replace").splitlines())
                    diagnostics = [line.strip() for line in lines if re.search(
                        r"PHP (?:Fatal|Warning|Notice|Deprecated|Parse)|ZYNKO inbox (?:list|read|render)", line)]
                    if diagnostics:
                        print("\n".join(diagnostics), flush=True)
                    if not args.expect_failure:
                        expected = [line for line in diagnostics if re.search(
                            r"ZYNKO inbox render: PDOException .*SQLSTATE 42S02 driver 1146", line)]
                        if (completed and len(expected) != 1) or len(diagnostics) != len(expected):
                            raise AssertionError("Unexpected PHP diagnostics or missing injected failure")
    finally:
        sql(f"DROP DATABASE {db_name};", False)


def exercise(origin, password, secret, app_key, args, sql):
    cookies = http.cookiejar.CookieJar()
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}),
                                         urllib.request.HTTPCookieProcessor(cookies))

    def request(path, data=None, headers=None):
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        try:
            result = client.open(urllib.request.Request(origin + path, data, headers or {}), timeout=15)
        except urllib.error.HTTPError as error:
            result = error
        with result:
            return result.status, result.read().decode(errors="replace")

    for attempt in range(40):
        try:
            _, login = request("?page=login")
            break
        except urllib.error.URLError:
            if attempt == 39:
                raise
            time.sleep(0.25)
    token = re.search(r'name="csrf" value="([^"]+)"', login).group(1)
    request("?page=login", {"action": "login", "email": "inbox@example.invalid",
                            "password": password, "csrf": token})
    status, body = request("?page=inbox&conversation=1")
    assert "QA WhatsApp" in body and "QA Web Chat" in body, f"Login or Inbox failed, HTTP {status}"
    if args.expect_failure:
        assert status == 200 and 'id="messageForm"' not in body and "</html>" not in body
        print("Reproduced: HTTP 200, conversation header present, message editor and page end missing")
        return
    for selector in ('id="messages"', 'id="messageForm"', 'id="messageInput"',
                     'id="contactProfileForm"', 'data-message-id=', 'QA mensaje previo',
                     'QA mensaje citado', 'data-inbox-window=', 'app.js', "</html>"):
        assert status == 200 and selector in body, f"Full Inbox response missing {selector}"
    def health_request(authenticated=True):
        timestamp = str(int(time.time()))
        signature = hmac.new(bytes.fromhex(app_key), ("zynko/deployment/health/v1\n" + timestamp).encode(),
                             hashlib.sha256).hexdigest()
        headers = {"X-Forwarded-Proto": "https", "X-Zynko-Release-Time": timestamp}
        if authenticated:
            headers["X-Zynko-Release-Signature"] = signature
        return request("release-health.php", headers=headers)

    assert health_request(False)[0] == 404
    status, health = health_request()
    assert status == 200 and json.loads(health)["inbox"] == "message-read", "Release health did not read Inbox"
    assert "QA " not in health, "Release health exposed message content"
    status, snapshot = request("?page=inbox&conversation=1&inbox_snapshot=1")
    messages = {m["id"]: m for m in json.loads(snapshot)["data"]["messages"]}
    assert status == 200 and int(messages[3]["quote_id"]) == 2 and int(messages[6]["quote_id"]) == 1
    status, chat = request("?page=inbox&conversation=2", headers={"X-Zynko-Inbox-Nav": "1"})
    assert status == 200 and "QA otro hilo" in chat and 'id="messageForm"' in chat
    assert request("?page=inbox&conversation=3&inbox_snapshot=1")[0] == 404
    assert "QA secreto ajeno" not in request("?page=inbox&conversation=3")[1]
    form_token = re.search(r'name="csrf" value="([^"]+)"', chat).group(1)
    status, sent = request("?page=inbox", {"action": "message_send", "csrf": form_token,
                                          "conversation_id": 2, "body": "QA salida local"},
                           {"X-ZYNKO-AJAX": "1"})
    assert status == 200 and json.loads(sent)["ok"], f"Internal Web Chat send failed: {sent[:500]}"
    _, info = request("?page=inbox", {"action": "inbox_message_info", "csrf": form_token,
                                     "conversation_id": 1, "message_id": 2}, {"X-ZYNKO-AJAX": "1"})
    assert json.loads(info)["ok"] and "delivered" in info, "Message delivery trace unavailable"
    _, star = request("?page=inbox", {"action": "inbox_message_star", "csrf": form_token,
                                     "conversation_id": 1, "message_id": 2, "starred": "1"}, {"X-ZYNKO-AJAX": "1"})
    assert json.loads(star)["ok"], "Message star action failed"
    payload = json.dumps({"object": "whatsapp_business_account", "entry": [{"id": "100000001",
        "changes": [{"field": "messages", "value": {"messaging_product": "whatsapp",
            "metadata": {"phone_number_id": "100000002"}, "messages": [{"from": "15555550102",
                "id": "wamid.qa_signed_ingress", "timestamp": str(int(time.time())), "type": "text",
                "text": {"body": "QA entrada firmada"}}]}}]}]}).encode()
    signature = hmac.new(secret.encode(), payload, hashlib.sha256).hexdigest()
    for attempt in range(2):
        status, _ = request("provider-webhook.php", payload, {"Content-Type": "application/json",
                                                            "X-Hub-Signature-256": "sha256=" + signature})
        assert status == 200, f"Signed ingress failed, HTTP {status}"
    status, updated = request("?page=inbox&conversation=1&inbox_snapshot=1")
    assert status == 200 and updated.count("QA entrada firmada") >= 1
    assert sum(m["body"] == "QA entrada firmada" for m in json.loads(updated)["data"]["messages"]) == 1
    print("OK authenticated HTML, snapshots, both quote paths, navigation, tenant isolation, local send and signed ingress")
    if args.edge:
        subprocess.run(["node", str(ROOT / "tests/inbox-edge.mjs"), args.edge, origin,
                        str(args.evidence or "")], input=json.dumps({"password": password}),
                       text=True, check=True, timeout=180)
    sql("RENAME TABLE inbox_message_stars TO qa_unavailable_stars;")
    try:
        status, failure = request("?page=inbox&conversation=1")
        assert status == 503 and 'id="messages"' not in failure and "QA mensaje" not in failure
        assert health_request()[0] == 503
    finally:
        sql("RENAME TABLE qa_unavailable_stars TO inbox_message_stars;")
    assert request("?page=inbox&conversation=1")[0] == 200
    print("OK injected SQL failure rejects partial UI and release health; restoring dependency recovers")


if __name__ == "__main__":
    main()
