"""Run the existing IZZY and CAMI adapters against the isolated ZYNKO QA server."""
import hashlib
import http.cookiejar
import json
from pathlib import Path
import re
import secrets
import shutil
import urllib.request
from urllib.parse import urlencode, urlsplit
import uuid


IZZY = Path("C:/laragon/www/newizzy")
CAMI = Path("C:/laragon/www/cami-core")
SEND = "v1/whatsapp/send"


def seed(sql, password_hash):
    ddl = (IZZY / "DB_Cambios.sql").read_text(encoding="utf-8-sig")
    for table in ("api_external_connections", "api_zynko_test_sends",
                  "api_zynko_document_dispatch", "api_external_checks"):
        sql(re.search(rf"CREATE TABLE IF NOT EXISTS {table}\s*\(.*?;", ddl, re.S)[0])
    sql((CAMI/"database/migraciones/020_integraciones.sql").read_text(encoding="utf-8-sig"))
    sql(f"""UPDATE tenant_users SET role_code='owner',is_owner=1 WHERE tenant_id=1 AND user_id=1;
        INSERT INTO users(id,uuid,name,email,password_hash,email_verified_at)
        VALUES(2,UUID(),'CAMI QA','cami-owner@example.invalid','{password_hash}',NOW());
        INSERT INTO tenant_users(tenant_id,user_id,role_code,is_owner) VALUES(2,2,'owner',1);
        INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
        SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='pro';
        UPDATE channels SET type='whatsapp',settings_json=JSON_OBJECT('provider_mode','meta_cloud') WHERE id=3 AND tenant_id=2;
        INSERT INTO api_external_connections(id,nombre,proveedor,categoria,url_base,tipo_auth,canal_id,token_cifrado,activo)
        VALUES(1,'IZZY QA','ZYNKO','mensajeria','https://zynkocloud.app/api.php','bearer','1','',1);""")
    creds = {}
    for label, ident, tenant, channel, scopes in [
        ("izzy", 40, 1, 1, ["channels:read","whatsapp:send","whatsapp:status"]),
        ("cami", 41, 2, 3, ["channels:read","whatsapp:send","whatsapp:status"]),
        ("limited", 42, 2, 3, ["whatsapp:status"]),
        ("other_izzy", 43, 1, 1, ["whatsapp:status"]),
    ]:
        prefix = "zk_" + secrets.token_hex(5)
        token = f"{prefix}.{secrets.token_hex(24)}"
        digest = hashlib.sha256(token.encode()).hexdigest()
        sql(f"""INSERT INTO api_keys(id,tenant_id,uuid,name,key_prefix,key_hash,scopes_json,expires_at,channel_id)
          VALUES({ident},{tenant},UUID(),'{label} QA','{prefix}','{digest}','{json.dumps(scopes)}',NOW()+INTERVAL 7 DAY,{channel});
          INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json,rate_limit_per_minute)
          VALUES({ident},{tenant},JSON_ARRAY('127.0.0.1'),1000);""")
        creds[label] = token
    return creds


def prepare(path):
    # Keep routing, parsing and storage from the real adapters. TLS is pinned only
    # inside disposable copies so IZZY cannot reach its hard-coded Cloud URL.
    izzy = (IZZY/"core/api/ExternalProviderService.php").read_text(encoding="utf-8-sig")
    marker = "$executed=curl_exec($ch);"
    assert izzy.count(marker) == 1
    (path/"Izzy.php").write_text(izzy.replace(marker, "qaCurl($ch, $url);\n        "+marker), encoding="utf-8")
    for name in ("integraciones.php","integracion_perfil.php","credenciales.php",
                 "DetallesFacturacion/izzy.php","recursos_acceso.php","users/cuentas.php","funtions.php"):
        target = path/"cami"/name
        target.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(CAMI/"php"/name,target)
    cfg=path/"cami/configuracion.php"
    cfg.write_text("<?php require_once __DIR__.'/credenciales.php';\n",encoding="utf-8")
    cami = path/"cami/integraciones.php"
    source = cami.read_text(encoding="utf-8")
    marker = "$ok=curl_exec($curl);"
    assert source.count(marker) == 1
    cami.write_text(source.replace(marker, "qaCurl($curl, 'https://'.$host.'/api.php');\n        "+marker), encoding="utf-8")


