"""Managed private NIVO permissions, navigation and administration over isolated QA HTTPS."""
import hashlib
import hmac
import http.cookiejar
import http.server
import json
import re
import secrets
import time
import threading
import urllib.error
import urllib.parse
import urllib.request


def owner_read(reference):
    """Controlled consumer API. No upstream service or data is contacted."""
    token = secrets.token_hex(20)

    class OwnerAPI(http.server.BaseHTTPRequestHandler):
        def do_GET(self):
            if self.headers.get("Authorization") != "Bearer " + token:
                self.send_error(403)
                return
            if self.path != "/invoices/FA-34/balance":
                self.send_error(404)
                return
            self.send_response(200)
            self.send_header("Content-Type", "application/json")
            self.end_headers()
            self.wfile.write(b'{"reference":"FA-34","balance":125.5,"currency":"HNL"}')

        def log_message(self, *args):
            pass

    with http.server.ThreadingHTTPServer(("127.0.0.1", 0), OwnerAPI) as server:
        worker = threading.Thread(target=server.serve_forever, daemon=True)
        worker.start()
        try:
            req = urllib.request.Request("http://127.0.0.1:"+str(server.server_port)+"/invoices/"+
                urllib.parse.quote(reference,safe="")+"/balance",headers={"Authorization":"Bearer "+token})
            adapter = urllib.request.build_opener(urllib.request.ProxyHandler({}))
            with adapter.open(req, timeout=5) as response:
                return json.load(response)
        finally:
            server.shutdown()
            worker.join()


