"""Directed HTTPS QA for the public widget, site administration and persisted delivery."""
import concurrent.futures
import datetime
import http.cookiejar
import json
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request


def check(origin, tls, sql, password, evidence_app):
    primary, secondary, foreign, mobile = (str(i)*40 for i in range(2, 6))
    fixture_host=urllib.parse.urlsplit(origin).hostname
    assert fixture_host in {"zynko.test","127.0.0.1"}
    sql(f"""UPDATE tenant_users SET role_code='owner',is_owner=1 WHERE tenant_id=1 AND user_id=1;
      UPDATE tenants SET timezone='UTC' WHERE id=1;
      INSERT INTO tenant_subscriptions(tenant_id,plan_id,status,starts_at)
        SELECT 2,id,'active',NOW() FROM subscription_plans WHERE code='pro';
      INSERT INTO channels(id,tenant_id,uuid,type,name,status) VALUES
        (801,1,UUID(),'webchat','Web QA One','connected'),(802,2,UUID(),'webchat','Web QA Two','connected');
      INSERT INTO webchat_widgets(id,tenant_id,channel_id,public_key,allow_multiple_domains)
        VALUES(801,1,801,REPEAT('a',40),1),(802,2,802,REPEAT('b',40),1);
      INSERT INTO webchat_installations(id,tenant_id,widget_id,installation_key,domain,application_code,label) VALUES
        (801,1,801,'{primary}','one.example.invalid','izzy','Sitio uno'),
        (802,1,801,'{secondary}','one.example.invalid','cami','Sitio dos'),
        (803,2,802,'{foreign}','one.example.invalid','izzy','Empresa externa'),
        (804,1,801,'{mobile}','{fixture_host}','mobile','Mobile QA');
      UPDATE webchat_installations SET profile_json=JSON_OBJECT('welcome_title','Mobile English QA','language','en','theme','dark','display_mode','open') WHERE id=804;
      INSERT INTO bot_profiles(tenant_id,enabled,name,mode,knowledge_enabled,handoff_rules_json,channel_policy_json)
        VALUES(1,1,'NIVO','hybrid',1,JSON_OBJECT('auto_handoff',true,'min_confidence','medium'),JSON_OBJECT('channels',JSON_ARRAY('webchat')))
        ON DUPLICATE KEY UPDATE enabled=1,knowledge_enabled=1,channel_policy_json=VALUES(channel_policy_json),handoff_rules_json=VALUES(handoff_rules_json);
      INSERT INTO nivo_solutions(id,tenant_id,name,code) VALUES(801,1,'Catálogo público QA','catalogue-qa'),(802,2,'Catálogo externo QA','foreign-qa');
      INSERT INTO knowledge_sources(id,tenant_id,solution_id,name,source_type,content,status,approval_status) VALUES
        (801,1,801,'Facturación electrónica','text','Para facturación electrónica use el portal Naranja QA y seleccione Facturación electrónica.','ready','approved'),
        (802,1,801,'Garantía comercial','text','Para solicitar garantía comercial use el portal Violeta QA y seleccione Garantía comercial.','ready','approved'),
        (803,1,801,'Acreditación privada','text','La acreditación privada requiere MARCA_PRIVADA_QA.','ready','approved'),
        (804,2,802,'Credencial ajena','text','La credencial ajena requiere MARCA_AJENA_QA.','ready','approved');""")
    browser = urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPSHandler(context=tls),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    public = urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPSHandler(context=tls))

    def call(client,path,body=None,headers=None):
        request=urllib.request.Request(origin+path,body,headers or {})
        try:
            result=client.open(request,timeout=30)
        except urllib.error.HTTPError as error:
            result=error
        with result:
            return result.status,result.read().decode("utf-8")

    def form(path, data, ajax=False):
        return call(browser,path,urllib.parse.urlencode(data,doseq=True).encode(),{"X-ZYNKO-AJAX":"1"} if ajax else None)

    _, login=call(browser,"?page=login")
    csrf=re.search(r'name="csrf" value="([^"]+)"',login)[1]
    assert form("?page=login",dict(action="login",email="inbox@example.invalid",password=password,csrf=csrf))[0]==200
    status, admin=call(browser,"?page=webchat")
    assert status==200 and 'name="site_profile[solution_id]"' in admin and foreign not in admin
    csrf=re.search(r'<meta name="csrf-token" content="([^"]+)"',admin)
    if not csrf:
        csrf=re.search(r'name="(?:csrf|zynko-identity-csrf)" (?:value|content)="([^"]+)"',admin)
    assert csrf
    base={"action":"webchat_installation_update","csrf":csrf[1],"installation_id":"801","domain":"one.example.invalid","label":"Sitio uno"}
    profile={"site_profile[welcome_title]":"Encabezado uno","site_profile[accent_color]":"#153765","site_profile[language]":"es",
             "site_profile[position]":"bottom-left","site_profile[solution_id]":"801","site_profile[source_ids][]":[801,802],
             "survey_questions[rating]":"Califica QA","survey_questions[resolved]":"¿Resolvimos QA?","survey_questions[nivo_helpful]":"¿Útil QA?"}
    def updated(fields):
        code, raw=form("?page=webchat",fields,True)
        return code,json.loads(raw)
    assert updated(base|profile|{"csrf":"invalid"})[0]==403
    assert not updated(base|profile|{"installation_id":"803"})[1]["ok"]
    assert not updated(base|profile|{"site_profile[source_ids][]":[804]})[1]["ok"]
    code, response=updated(base|profile)
    assert response["ok"], (code,response)
    tomorrow=datetime.datetime.now(datetime.timezone.utc).isoweekday()%7+1
    assert updated(base|{"installation_id":"802","site_profile[welcome_title]":"Second application","site_profile[language]":"en",
                        "site_profile[survey_enabled]":"0","site_profile[start]":"08:00","site_profile[end]":"17:00",
                        "site_profile[days][]":[tomorrow]})[1]["ok"]

    def web(key,action,token="",hostname="one.example.invalid",**fields):
        data={"action":action,"key":key,"visitor_token":token,**fields}
        status,raw=call(public,"webchat-api.php?key="+key,json.dumps(data).encode(),
                        {"Origin":"https://"+hostname,"Content-Type":"application/json"})
        return status,json.loads(raw)

    assert web(primary,"site_check")[0]==200 and web(primary,"site_check",hostname="denied.example.invalid")[0]==403
    status,first=web(primary,"bootstrap")
    assert status==200,first
    first=first["data"]
    assert first["widget"]["header_title"]=="Encabezado uno" and first["widget"]["position"]=="bottom-left"
    assert first["widget"]["accent_color"]=="#153765" and first["widget"]["experience"]["survey_questions"]["rating"]=="Califica QA"
    visitor=first["visitor_token"]
    for alternative in [secondary,foreign]:
        assert web(alternative,"messages",visitor)[0]==401
    assert web(foreign,"bootstrap")[1]["data"]["widget"]["company"]=="Private Tenant QA"
    second=web(secondary,"bootstrap")[1]["data"]
    assert second["widget"]["header_title"]=="Second application" and second["widget"]["language"]=="en"
    assert second["widget"]["experience"]["survey_enabled"] is False and second["widget"]["business_open"] is False
    code, after_hours=web(secondary,"send",second["visitor_token"],body="I need help with the website",client_message_id=secrets.token_hex(16))
    assert code==200 and "outside business hours" in (after_hours["data"].get("bot_reply") or "") and not after_hours["data"].get("human_assigned")
    assert web(primary,"operation",visitor)[0]>=400

    def send(text):
        status, response=web(primary,"send",visitor,body=text,client_message_id=secrets.token_hex(16))
        assert status==200, (status,response)
        return response["data"]

    invoice=send("¿Cómo uso facturación electrónica?")
    conversation=invoice["conversation_id"]
    assert "Naranja QA" in (invoice.get("bot_reply") or ""), invoice
    continuation=send("¿Y cómo funciona?")
    assert continuation["conversation_id"]==conversation and "Naranja QA" in (continuation.get("bot_reply") or ""), continuation
    changed=send("¿Cómo solicitar garantía comercial?")
    assert "Violeta QA" in (changed.get("bot_reply") or "") and "Naranja QA" not in changed["bot_reply"], changed
    denied=send("¿Cómo gestionar la acreditación privada?")
    assert "MARCA_PRIVADA_QA" not in json.dumps(denied)
    restored=web(primary,"bootstrap",visitor)[1]["data"]
    assert restored["conversation_id"]==conversation and any("garantía comercial" in item["body"] for item in restored["messages"])
    handoff=send("Quiero hablar con un agente humano")
    assert handoff.get("human_assigned") or handoff.get("conversation_pending"),handoff
    inbox_status,inbox=call(browser,"?page=inbox&conversation="+str(conversation))
    assert inbox_status==200 and "Quiero hablar con un agente humano" in inbox,"missing assigned Web Chat message in Inbox"
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as workers:
        closures=list(workers.map(lambda _:web(primary,"close",visitor,conversation_id=conversation),range(2)))
    assert all(status==200 for status,_ in closures) and sum(bool(result["data"]["message"]) for _,result in closures)==1
    status,rating=web(primary,"survey",visitor,conversation_id=conversation,rating=5,resolved=1,nivo_helpful=1)
    assert status==200 and rating["data"]["rating"]==5
    assert web(primary,"survey",visitor,conversation_id=conversation,rating=1,resolved=0,nivo_helpful=0)[1]["data"]["already_answered"]
    assert web(secondary,"survey",visitor,conversation_id=conversation,rating=1,resolved=0,nivo_helpful=0)[0]==401
    resolved=web(primary,"bootstrap",visitor)[1]["data"]
    assert resolved["conversation_closed"] and resolved["survey"]["answered"] and resolved["conversation_id"]==conversation
    stale=int(after_hours["data"]["conversation_id"])
    sql(f"""UPDATE webchat_widgets SET experience_json='{{"inactivity_close_minutes":2,"persist_profile":false}}' WHERE id=801;
        UPDATE webchat_visitors SET name='Expiring synthetic visitor' WHERE installation_id=802 AND conversation_id={stale};
        UPDATE conversations SET last_message_at=NOW()-INTERVAL 3 MINUTE WHERE id={stale} AND tenant_id=1;""")
    for _ in range(2):
        status, closed=web(secondary,"bootstrap",second["visitor_token"])
        data=closed["data"]
        assert status==200 and data["conversation_closed"] and not data["visitor_profile"]["name"], (
            status,data.get("conversation_status"),data.get("visitor_profile"),data.get("widget",{}).get("experience",{}).get("persist_profile"))
        assert closed["data"]["conversation_id"]==stale and closed["data"]["survey"] is None
    assert sql(f"SELECT COUNT(*) FROM messages WHERE tenant_id=1 AND conversation_id={stale} AND type='inactivity_close'")=="1"
    (evidence_app/"public/_qa_webchat_site.html").write_text('<!doctype html><meta name="viewport" content="width=device-width"><title>Web Chat QA</title>'
        f'<script src="nivo-widget.js" data-zynko-key="{mobile}" async></script>',encoding="utf-8")
    print("OK Web Chat HTTPS: site administration, two tenants, installation tokens, product knowledge, conversation continuity, agent handoff, idempotent close and survey",flush=True)
