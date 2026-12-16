"""Signed delivery over isolated TLS, via the real API and scheduled service class."""
import hashlib
import hmac
import time
import json
import re
import secrets
from urllib.parse import urlencode, urlsplit


def prepare(app,path,origin):
    gateway=app/"app/Services/IntegrationWebhooks.php"
    source=gateway.read_text(encoding="utf-8")
    marker="        return curl_exec($handle)"
    port=urlsplit(origin).port
    injection=f"""
        curl_setopt_array($handle,[CURLOPT_CAINFO=>dirname(__DIR__,3).'/tls.crt',
            CURLOPT_CONNECT_TO=>['zynko.test:443:127.0.0.1:{port}']]);
"""
    assert source.count(marker)==1
    gateway.write_text(source.replace(marker,injection+marker),encoding="utf-8")
    (app/"bin/monitor-resolve.php").write_text("""<?php
    echo json_encode(($argv[1]??'')==='zynko.test'?['8.8.8.8']:['8.8.8.8','127.0.0.1']);
""",encoding="utf-8")
    (app/"public/qa-webhook.php").write_text(r"""<?php
    $root=dirname(__DIR__);
    $secret=file_get_contents($root.'/storage/qa-signing');
    $raw=file_get_contents('php://input');
    $event=$_SERVER['HTTP_X_ZYNKO_EVENT_ID']??'';
    $when=$_SERVER['HTTP_X_ZYNKO_TIMESTAMP']??'';
    $signature=$_SERVER['HTTP_X_ZYNKO_SIGNATURE']??'';
    $body=json_decode($raw,true);
    if(!ctype_digit($when)||abs(time()-(int)$when)>300||($body['event_id']??null)!==$event||
        !hash_equals('v1='.hash_hmac('sha256',$when.'.'.$event.'.'.$raw,$secret),$signature)){
        http_response_code(401);exit;
    }
    $file=$root.'/storage/qa-events.jsonl';
    $previous=is_file($file)?file_get_contents($file):'';
    $temporary=($body['type']==='request.acknowledged'&&!str_contains($previous,$event));
    file_put_contents($file,$raw.PHP_EOL,FILE_APPEND|LOCK_EX);
    if($temporary){http_response_code(503);exit;}
    // The isolated receiver records one durable receipt for each event ID.
    $record=@fopen($root.'/storage/qa-received-'.$event,'x');
    if($record)fclose($record);
    http_response_code(204);
""",encoding="utf-8")


