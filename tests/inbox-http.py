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
from threading import Barrier
import urllib.error
import urllib.parse
import urllib.request


ROOT = Path(__file__).resolve().parent.parent


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", required=True)
    parser.add_argument("--list-only",action="store_true")
    parser.add_argument("--plans", action="store_true", help="Print EXPLAIN on isolated QA queries")
    parser.add_argument("--benchmark", type=int, help="Only authenticated list benchmark, samples per scenario")
    parser.add_argument("--scale", action="store_true")
    parser.add_argument("--session-only", action="store_true")
    parser.add_argument("--seed-replies-only", action="store_true")
    parser.add_argument("--locations-only", action="store_true")
    parser.add_argument("--compose-media", action="store_true")
    parser.add_argument("--notice-reply", action="store_true")
    parser.add_argument("--mysql", required=True, help="MySQL or MariaDB command-line client")
    parser.add_argument("--port", required=True, type=int, help="Port of the isolated database server")
    parser.add_argument("--baseline", help="Git revision supplying the original installation schema")
    parser.add_argument("--revision", help="Serve this Git revision for reproducing a historical failure")
    parser.add_argument("--expect-failure", action="store_true")
    parser.add_argument("--expect-echo-misroute", action="store_true")
    parser.add_argument("--media", help="FFmpeg executable for isolated synthetic AV checks")
    parser.add_argument("--real-audio", type=Path, help="Authorized Ogg/Opus sample without an extension")
    parser.add_argument("--edge", help="Edge executable for full browser checks")
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    if args.benchmark is not None and args.benchmark<1:
        parser.error("--benchmark needs a positive sample count")
    if args.session_only and not args.edge:
        parser.error("--session-only requires --edge")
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
                (app / "database").mkdir()
                (path / "previous/database").mkdir(parents=True)
                for name in ("schema.sql","upgrade-omnichannel.sql","deployment-migrations.json"):
                    shutil.copy(ROOT / "database" / name, app / "database")
                    if name.endswith(".sql"):
                        original = revision_file(args.baseline,"database/"+name) if args.baseline else (ROOT/"database"/name).read_text(encoding="utf-8")
                        (path/"previous/database"/name).write_text(original,encoding="utf-8")
                (app / "bin").mkdir()
                shutil.copy(ROOT / "bin/inbox-recover-clock.php", app / "bin")
                shutil.copy(ROOT / "bin/inbox-followups.php", app / "bin")
            if (ROOT / "vendor").is_dir() and not (app / "vendor").exists():
                shutil.copytree(ROOT / "vendor", app / "vendor")
            if args.plans:
                view=app/"app/Views/inbox.php"
                source=view.read_text(encoding="utf-8")
                marker='$stmt=$pdo->prepare($sql);$stmt->execute($bindings);'
                assert marker in source
                view.write_text(source.replace(marker, """
                    if(isset($_SERVER['HTTP_X_QA_PLAN'])){
                        $plan=$pdo->prepare('EXPLAIN '.$sql);
                        $plan->execute($bindings);
                        foreach($plan->fetchAll(PDO::FETCH_ASSOC) as $row){
                            error_log('QA_PLAN '.implode(' ',array_intersect_key($row,array_flip(['id','select_type','table','type','key','rows','Extra']))));
                        }
                    }
                    """+marker),encoding="utf-8")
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
            if args.media:
                shutil.copy(ROOT / "bin/nivo-media.php", app / "bin")
                with env_file.open("a") as cfg:
                    cfg.write(f'ZYNKO_FFMPEG="{Path(args.media).as_posix()}"\nZYNKO_TRANSCRIBE_USD_MINUTE="0.006"\n')
                gateway=app/"app/Services/ChannelProviderGateway.php"
                transport=gateway.read_text(encoding="utf8")
                start=transport.index("{",transport.index("private function http("))+1
                gateway.write_text(transport[:start]+"""
        if($method!=='POST')throw new LogicException();
        return ['status'=>200,'json'=>['ok'=>true,'qa'=>$payload]];
"""+transport[start:],encoding="utf8")
                if args.real_audio:
                    shutil.copyfile(args.real_audio,path/"sample-private.ogg")
                    transport=gateway.read_text(encoding="utf8")
                    start=transport.index("{",transport.index("public function downloadProviderMedia("))+1
                    gateway.write_text(transport[:start]+"""
        if($id==='9876543210' && (int)$ch['tenant_id']===1 && (int)$ch['id']===1){
            return ['bytes'=>file_get_contents(dirname($this->root).'/sample-private.ogg'),'mime'=>'application/octet-stream'];
        }
"""+transport[start:],encoding="utf8")
                provider=app/"app/Services/OpenAIProviderService.php"
                src=provider.read_text(encoding="utf8")
                start=src.index("{",src.index("private function curlJson"))
                end=src.index("    public function mediaReady",start)
                # Replace the entire HTTP transport only in the throwaway installation.
                provider.write_text(src[:start]+"""
    {
        if($key!=='qa-placeholder'||is_file('storage/qa-failure'))throw new RuntimeException();
        if(isset($payload['file'])){
            if(file_get_contents($payload['file']->getFilename(),false,null,0,4)!=='RIFF')throw new RuntimeException();
            return ['text'=>'QA speech','segments'=>[['start'=>0,'text'=>'QA speech']]];
        }
        $parts=$payload['input'][0]['content'];
        if(isset($parts[1])&&!str_starts_with($parts[1]['image_url'],'data:image/jpeg;base64,/9j/'))throw new RuntimeException();
        return ['usage'=>['input_tokens'=>10,'output_tokens'=>5],'output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['visual'=>'QA frames','summary'=>'QA summary','language'=>'es','translation'=>'QA translation'])]]]]];
    }
"""+src[end:],encoding="utf8")
            env_file.chmod(0o600)
            router = path / "router.php"
            session_qa_key=secrets.token_hex(20)
            fixture="""
if (parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/__qa_session') {
    if (!hash_equals((string)getenv('ZYNKO_QA_SESSION_KEY'),(string)($_SERVER['HTTP_X_QA_KEY']??''))) {http_response_code(404);exit;}
    require_once getcwd().'/app/Support/DeploymentHealth.php';
    $cfg=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
    if ($cfg['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$cfg['DB_DATABASE'])) {http_response_code(403);exit;}
    session_start();
    if (empty($_SESSION['user'])) {http_response_code(401);exit;}
    $db=ZynkoDeploymentHealth::database($cfg);
    $mode=$_GET['mode']??'';
    if ($mode==='alerts') {
        require_once getcwd().'/app/Support/Realtime.php';
        foreach([[1,1,'in','contact',false],[1,1,'out','user',false],[1,1,'out','bot',false],
                 [1,1,'in','contact',true],[2,3,'in','contact',false]] as [$tenant,$cid,$direction,$sender,$historical]){
            $db->prepare("INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
              VALUES(?,?,UUID(),?,?,'QA event','received',NOW())")->execute([$tenant,$cid,$direction,$sender]);
            zynkoRealtimePublishMessage($db,$tenant,(int)$db->lastInsertId(),['historical'=>$historical]);
        }
        zynkoRealtimePublish($db,1,'conversation.updated',['conversation_id'=>1,'reason'=>'handoff'],'conversation','1');
    } elseif ($mode==='change') {
        $_SESSION['user']['tenant_id']=2;
    } elseif ($mode==='maintenance-on') {
        touch(getcwd().'/storage/deployment.maintenance');
    } elseif ($mode==='maintenance-off') {
        unlink(getcwd().'/storage/deployment.maintenance');
    } else {
        $idle=($_GET['mode']??'')==='warn'?1755:3600;
        $_SESSION['zynko_last_activity']=time()-$idle;
        $db->prepare('UPDATE user_sessions SET last_active_epoch=? WHERE id=? AND user_id=?')
            ->execute([time()-$idle,$_SESSION['zynko_session_row_id'],$_SESSION['user']['id']]);
    }
    session_write_close();
    http_response_code(204);
    exit;
}
""" if args.session_only else ""

            router.write_text(
                "<?php\nsession_save_path(__DIR__.'/sessions');\n"
                "ini_set('error_log', __DIR__.'/php.log');\nerror_reporting(E_ALL);\n"+fixture+"return false;\n",
                encoding="utf-8")
            with (path / "server.log").open("w+") as log, (path / "websocket.log").open("w+") as ws_log:
                app_env=dict(os.environ, ZYNKO_ENV_FILE=str(env_file),ZYNKO_QA_SESSION_KEY=session_qa_key)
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

                    if args.session_only:
                        import array
                        import math
                        import wave
                        sql("INSERT INTO quick_replies(tenant_id,shortcut,title,body) VALUES(1,'focusqa','Respuesta QA','**Respuesta QA**');")
                        audio = app / "storage/uploads/chat/1/1/qa-tone.wav"
                        audio.parent.mkdir(parents=True, exist_ok=True)
                        with wave.open(str(audio), "wb") as wav:
                            wav.setparams((1, 2, 8000, 0, "NONE", "not compressed"))
                            wav.writeframes(array.array('h',(round(1200*math.sin(2*math.pi*420*i/8000)) for i in range(16000))).tobytes())
                        sql("""UPDATE messages SET media_json=JSON_ARRAY(JSON_OBJECT('mime','audio/wav','name','QA tone.wav','url','uploads/chat/1/1/qa-tone.wav')) WHERE id=6 AND tenant_id=1;""")
                        print(run_qa(str(ROOT/"tests/policy-qa.php"),"--manifest-only"),flush=True)
                        subprocess.run(["node",str(ROOT/"tests/inbox-edge.mjs"),args.edge,origin,str(args.evidence or "")],
                            input=json.dumps({"password":password,"sessionKey":session_qa_key}),text=True,check=True,timeout=140)
                    else:
                        exercise(origin, password, secret, app_key, args, sql, run_qa, path)
                    foreign_body = sql("SELECT body FROM messages WHERE tenant_id=2 AND id=5;")
                    assert foreign_body == "QA secreto ajeno", repr(foreign_body)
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
                    for line in lines:
                        if "QA_PLAN " in line:
                            print(line.split("QA_PLAN ")[-1])
                    diagnostics = [line.strip() for line in lines if re.search(
                        r"PHP (?:Fatal|Warning|Notice|Deprecated|Parse)|ZYNKO inbox (?:list|read|render)", line)]
                    if diagnostics:
                        print("\n".join(diagnostics), flush=True)
                    if not args.expect_failure and not args.expect_echo_misroute:
                        expected = [line for line in diagnostics if re.search(
                            r"ZYNKO inbox render: PDOException .*SQLSTATE 42S02 driver 1146", line)]
                        if (completed and not args.session_only and not args.locations_only and not args.seed_replies_only and not args.compose_media and not args.notice_reply and not args.benchmark and not args.list_only and not args.media and len(expected) != 1) or len(diagnostics) != len(expected):
                            raise AssertionError("Unexpected PHP diagnostics or missing injected failure")
    finally:
        sql(f"DROP DATABASE {db_name};", False)