def check(origin, tls, sql, env_file, password, password_hash):
    secret = secrets.token_hex(32)
    other_secret = secrets.token_hex(32)
    entry = {"managed": True, "continuity": True, "application": "izzy_enterprise", "product": "IZZY QA",
             "ip": "127.0.0.1", "secret": secret, "companies": {"qa": 1, "other": 2},
             "modules": {"facturas": "Facturación QA", "clientes": "Clientes QA"},
             "tools": {"facturas": {"invoice.balance": "invoice:read", "invoice.private": "internal:read"},
                       "clientes": {"customer.search": "customer:read"}}}
    with env_file.open("a", encoding="utf-8") as env:
        env.write("ZYNKO_NATIVE_HELP_INSTALLATIONS=" + json.dumps({"qa-universal": entry,
            "qa-other": entry | {"application": "cami", "product":"CAMI QA", "secret": other_secret, "companies": {"qa": 1}},
            "qa-browser": entry}, ensure_ascii=False) + "\n")
    sql(f"""UPDATE tenant_users SET role_code='owner',is_owner=1 WHERE tenant_id=1 AND user_id=1;
        INSERT INTO users(id,uuid,name,email,password_hash,email_verified_at)
          VALUES(61,UUID(),'Agente NIVO QA','nivo-agent@example.invalid','{password_hash}',NOW());
        INSERT INTO tenant_users(tenant_id,user_id,role_code) VALUES(1,61,'agent');
        INSERT INTO nivo_solutions(id,tenant_id,name,code) VALUES(451,1,'IZZY QA','izzy_qa');
        INSERT INTO nivo_solution_modules(id,tenant_id,solution_id,name)
          VALUES(451,1,451,'Facturación QA'),(452,1,451,'Clientes QA');
        INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,content,status,approval_status)
          VALUES(1,451,452,'Crear clientes QA','text','Para registrar un cliente, abra Clientes y pulse Nuevo.','ready','approved');""")
    headers = {"X-ZYNKO-AJAX": "1", "Accept": "application/json"}

    def client():
        return urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=tls),
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(browser, path, body=None, extra=None):
        req = urllib.request.Request(origin + path, body, extra or {})
        try:
            result = browser.open(req, timeout=15)
        except urllib.error.HTTPError as error:
            result = error
        with result:
            return result.status, result.read().decode("utf-8")

    def login(email):
        browser = client()
        _, page = request(browser, "?page=login")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        status, _ = request(browser, "?page=login", urllib.parse.urlencode({"action": "login", "csrf": csrf,
            "email": email, "password": password}).encode())
        assert status == 200
        return browser

    api = client()
    owner = login("inbox@example.invalid")
    page_path = "?page=integrations&connections=1"
    status, page = request(owner, page_path)
    assert status == 200 and 'id="nivo-private"' in page and "qa-universal" in page and secret not in page
    csrf = re.search(r'id="nivo-private".*?name="csrf" value="([^"]+)"', page, re.S)[1]
    visitor = client()
    for language,title in [("es","NIVO privado: aplicaciones y herramientas"),("en","Private NIVO: applications and tools")]:
        request(visitor,"?action=public_lang&lang="+language)
        _, public = request(visitor,"?page=home")
        assert title in public and "qa-universal" not in public
        request(owner,"?action=lang&lang="+language+"&page=documentation")
        _, admin = request(owner,"?page=documentation")
        assert title in admin and "connections=1#nivo-private" in admin

    def policy(browser=owner, ref="qa-universal", revision=0, action="nivo_policy", token=csrf, grants=None):
        selected = ["nivo:facturas", "nivo:facturas:invoice.balance", "nivo:clientes", "nivo:clientes:customer.search"] if grants is None else grants
        body = {"action": "integration_connection_change", "operation": action, "csrf": token,
                "installation_ref": ref, "revision": revision, "enabled": 1, "nivo_grants[]": selected}
        status, raw = request(browser, page_path, urllib.parse.urlencode(body,doseq=True).encode(), headers)
        return status, json.loads(raw)

    assert policy(token="invalid")[0] >= 400
    assert policy(browser=login("nivo-agent@example.invalid"))[0] == 403
    assert policy(grants=["nivo:facturas", "nivo:facturas:unknown"])[0] == 422
    assert policy()[1]["ok"] and policy()[0] == 422
    assert policy(ref="qa-other")[1]["ok"]
    session = secrets.token_hex(16)

    def send(fields=None, module="facturas", path="v1/native/turn", install="qa-universal", key=secret, method_scope=None):
        base = {"company": "qa", "actor": 51, "session": session, "module": module, "permission": module+":read",
                "tool_permissions": ["invoice:read", "internal:read", "customer:read"]}
        raw = json.dumps(base | (fields or {})).encode()
        now = str(int(time.time()))
        signature = hmac.new(bytes.fromhex(key), f"POST\n{method_scope or path}\n{install}\n{now}\n".encode()+raw, hashlib.sha256).hexdigest()
        status, response = request(api,"api.php?r="+path,raw,{"Content-Type":"application/json",
            "X-Zynko-Native-Installation":install,"X-Zynko-Native-Time":now,"X-Zynko-Native-Signature":signature})
        return status, json.loads(response)["data"]

    def ok(fields=None, **kwargs):
        status, data = send(fields, **kwargs)
        assert status == 200, (status,data,fields,kwargs)
        return data

    discovery = ok(path="v1/native/capabilities")
    assert discovery["tools"] == [{"code":"invoice.balance","permission":"invoice:read"}]
    assert discovery["diagnostic"] == {"policy_revision":1,"knowledge":"missing","owner_api":"not_checked"}
    assert ok(module="clientes",path="v1/native/capabilities")["diagnostic"]["knowledge"] == "approved"
    restricted = ok({"tool_permissions":[]},path="v1/native/capabilities")
    assert restricted["tools"] == [] and "operation" not in restricted["modes"]
    assert send({"permission":"wrong:read"},path="v1/native/capabilities")[0] == 403
    assert send(path="v1/native/capabilities",method_scope="v1/native/turn")[0] == 403
    assert send({"company":"other"},path="v1/native/capabilities")[0] == 403
    assert send({"mode":"operation","question":"Factura 34","tool":"invoice.private"})[0] == 403
    dispatch = ok({"mode":"operation","question":"Factura 34","tool":"invoice.balance"})
    pending = ok({"mode":"result","context":dispatch["context"],"outcome":"ambiguous"})
    assert pending["pending"] == "reference"
    chat = ok({"question":"Muchas gracias","context":pending["context"]})
    assert chat["kind"] == "general" and chat["answer"]["reply"] == "Con gusto."
    assert send({"mode":"navigate","context":chat["context"],"actor":52},module="clientes")[0] == 403
    assert send({"mode":"navigate","context":chat["context"]},module="clientes",install="qa-other",key=other_secret)[0] == 403
    switched = ok({"mode":"navigate","context":chat["context"]},module="clientes")
    assert switched["kind"] == "navigation" and switched["pending"] is None
    assert send({"mode":"result","context":chat["context"],"outcome":"ok"},module="clientes")[0] == 403
    customer = ok({"mode":"procedure","context":switched["context"],"question":"¿Cómo registrar un cliente?"},module="clientes")
    assert customer["kind"] == "procedure" and customer["answer"]["sources"] == ["Crear clientes QA"]
    restored = ok({"mode":"navigate","context":customer["context"],"resume_context":chat["context"]})
    assert restored["pending"] == "reference"
    assert send({"mode":"navigate","context":customer["context"],"resume_context":chat["context"],"tool_permissions":[]})[0] == 403
    folio = ok({"question":"FA-34","context":restored["context"]})
    assert folio["tool"] == "invoice.balance" and folio["reference"] == "FA-34"
    data = owner_read(folio["reference"])
    assert data == {"reference":"FA-34","balance":125.5,"currency":"HNL"}
    result = ok({"mode":"result","context":folio["context"],"outcome":"ok","reference":data["reference"]})
    assert result["outcome"] == "ok" and "balance" not in result
    assert policy(revision=1,grants=["nivo:facturas"])[1]["ok"]
    assert send({"mode":"result","context":folio["context"],"outcome":"ok"})[0] == 403
    assert ok(path="v1/native/capabilities")["tools"] == []
    assert send(module="clientes",path="v1/native/capabilities")[0] == 403
    assert policy(action="nivo_revoke",revision=2)[1]["ok"]
    assert send(path="v1/native/capabilities")[0] == 403 and policy(revision=3)[0] == 422
    print("OK NIVO Universal HTTPS: CSRF, tenant roles, discovery, general, procedural, module navigation, controlled owner API, permission withdrawal, revocation",flush=True)
