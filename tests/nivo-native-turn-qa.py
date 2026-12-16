"""Directed signed native continuity QA on the disposable ZYNKO fixture."""
import hashlib
import hmac
import json
import secrets
import time
import urllib.error
import urllib.request


def check(origin, sql, env_file, tls):
    secret = secrets.token_hex(32)
    profile = {"secret": secret, "ip": "127.0.0.1", "domain": "continuity.example.invalid",
               "application": "izzy_enterprise", "product": "IZZY", "continuity": True,
               "companies": {"qa": 1, "foreign": 2},
               "modules": {"facturas": "Facturación", "clientes": "Clientes"},
               "tools": {"facturas": {"invoice.balance": "facturas:read"}}}
    with env_file.open("a", encoding="utf-8") as env:
        env.write("ZYNKO_NATIVE_HELP_INSTALLATIONS=" +
                  json.dumps({"qa-a": profile, "qa-b": profile | {"application": "other_app"}}, ensure_ascii=False) + "\n")
    sql("""INSERT INTO webchat_widgets(id,tenant_id,public_key) VALUES(301,1,REPEAT('a',40)),(302,2,REPEAT('b',40));
           INSERT INTO webchat_installations(tenant_id,widget_id,installation_key,domain)
             VALUES(1,301,REPEAT('c',40),'continuity.example.invalid'),(2,302,REPEAT('d',40),'continuity.example.invalid');
           INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
             SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='pro';
           INSERT INTO nivo_solutions(id,tenant_id,name,code) VALUES(301,1,'IZZY','izzy');
           INSERT INTO nivo_solution_modules(id,tenant_id,solution_id,name) VALUES(301,1,301,'Facturación');
           INSERT INTO knowledge_sources(tenant_id,solution_id,module_id,name,source_type,content,status,approval_status)
             VALUES(1,301,301,'Crear facturas','text','Para crear una factura, abra el formulario de Facturación.\nSiguiente paso: Seleccione el cliente.','ready','approved');""")
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=tls))
    base = {"company": "qa", "actor": 41, "module": "facturas", "permission": "facturas:read",
            "session": secrets.token_hex(16), "tool_permissions": ["facturas:read"]}

    def send(values, installation="qa-a", path="v1/native/turn", signing_path=None):
        raw = json.dumps(base | values).encode()
        at = str(int(time.time()))
        signature = hmac.new(bytes.fromhex(secret), f"POST\n{signing_path or path}\n{installation}\n{at}\n".encode()+raw, hashlib.sha256).hexdigest()
        request = urllib.request.Request(origin+"api.php?r="+path, data=raw, headers={
            "Content-Type": "application/json", "X-Zynko-Native-Installation": installation,
            "X-Zynko-Native-Time": at, "X-Zynko-Native-Signature": signature})
        try:
            result = client.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            result = error
        with result:
            envelope=json.load(result)
            return result.status,envelope.get("data", {}) if result.status==200 else envelope.get("error", {})

    def ok(values):
        status, data = send(values)
        assert status == 200, (status, data)
        return data

    first = ok({"mode": "operation", "tool": "invoice.balance", "question": "Saldo de factura 123"})
    assert first["status"] == "dispatch"
    pending = ok({"mode": "result", "context": first["context"], "outcome": "ambiguous"})
    assert pending["pending"] == "reference" and pending["revision"] == 2
    assert ok({"mode": "auto", "context": pending["context"], "question": "no recuerdo"})["pending"] == "reference"
    complete_folio = "000-001-01-000123"
    resolved = ok({"mode": "auto", "context": pending["context"], "question": complete_folio})
    assert (resolved["kind"], resolved["tool"], resolved["reference"]) == ("operation", "invoice.balance", complete_folio)
    failure = ok({"mode": "result", "context": resolved["context"], "outcome": "unavailable"})
    assert failure["outcome"] == "unavailable"
    retry = ok({"mode": "operation", "tool": "invoice.balance", "question": complete_folio, "context": failure["context"]})
    done = ok({"mode": "result", "context": retry["context"], "outcome": "ok", "reference": complete_folio})
    assert ok({"mode": "operation", "tool": "invoice.balance", "question": "¿Y el saldo?", "use_last_reference": True,
               "context": done["context"]})["reference"] == complete_folio
    procedure = ok({"mode": "procedure", "question": "¿Cómo crear una factura?", "context": done["context"]})
    assert procedure["kind"] == "procedure" and procedure["answer"]["sources"]
    follow = ok({"mode": "procedure", "question": "¿Qué sigue?", "context": procedure["context"]})
    assert follow["answer"]["reply"] == "Seleccione el cliente.", follow
    assert ok({"mode": "procedure", "question": complete_folio, "context": follow["context"]})["status"] == "consumer_action_required"
    reset = ok({"mode": "reset", "context": pending["context"]})
    assert ok({"mode": "auto", "question": complete_folio, "context": reset["context"]})["pending"] == "intent"
    valid_follow = {"mode": "auto", "question": complete_folio, "context": pending["context"]}
    for override in [{"actor": 42}, {"session": secrets.token_hex(16)}, {"company": "foreign"},
                     {"module": "clientes", "permission": "clientes:read"}, {"tool_permissions": []}]:
        assert send(valid_follow | override)[0] == 403, override
    assert send(valid_follow, "qa-b")[0] == 403
    assert send(valid_follow, signing_path="v1/native/help")[0] == 403
    assert send({"mode": "operation", "tool": "unknown", "question": complete_folio})[0] == 403
    status, legacy = send({"question": complete_folio}, path="v1/native/help")
    assert status == 200 and legacy["status"] == "consumer_action_required" and not legacy["sources"]
    print("OK native HTTPS: folio, pending clarification, authorized tool, reference, procedure, follow-up, denied scopes and retry")