def check_list(request,sql,size):
    from concurrent.futures import ThreadPoolExecutor
    def listing(filters="",term="",page=1):
        status,html=request("?page=inbox&channel=webchat"+filters,headers={
            "X-ZYNKO-INBOX-LIST":"1","X-ZYNKO-PAGE":str(page),"X-ZYNKO-SEARCH":term},timeout=60)
        assert status==200 and "QA secreto ajeno" not in html
        return int(re.search(r'data-total="(\d+)"',html)[1]),html
    assert listing(term="secreto")[0]==0
    assert listing("&assignment=mine")[0]==0
    assert listing("&assignment=unassigned&attention=waiting",term="cala")[0]==size
    assert listing("&priority=urgent")[0]==0
    # Two sessions, committed and uncommitted state. Read must see a complete snapshot.
    with ThreadPoolExecutor(1) as pool:
        writer=pool.submit(sql,"START TRANSACTION; UPDATE conversations SET priority='urgent', assigned_user_id=1 WHERE id=2 AND tenant_id=1; SELECT SLEEP(0.35); COMMIT;")
        time.sleep(.1)
        total,_=listing("&priority=urgent&assignment=mine")
        assert total in (0,1)
        writer.result()
    assert listing("&priority=urgent&assignment=mine")[0]==1
    sql("UPDATE conversations SET priority='normal',assigned_user_id=NULL WHERE id=2 AND tenant_id=1")
    assert listing("&priority=urgent&assignment=mine")[0]==0
    print(size,"tenant/filter/assignment/waiting/concurrent commit OK",flush=True)


