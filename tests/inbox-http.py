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
    parser.add_argument("--expect-echo-misroute", action="store_true")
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
        command = mysql + ([db_name] if database else [])
        if query.lstrip().upper().startswith("SELECT "):
            result = subprocess.run(command+["--execute",query],env=mysql_env,stdout=subprocess.PIPE,check=True)
        else:
            result = subprocess.run(command,env=mysql_env,input=query.encode(),stdout=subprocess.PIPE,check=True)
        return result.stdout.decode().strip()

    def revision_file(revision, file):
        return subprocess.check_output(["git", "show", f"{revision}:{file}"], cwd=ROOT).decode()

    password = secrets.token_urlsafe(22)
    password_hash = subprocess.check_output([args.php, "-r", "echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);"], input=password.encode()).decode()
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
              (1,'db3ff951-e88a-4631-a664-0321dfa24982','ES MULTISERVICIOS','es-multiservicios-qa','active'),(2,UUID(),'Private Tenant QA','private-qa','active');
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
            INSERT INTO conversations(id,tenant_id,uuid,channel_id,contact_id,status,api_only) VALUES
              (8,1,UUID(),1,1,'open',1);
            INSERT INTO messages(id,tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,body,status,sent_at) VALUES
              (1,1,1,UUID(),'wamid.qa_direct','in','contact','QA mensaje previo','received',NOW()-INTERVAL 3 MINUTE),
              (2,1,1,UUID(),NULL,'out','system','QA mensaje por recibo','delivered',NOW()-INTERVAL 2 MINUTE),
              (3,1,1,UUID(),'wamid.qa_quote','in','contact','QA mensaje citado','received',NOW()-INTERVAL 1 MINUTE),
              (4,1,2,UUID(),NULL,'in','contact','QA otro hilo','received',NOW()),
              (5,2,3,UUID(),NULL,'in','contact','QA secreto ajeno','received',NOW()),
              (6,1,1,UUID(),'wamid.qa_second_quote','in','contact','QA segunda cita','received',NOW());
            INSERT INTO messages(id,tenant_id,conversation_id,uuid,external_message_id,direction,sender_type,body,status,sent_at,created_at) VALUES
              (7,1,1,UUID(),'wamid.qa_old_date','in','contact','QA fecha antigua UTC','received','2024-12-14 03:46:10','2024-12-13 21:46:12'),
              (8,1,1,UUID(),NULL,'out','user','QA fecha antigua civil','sent','2024-12-13 21:47:41','2024-12-13 21:47:41'),
              (9,1,1,UUID(),'wamid.qa_untraced','in','contact','QA fecha recuperable','received','2024-12-14 03:11:21','2024-12-13 21:11:23');
            UPDATE messages SET sender_type='user',sender_user_id=1 WHERE id=2;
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
              (1,6,UTC_TIMESTAMP(),'whatsapp_live','wamid.qa_direct'),
              (1,7,'2024-12-14 03:46:10',NULL,NULL);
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
                for directory in ["app", "public", "docs", "websocket"]:
                    shutil.copytree(ROOT / directory, app / directory)
                (app / "bin").mkdir()
                shutil.copy(ROOT / "bin/inbox-recover-clock.php", app / "bin")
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
                with socket.socket() as ws_socket:
                    ws_socket.bind(("127.0.0.1", 0))
                    ws_port = ws_socket.getsockname()[1]
            origin = f"http://{address}/"
            env_file = path / "qa.env"
            app_key = secrets.token_hex(32)
            env_file.write_text(
                f'APP_KEY="{app_key}"\nAPP_URL="{origin}"\n'
                f'DB_HOST="127.0.0.1"\nDB_PORT="{args.port}"\nDB_DATABASE="{db_name}"\n'
                f'DB_USERNAME="{db_user}"\nDB_PASSWORD="{db_pass}"\nMETA_APP_SECRET="{secret}"\n'
                f'WS_HOST="127.0.0.1"\nWS_PORT="{ws_port}"\nWS_PUBLIC_URL="ws://127.0.0.1:{ws_port}/"\n'
                'ZYNKO_TRUSTED_HTTPS_PROXIES="127.0.0.1"\nZYNKO_PLATFORM_TENANT_ID="1"\nZYNKO_INSTITUTIONAL_TENANT_UUID="db3ff951-e88a-4631-a664-0321dfa24982"\n',
                encoding="utf-8")
            env_file.chmod(0o600)
            router = path / "router.php"
            router.write_text(
                "<?php\nsession_save_path(__DIR__.'/sessions');\n"
                "ini_set('error_log', __DIR__.'/php.log');\nerror_reporting(E_ALL);\nreturn false;\n",
                encoding="utf-8")
            with (path / "server.log").open("w+") as log, (path / "websocket.log").open("w+") as ws_log:
                app_env=dict(os.environ, ZYNKO_ENV_FILE=str(env_file))
                server = subprocess.Popen(
                    [args.php, "-d", "display_errors=0", "-d", "log_errors=1",
                     "-S", address, "-t", str(app / "public"), str(router)],
                    cwd=app, env=app_env,
                    stdout=log, stderr=subprocess.STDOUT)
                websocket = None
                completed = False
                try:
                    if args.edge:
                        websocket = subprocess.Popen([args.php, "websocket/server.php"], cwd=app,
                            env=app_env, stdout=ws_log, stderr=subprocess.STDOUT)
                    def run_qa(*params):
                        return subprocess.check_output([args.php, *params], cwd=app,
                            env=app_env).decode()

                    exercise(origin, password, secret, app_key, args, sql, run_qa, path)
                    assert sql("SELECT body FROM messages WHERE tenant_id=2 AND id=5;") == "QA secreto ajeno"
                    completed = True
                finally:
                    server.terminate()
                    server.wait(timeout=10)
                    if websocket is not None:
                        websocket.terminate()
                        websocket.wait(timeout=10)
                        ws_log.seek(0)
                        socket_log=ws_log.read()
                        assert "PHP Fatal" not in socket_log, socket_log
                    log.seek(0)
                    php_log = path / "php.log"
                    lines = log.read().splitlines()
                    if php_log.exists():
                        lines.extend(php_log.read_text(encoding="utf-8", errors="replace").splitlines())
                    diagnostics = [line.strip() for line in lines if re.search(
                        r"PHP (?:Fatal|Warning|Notice|Deprecated|Parse)|ZYNKO inbox (?:list|read|render)", line)]
                    if diagnostics:
                        print("\n".join(diagnostics), flush=True)
                    if not args.expect_failure and not args.expect_echo_misroute:
                        expected = [line for line in diagnostics if re.search(
                            r"ZYNKO inbox render: PDOException .*SQLSTATE 42S02 driver 1146", line)]
                        if (completed and len(expected) != 1) or len(diagnostics) != len(expected):
                            raise AssertionError("Unexpected PHP diagnostics or missing injected failure")
    finally:
        sql(f"DROP DATABASE {db_name};", False)


