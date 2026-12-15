"""Exercise REST authentication and template projection with a synthetic Graph transport."""
import hashlib
import json
import secrets
from urllib.parse import urlencode


def prepare(app, sql, run_qa):
    cipher=run_qa("-r", """
        require 'app/Support/ChannelSecurity.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        echo ChannelSecurity::encrypt('fixture-graph-token',$env);
    """)
    assert "'" not in cipher
    sql(f"""UPDATE channels SET token_ciphertext='{cipher}' WHERE id=1;
        UPDATE channels SET type='whatsapp',external_account_id='100000099',token_ciphertext='{cipher}' WHERE id=3;
        INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
        SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='pro';
        INSERT INTO channels(id,tenant_id,uuid,type,name,status,external_account_id,token_ciphertext,settings_json) VALUES
        (4,1,UUID(),'whatsapp','QR QA','connected','100000004','{cipher}',JSON_OBJECT('provider_mode','qr_bridge')),
        (5,1,UUID(),'whatsapp','Cloud QA','connected','100000005','{cipher}',JSON_OBJECT('provider_mode','meta_cloud')),
        (6,1,UUID(),'whatsapp','Disconnected QA','disconnected','100000006','{cipher}',NULL);""")
    gateway=app/"app/Services/ChannelProviderGateway.php"
    source=gateway.read_text(encoding="utf-8")
    insert=source.index("{",source.index("private function http("))+1
    gateway.write_text(source[:insert]+"""
        if($method!=='GET'||!preg_match('~/(100000001|100000005|100000099)/message_templates[?]~',$url,$asset)
            ||!in_array('Authorization: Bearer fixture-graph-token',$headers,true))throw new LogicException('Unexpected QA transport');
        parse_str(parse_url($url,PHP_URL_QUERY),$filters);
        if(($filters['after']??'')==='outage')return ['status'=>503,'json'=>[]];
        $body=['type'=>'BODY','text'=>'Hola {{1}}, pedido {{2}}','example'=>['body_text'=>[['PRIVATE EXAMPLE','0']]]];
        $base=['id'=>'9001','name'=>'pedido','language'=>'es_HN','status'=>'APPROVED','category'=>'UTILITY','components'=>[$body]];
        $special=array_replace($base,['id'=>'9002','components'=>[$body,['type'=>'HEADER','format'=>'IMAGE']]]);
        $pending=array_replace($base,['id'=>'9003','status'=>'PENDING']);
        $foreign=array_replace($base,['id'=>'9900']);
        if($asset[1]==='100000099')return ['status'=>200,'json'=>['data'=>[$foreign]]];
        if(($filters['after']??'')==='page2')return ['status'=>200,'json'=>['data'=>[$special]]];
        if($asset[1]==='100000005')return ['status'=>200,'json'=>['data'=>[]]];
        return ['status'=>200,'json'=>['data'=>[$base,$pending],'paging'=>['next'=>'not exposed','cursors'=>['after'=>'page2']]]];
""" + source[insert:],encoding="utf-8")


def check(request, sql):
    tokens={}
    for ident, label, tenant, channel, scope in [
        (40,"pinned",1,1,"whatsapp:templates:read"),(41,"other",2,3,"whatsapp:templates:read"),
        (42,"missing",1,1,"whatsapp:status"),(43,"unbound",1,"NULL","whatsapp:templates:read")
    ]:
        prefix="zk_"+secrets.token_hex(5)
        token=prefix+"."+secrets.token_hex(24)
        tokens[label]=token
        sql(f"""INSERT INTO api_keys(id,tenant_id,uuid,name,key_prefix,key_hash,scopes_json,channel_id)
        VALUES({ident},{tenant},UUID(),'Template QA','{prefix}','{hashlib.sha256(token.encode()).hexdigest()}',JSON_ARRAY('{scope}'),{channel});
        INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json)
        VALUES({ident},{tenant},JSON_ARRAY('127.0.0.1'));""")

    def get(label, status, **params):
        headers={"Authorization":"Bearer "+tokens[label]} if label else {}
        code, raw=request("api.php?"+urlencode({"r":"v1/whatsapp/templates",**params}),headers=headers)
        assert code==status,(code,status,raw[:280])
        assert "fixture-graph-token" not in raw and "PRIVATE EXAMPLE" not in raw
        return json.loads(raw)["data"]

    get(None,401)
    get("missing",403)
    assert [int(row["id"]) for row in get("pinned",200)["channels"]]==[1]
    assert {int(row["id"]) for row in get("unbound",200)["channels"]}=={1,5}
    get("pinned",403,channel_id=5)
    get("unbound",404,channel_id=3)
    get("unbound",404,channel_id=4)
    get("unbound",404,channel_id=6)
    get("pinned",422,after="page2")
    get("pinned",422,channel_id="-1")
    first=get("pinned",200,channel_id=1)
    assert first["after"]=="page2" and len(first["templates"])==1
    item=first["templates"][0]
    assert item["id"]=="9001" and item["language"]=="es_HN" and item["category"]=="UTILITY"
    assert item["status"]=="APPROVED" and item["send_supported"]
    assert [entry["position"] for entry in item["template_values"]]==[1,2]
    next_page=get("pinned",200,channel_id=1,after=first["after"])
    assert not next_page["after"] and next_page["templates"][0]["send_supported"] is False
    assert next_page["templates"][0]["template_values"] is None
    assert get("other",200,channel_id=3)["templates"][0]["id"]=="9900"
    assert not get("unbound",200,channel_id=5)["templates"]
    get("pinned",502,channel_id=1,after="outage")
    sql("UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('webchat') WHERE code='pro'")
    get("other",403,channel_id=3)
    status,_=request("api.php?r=v1/whatsapp/send",b"{}",{"Authorization":"Bearer "+tokens["pinned"],
                      "Content-Type":"application/json"})
    assert status==403
    assert sql("SELECT COUNT(*) FROM channel_outbox;")=="0"
    print("OK templates: authenticated HTTPS, scope, plan channels, Cloud/Coexistence, tenant, approved-only, cursor, supported parameters and provider failure",flush=True)