def check(request,sql,password,path,run_qa):
    def key(ident,tenant,channel,scopes):
        prefix="zk_"+secrets.token_hex(5)
        token=prefix+"."+secrets.token_hex(24)
        sql(f"""INSERT INTO api_keys(id,tenant_id,uuid,name,key_prefix,key_hash,scopes_json,channel_id)
            VALUES({ident},{tenant},UUID(),'QA eventos','{prefix}','{hashlib.sha256(token.encode()).hexdigest()}','{json.dumps(scopes)}',{channel});
            INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json)
            VALUES({ident},{tenant},JSON_ARRAY('127.0.0.1'));""")
        return token

    scopes=["whatsapp:send","whatsapp:status","webhooks:subscribe"]
    own=key(50,1,1,scopes)
    another=key(51,1,1,scopes)
    key(52,2,3,scopes)
    key(53,1,1,["whatsapp:status"])
    _,page=request("?page=channels")
    csrf=re.search(r'name="zynko-identity-csrf" content="([^"]+)"',page)[1]
    _,proof=request("?page=security",{"action":"security_reauthenticate","csrf":csrf,"current_password":password},
        {"Accept":"application/json"})
    assert json.loads(proof)["ok"]
    _,page=request("?page=channels")
    csrf=re.search(r'name="zynko-identity-csrf" content="([^"]+)"',page)[1]

    def subscribe(ident,url,with_csrf=True):
        headers={"Accept":"application/json","X-ZYNKO-AJAX":"1"}
        if with_csrf: headers["X-ZYNKO-Identity-CSRF"]=csrf
        params=[("action","integration_save"),("api_key_id",ident),("name","Webhook QA"),("url",url),
                ("events[]","request.recorded"),("events[]","request.acknowledged"),("events[]","message.status")]
        return json.loads(request("?page=integrations",urlencode(params).encode(),
            {**headers,"Content-Type":"application/x-www-form-urlencoded"})[1])

    assert not subscribe(50,"https://zynko.test/qa-webhook.php",False)["ok"]
    assert not subscribe(52,"https://zynko.test/qa-webhook.php")["ok"]
    assert not subscribe(53,"https://zynko.test/qa-webhook.php")["ok"]
    assert not subscribe(50,"https://127.0.0.1/qa-webhook.php")["ok"]
    assert not subscribe(50,"https://mixed.test/qa-webhook.php")["ok"]
    registered=subscribe(50,"https://zynko.test/qa-webhook.php")
    assert registered["ok"],registered.get("message")
    app=path/"app-copy"
    (app/"storage/qa-signing").write_text(registered["data"]["webhook_secret"],encoding="ascii")

    def api(token,route,status,idem,data=None,**params):
        code,result=request("api.php?"+urlencode({"r":route,**params}),json.dumps(data).encode() if data else None,
           {"Authorization":"Bearer "+token,"Idempotency-Key":idem,"Content-Type":"application/json"})
        assert code==status,(code,status,result[:250])
        return json.loads(result)["data"]

    args={"channel_id":1,"to":"15555550102","message":"QA evento autenticado"}
    first=api(own,"v1/whatsapp/send",202,"own",args)["messages"][0]
    assert api(own,"v1/whatsapp/send",202,"own",args)["messages"][0]["message_uuid"]==first["message_uuid"]
    api(another,"v1/whatsapp/send",202,"other",args)
    status=api(own,"v1/requests/status",200,"own",operation="v1/whatsapp/send",channel_id=1)
    assert status["state"]=="acknowledged"
    api(another,"v1/requests/status",404,"own",operation="v1/whatsapp/send",channel_id=1)
    run="""require 'app/Services/IntegrationWebhooks.php';
        require 'app/Support/DeploymentHealth.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        (new IntegrationWebhooks(ZynkoDeploymentHealth::database($env),$env,getcwd()))->run();"""
    def work():
        run_qa("-d","display_errors=stderr","-r",run)

    work()
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries WHERE state='delivered'")=="2"
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries WHERE state='queued' AND last_http=503")=="1"
    work()
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries")=="3"
    sql("UPDATE outgoing_webhook_deliveries SET available_at=UTC_TIMESTAMP() WHERE state='queued'")
    work()
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries WHERE state='delivered'")=="3"
    records=[json.loads(line) for line in (app/"storage/qa-events.jsonl").read_text(encoding="utf-8").splitlines()]
    assert len(records)==4 and {x["request_id"] for x in records}=={status["request_id"]}
    acknowledged=[x for x in records if x["type"]=="request.acknowledged"]
    assert len(acknowledged)==2 and acknowledged[0]==acknowledged[1]
    event=acknowledged[0]["event_id"]
    raw=json.dumps(acknowledged[0],separators=(",",":")).encode()
    signing=registered["data"]["webhook_secret"].encode()
    for timestamp,expected in [(str(int(time.time())-600),401),(str(int(time.time())),204)]:
        digest=hmac.new(signing,timestamp.encode()+b"."+event.encode()+b"."+raw,hashlib.sha256).hexdigest()
        assert request("qa-webhook.php",raw,{"X-Zynko-Event-Id":event,"X-Zynko-Timestamp":timestamp,
            "X-Zynko-Signature":"v1="+digest})[0]==expected
    assert len(list((app/"storage").glob("qa-received-*")))==3
    assert all("QA evento autenticado" not in json.dumps(x) for x in records)
    successor=key(54,1,1,scopes)
    sql("UPDATE api_keys SET revoked_at=NOW() WHERE id=50; UPDATE api_keys SET integration_id=50 WHERE id=54;")
    api(own,"v1/requests/status",401,"own",operation="v1/whatsapp/send",channel_id=1)
    assert api(successor,"v1/requests/status",200,"own",operation="v1/whatsapp/send",channel_id=1)["request_id"]==status["request_id"]
    sql(f"""INSERT INTO inbox_message_delivery(tenant_id,message_id,status,observed_utc)
        VALUES(1,{first['message_id']},'delivered',UTC_TIMESTAMP());""")
    work()
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries WHERE state='delivered'")=="4"
    sql("UPDATE outgoing_webhook_deliveries SET state='queued' WHERE id=1; UPDATE api_client_policies SET active=0 WHERE api_key_id=54;")
    work()
    assert sql("SELECT COUNT(*) FROM outgoing_webhook_deliveries WHERE state='blocked' AND last_result='authorization'")=="1"
    assert sql("SELECT COUNT(*) FROM channel_outbox WHERE attempts<>0")=="0"
    print("OK HTTPS API + receiver, signed delivery, tenant and integration, CSRF, scope, public DNS, retry, deduplication and reconciliation",flush=True)