def exercise(origin, password, secret, app_key, args, sql, run_qa, path):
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
    def webhook(field, key, events):
        payload = json.dumps({"object": "whatsapp_business_account", "entry": [{"id": "100000001",
            "changes": [{"field": field, "value": {"messaging_product": "whatsapp",
                "metadata": {"phone_number_id": "100000002"}, key: events}}]}]}).encode()
        signature = "sha256=" + hmac.new(secret.encode(), payload, hashlib.sha256).hexdigest()
        return payload, signature

    def deliver(payload, signature):
        return request("provider-webhook.php", payload, {"Content-Type": "application/json",
                                                        "X-Hub-Signature-256": signature})

    def message(external_id, body, *, echo=False, at=None):
        return {"to" if echo else "from": "15555550102", "id": external_id,
                "timestamp": str(int(time.time()) if at is None else at), "type": "text", "text": {"body": body}}

    payload, signature = webhook("messages", "messages", [message("wamid.qa_signed_ingress", "QA entrada firmada")])
    for attempt in range(2):
        status, _ = deliver(payload, signature)
        assert status == 200, f"Signed ingress failed, HTTP {status}"
    inbound_id = sql("SELECT id FROM messages WHERE external_message_id='wamid.qa_signed_ingress';")
    status, reply = request("?page=inbox", {"action": "message_send", "csrf": form_token,
        "conversation_id": 1, "quote_message_id": inbound_id, "body": "QA respuesta citada de Bandeja"},
        {"X-ZYNKO-AJAX": "1"})
    reply_id = int(json.loads(reply)["data"]["message_id"])
    assert status == 200 and sql(f"""SELECT CONCAT(m.status,':',t.origin,':',t.quoted_provider_id)
        FROM messages m JOIN inbox_message_trace t ON t.message_id=m.id AND t.tenant_id=m.tenant_id
        WHERE m.id={reply_id};""") == "failed:agent:wamid.qa_signed_ingress"
    sql("""
        INSERT IGNORE INTO subscription_plans(code,name,allowed_channels_json) VALUES('api_only','QA API',JSON_ARRAY('whatsapp'));
        UPDATE tenant_subscriptions s JOIN subscription_plans p ON p.code='api_only' SET s.plan_id=p.id WHERE s.tenant_id=1;
        INSERT INTO channel_verified_phones(phone,channel_id,tenant_id) VALUES('50489136844',1,1);
        UPDATE channels SET settings_json=JSON_SET(settings_json,'$.attention_mode','nivo') WHERE id=1;
    """)
    sql("""INSERT INTO channels(id,tenant_id,uuid,type,name,status,external_account_id,settings_json)
           VALUES(4,1,UUID(),'messenger','Messenger QA','connected','111100000',JSON_OBJECT('attention_mode','human'));""")
    stamp=(int(time.time())-20)*1000
    event_base={"sender":{"id":"987654321"},"recipient":{"id":"111100000"},"timestamp":stamp}
    def messenger(event):
        body=json.dumps({"object":"page","entry":[{"id":"111100000","messaging":[{**event_base,**event}]}]}).encode()
        sig="sha256="+hmac.new(secret.encode(),body,hashlib.sha256).hexdigest()
        assert deliver(body,sig)[0]==200
    for _ in range(2):
        messenger({"message":{"mid":"m.qa01","text":"QA Page inbound"}})
        messenger({"timestamp":stamp+1000,"sender":event_base["recipient"],"recipient":event_base["sender"],
                   "message":{"is_echo":True,"mid":"m.qa02","text":"QA Page echo"}})
        messenger({"timestamp":stamp+2000,"postback":{"mid":"m.qa03","title":"QA Page choice"}})
        messenger({"delivery":{"mids":["m.qa02"]},"timestamp":stamp+3000})
        messenger({"read":{"watermark":stamp+4000},"timestamp":stamp+4000})
    origins=sql("""SELECT CONCAT(m.direction,':',t.origin,':',m.status) FROM messages m
       JOIN inbox_message_trace t ON t.message_id=m.id JOIN conversations c ON c.id=m.conversation_id
       WHERE c.channel_id=4 AND c.tenant_id=1 AND c.api_only=0 ORDER BY t.sent_utc""")
    assert origins.splitlines()==["in:messenger_live:received","out:messenger_echo:read","in:messenger_live:received"],origins
    messenger({"message":{"mid":"m.qa04","text":"QA Messenger media","reply_to":{"mid":"m.qa02"},
                          "attachments":[{"type":"image","payload":{"url":"https://qa.fbcdn.net/synthetic.jpg"}}]}})
    messenger_cid=sql("SELECT id FROM conversations WHERE channel_id=4 LIMIT 1")
    status,snapshot=request("?page=inbox&conversation="+messenger_cid+"&inbox_snapshot=1")
    assert status==200 and 'qa.fbcdn.net' not in snapshot and 'channel-media.php' in snapshot
    quoted=next(m for m in json.loads(snapshot)['data']['messages'] if m['body']=='QA Messenger media')
    assert quoted['quote'] and 'QA Page echo' in str(quoted['quote'])
    assert sql("SELECT COUNT(*) FROM channel_media_assets WHERE channel_id=4 AND tenant_id=1")=="1"
    print("OK Messenger signed HTTP messages, echo, postback, delivery, read, repeated events on institutional API subscription",flush=True)
    status,channels=request("?page=channels")
    assert status==200 and "Messenger QA" in channels and "Todos los módulos y canales" in channels
    print(run_qa(str(ROOT / "tests/link-qa.php")),flush=True)
    echo = message("wamid.qa_business", "QA salida WhatsApp Business", echo=True)
    echo["context"] = {"id": "wamid.qa_signed_ingress"}
    payload, signature = webhook("smb_message_echoes", "message_echoes", [echo])
    worker = """require 'app/Services/MetaCoexistenceInbox.php';
        require 'app/Support/DeploymentHealth.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        $db=ZynkoDeploymentHealth::database($env);
        echo json_encode((new MetaCoexistenceInbox($db,getcwd(),$env))->run());"""
    for attempt in range(2):
        assert deliver(payload, signature)[0] == 200
        result = json.loads(run_qa("-r", worker))
        assert result == {"processed": (1 - attempt if args.expect_echo_misroute else 0), "retried": 0, "blocked": 0}, result
    destination = sql("SELECT CONCAT(conversation_id,':',direction,':',sender_type) FROM messages WHERE external_message_id='wamid.qa_business';")
    if args.expect_echo_misroute:
        assert destination == "8:out:system", destination
        print("Reproduced: echo marked done in Coexistence and persisted to the independent API thread")
        return
    assert destination == "1:out:system", destination
    assert sql("SELECT COUNT(*) FROM messages WHERE conversation_id=8 OR sender_type='bot';") == "0"
    routes = sql("SELECT details_json FROM channel_webhook_batches WHERE reason='echo_processed';").splitlines()
    assert routes and json.loads(routes[0])["worker"]=="webhook"
    assert json.loads(routes[0])["queue_ms"] is not None
    assert sum(json.loads(route)["routing"].get("echo_inbox_existing", 0) for route in routes) == 1, routes
    statuses = [{"id": "wamid.qa_business", "status": "delivered", "timestamp": str(int(time.time()))}]
    assert deliver(*webhook("messages", "statuses", statuses))[0] == 200
    assert sql("SELECT status FROM messages WHERE external_message_id='wamid.qa_business';") == "delivered"
    mid = sql("SELECT id FROM messages WHERE external_message_id='wamid.qa_business';")
    sql(f"UPDATE messages SET conversation_id=8 WHERE id={mid}")
    for params in [[f"--message={mid}","--from=8","--to=1"],["--message=8","--estimate-utc=2024-12-14 03:47:00"]]:
        command=["bin/inbox-recover-clock.php","--tenant=1","--channel=1",*params]
        plan=json.loads(run_qa(*command))
        assert plan["result"]=="preview"
        for state in ["applied","unchanged"]:
            assert json.loads(run_qa(*command,"--apply","--confirm="+plan["confirm"]))["result"]==state
    assert sql(f"SELECT conversation_id FROM messages WHERE id={mid}")=="1"
    assert len(json.loads(run_qa("bin/inbox-recover-clock.php","--tenant=1","--channel=1","--ids=7,8,9")))==3
    # A competing processor holds the actual application lock. Preserve work and resume once.
    from concurrent.futures import ThreadPoolExecutor
    with ThreadPoolExecutor(3) as pool:
        lock = pool.submit(sql, "SELECT GET_LOCK('zynko_meta_coexistence_inbox',0),SLEEP(3);")
        for _ in range(20):
            if sql("SELECT IS_USED_LOCK('zynko_meta_coexistence_inbox') IS NOT NULL;") == "1":
                break
        else:
            raise AssertionError("Lock fixture unavailable")
        retry = webhook("smb_message_echoes","message_echoes",[message("wamid.qa_retry","QA queued echo",echo=True)])
        assert deliver(*retry)[0]==200
        assert sql("SELECT COUNT(*) FROM meta_coexistence_inbox WHERE state='queued' AND payload_ciphertext IS NOT NULL;")=="1"
        lock.result()
        workers=[pool.submit(run_qa,"-r",worker) for _ in range(2)]
        assert sum(json.loads(w.result()).get("processed",0) if w.result().strip()!="[]" else 0 for w in workers)==1
    assert deliver(*retry)[0]==200
    assert sql("SELECT COUNT(*) FROM messages WHERE external_message_id='wamid.qa_retry' AND direction='out';")=="1"
    assert sql("SELECT COUNT(*) FROM meta_coexistence_inbox WHERE state<>'done' OR payload_ciphertext IS NOT NULL;")=="0"
    print("OK concurrent lock, durable fallback, selective move, estimated evidence and replay",flush=True)
    sql("""UPDATE tenant_subscriptions s JOIN subscription_plans p ON p.code='pro' SET s.plan_id=p.id WHERE s.tenant_id=1;
        UPDATE channels SET settings_json=JSON_SET(settings_json,'$.attention_mode','human') WHERE id=1;""")

    # Same fixture name and ID but a non-matching server binding must have commercial limits.
    sql("""UPDATE tenants SET uuid=UUID() WHERE id=1;
        UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('whatsapp') WHERE code='pro';""")
    status,limited=request("?page=channels")
    assert status==200 and 'data-channel-type="messenger"' not in limited and 'Messenger QA' not in limited
    page_cid=sql("SELECT id FROM conversations WHERE channel_id=4 LIMIT 1")
    assert 'QA Page inbound' not in request("?page=inbox&conversation="+page_cid)[1]
    assert 'QA Page inbound' not in request("?page=inbox&inbox_snapshot=1&conversation="+page_cid)[1]
    messenger({"message":{"mid":"m.denied","text":"QA blocked"}})
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA blocked'")=="0"
    assert "channel_plan" in sql("SELECT details_json FROM channel_webhook_batches WHERE channel_id=4 ORDER BY id DESC LIMIT 1")
    sql("""UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('messenger') WHERE code='pro';""")
    status,limited=request("?page=channels")
    assert status==200 and 'data-channel-type="whatsapp"' not in limited and 'data-channel-type="messenger"' in limited
    assert 'class="channel-validate" data-id="4"' in limited and 'class="channel-config" data-channel="messenger"' not in limited
    sql("""UPDATE tenants SET uuid='db3ff951-e88a-4631-a664-0321dfa24982' WHERE id=1;
        UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat','whatsapp','messenger','instagram') WHERE code='pro';""")
    print("OK commercial allowlists, direct Inbox, snapshot, webhook denied and server binding restored",flush=True)
    from datetime import datetime, timezone
    epoch = int(datetime(2024, 12, 14, 3, 11, 21, tzinfo=timezone.utc).timestamp())
    payload, signature = webhook("messages", "messages", [message("wamid.qa_untraced", "QA fecha recuperable", at=epoch)])
    (path / "clock-event.json").write_bytes(payload)
    (path / "clock-event.sig").write_text(signature, encoding="ascii")
    command = ["bin/inbox-recover-clock.php", "--tenant=1", "--channel=1",
               "--event-file=" + str(path / "clock-event.json"), "--signature-file=" + str(path / "clock-event.sig")]
    untraced_id=sql("SELECT id FROM messages WHERE external_message_id='wamid.qa_untraced'")
    assert json.loads(run_qa(*command,"--only-id=1","--apply"))["results"]==[]
    command.append("--only-id="+untraced_id)
    for flags, state in [([], "eligible"), (["--apply"], "recovered"), (["--apply"], "verified")]:
        assert json.loads(run_qa(*command, *flags))["results"][0]["result"] == state
    unverified = sql("SELECT COUNT(*) FROM inbox_message_trace WHERE message_id=8;")
    assert unverified=="0",repr(unverified)
    assert sql("SELECT sent_at FROM messages WHERE id=9;") == "2024-12-14 03:11:21"
    status, updated = request("?page=inbox&conversation=1&inbox_snapshot=1")
    assert status == 200 and updated.count("QA entrada firmada") >= 1
    rows = json.loads(updated)["data"]["messages"]
    assert [m["id"] for m in rows if m["id"] in (7, 8, 9)] == [9, 7, 8]
    assert [m["sent_at"] for m in rows if m["id"] in (7, 9)] == ["2024-12-13 21:11:21", "2024-12-13 21:46:10"]
    assert sum(m["body"] == "QA entrada firmada" for m in rows) == 1
    assert sum(m["origin"] == "whatsapp_business" and m["quote"] and m["status"] == "delivered" for m in rows if m["quote"]) == 1
    print("OK authenticated HTML, quoted reply, signed ingress, deduplicated echo, delivery, historical recovery and isolation", flush=True)
    if args.edge:
        event, signature = webhook("messages", "messages", [message("wamid.qa_live_scroll", "QA entrada durante lectura")])
        echoes = []
        for i in range(20):
            body, sig = webhook("smb_message_echoes", "message_echoes",
                                [message(f"wamid.qa_speed_{i}", f"Speed QA #{i:02d}", echo=True)])
            echoes.append({"body": body.decode(), "signature": sig})
        subprocess.run(["node", str(ROOT / "tests/inbox-edge.mjs"), args.edge, origin,
                        str(args.evidence or "")], input=json.dumps({"password": password, "echoes": echoes,
                        "incoming": {"body": event.decode(), "signature": signature}}),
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
