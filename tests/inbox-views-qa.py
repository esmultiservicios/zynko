"""Directed authenticated checks for classifications and saved views."""
import http.cookiejar
import json
from pathlib import Path
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request


def check(origin, sql, password, run_qa, app, edge, evidence, baseline):
    if baseline:
        run_qa("-r", """
            require 'app/Support/DeploymentHealth.php'; require 'app/Support/DeploymentMigrations.php';
            function releaseRead(string $file):string{return file_get_contents($file);}
            $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
            ZynkoDeploymentMigrations::plan(ZynkoDeploymentHealth::database($env),getcwd(),dirname(getcwd()).'/previous','2.31.198',true);
        """)
    sql("""
        INSERT INTO teams(id,tenant_id,uuid,name) VALUES(10,1,UUID(),'Ventas QA'),(11,1,UUID(),'Soporte QA'),(20,2,UUID(),'Externo QA');
        UPDATE tenant_users SET team_id=10 WHERE tenant_id=1 AND user_id=1;
        INSERT INTO users(id,uuid,name,email,password_hash,status)
          SELECT 10,UUID(),'Agente QA','views-agent@example.invalid',password_hash,'active' FROM users WHERE id=1;
        INSERT INTO users(id,uuid,name,email,password_hash,status)
          SELECT 11,UUID(),'Soporte QA','views-support@example.invalid',password_hash,'active' FROM users WHERE id=1;
        INSERT INTO users(id,uuid,name,email,password_hash,status)
          SELECT 12,UUID(),'Empresa QA','views-tenant@example.invalid',password_hash,'active' FROM users WHERE id=1;
        INSERT INTO tenant_users(tenant_id,user_id,role_code,team_id) VALUES(1,10,'agent',10),(1,11,'agent',11),(2,12,'owner',20);
        UPDATE conversations SET team_id=10,assigned_user_id=1,priority='urgent' WHERE id=1;
        INSERT INTO contact_categories(id,tenant_id,name) VALUES(41,1,'Pendiente de pago QA'),(42,2,'Etapa privada QA');
        INSERT INTO conversation_category_map(conversation_id,category_id) VALUES(1,41),(3,42);
        INSERT INTO commercial_opportunities(tenant_id,contact_id,solution_id,responsible_id,title,state,request_key)
          VALUES(1,1,1,1,'Oportunidad QA','proposal',REPLACE(UUID(),'-',''));
        INSERT INTO conversation_followups(tenant_id,conversation_id,contact_id,follow_up_at,created_by)
          VALUES(1,1,1,UTC_TIMESTAMP()-INTERVAL 6 HOUR,1);
    """)

    def session(email):
        opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

        def request(path, data=None, headers=None):
            try:
                response=opener.open(urllib.request.Request(origin+path,data=data,headers=headers or {}),timeout=30)
            except urllib.error.HTTPError as error:
                response=error
            with response:
                return response.read()

        page=request("?page=login")
        csrf=re.search(rb'name="csrf" value="([^"]+)"',page)[1].decode()
        request("?page=login",urllib.parse.urlencode(dict(action="login",csrf=csrf,email=email,password=password)).encode())
        page=request("?page=inbox&conversation=2")
        csrf=re.search(rb'<meta name="zynko-identity-csrf" content="([^"]+)"',page)[1].decode()

        def post(action, **kwargs):
            payload=dict(action=action,csrf=csrf,**kwargs)
            return json.loads(request("?page=inbox",urllib.parse.urlencode(payload,doseq=True).encode(),{"X-ZYNKO-AJAX":"1"}))

        return post,request

    owner,listing=session("inbox@example.invalid")
    teammate,_=session("views-agent@example.invalid")
    support,_=session("views-support@example.invalid")
    outsider,outside_list=session("views-tenant@example.invalid")

    def catalog(post):
        result=post("inbox_view_catalog")
        assert result["ok"],result
        return result["data"]["groups"]

    def names(post):
        return {row["name"]:row for row in catalog(post).get("custom",[])}

    def change(post, operation, **fields):
        return post("inbox_view_change",operation=operation,**fields)

    assert change(owner,"stages",**{"stage_ids[]":[41]})["ok"]
    assert not change(teammate,"stages",**{"stage_ids[]":[41]})["ok"]
    assert not change(owner,"stages",**{"stage_ids[]":[42]})["ok"]
    for title,visibility,filters in [
        ("Mis prioridades QA","personal",dict(priority="urgent")),
        ("Seguimiento de ventas QA","team",dict(team=10,follow="today")),
        ("Prospectos QA","company",dict(stage=41,opportunity="proposal")),
        ("Orden QA","personal",dict(assignment="unassigned")),
    ]:
        result=change(owner,"save",name=title,visibility=visibility,**filters)
        assert result["ok"],result
    assert not change(teammate,"save",name="Empresa no autorizada",visibility="company")["ok"]
    assert not change(owner,"save",name="Canal no autorizado",visibility="personal",**{"accounts[]":[3]})["ok"]
    assert not change(owner,"save",name="Mis prioridades QA",visibility="personal")["ok"]
    assert set(names(teammate))=={"Seguimiento de ventas QA","Prospectos QA"}
    assert set(names(support))=={"Prospectos QA"}
    assert names(outsider)=={}
    rows=names(owner)
    stage=rows["Prospectos QA"]["view"]["id"]
    urgent=rows["Mis prioridades QA"]["view"]["id"]
    order=rows["Orden QA"]["view"]["id"]
    assert rows["Prospectos QA"]["count"]==rows["Mis prioridades QA"]["count"]==1,rows
    assert rows["Seguimiento de ventas QA"]["count"]==1,rows
    main={row["key"]:row["count"] for row in catalog(owner)["main"]}
    assert main==dict(all=2,mine=1,unassigned=1,unanswered=2),main
    assert not change(teammate,"delete",view_id=urgent)["ok"]
    assert not change(outsider,"delete",view_id=stage)["ok"]
    assert change(owner,"move",view_id=order,direction="up")["ok"]
    assert list(names(owner)).index("Orden QA")<list(names(owner)).index("Mis prioridades QA")
    assert change(owner,"save",view_id=order,name="Orden editado QA",visibility="personal",assignment="unassigned")["ok"]
    assert change(owner,"delete",view_id=order)["ok"]
    flags={"X-Zynko-Inbox-List":"1","X-Zynko-Page":"1","X-Zynko-Size":"10"}
    def ids(get, query):
        return re.findall(rb'data-conversation-id="([0-9]+)"',get("?page=inbox&"+query,headers=flags))
    for query in [f"board={stage}","stage=41","team=10","agent=1","accounts=1","follow=today","opportunity=proposal"]:
        assert ids(listing,query)==[b"1"],query
    assert ids(outside_list,f"board={stage}")==[]
    print("OK classifications, counter/list parity, saved views, ordering, authorization and tenant/team isolation",flush=True)
    if edge:
        root=Path(__file__).resolve().parent.parent
        subprocess.run(["node",str(root/"tests/inbox-edge.mjs"),edge,origin,str(evidence or "")],
            input=json.dumps(dict(password=password,inboxViewsVisual=True)),text=True,check=True,timeout=110)
