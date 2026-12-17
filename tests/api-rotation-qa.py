"""Targeted API regression loaded by inbox-http.py."""
import hashlib
import http.client
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import re
import secrets
import ssl
import subprocess
from concurrent.futures import ThreadPoolExecutor
from contextlib import contextmanager
from threading import Barrier, Thread
from urllib.parse import urlencode


@contextmanager
def tls_origin(path, openssl, backends, consumer_mode=False, monitor_delay=None):
    cert, key = path / "tls.crt", path / "tls.key"
    config = path / "openssl.cnf"
    config.write_text("[req]\ndistinguished_name=dn\n[dn]\n", encoding="ascii")
    names = "DNS:zynko.test,DNS:zynkocloud.app" if consumer_mode else "DNS:zynko.test"
    if monitor_delay is not None:
        names += ",IP:127.0.0.1"
    subprocess.run([openssl, "req", "-config", str(config), "-x509", "-newkey", "rsa:2048", "-nodes",
        "-subj", "/CN=zynko.test", "-addext", "subjectAltName="+names,
        "-days", "2", "-keyout", str(key), "-out", str(cert)],
        stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE, check=True)

    class Proxy(BaseHTTPRequestHandler):
        def do_GET(self):
            self.relay()

        do_POST = do_GET
        do_HEAD = do_GET

        def log_message(self, *args):
            pass

        def relay(self):
            idx = int(self.headers.get("X-QA-Worker", "0"))
            request = http.client.HTTPConnection(backends[idx], timeout=25)
            payload = self.rfile.read(int(self.headers.get("Content-Length", "0")))
            excluded = {"connection", "x-forwarded-proto", "x-qa-worker", "x-qa-lose-ack"}
            headers = {k: v for k, v in self.headers.items() if k.lower() not in excluded}
            headers["X-Forwarded-Proto"] = "https"
            try:
                request.request(self.command, self.path, payload if self.command == "POST" else None, headers)
                result = request.getresponse()
                content = result.read()
                if monitor_delay is not None:
                    monitor_delay()
                if consumer_mode and self.headers.get("User-Agent") == "Zynko-QA-Lose-Ack" and result.status == 202:
                    self.send_response(502)
                    self.send_header("Content-Length", "0")
                    self.end_headers()
                    return
                self.send_response(result.status)
                for header, value in result.getheaders():
                    if header.lower() not in ("connection", "server", "date", "content-length", "transfer-encoding"):
                        self.send_header(header, value)
                self.send_header("Content-Length", str(len(content)))
                self.end_headers()
                if self.command != "HEAD":
                    try:
                        self.wfile.write(content)
                    except (BrokenPipeError, ConnectionResetError, ssl.SSLEOFError):
                        if monitor_delay is None:
                            raise
            finally:
                request.close()

    with ThreadingHTTPServer(("127.0.0.1", 0), Proxy) as proxy:
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ctx.load_cert_chain(cert, key)
        proxy.socket = ctx.wrap_socket(proxy.socket, server_side=True)
        thread = Thread(target=proxy.serve_forever, daemon=True)
        thread.start()
        try:
            host = "127.0.0.1" if monitor_delay is not None else "zynko.test"
            yield f"https://{host}:{proxy.server_port}/", ssl.create_default_context(cafile=str(cert))
        finally:
            proxy.shutdown()
            thread.join()


def seed(sql):
    values = {}
    scopes = ["channels:read", "whatsapp:send", "whatsapp:bulk", "whatsapp:status",
              "messages:send", "messages:bulk", "messages:receive"]
    sql("""UPDATE tenant_users SET role_code='owner',is_owner=1 WHERE tenant_id=1 AND user_id=1;
        INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
        SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='pro';
        INSERT INTO channels(id,tenant_id,uuid,type,name,status) VALUES
        (4,1,UUID(),'whatsapp','Other WhatsApp QA','connected'),
        (5,1,UUID(),'messenger','Messenger QA','connected');""")
    for label, ident, tenant, channel in [
        ("root", 40, 1, "NULL"), ("other_app", 41, 1, "NULL"), ("other_tenant", 42, 2, "NULL"),
        ("probe", 43, 1, "1"),
    ]:
        granted = ["health:read"] if label == "probe" else scopes
        prefix = "zk_" + secrets.token_hex(5)
        token = f"{prefix}.{secrets.token_hex(24)}"
        digest = hashlib.sha256(token.encode()).hexdigest()
        sql(f"""INSERT INTO api_keys(id,tenant_id,uuid,name,key_prefix,key_hash,scopes_json,expires_at,channel_id)
          VALUES({ident},{tenant},UUID(),'Aplicación QA','{prefix}','{digest}','{json.dumps(granted)}',NOW()+INTERVAL 7 DAY,{channel});
          INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json,rate_limit_per_minute)
          VALUES({ident},{tenant},JSON_ARRAY('127.0.0.1'),1000);""")
        values[label] = token
    sql("""INSERT INTO api_message_history(tenant_id,api_key_id,channel_id,message_id,destination,delivery_mode)
        VALUES(1,40,1,2,'15555550102','inbox');
        INSERT INTO api_request_logs(tenant_id,api_key_id,endpoint,idempotency_key,http_status,payload_hash)
        VALUES(1,40,'v1/messages/send','legacy-raw',202,
               SHA2('{"channel_id":1,"to":"15555550102","message":"QA legacy raw"}',256));
        INSERT INTO api_idempotency(tenant_id,idempotency_key,response_json,http_status)
        SELECT 1,'legacy-raw',JSON_OBJECT('ok',true,'data',
            JSON_OBJECT('conversation_id',1,'message_uuid',uuid,'status','delivered')),202 FROM messages WHERE id=2;""")
    return values