def check(request, sql, run_qa, password, creds, origin, path, tls):
    runner = Path(__file__).with_suffix(".php")
    config = {"port":urlsplit(origin).port, "path":str(path), "izzy_key":secrets.token_hex(32),
              "cami_key":secrets.token_hex(32), "cami_iv":secrets.token_hex(16)}
    first, lost = [str(uuid.uuid4()) for _ in range(2)]

    def adapter(command, **args):
        return json.loads(run_qa("-d","display_errors=stderr","-d","log_errors=0",str(runner), stdin=json.dumps({**config,"command":command,**args})))

    def api(token, route, expected, data=None, idem=None, **params):
        headers={"Authorization":"Bearer "+token,"Content-Type":"application/json"}
        if idem:
            headers["Idempotency-Key"]=idem
        code,raw=request("api.php?"+urlencode({"r":route,**params}),json.dumps(data).encode() if data else None,headers)
        assert code==expected,(route,code,expected)
        return json.loads(raw)["data"]

    def rotate(admin, ident):
        _,page=admin("?page=channels")
        csrf=re.search(r'name="zynko-identity-csrf" content="([^"]+)"',page)[1]
        _,proof=admin("?page=security",{"action":"security_reauthenticate","csrf":csrf,"current_password":password},
                      {"Accept":"application/json"})
        assert json.loads(proof)["ok"]
        _,page=admin("?page=channels")
        csrf=re.search(r'name="zynko-identity-csrf" content="([^"]+)"',page)[1]
        _,rotated=admin("?page=channels",{"action":"api_key_rotate","api_key_id":ident},
            {"X-ZYNKO-AJAX":"1","Accept":"application/json","X-ZYNKO-Identity-CSRF":csrf})
        assert json.loads(rotated)["ok"],json.loads(rotated).get("message")
        return json.loads(rotated)["data"]["api_key"]

    checks=adapter("before",izzy=creds["izzy"],cami=creds["cami"],limited=creds["limited"],first=first,lost=lost)
    assert checks=={"izzy_channel":"1","izzy_history":3,"izzy_status":"queued","lost_http":502,
                    "cami":"conectado","scope":"permiso_insuficiente","offline":"offline","wrong_profile":"conectado",
                    "izzy_wrong_channel_detected":False,"izzy_scope_http":403,"izzy_local_rejected":True},checks
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA IZZY acuse incierto'")=="1"
    assert sql("SELECT COUNT(*) FROM messages WHERE body LIKE 'Su factura de IZZY está disponible: https://example.invalid/%'")=="1"
    print("OK actual adapters before rotation: IZZY channels/history/status, CAMI probes and LAN guard; wrong CAMI tenant accepted by current consumer",flush=True)

    cami_pending=api(creds["cami"],SEND,202, {"channel_id":3,"to":"15555550103","message":"QA CAMI control API"},
                     idem="cami-control")["messages"][0]["message_uuid"]
    izzy_identity=api(creds["izzy"],"v1/health",200)["integration_id"]
    cami_identity=api(creds["cami"],"v1/health",200)["integration_id"]
    new_izzy=rotate(request,40)
    client=urllib.request.build_opener(urllib.request.ProxyHandler({}),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()),urllib.request.HTTPSHandler(context=tls))

    def cami_admin(path,data=None,headers=None):
        req=urllib.request.Request(origin+path,urlencode(data).encode() if data else None,headers or {})
        with client.open(req,timeout=15) as result:
            return result.status,result.read().decode("utf-8")

    _,login=cami_admin("?page=login")
    csrf=re.search(r'name="csrf" value="([^"]+)"',login)[1]
    cami_admin("?page=login",{"action":"login","email":"cami-owner@example.invalid","password":password,"csrf":csrf})
    new_cami=rotate(cami_admin,41)
    assert api(new_izzy,"v1/health",200)["integration_id"]==izzy_identity
    assert api(new_cami,"v1/health",200)["integration_id"]==cami_identity
    checks=adapter("after",izzy=new_izzy,old_izzy=creds["izzy"],cami=new_cami,
                   old_cami=creds["cami"],first=first,lost=lost)
    assert checks=={"izzy_history":3,"izzy_old_http":401,"izzy_retry_blocked":True,
                    "izzy_status_blocked":True,"izzy_doc_blocked":True,"izzy_receipt_unsupported":True,
                    "cami":"conectado","cami_old":"credencial_invalida"},checks

    def receipt(token, channel, key, expected):
        return api(token,"v1/requests/status",expected,idem=key,operation=SEND,channel_id=channel)

    own=receipt(new_izzy,1,"izzy-test-"+lost,200)
    assert own["state"]=="acknowledged" and len(own["messages"])==1
    uuid_izzy=own["messages"][0]["message_uuid"]
    doc_key=hashlib.sha256(b'["izzy_qa",1,"factura",10]').hexdigest()
    assert receipt(new_izzy,1,"izzy-doc-"+doc_key,200)["state"]=="acknowledged"
    receipt(creds["other_izzy"],1,"izzy-test-"+lost,404)
    api(creds["other_izzy"],"v1/whatsapp/status",404,message_uuid=uuid_izzy)
    assert api(new_izzy,"v1/whatsapp/status",200,message_uuid=uuid_izzy)["status"]=="queued"
    own=receipt(new_cami,3,"cami-control",200)
    assert own["messages"][0]["message_uuid"]==cami_pending
    assert api(new_cami,"v1/whatsapp/history",200)["total"]==1
    assert api(new_cami,"v1/whatsapp/status",200,message_uuid=cami_pending)["status"]=="queued"
    api(new_cami,"v1/whatsapp/status",404,message_uuid=uuid_izzy)
    api(new_izzy,"v1/whatsapp/status",404,message_uuid=cami_pending)
    receipt(new_cami,3,"izzy-test-"+lost,404)
    receipt(new_izzy,1,"cami-control",404)
    receipt(new_cami,1,"izzy-test-"+lost,403)
    receipt(creds["izzy"],1,"izzy-test-"+lost,401)
    assert sql("SELECT COUNT(*) FROM channel_outbox WHERE state='queued' AND attempts=0")=="4"
    print("OK POST 202 stored without dispatch, both rotations, HTTP 401/403/404, receipt recovered only with the authorized integration",flush=True)
    print("CONFIRMED IZZY blocks changed credential before HTTP for test retry, UUID lookup and documents; CAMI has diagnostics only",flush=True)
