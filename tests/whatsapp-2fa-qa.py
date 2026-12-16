"""Loopback-only authentication tests with an in-memory Meta transport."""
import base64
import concurrent.futures
import hashlib
import hmac
import http.cookiejar
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
from pathlib import Path
import re
import secrets
import struct
import subprocess
import threading
import time
import urllib.error
import urllib.parse
import urllib.request


def code_at(secret, now=None):
    step = int(now or time.time()) // 30
    result = hmac.new(base64.b32decode(secret), struct.pack(">Q", step), hashlib.sha1).digest()
    offset = result[-1] & 15
    return f"{(int.from_bytes(result[offset:offset+4], 'big') & 0x7fffffff) % 1000000:06d}"


def check(origin, sql, password, run_qa, env_file, app, edge=None, evidence=None):
    assert urllib.parse.urlsplit(origin).hostname == "127.0.0.1"
    secret = base64.b32encode(secrets.token_bytes(20)).decode()
    recovery = secrets.token_hex(16).upper()
    transport = {"status": 200, "codes": [], "category": "AUTHENTICATION", "otp_type": "COPY_CODE"}
    phone = "15555550166"
    root = Path(__file__).resolve().parent.parent

    class Meta(BaseHTTPRequestHandler):
        def log_message(self, *_):
            pass

        def respond(self, status, data):
            payload = json.dumps(data).encode()
            self.send_response(status)
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(payload)))
            self.end_headers()
            self.wfile.write(payload)

        def do_GET(self):
            if self.path.split("?")[0] != "/v23.0/100000001/message_templates":
                self.respond(404, {"error": {}})
                return
            assert urllib.parse.parse_qs(urllib.parse.urlsplit(self.path).query)["name"] == ["security_code"]
            self.respond(200, {"data": [dict(id="123456", name="security_code", status="APPROVED",
                category=transport["category"], language="es", components=[{
                    "type": "BUTTONS", "buttons": [{"type": "URL", "url": "https://www.whatsapp.com/otp/code/?otp_type="
                        + transport["otp_type"] + "&code_expiration_minutes=5&code=otp{{1}}"}]}])]})

        def do_POST(self):
            value = json.loads(self.rfile.read(int(self.headers["Content-Length"])))
            assert self.path == "/v23.0/100000002/messages" and value["to"] == phone
            assert value["type"] == "template" and value["template"]["name"] == "security_code"
            body, button = value["template"]["components"]
            code = body["parameters"][0]["text"]
            assert re.fullmatch(r"[0-9]{6}", code) and button["sub_type"] == "url" and button["parameters"] == body["parameters"]
            transport["codes"].append(code)
            self.respond(transport["status"], {"messages": [{"id": "mock_acceptance"}]} if transport["status"] == 200 else {"error": {"code": 1}})

    server = ThreadingHTTPServer(("127.0.0.1", 0), Meta)
    worker = threading.Thread(target=server.serve_forever, daemon=True)
    worker.start()
    try:
        grant = {"company": "db3ff951-e88a-4631-a664-0321dfa24982", "channel": 1,
                 "template": "123456", "name": "security_code", "roles": ["admin"]}
        with env_file.open("a", encoding="utf-8") as settings:
            settings.write("\nMETA_GRAPH_VERSION=v23.0\nZYNKO_WHATSAPP_2FA_1=" + json.dumps(grant, separators=(",", ":")) + "\n")
        gateway = app / "app/Services/ChannelProviderGateway.php"
        source = gateway.read_text(encoding="utf-8")
        fixture = f"http://127.0.0.1:{server.server_port}/"
        assert source.count("return 'https://graph.facebook.com/'.ChannelSecurity::version") == 1
        gateway.write_text(source.replace("return 'https://graph.facebook.com/'.ChannelSecurity::version",
            f"return '{fixture}'.ChannelSecurity::version"), encoding="utf-8")

        helper = """
            require 'app/Support/DeploymentHealth.php';
            require 'app/Services/AccountWhatsAppFactor.php';
            $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
            if($env['DB_HOST']!=='127.0.0.1'||!preg_match('/^zynko_inbox_[a-f0-9]{12}_lab$/D',$env['DB_DATABASE']))exit(2);
            $db=ZynkoDeploymentHealth::database($env);
            $security=new AccountSecurity($db,$env['ZYNKO_TOTP_KEY']);
        """
        run_qa("-r", helper + """
            require 'app/Support/DeploymentMigrations.php';
            function releaseRead(string $file): string{return file_get_contents($file);}
            ZynkoDeploymentMigrations::plan($db,getcwd(),dirname(getcwd()).'/previous','2.31.198',false);
            $seed=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
            $q=$db->prepare('INSERT INTO account_authenticators(user_id,secret_envelope,last_step) VALUES(1,?,0)');
            $q->execute([$security->encrypt($seed['secret'],1)]);
            $q=$db->prepare('INSERT INTO account_recovery_codes(user_id,digest) VALUES(1,UNHEX(?))');
            $q->execute([hash('sha256',$seed['recovery'])]);
            $q=$db->prepare("UPDATE channels SET settings_json=JSON_OBJECT('provider_mode','meta_cloud'),token_ciphertext=? WHERE tenant_id=1 AND id=1");
            $q->execute([ChannelSecurity::encrypt('synthetic-token',$env)]);
            $factor=new AccountWhatsAppFactor($db,$security,$env,static function(){});
            if(!$factor->configuration(1,'admin')||$factor->configuration(1,'agent')||$factor->configuration(2,'admin'))exit(2);
        """, stdin=json.dumps({"secret": secret, "recovery": recovery}))

        def browser():
            return urllib.request.build_opener(urllib.request.ProxyHandler({}),
                urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

        def call(client, path, form=None):
            data = urllib.parse.urlencode(form).encode() if form is not None else None
            try:
                response = client.open(urllib.request.Request(origin + path, data), timeout=30)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                return response.status, response.read().decode("utf-8")

        def form(client, route, action, **fields):
            _, page = call(client, route)
            fields.update(action=action, csrf=re.search(r'name="csrf" value="([^"]+)"', page)[1])
            return call(client, route, fields)

        signin = "?page=login"
        settings = "?page=security"

        def password_login():
            client = browser()
            status, page = form(client, signin, "login", email="inbox@example.invalid", password=password)
            assert status == 200 and ('name="action" value="security_challenge"' in page or 'security_whatsapp_send' in page)
            return client

        def totp():
            sql("UPDATE account_authenticators SET last_step=0 WHERE user_id=1;")
            return code_at(secret)

        client = password_login()
        assert form(client, signin, "security_challenge", verification_code=totp())[0] == 200
        creds = dict(current_password=password, whatsapp_phone=phone, whatsapp_consent="1")
        assert form(client, settings, "security_whatsapp_begin", **creds, verification_code=totp())[0] == 200
        assert len(transport["codes"]) == 1
        initial = transport["codes"][-1]
        assert sql("SELECT COUNT(*) FROM account_whatsapp_challenges WHERE purpose='setup' AND state='accepted' AND OCTET_LENGTH(digest)=32") == "1"
        assert form(client, settings, "security_whatsapp_resend")[0] == 422
        sql("UPDATE account_whatsapp_challenges SET resend_after=0 WHERE purpose='setup';")
        assert form(client, settings, "security_whatsapp_resend")[0] == 200
        replacement = transport["codes"][-1]
        assert replacement != initial and len(transport["codes"]) == 2
        assert form(client, settings, "security_whatsapp_confirm", verification_code=initial)[0] == 422
        assert form(client, settings, "security_whatsapp_confirm", verification_code=replacement)[0] == 200
        assert form(client, settings, "security_whatsapp_confirm", verification_code=replacement)[0] == 422
        assert form(client, settings, "security_factor_preferred", current_password=password, factor_method="whatsapp", verification_code=totp())[0] == 200
        assert sql("SELECT preferred FROM account_whatsapp_methods WHERE user_id=1") == "whatsapp"
        print("OK HTTP enrollment, reauthentication, cooldown, old code invalidation and one-time confirmation", flush=True)
        sql("DELETE FROM account_auth_attempts;")

        client = password_login()
        _, page = form(client, signin, "security_whatsapp_send")
        assert "•••• 0166" in page and 'autocomplete="one-time-code"' in page
        assert form(client, signin, "security_challenge", verification_code=transport["codes"][-1])[0] == 200
        assert "security-summary" in call(client, settings)[1]
        sql("UPDATE account_whatsapp_challenges SET resend_after=0 WHERE purpose='login';")
        client = password_login()
        _, page = form(client, signin, "security_whatsapp_send")
        expired = transport["codes"][-1]
        sql("UPDATE account_whatsapp_challenges SET expires_at=1,resend_after=1 WHERE purpose='login';")
        _, page = form(client, signin, "security_challenge", verification_code=expired)
        assert "incorrecto" in page and "security-summary" not in page
        transport["category"] = "UTILITY"
        count = len(transport["codes"])
        _, page = form(client, signin, "security_whatsapp_send")
        assert len(transport["codes"]) == count and "no est" in page
        transport["category"] = "AUTHENTICATION"
        transport["otp_type"] = "ONE_TAP"
        sql("UPDATE account_whatsapp_challenges SET resend_after=0 WHERE purpose='login';")
        _, page = form(client, signin, "security_whatsapp_send")
        assert len(transport["codes"]) == count and "no est" in page
        transport["otp_type"] = "COPY_CODE"
        transport["status"] = 503
        sql("UPDATE account_whatsapp_challenges SET resend_after=0 WHERE purpose='login';")
        _, page = form(client, signin, "security_whatsapp_send")
        assert "autorizado" in page
        _, page = form(client, signin, "security_challenge", verification_code=transport["codes"][-1])
        assert "incorrecto" in page and "security-summary" not in page
        form(client, signin, "security_factor_select", factor_method="recovery")
        assert form(client, signin, "security_challenge", verification_code=recovery)[0] == 200
        assert sql("SELECT COUNT(*) FROM account_recovery_codes WHERE user_id=1 AND consumed_at IS NOT NULL") == "1"
        print("OK HTTP login, expiry, Meta category rejection, provider outage and authorized recovery", flush=True)

        transport["status"] = 200
        sql("DELETE FROM account_auth_attempts;")
        sql("UPDATE account_whatsapp_challenges SET resend_after=0 WHERE purpose='login';")
        race = helper + """
            $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
            $factor=new AccountWhatsAppFactor($db,$security,$env,static function($ch,$id,$name,$phone,$code){echo $code;});
            if(isset($input['code']))echo (int)$factor->consume(1,1,$input['role'],'login',$input['binding'],'127.0.0.2',$input['code']);
            else $factor->issue(1,1,'admin','login',$input['binding'],'127.0.0.2');
        """
        binding = secrets.token_hex(32)
        active = run_qa("-r", race, stdin=json.dumps({"binding": binding}))
        record = {"role": "admin", "binding": binding, "code": active}
        assert run_qa("-r", race, stdin=json.dumps(record | {"binding": "different-session"})) == "0"
        assert run_qa("-r", race, stdin=json.dumps(record | {"role": "agent"})) == "0"
        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
            outcomes = list(pool.map(lambda _: run_qa("-r", race, stdin=json.dumps(record)), range(2)))
        assert sorted(outcomes) == ["0", "1"]
        sql("UPDATE account_whatsapp_challenges SET expires_at=1,resend_after=1;")
        sql("INSERT INTO account_auth_attempts(scope,window_number,attempts) VALUES(UNHEX(REPEAT('12',32)),1,2);")
        run_qa("-r", helper + "AccountWhatsAppFactor::clean($db);")
        assert sql("SELECT COUNT(*) FROM account_whatsapp_challenges") == "0"
        assert sql("SELECT COUNT(*) FROM account_auth_attempts WHERE window_number=1") == "0"
        assert int(sql("SELECT COUNT(*) FROM account_auth_attempts")) > 0
        assert int(sql("SELECT COUNT(*) FROM account_security_events WHERE event LIKE 'whatsapp_%'")) > 0
        print("OK one concurrent consumer, session/role isolation and indexed cleanup preserving current rate limits and audit", flush=True)
        if edge:
            sql("UPDATE account_authenticators SET last_step=0 WHERE user_id=1; DELETE FROM account_auth_attempts;")
            subprocess.run(["node", str(root / "tests/inbox-edge.mjs"), edge, origin, str(evidence or "")],
                input=json.dumps({"password": password, "whatsAppFactor": {"totp": code_at(secret)}}),
                text=True, check=True, timeout=180)
        sql("UPDATE account_authenticators SET last_step=0 WHERE user_id=1; DELETE FROM account_auth_attempts;")
        client = password_login()
        form(client, signin, "security_factor_select", factor_method="totp")
        assert form(client, signin, "security_challenge", verification_code=totp())[0] == 200
        status, _ = call(client, settings, dict(action="security_whatsapp_remove", csrf="invalid",
            current_password=password, verification_code=totp()))
        assert status == 422
        assert sql("SELECT COUNT(*) FROM account_whatsapp_methods WHERE user_id=1 AND phone_envelope IS NOT NULL") == "1"
        assert form(client, settings, "security_whatsapp_remove", current_password=password, verification_code=totp())[0] == 200
        assert sql("SELECT COUNT(*) FROM account_whatsapp_methods WHERE user_id=1 AND phone_envelope IS NULL AND preferred='totp'") == "1"
        client = password_login()
        assert "security_whatsapp_send" not in call(client, signin)[1]
        print("OK CSRF protection, authenticated number removal and retained TOTP", flush=True)
    finally:
        server.shutdown()
        server.server_close()
        worker.join(timeout=5)