def check(request, sql, password, credentials):
    root, other_app, other_tenant = (credentials[key] for key in ("root","other_app","other_tenant"))

    def api(token, route, status, query=None, data=None, idem=None, worker=0):
        query = urlencode({"r": route, **(query or {})})
        headers = {"Authorization": f"Bearer {token}", "Accept": "application/json", "X-QA-Worker": str(worker)}
        if data is not None:
            headers["Content-Type"] = "application/json"
        if idem is not None:
            headers["Idempotency-Key"] = idem
        actual, body = request(f"api.php?{query}", json.dumps(data).encode() if data is not None else None, headers)
        assert actual == status, (route, actual, status, body[:400])
        return json.loads(body).get("data", {})

    def recover(token, operation, channel, idem, status=200):
        return api(token, "v1/requests/status", status,
                   {"operation": operation, "channel_id": channel}, idem=idem)

    def rotate(ident, repeat=False):
        _, page = request("?page=channels")
        csrf = re.search(r'name="zynko-identity-csrf" content="([^"]+)"', page)[1]
        _, reauth = request("?page=security", {"action":"security_reauthenticate", "csrf":csrf,
            "current_password":password}, {"Accept":"application/json"})
        assert json.loads(reauth)["ok"], reauth
        _, page = request("?page=channels")
        csrf = re.search(r'name="zynko-identity-csrf" content="([^"]+)"', page)[1]
        _, result = request("?page=channels", {"action":"api_key_rotate","api_key_id":ident},
            {"X-ZYNKO-AJAX":"1","Accept":"application/json","X-ZYNKO-Identity-CSRF":csrf})
        value = json.loads(result)
        assert value["ok"] != repeat, value.get("message")
        return value.get("data", {})

    wa, send, bulk, receive = "v1/whatsapp/send", "v1/messages/send", "v1/messages/bulk", "v1/messages/receive"
    assert api(root, "v1/health", 200)["integration_id"] == 40
    assert api(credentials["probe"], "v1/health/functional", 200)["probe"] == "api"
    api(root, "v1/health/functional", 403)
    api(credentials["probe"], "v1/whatsapp/history", 403)
    assert {int(row["id"]) for row in api(root,"v1/channels",200)["channels"]} == {1,2,4,5}
    history = api(root, "v1/whatsapp/history", 200)
    assert history["total"] == 1 and history["messages"][0]["status"] == "delivered"
    historical_uuid = history["messages"][0]["message_uuid"]
    api(root, "v1/whatsapp/status", 200, {"message_uuid": historical_uuid})
    api(other_app, "v1/messages/status", 404, {"message_uuid": historical_uuid})
    print("OK HTTPS zynko.test authenticated health, channels, WhatsApp history and status", flush=True)

    wa_data = {"channel_id":1, "to":"15555550102", "message":"QA persistencia WhatsApp"}
    wa_uuid = api(root,wa,202,data=wa_data,idem="wa-original")["messages"][0]["message_uuid"]
    bulk_data = {"channel_id":5,"to":["qa_peer_A","qa_peer_B"],"message":"QA lote social","consent_confirmed":True}
    bulk_result = api(root,bulk,202,data=bulk_data,idem="bulk-original")
    send_data = {"channel_id":2,"to":"qa-peer","message":"QA acuse incierto"}
    msg_uuid = api(root,send,202,data=send_data,idem="lost-ack")["message_uuid"]
    recv_data = {"channel_id":2,"from":"qa-peer","message":"QA recepción idempotente"}
    api(root,receive,200,data=recv_data,idem="receive-original")
    encoded = json.dumps([40,2,send,"lost-ack"],separators=(",",":")).replace("/", r"\/")
    scope = hashlib.sha256(encoded.encode()).hexdigest()
    sql(f"""UPDATE api_idempotency SET response_json=JSON_REMOVE(response_json,'$.response'),http_status=409
        WHERE tenant_id=1 AND idempotency_key='msg:{scope}';""")

    replacement = rotate(40)
    token, ident = replacement["api_key"], int(replacement["api_key_id"])
    rotate(40, repeat=True)
    api(root, "v1/health", 401)
    api(root, wa, 401, data=wa_data, idem="wa-original")
    assert api(token, "v1/health", 200)["integration_id"] == 40
    assert api(token, "v1/whatsapp/history", 200)["total"] == 2
    assert api(token, "v1/messages/status",200,{"message_uuid":historical_uuid})["status"] == "delivered"
    legacy_data = {"channel_id":1,"to":"15555550102","message":"QA legacy raw"}
    assert api(token,send,202,data=legacy_data,idem="legacy-raw")["message_uuid"] == historical_uuid
    api(other_app,send,409,data=legacy_data,idem="legacy-raw")
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA legacy raw'") == "0"
    assert api(token,wa,202,data=wa_data,idem="wa-original")["messages"][0]["message_uuid"] == wa_uuid
    assert api(token,bulk,202,data=bulk_data,idem="bulk-original") == bulk_result
    assert recover(token,wa,1,"wa-original")["messages"][0]["message_uuid"] == wa_uuid
    assert recover(token,bulk,5,"bulk-original")["state"] == "acknowledged"
    uncertain = recover(token,send,2,"lost-ack")
    assert uncertain["state"] == "pending_or_uncertain", uncertain
    assert uncertain["messages"][0]["message_uuid"] == msg_uuid
    sql(f"UPDATE messages SET status='queued' WHERE uuid='{msg_uuid}'")
    api(token,send,409,data=send_data,idem="lost-ack")
    sql(f"UPDATE messages SET status='sent' WHERE uuid='{msg_uuid}'")
    assert api(token,send,202,data=send_data,idem="lost-ack")["message_uuid"] == msg_uuid
    api(token,receive,200,data=recv_data,idem="receive-original")
    assert recover(token,receive,2,"receive-original")["messages"][0]["status"] == "received"
    api(token,wa,409,data={**wa_data,"message":"conflict"},idem="wa-original")
    recover(token,wa,4,"wa-original",404)
    for foreign, channel, expected in [(other_app,1,404),(other_tenant,1,404)]:
        recover(foreign,wa,channel,"wa-original",expected)
        api(foreign,"v1/whatsapp/status",404,{"message_uuid":wa_uuid})
    assert api(other_app,"v1/whatsapp/history",200)["total"] == 0
    separate = api(other_app,wa,202,data=wa_data,idem="wa-original")["messages"][0]["message_uuid"]
    assert separate != wa_uuid

    second = rotate(ident)
    final, final_id = second["api_key"], int(second["api_key_id"])
    api(token,"v1/health",401)
    assert api(final,"v1/health",200)["integration_id"] == 40
    assert api(final,"v1/whatsapp/history",200)["total"] == 2
    barrier = Barrier(2)
    def same_request(worker):
        barrier.wait(timeout=5)
        return api(final,wa,202,data={**wa_data,"message":"QA concurrencia"},idem="concurrent",
                   worker=worker)["messages"][0]["message_uuid"]
    with ThreadPoolExecutor(max_workers=2) as pool:
        calls = [pool.submit(same_request,worker) for worker in range(2)]
        assert calls[0].result() == calls[1].result()
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA concurrencia'") == "1"
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA acuse incierto'") == "1"
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA recepción idempotente'") == "1"
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA lote social'") == "2"
    sql(f"UPDATE api_keys SET channel_id=4 WHERE id={final_id}")
    assert api(final,"v1/whatsapp/history",200)["total"] == 0
    recover(final,wa,1,"wa-original",403)
    sql(f"UPDATE api_keys SET channel_id=NULL,scopes_json=JSON_ARRAY('channels:read') WHERE id={final_id}")
    api(final,"v1/whatsapp/history",403)
    recover(final,wa,1,"wa-original",403)
    api(final,"v1/messages/status",403,{"message_uuid":msg_uuid})
    print("OK rotation twice, revocation, uncertain acknowledgement, concurrent deduplication, historical ownership, channel, scope and tenant isolation",flush=True)