def benchmark(request,sql,repeats,cleanup=True):
    for previous, size in ((0,1000),(1000,10000),(10000,100000)):
        digits = "(SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)"
        seq = "a.n+10*b.n+100*c.n+1000*d.n+10000*e.n"
        rows = " CROSS JOIN ".join(digits+" "+alias for alias in "abcde")
        sql(f"""INSERT INTO conversations(tenant_id,uuid,channel_id,contact_id,status,last_message_at)
            SELECT 1,UUID(),2,2,'pending',TIMESTAMPADD(SECOND,{seq},'2020-01-01')
            FROM {rows} WHERE {seq}>={previous} AND {seq}<{size};
            INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
            SELECT c.tenant_id,c.id,UUID(),'in','contact','Escala QA','received',c.last_message_at
            FROM conversations c WHERE c.tenant_id=1 AND c.last_message_at>='2020-01-01'
                AND c.last_message_at<TIMESTAMPADD(SECOND,{size},'2020-01-01')
                AND c.last_message_at>=TIMESTAMPADD(SECOND,{previous},'2020-01-01');""")
        sql("ANALYZE TABLE conversations,messages,inbox_message_trace;")
        if size==100000:
            for term in ["","cala"]:
                status,data=request("?page=inbox&channel=webchat",headers={"X-ZYNKO-INBOX-LIST":"1","X-QA-PLAN":"1","X-ZYNKO-SEARCH":term},timeout=90)
                assert status==200 and (not term or f'data-total="{size}"' in data)
        measurements = {}
        for label, extra in (("first",{}),("next",{"X-ZYNKO-PAGE":"2"}),("deep",{"X-ZYNKO-PAGE":str(size//10)}),("search",{"X-ZYNKO-SEARCH":"Escala%20QA"})):
            samples=[]
            for _ in range(repeats):
                start=time.perf_counter()
                status,page=request("?page=inbox&channel=webchat",headers={"X-ZYNKO-INBOX-LIST":"1","X-ZYNKO-SIZE":"10","X-ZYNKO-PAGE":"1",**extra},timeout=60)
                samples.append(round(1000*(time.perf_counter()-start)))
                assert status==200 and page.count('class="conversation searchable')==10
                if label=="deep":
                    assert f'data-page="{size//10}"' in page
                if label=="search":
                    assert f'data-total="{size}"' in page
            measurements[label]=samples
        import statistics, math
        for label, values in measurements.items():
            print(size,label,"median",statistics.median(values),"p95",sorted(values)[math.ceil(.95*len(values))-1],values,flush=True)
        if not cleanup:
            check_list(request,sql,size)
    start=time.perf_counter()
    status,deep_link_page=request("?page=inbox&conversation=1",timeout=60)
    assert status==200 and 'data-current-conversation="1"' in deep_link_page
    print(f"Direct link at 100000: {round(1000*(time.perf_counter()-start))} ms",flush=True)
    if not cleanup:
        return
    sql("""DELETE m FROM messages m JOIN conversations c ON c.id=m.conversation_id AND c.tenant_id=m.tenant_id
        WHERE c.tenant_id=1 AND c.channel_id=2 AND c.contact_id=2 AND c.last_message_at>='2020-01-01'
          AND c.last_message_at<TIMESTAMPADD(SECOND,100000,'2020-01-01') AND m.body='Escala QA';
        DELETE FROM conversations WHERE tenant_id=1 AND channel_id=2 AND contact_id=2 AND last_message_at>='2020-01-01'
          AND last_message_at<TIMESTAMPADD(SECOND,100000,'2020-01-01');""")
def exercise(origin, password, secret, app_key, args, sql, run_qa, path):
    cookies = http.cookiejar.CookieJar()
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}),
                                         urllib.request.HTTPCookieProcessor(cookies))

    def request(path, data=None, headers=None, timeout=15):
        if isinstance(data, dict):
            data = urllib.parse.urlencode(data).encode()
        try:
            result = client.open(urllib.request.Request(origin + path, data, headers or {}), timeout=timeout)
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
    if args.media:
        print(run_qa(str(ROOT/"tests/policy-qa.php"),"--manifest-only"),flush=True)
        print(run_qa(str(ROOT/"tests/message-format.php")),flush=True)
        folder=path/"app-copy/storage/uploads/chat/1/1"
        folder.mkdir(parents=True,exist_ok=True)
        files=[]
        for ext, mime, codec in [('ogg','audio/ogg','libopus'),('mp3','audio/mpeg','libmp3lame'),('aac','audio/aac','aac'),('wav','audio/wav','pcm_s16le'),('mp4','video/mp4','aac'),('webm','video/webm','libopus')]:
            target=folder/('sample.'+ext)
            video=['-f','lavfi','-i','testsrc2=size=320x180:rate=15:duration=3','-c:v','libx264' if ext=='mp4' else 'libvpx'] if mime.startswith('video') else []
            subprocess.run([args.media,'-v','error','-f','lavfi','-i','sine=duration=3',*video,'-threads','1','-c:a',codec,str(target)],check=True)
            files.append(dict(url='uploads/chat/1/1/'+target.name,mime=mime,name=target.name))
        if args.real_audio:
            files.append(dict(provider_id='9876543210',provider_type='audio',mime='application/octet-stream',name='audio (1)'))
        sql("UPDATE messages SET media_json='"+json.dumps(files)+"' WHERE id=1;")
        for i,f in enumerate(files):
            url=origin+"channel-media.php?message_id=1&index="+str(i)
            source=(args.real_audio if i==6 else folder/f['name']).read_bytes()
            extension=['ogg','mp3','aac','wav','mp4','webm','ogg'][i]
            with client.open(urllib.request.Request(url+'&inline=1',headers={'Range':'bytes=2-17'})) as res:
                assert res.status==206 and res.read()==source[2:18] and res.headers['Content-Length']=='16'
                assert res.headers['Content-Range']==f'bytes 2-17/{len(source)}' and res.headers['Content-Disposition'].startswith('inline;')
                assert res.headers['Content-Type'].startswith(('audio/','video/')) and res.geturl().endswith('&inline=1')
            with client.open(url+'&download=1') as res:
                assert res.headers['Content-Disposition'].startswith('attachment;') and res.headers['Content-Disposition'].endswith('.'+extension+'"')
                assert res.read()==source and res.headers['Content-Length']==str(len(source))
        assert request("channel-media.php?message_id=1",headers={'Range':'bytes=999999999-'})[0]==416
        assert request("channel-media.php?message_id=5")[0]==404
        csrf=re.search(r'id="messageForm".*?name="csrf" value="([^"]+)"',body,re.S)[1]
        def post(action,**fields):
            status,raw=request('?page=inbox',dict(action=action,csrf=csrf,**fields),{'X-ZYNKO-AJAX':'1'})
            data=json.loads(raw)
            assert data['ok'],(status,data['message'])
            return data['data']
        post('media_policy',mode='manual',audio=1,video=1,visual=1,summary=1,translation=1,context=1)
        def job(i,op='start'):
            return post('inbox_media_ai',operation=op,message_id=1,index=i)
        assert job(0)['state']=='unavailable'
        run_qa('-r',"""require 'app/Support/DeploymentHealth.php';require 'app/Services/NivoMedia.php';
            $db=ZynkoDeploymentHealth::database(parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW));
            OpenAIProviderService::ensureSchema($db);
            $ai=new OpenAIProviderService($db,getcwd());$ai->saveGlobal(['enabled'=>1,'api_key'=>'qa-placeholder'],1);
            $ai->saveTenant(1,['enabled'=>1,'channels'=>['whatsapp']],1,zynkoPlanContext($db,1));""")
        for i in [0,0,4]:
            result=job(i)
            assert result['state']=='queued',result
        print(run_qa('bin/nivo-media.php'))
        for i in [0,4]:
            data=job(i)
            assert data['state']=='done' and data['result']['text']=='QA speech' and data['result']['summary']=='QA summary',data
        assert data['result']['visual']=='QA frames'
        assert sql("SELECT COUNT(*) FROM ai_usage_logs;")=="5"
        assert sql("SELECT COUNT(*) FROM nivo_media_jobs WHERE result_cipher NOT LIKE '%QA speech%';")=="2"
        sql("UPDATE ai_provider_settings SET monthly_budget_usd=0.001 WHERE id=1;")
        job(1)
        assert 'blocked' in run_qa('bin/nivo-media.php')
        sql("UPDATE ai_provider_settings SET monthly_budget_usd=NULL WHERE id=1;")
        (path/'app-copy/storage/qa-failure').touch()
        assert job(3)['state']=='queued'
        assert 'review' in run_qa('bin/nivo-media.php')
        assert job(3)['state']=='review' and run_qa('bin/nivo-media.php').strip()=='idle'
        (path/'app-copy/storage/qa-failure').unlink()
        sample=json.dumps([files[2]])
        if args.real_audio:
            files.append(dict(provider_id='9876543210',provider_type='audio',mime='application/octet-stream',name='audio (1)'))
        sql("UPDATE messages SET media_json='"+sample+"' WHERE id IN (2,3);")
        dispatch="""require 'app/Support/DeploymentHealth.php';require 'app/Services/NivoMedia.php';
           $db=ZynkoDeploymentHealth::database(parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW));
           $service=new NivoMedia($db,getcwd());
           foreach([2,3,3] as $id)$service->incoming(1,1,$id,json_decode($db->query("SELECT media_json FROM messages WHERE id=".$id)->fetchColumn(),true),'[audio]');"""
        post('media_policy',mode='smart',context=1,audio=1)
        run_qa('-r',dispatch)
        assert sql("SELECT COUNT(*) FROM nivo_media_jobs WHERE message_id IN (2,3)")=='0'
        post('media_policy',mode='auto',audio=1)
        run_qa('-r',dispatch)
        assert sql("SELECT message_id FROM nivo_media_jobs WHERE state='queued'")=='3'
        assert 'done' in run_qa('bin/nivo-media.php')
        post('media_policy',mode='manual',audio=1,video=1,visual=1,summary=1,translation=1,context=1)
        print('OK provider failure without retry, smart hold, automatic dedup, outgoing excluded')
        post("message_send",conversation_id=2,body="**Hola** _Omar_ 😊\n~pendiente~")
        rendered=request("?page=inbox&conversation=2")[1]
        assert '<strong>Hola</strong> <em>Omar</em> 😊' in rendered and '<del>pendiente</del>' in rendered
        print("OK private range/download, isolation, budget, real extraction, mock provider, dedup and encrypted storage",flush=True)
        if args.edge:
            subprocess.run(["node",str(ROOT/"tests/inbox-edge.mjs"),args.edge,origin,str(args.evidence or "")],
                input=json.dumps({"password":password,"mediaOnly":True,"realAudio":bool(args.real_audio),"sample":str(folder/"sample.mp3")}),text=True,check=True,timeout=160)
        return
    if args.list_only:
        print(run_qa(str(ROOT/"tests/policy-qa.php"),"--manifest-only"),flush=True)
        # Coordinate the SQL writer and HTTP reader without committing an intermediate state.
        from concurrent.futures import ThreadPoolExecutor
        gate="qa_"+secrets.token_hex(8)
        with ThreadPoolExecutor(1) as pool:
            future=pool.submit(sql,f"""START TRANSACTION;
                UPDATE conversations SET priority='urgent' WHERE tenant_id=1 AND id=2;
                SELECT GET_LOCK('{gate}',0); SELECT SLEEP(3); COMMIT; SELECT RELEASE_LOCK('{gate}');""")
            for _ in range(30):
                if sql(f"SELECT IS_USED_LOCK('{gate}') IS NOT NULL")=="1":
                    break
                time.sleep(.03)
            else:
                raise AssertionError("SQL writer did not start")
            def urgent():
                status,data=request("?page=inbox&channel=webchat&priority=urgent",headers={"X-ZYNKO-INBOX-LIST":"1"})
                assert status==200
                return int(re.search(r'data-total="(\d+)"',data)[1])
            assert urgent()==0 and not future.done()
            future.result()
            assert urgent()==1
            print("OK independent HTTP reader before and after concurrent commit",flush=True)
        sql("""INSERT INTO conversations(id,tenant_id,uuid,channel_id,contact_id,status,last_message_at)
            VALUES """+",".join(f"({n},1,UUID(),2,2,'pending','2021-01-01')" for n in range(100,131))+";")
        sql("""INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
            SELECT 1,id,UUID(),'in','contact',CONCAT('Sample ',id),'received','2021-01-01'
            FROM conversations WHERE id BETWEEN 100 AND 130;
            INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,type,body,status,sent_at)
            VALUES (1,100,UUID(),'in','contact','text','Earlier','received','2019-01-01'),
                   (1,100,UUID(),'in','contact','greeting','Ignore greeting','received',NOW()),
                   (1,101,UUID(),'in','contact','text','Tie winner','received','2021-01-01');""")
        headers={"X-ZYNKO-INBOX-LIST":"1","X-ZYNKO-SIZE":"10"}
        def rows(term="",page=1):
            status,html=request("?page=inbox&channel=webchat",headers={**headers,"X-ZYNKO-SEARCH":term,"X-ZYNKO-PAGE":str(page)})
            assert status==200
            return [int(i) for i in re.findall(r'data-conversation-id="(\d+)"',html)]
        assert rows("ample",1)==list(range(130,120,-1))
        assert rows("ample",2)==list(range(120,110,-1))
        assert rows("ample",999)==list(range(110,101,-1))+[100]
        assert rows("winner")==[101] and not rows("Earlier") and not rows("greeting")
        assert not rows("secreto")
        assert 'data-page="4"' in request("?page=inbox&conversation=100&channel=webchat")[1]
        if args.edge:
            subprocess.run(["node",str(ROOT/"tests/inbox-edge.mjs"),args.edge,origin],
                input=json.dumps({"password":password,"listOnly":True}),text=True,check=True,timeout=140)
        sql("""UPDATE tenants SET uuid=UUID() WHERE id=1;
            UPDATE subscription_plans SET allowed_channels_json=JSON_ARRAY('whatsapp') WHERE code='pro';""")
        assert not rows()
        print("OK stable order, deep clamp, direct link, latest-only search, tenant and plan",flush=True)
        return
    if args.benchmark:
        return benchmark(request,sql,args.benchmark,False)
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

    if args.notice_reply:
        assert "inserted=10" in run_qa("bin/inbox-followups.php","--seed-replies")
        subprocess.run(["node",str(ROOT/"tests/inbox-edge.mjs"),args.edge,origin,str(args.evidence or "")],
            input=json.dumps({"password":password,"noticeReply":True}),text=True,check=True,timeout=110)
        _, inbox=request("?page=inbox&conversation=2")
        scope=re.search(r'name="zynko-inbox-scope" content="([^"]+)"',inbox)[1]
        body={"action":"message_send","csrf":form_token,"conversation_id":"2",
              "notice_scope":scope,"notice_message":"4","body":"QA notice another tab"}
        _, repeated=request("?page=inbox",body,{"X-ZYNKO-AJAX":"1"})
        assert json.loads(repeated)["data"]["already_registered"]
        assert sql("SELECT COUNT(*) FROM messages WHERE conversation_id=2 AND direction='out' AND body LIKE '%QA notice%'")=="1"
        print("OK notice reply deduplicated across independent authenticated sessions",flush=True)
        return

    if args.compose_media:
        assert "inserted=10" in run_qa("bin/inbox-followups.php","--seed-replies")
        subprocess.run(["node",str(ROOT/"tests/inbox-edge.mjs"),args.edge,origin,str(args.evidence or "")],
            input=json.dumps({"password":password,"composeMedia":True}), text=True,check=True,timeout=220)
        rows=sql("SELECT body FROM messages WHERE conversation_id=2 AND direction='out' AND type='media' AND body LIKE 'QA multimedia%'").splitlines()
        assert sorted(rows)==['QA multimedia camera','QA multimedia video'],rows
        assert sql("SELECT COUNT(*) FROM messages WHERE conversation_id=2 AND direction='out' AND type='media' AND media_json LIKE '%grabacion.%'")!="0"

        import uuid

        def upload(files, request_id):
            boundary="zynkoQA"+secrets.token_hex(12)
            chunks=[]
            for name,value in {"action":"message_send","csrf":form_token,"conversation_id":"2",
                               "send_request":request_id,"body":"QA multifile"}.items():
                chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode())
            for name,content in files:
                chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="attachments[]"; filename="{name}"\r\n'
                              'Content-Type: application/octet-stream\r\n\r\n'.encode()+content+b"\r\n")
            chunks.append(f"--{boundary}--\r\n".encode())
            status,result=request("?page=inbox",b"".join(chunks),{
                  "Content-Type":"multipart/form-data; boundary="+boundary,"X-ZYNKO-AJAX":"1"})
            assert status<500,status
            return json.loads(result)

        pdf=b"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"
        assert not upload([("qa.pdf",pdf),("qa.exe",b"MZ"+bytes(80))],str(uuid.uuid4()))["ok"]
        assert not upload([("qa.txt",b"QA document")]*6,str(uuid.uuid4()))["ok"]
        assert sql("SELECT COUNT(*) FROM messages WHERE body='QA multifile'")=="0"
        request_id=str(uuid.uuid4())
        first=upload([("qa.pdf",pdf),("qa.txt",b"QA document")],request_id)
        second=upload([("qa.pdf",pdf),("qa.txt",b"QA document")],request_id)
        assert first["ok"] and second["data"]["already_registered"],(first,second)
        assert sql("SELECT COUNT(*) FROM messages WHERE body='QA multifile'")=="1"
        mid=first["data"]["message_id"]
        with client.open(origin+f"channel-media.php?message_id={mid}&index=0&download=1") as response:
            assert response.headers["Content-Type"]=="application/pdf" and "qa.pdf" in response.headers["Content-Disposition"]
            assert response.read()==pdf
        try:
            urllib.request.build_opener(urllib.request.ProxyHandler({})).open(
                origin+f"channel-media.php?message_id={mid}&index=0&download=1")
            raise AssertionError("Private media accepted unauthenticated request")
        except urllib.error.HTTPError as error:
            assert error.code==401,error.code
        def save_reply(**data):
            _, payload = request("?page=inbox",dict(action="quick_reply_save",csrf=form_token,**data),{"X-ZYNKO-AJAX":"1"})
            return json.loads(payload)["ok"]
        assert save_reply(shortcut="qa-original",title="QA original",body="**Frase**")
        original=sql("SELECT id FROM quick_replies WHERE tenant_id=1 AND shortcut='qa-original'")
        sql("UPDATE quick_replies SET media_json=JSON_ARRAY(JSON_OBJECT('name','QA.pdf','url','uploads/quick-replies/1/fixture.pdf')) WHERE id="+original)
        assert save_reply(source_reply_id=original,shortcut="qa-copia",title="QA copia",body="**Frase**")
        copy=sql("SELECT id FROM quick_replies WHERE tenant_id=1 AND shortcut='qa-copia'")
        assert sql("SELECT JSON_UNQUOTE(JSON_EXTRACT(media_json,'$[0].name')) FROM quick_replies WHERE id="+copy)=="QA.pdf"
        assert save_reply(quick_reply_id=copy,shortcut="qa-copia",title="QA editada",body="**Editada**")
        _, payload = request("?page=inbox",dict(action="quick_reply_delete",csrf=form_token,quick_reply_id=copy),{"X-ZYNKO-AJAX":"1"})
        assert json.loads(payload)["ok"]
        assert sql("SELECT active FROM quick_replies WHERE id="+copy)=="0"
        assert sql("SELECT COUNT(*) FROM quick_replies WHERE tenant_id<>1")=="0"
        print("OK authenticated quick reply create, duplicate attachment, edit, remove and tenant binding")
        print("OK mixed upload rejection, six-file limit, private download and idempotent multifile retry")
        return

    if args.seed_replies_only:
        expected = {'bienvenida': '93b5e3cfe2e4d26923964ef2288a042b2d4efd930183ad3b3169889d36261a7a', 'sistemas': '7f9e1ccab1f96b13fb9c75d9d87c7002363c0852b61eecca4ca6fabfe84bfc32', 'izzy': '2e06be2b9ec6f95a4c613594a867aacb5ed5d4f9050a0d26b15cc60a576b3cd4', 'cami': 'b8a39d4cf437be7795f07f2f162403927d18d877d18835cbac091b1ef85e10ad', 'zynko': 'e26ab7df76a3b8e7c7b377a411ba3a166e9adf603772dbc1f3534255f00fe92c', 'planes': 'd500b7c13161384d29cf2e8270b2938572599632447b9c2bbc01e7651ad41a24', 'demo': '8394529596539f63a3e1a0a362373956cdbb68b262a0764edcb2f4c4291acdc2', 'revisar': 'c8c4af5ff11c835c61a411044dacaff7ea3b3a61956cc6a445051fed559eb0f3', 'seguimiento': '6ea27672ff57abc4a018646c1471fc7c9057a1d0e033db2c795e2bc23f75b1a0', 'gracias': '81a0c9ab6e3f66f77b53f6827f53f14d185f796f11678301362ac543e8b61c33'}
        assert "inserted=10" in run_qa("bin/inbox-followups.php","--seed-replies")
        actual = dict(line.split("\t") for line in sql(
            "SELECT shortcut,SHA2(body,256) FROM quick_replies WHERE tenant_id=1").splitlines())
        assert actual == expected, actual
        assert sql("SELECT COUNT(*) FROM quick_replies WHERE tenant_id<>1") == "0"
        reply_id = sql("SELECT id FROM quick_replies WHERE tenant_id=1 AND shortcut='demo'")
        _, response = request("?page=inbox", dict(action="quick_reply_save", csrf=form_token,
            conversation_id=2, quick_reply_id=reply_id, shortcut="demo", title="QA", body="Personalizada"),
            {"X-ZYNKO-AJAX":"1"})
        assert json.loads(response)["ok"], response[:200]
        assert "inserted=0" in run_qa("bin/inbox-followups.php","--seed-replies")
        assert sql("SELECT body FROM quick_replies WHERE tenant_id=1 AND shortcut='demo'") == "Personalizada"
        assert sql("SELECT COUNT(*) FROM quick_replies") == "10"
        print("OK institutional replies exact UTF-8, authenticated edit, tenant isolation and no overwrite")
        return

    if args.locations_only:
        sql("INSERT INTO quick_replies(tenant_id,shortcut,title,body) VALUES(1,'demo','QA','personalizada')")
        assert "inserted=9" in run_qa("bin/inbox-followups.php","--seed-replies")
        assert "inserted=0" in run_qa("bin/inbox-followups.php","--seed-replies")
        assert sql("SELECT COUNT(*) FROM quick_replies WHERE tenant_id=1")=="10"
        assert sql("SELECT COUNT(*) FROM quick_replies WHERE tenant_id=2 OR (shortcut='demo' AND body!='personalizada')")=="0"
        def inbox_post(action,**params):
            return json.loads(request("?page=inbox",dict(action=action,csrf=form_token,conversation_id=2,**params),{"X-ZYNKO-AJAX":"1"})[1])
        assert not inbox_post('conversation_assign',user_id=990)['ok']
        if sql("SELECT COALESCE(assigned_user_id,0) FROM conversations WHERE id=2")=='0':
            assert inbox_post('conversation_assign',user_id=1)['ok']
        assert sql("SELECT assigned_user_id FROM conversations WHERE id=2")=='1'
        params=dict(responsible=1,follow_up_date="2032-01-02",follow_up_time="09:15",follow_up_note="QA")
        assert not inbox_post('followup_save',**params,notify_whatsapp=1)['ok']
        for _ in range(2):assert inbox_post('followup_save',**params)['ok']
        assert sql("SELECT COUNT(*) FROM conversation_followup_delivery WHERE state='pending'")=='1'
        assert sql("SELECT due_utc FROM conversation_followup_delivery WHERE state='pending'")=='2032-01-02 15:15:00'
        assert not run_qa("bin/inbox-followups.php").strip()
        sql("UPDATE conversation_followup_delivery SET due_utc=UTC_TIMESTAMP()-INTERVAL 1 MINUTE")
        result=run_qa("bin/inbox-followups.php")
        assert 'internal ready' in result,result
        assert not run_qa("bin/inbox-followups.php").strip()
        def reminders():return json.loads(request('?page=inbox&browser_notifications=1')[1]).get('followups',[])
        items=reminders()
        assert len(items)==1 and int(items[0]['conversation_id'])==2,items
        if not args.edge:
            assert inbox_post('followup_seen',followup_id=items[0]['followup_id'])['ok'] and not reminders()
        if args.baseline:
            run_qa('-r', '''
                require 'app/Support/DeploymentMigrations.php';
                require 'app/Support/DeploymentHealth.php';
                function releaseRead($path){return file_get_contents($path);}
                $db=ZynkoDeploymentHealth::database(parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW));
                ZynkoDeploymentMigrations::plan($db,getcwd(),dirname(getcwd()).'/previous','2.31.195',false);
            ''')
            print('OK deployment manifest and update from 195')
        print('OK institutional preload, preservation, assignment, reminder worker, reprogram, notification and acknowledgement',flush=True)
        fixed = {"latitude": 0, "longitude": -87.2068, "address": "QA <b>Destino</b>"}
        for outbound in (False, True):
            field, key = ("smb_message_echoes", "message_echoes") if outbound else ("messages", "messages")
            suffix = "out" if outbound else "in"
            event = message(f"wamid.qa_location_{suffix}", "", echo=outbound)
            event.update(type="location", location=fixed)
            for _ in range(2):
                assert deliver(*webhook(field, key, [event]))[0] == 200
            assert sql(f"SELECT CONCAT(conversation_id,':',direction,':',type) FROM messages WHERE external_message_id='wamid.qa_location_{suffix}'") == f"1:{suffix}:location"
        for idx,emoji in enumerate(['🙏','👍','','😊']):
            event=message(f'wamid.qa_reaction_{idx}', '')
            event.update(type='reaction',reaction={'message_id':'wamid.qa_location_out' if idx<3 else 'wamid.absent','emoji':emoji})
            for _ in range(2):
                assert deliver(*webhook('messages','messages',[event]))[0]==200
            items=json.loads(request('?page=inbox&conversation=1&inbox_snapshot=1')[1])['data']['messages']
            badges=[x['reaction_badges'] for x in items if x.get('reaction_badges')]
            assert (len(badges)==1 and emoji in badges[0]) if idx<2 else not badges, badges
            if idx==3:assert any('😊' in x.get('reaction_html','') for x in items)
        assert sql("SELECT COUNT(*) FROM messages WHERE external_message_id LIKE 'wamid.qa_reaction_%'")=='4'
        print('OK reaction add, replace, remove, missing target and replay')
        unsupported = message("wamid.qa_location_unsupported", "", echo=True)
        unsupported.update(type="unsupported", unsupported={"type": "location"})
        assert deliver(*webhook("smb_message_echoes", "message_echoes", [unsupported]))[0] == 200
        assert sql("SELECT COUNT(*) FROM messages WHERE external_message_id LIKE 'wamid.qa_location_%'") == "3"
        sql("""INSERT INTO messages (tenant_id,conversation_id,uuid,direction,sender_type,type,body,sent_at)
            VALUES (1,1,UUID(),'out','user','text','📍 Ubicación: 0, -87.2068',NOW());
            INSERT INTO channel_structured_outbox (message_id,tenant_id,channel_id,payload_json)
            VALUES (LAST_INSERT_ID(),1,1,JSON_OBJECT('kind','location','latitude',0,'longitude',-87.2068));""")

        for suffix in ("", "&inbox_snapshot=1"):
            status, page = request("?page=inbox&conversation=1"+suffix)
            assert status == 200 and page.count("inbox-location-card") == 4, page[:500]
            cards = "\n".join(m.get("location_html","") for m in json.loads(page)["data"]["messages"]) if suffix else page
            assert "QA &lt;b&gt;Destino&lt;/b&gt;" in cards and "query=0%2C-87.2068" in cards, (suffix, re.findall(r'inbox-location-link.{0,180}',cards)[:2])
            assert "no compatible" in page
        assert sql("SELECT COUNT(*) FROM realtime_events WHERE payload_json LIKE '%87.2068%'") == "0"
        live=message('wamid.qa_live_marker','',echo=True)
        live.update(type='unsupported',unsupported={'type':'live_location'})
        assert deliver(*webhook('smb_message_echoes','message_echoes',[live]))[0]==200
        assert sql("SELECT type FROM messages WHERE external_message_id='wamid.qa_live_marker'")=='live_location'
        if args.edge:
            event=message('wamid.qa_rx_end','',echo=True)
            event.update(type='reaction',reaction={'message_id':'wamid.qa_location_in','emoji':'🙏'})
            assert deliver(*webhook('smb_message_echoes','message_echoes',[event]))[0]==200
            status,view=request('?page=inbox&conversation=1')
            assert view.count('class="inbox-reaction"')==2,(status,view.count('class="inbox-reaction"'),sql("SELECT m.id,m.type,m.conversation_id,t.quoted_provider_id FROM messages m LEFT JOIN inbox_message_trace t ON m.id=t.message_id WHERE m.type='reaction'"))
            subprocess.run(['node',str(ROOT/'tests/inbox-edge.mjs'),args.edge,origin,str(args.evidence or '')],
                input=json.dumps({'password':password,'reminder':True}),text=True,check=True,timeout=110)
            assert not reminders()
        # Replace only outbound adapters inside the disposable test copy. No network.
        agent=sql("SELECT uuid FROM users WHERE id=1")
        grant=json.dumps(dict(agent=agent,company="db3ff951-e88a-4631-a664-0321dfa24982",verified=True,
                              authorized=True,until=int(time.time()+3600),phone="15555550999",channel=1,template="9999"),separators=(",",":"))
        with (path/"qa.env").open("a") as cfg:
            cfg.write(f'ZYNKO_FOLLOWUP_EMAIL=1\nZYNKO_FOLLOWUP_WHATSAPP=1\nZYNKO_FOLLOWUP_GRANT_1_1={grant}\n')
        for service,method,stub in [
            ("ChannelProviderGateway","sendApprovedTemplate","if($to!=='15555550999'||$id!=='9999')throw new LogicException();return ['messages'=>[['id'=>'qa']]];"),
            ("NotificationService","send","if($to!=='inbox@example.invalid')throw new LogicException();return ['success'=>true];")]:
            file=path/"app-copy/app/Services"/(service+".php")
            code=file.read_text(encoding="utf8")
            pos=code.index("{",code.index("public function "+method+"("))+1
            file.write_text(code[:pos]+stub+code[pos:],encoding="utf8")
        for blocked in [False,True]:
            if blocked:
                sql("UPDATE contacts SET phone='15555550999',email='inbox@example.invalid' WHERE tenant_id=1 AND id=2")
            assert inbox_post('followup_save',**params,notify_whatsapp=1,notify_email=1)['ok']
            sql("UPDATE conversation_followup_delivery SET due_utc=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE state='pending'")
            outcome=run_qa("bin/inbox-followups.php")
            assert outcome.count('blocked' if blocked else 'accepted')==2,outcome
            assert not run_qa('bin/inbox-followups.php').strip()
        print('OK simulated authorized email/WhatsApp, same contact blocked, no retry')
        print("OK signed incoming and echoed location, deduplication, unsupported, Inbox HTML and snapshot, no coordinates in realtime events")
        return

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
    print(run_qa(str(ROOT / "tests/policy-qa.php")),flush=True)
    def attention(action, **kw):
        status, result=request("?page=chatbot",dict(action=action,csrf=form_token,**kw),{"X-ZYNKO-AJAX":"1"})
        return json.loads(result)["ok"] if status==200 else False
    params=dict(mode="human",zone="America/Tegucigalpa",start="08:00",end="17:00",resume="0")
    assert not attention("attention_policy",operation="save",scope=3,**params)
    assert attention("attention_policy",operation="save",scope=2,**params)
    assert "channel_2" in sql("SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=1")
    assert attention("attention_policy",operation="save",scope=2,**dict(params,mode="outside"))
    assert attention("attention_policy",operation="inherit",scope=2)
    assert "channel_2" not in sql("SELECT channel_policy_json FROM bot_profiles WHERE tenant_id=1")
    assert not attention("attention_hold",operation="manual",conversation_id=3)
    assert "PSID" in request("?page=inbox&conversation="+messenger_cid)[1]
    for size in (100,50,20,10):
        status, page=request("?page=inbox&conversation=1",headers={"X-ZYNKO-INBOX-LIST":"1","X-ZYNKO-SIZE":str(size),"X-ZYNKO-SEARCH":"Paginaci%C3%B3n"})
        assert status==200 and 'data-total="27"' in page and page.count('class="conversation searchable')==min(size,27)
        if size==100:
            deep_id=re.findall(r'data-conversation-id="(\d+)"',page)[-1]
    status,linked=request("?page=inbox&conversation="+deep_id)
    assert status==200 and f'data-current-conversation="{deep_id}"' in linked and 'data-page="3"' in linked,(status,deep_id,re.findall(r'data-(?:current-conversation|page|size|total)="[0-9]+"',linked)[:12],linked[-180:])
    print("OK authenticated policy CRUD, cross-tenant rejection, PSID, filters, deep link and pagination 100/50/20/10",flush=True)
    # Preserve the user's choice across page requests while the selected conversation stays open.
    for size in (20,10):
        status, page=request("?page=inbox&conversation=1",headers={"X-ZYNKO-INBOX-LIST":"1","X-ZYNKO-SIZE":str(size)})
        assert f'data-size="{size}"' in page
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
        assert sql("SELECT reason FROM nivo_attention_state WHERE tenant_id=1 AND conversation_id=1")=="external"
        assert sql("SELECT reason FROM nivo_attention_state WHERE tenant_id=1 AND conversation_id=2")=="agent"
        assert sql("SELECT COUNT(*) FROM messages WHERE tenant_id=1 AND sender_type='bot' AND id>9")=="0"
        print("OK real agent and echo pause, zero automated responses",flush=True)
    concurrency = str(ROOT / "tests/attention-concurrency-qa.php")
    event_id = sql("SELECT id FROM messages WHERE tenant_id=1 AND conversation_id=1 AND direction='in' ORDER BY id LIMIT 1")
    assert run_qa(concurrency,event_id,"interrupt").strip()=="rolled back"
    with ThreadPoolExecutor(4) as pool:
        results = list(pool.map(lambda _: run_qa(concurrency, event_id).strip(), range(4)))
    assert sorted(results) == ["duplicate"] * 3 + ["winner"], results
    with ThreadPoolExecutor(2) as pool:
        pause=pool.submit(run_qa,concurrency,event_id,"pause")
        for _ in range(20):
            if sql("SELECT IS_USED_LOCK(CONCAT(DATABASE(),':qa_hold')) IS NOT NULL")=="1":
                break
        else:
            raise AssertionError("The competing pause did not acquire its lock")
        send=pool.submit(run_qa,concurrency,event_id,"dispatch")
        assert send.result().strip()=="cancelled"
        assert pause.result().strip()=="paused"
    flow_event = sql("SELECT id FROM messages WHERE tenant_id=1 AND conversation_id=2 AND direction='in' ORDER BY id LIMIT 1")
    sql("""UPDATE conversations SET assigned_user_id=NULL,status='open' WHERE tenant_id=1 AND id=2;
        DELETE FROM nivo_attention_state WHERE tenant_id=1 AND conversation_id=2;
        SET @graph='{"dailyLimit":500,"nodes":[{"id":"start","type":"start","text":"","next":"reply"},{"id":"reply","type":"message","text":"QA flow once","next":"end"},{"id":"end","type":"end","text":""}]}';
        INSERT INTO nivo_flows(tenant_id,name,draft_json) VALUES(1,'QA published concurrency',@graph);
        SET @flow=LAST_INSERT_ID();
        INSERT INTO nivo_flow_versions(tenant_id,flow_id,number,graph_json,published_by) VALUES(1,@flow,1,@graph,1);
        INSERT INTO nivo_flow_channels(tenant_id,channel_id,flow_id,version) VALUES(1,2,@flow,1);""")
    with ThreadPoolExecutor(4) as pool:
        results=list(pool.map(lambda _:run_qa(concurrency,flow_event,"flow").strip(),range(4)))
    assert sorted(results)==["0","0","0","1"], results
    assert sql("SELECT COUNT(*) FROM messages WHERE tenant_id=1 AND conversation_id=2 AND body='QA flow once'")=="1"
    sql("""UPDATE nivo_flow_runs SET node_id=NULL,state='waiting' WHERE tenant_id=1 AND conversation_id=2;
        UPDATE nivo_flow_versions SET graph_json=JSON_SET(graph_json,'$.nodes[2].type','handoff')
            WHERE tenant_id=1 AND flow_id=(SELECT flow_id FROM nivo_flow_channels WHERE tenant_id=1 AND channel_id=2);
        INSERT INTO messages(tenant_id,conversation_id,uuid,direction,sender_type,body,status,sent_at)
            VALUES(1,2,UUID(),'in','contact','QA transfer','received',NOW());""")
    handoff=sql("SELECT MAX(id) FROM messages WHERE tenant_id=1 AND conversation_id=2 AND direction='in'")
    assert run_qa(concurrency,handoff,"flow").strip()=="1"
    assert sql("SELECT CONCAT(c.status,':',a.reason) FROM conversations c JOIN nivo_attention_state a ON a.tenant_id=c.tenant_id AND a.conversation_id=c.id WHERE c.tenant_id=1 AND c.id=2")=="pending:transfer"
    print("OK parallel attention and Flow, cancelled dispatch and persisted handoff", flush=True)

    if args.scale:
        # Windows PHP has a single built-in server worker. Use a second listener for true HTTP overlap.
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0))
            sibling_address=f"127.0.0.1:{sock.getsockname()[1]}"
        sibling=subprocess.Popen([args.php,"-S",sibling_address,"-t",str(path/"app-copy/public"),str(path/"router.php")],
            cwd=path/"app-copy",env=dict(os.environ,ZYNKO_ENV_FILE=str(path/"qa.env")),
            stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        try:
            for _ in range(50):
                try:
                    with socket.create_connection(("127.0.0.1",int(sibling_address.rsplit(":",1)[1])),timeout=.5):
                        break
                except OSError:
                    time.sleep(.1)
            payload,signature=webhook("messages","messages",[message("wamid.qa_simultaneous","QA parallel signed request")])
            barrier=Barrier(2)
            def parallel_ingress(base):
                req=urllib.request.Request(base+"provider-webhook.php",payload,
                    {"Content-Type":"application/json","X-Hub-Signature-256":signature})
                barrier.wait(timeout=5)
                with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(req,timeout=15) as response:
                    return response.status
            with ThreadPoolExecutor(2) as pool:
                assert list(pool.map(parallel_ingress,[origin,"http://"+sibling_address+"/"]))==[200,200]
            assert sql("SELECT COUNT(*) FROM messages WHERE tenant_id=1 AND external_message_id='wamid.qa_simultaneous'")=="1"
            print("OK two simultaneous signed HTTP deliveries on independent PHP workers",flush=True)
        finally:
            sibling.terminate()
            sibling.wait(timeout=10)
        benchmark(request,sql,3)
    sql("RENAME TABLE inbox_message_stars TO qa_unavailable_stars;")
    try:
        status, failure = request("?page=inbox&conversation=1", timeout=60 if args.scale else 15)
        assert status == 503 and 'id="messages"' not in failure and "QA mensaje" not in failure
        assert health_request()[0] == 503
    finally:
        sql("RENAME TABLE qa_unavailable_stars TO inbox_message_stars;")
    assert request("?page=inbox&conversation=1", timeout=60 if args.scale else 15)[0] == 200
    print("OK injected SQL failure rejects partial UI and release health; restoring dependency recovers")


if __name__ == "__main__":
    main()
