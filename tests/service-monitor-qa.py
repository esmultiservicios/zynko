"""Authenticated service probe against the isolated API and a controlled TLS relay."""

from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import hashlib
import json
import runpy
import secrets
import time


def check(sql, run_qa, app, address, openssl):
    tls_origin = runpy.run_path(str(Path(__file__).with_name("api-rotation-qa.py")))["tls_origin"]
    prefix = "zk_" + secrets.token_hex(5)
    token = prefix + "." + secrets.token_hex(24)
    digest = hashlib.sha256(token.encode()).hexdigest()
    sql(f"""INSERT INTO api_keys(id,tenant_id,uuid,name,key_prefix,key_hash,scopes_json,expires_at,channel_id)
        VALUES(95,1,UUID(),'QA monitor','{prefix}','{digest}',JSON_ARRAY('health:read'),NOW()+INTERVAL 30 DAY,1);
        INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json,rate_limit_per_minute)
        VALUES(95,1,JSON_ARRAY('127.0.0.1'),100);""")
    probe = """
        require 'app/Support/DeploymentHealth.php'; require 'app/Services/ServiceMonitor.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        $options=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
        $env['APP_URL']=$options['base'];
        $db=ZynkoDeploymentHealth::database($env);
        $monitor=new ZynkoServiceMonitor($db,getcwd(),$env,1);
        if($options['lock']){
            $other=ZynkoDeploymentHealth::database($env);
            $other->query("SELECT GET_LOCK('zynko_service_monitor_run',0)")->fetchColumn();
            echo json_encode($monitor->run(false,false));
            exit;
        }
        if($options['alert']){
            $send=new ReflectionMethod($monitor,'sendSummary');
            $change=['key'=>'api','name'=>'API','old'=>'up','new'=>'down','detail'=>'QA'];
            echo json_encode($send->invoke($monitor,[$change+['status'=>'down']],[$change],['monitor_email'=>'qa@example.invalid']));
            exit;
        }
        echo json_encode($monitor->checkIntegrationApi($options['token']));
    """
    delay = 0
    with tls_origin(app / "storage", openssl, [address], monitor_delay=lambda: time.sleep(delay)) as (base, _):
        def measure(value=token, lock=False, alert=False):
            return json.loads(run_qa("-d", f"curl.cainfo={app / 'storage/tls.crt'}", "-r", probe,
                stdin=json.dumps(dict(base=base, token=value, lock=lock, alert=alert))))

        def expect(stage, status, http=200, **opts):
            result = measure(**opts)
            assert (result["stage"], result["status"], result["http_status"]) == (stage, status, http), result
            print(f"OK monitor {stage}: {status} HTTP {http} {result['elapsed_ms']} ms cURL {result['curl_errno']}", flush=True)
            return result

        expect("functional", "up")
        expect("authentication", "degraded", 401, value="zk_" + "f" * 10 + "." + "f" * 48)
        sql("UPDATE api_keys SET scopes_json=JSON_ARRAY('channels:read') WHERE id=95")
        expect("permissions", "degraded", 403)
        sql("UPDATE api_keys SET scopes_json=JSON_ARRAY('health:read') WHERE id=95")
        with ThreadPoolExecutor(3) as workers:
            assert all(result["status"] == "up" for result in workers.map(lambda _: measure(), range(3)))
        print("OK concurrent authenticated probes", flush=True)
        delay = 5.1
        expect("latency", "degraded")
        delay = 8.2
        assert expect("response_wait", "down", 0)["curl_errno"] == 28
        delay = 0
        expect("functional", "up")
        assert sql("SELECT last_used_at IS NULL FROM api_keys WHERE id=95") == "1"
        busy = measure(lock=True)
        assert busy["skipped"] and busy["checked_at"] is None and not busy["changes"], busy
        print("OK monitor lock skips a concurrent run without a new sample", flush=True)
        assert measure(alert=True) is False
        print("OK missing transport does not report an alert as sent", flush=True)

    print(run_qa("-r", """
        require 'app/Support/DeploymentHealth.php'; require 'app/Services/MetaCoexistenceInbox.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        $db=ZynkoDeploymentHealth::database($env);
        $now=time();
        $db->prepare("UPDATE channels SET settings_json=JSON_SET(settings_json,'$.coexistence_reauthorized_at',CAST(? AS UNSIGNED)) WHERE id=1")->execute([$now]);
        $worker=new MetaCoexistenceInbox($db,getcwd(),$env);
        $channel=$db->query('SELECT * FROM channels WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        foreach([[$now-10,'connected'],[$now+1,'disconnected']] as [$at,$expected]){
            $worker->enqueue($channel,['account'=>$channel['external_account_id'],'topic'=>'account_update','events'=>[
                ['event'=>'PARTNER_REMOVED','time'=>$at,'reason'=>'PRIMARY_INACTIVITY','initiated_by'=>'SYSTEM']]]);
            $worker->run();
            if($db->query('SELECT status FROM channels WHERE id=1')->fetchColumn()!==$expected)throw new RuntimeException('Unexpected lifecycle state');
        }
        echo 'OK old signed removal keeps the reauthorized channel and a new removal changes its state';
    """), flush=True)
