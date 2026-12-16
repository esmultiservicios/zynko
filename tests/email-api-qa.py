"""Authenticated Email API QA. All provider outcomes are explicit fixtures."""
import base64
import json
import secrets
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path


def check(origin, secondary, sql, run, cli, tls=None):
    fixture = json.loads(run(str(cli)))
    key, foreign = fixture["key"], fixture["foreign"]
    client = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPSHandler(context=tls))

    def call(path, data=None, idem=None, token=None, env="test", endpoint=origin, worker=0):
        route, _, query = path.partition("&")
        headers = {"Authorization": "Bearer " + (token or key), "X-Forwarded-Proto": "https",
                   "Content-Type": "application/json", "X-QA-Worker": str(worker)}
        if idem:
            headers["Idempotency-Key"] = idem
        request = urllib.request.Request(endpoint + "api.php?r=v1/" + route + "&environment=" + env
                                         + ("&" + query if query else ""),
                                         None if data is None else json.dumps(data).encode(), headers)
        try:
            response = client.open(request, timeout=15)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            envelope = json.load(response)
            return response.status, envelope.get("data", {}), envelope.get("message", "")

    assert call("email/identities&purpose=billing")[1]["identities"][0]["default"]
    assert call("email/identities&purpose=billing", env="production")[0] == 403
    assert call("email/identities&purpose=billing", token=foreign)[1]["identities"] == []
    template = {"template_key": "invoice", "previous_version": 0, "subject": "QA",
                "format": "html", "content": "<p>{{name}}</p>"}
    assert call("email/templates", template)[0] == 201
    assert call("email/templates", template)[0] == 409
    email = {"purpose": "billing", "template_key": "invoice", "template_version": 1,
             "variables": {"name": "<QA>"}, "to": ["customer@example.invalid"],
             "cc": ["copy@example.invalid"], "bcc": ["sealed@example.invalid"],
             "reply_to": "mail@example.invalid",
             "attachments": [{"name": "qa.txt", "content_base64": base64.b64encode(b"synthetic attachment").decode()}]}
    assert call("email/send", email | {"attachments": [{"name": "invalid.pdf",
                "content_base64": email["attachments"][0]["content_base64"]}]}, "invalid")[0] == 422
    assert call("email/send", email | {"reply_to": "foreign@example.invalid"}, "bad-reply")[0] == 403
    with ThreadPoolExecutor(2) as pool:
        results = list(pool.map(lambda index: call("email/send", email, "same-receipt", endpoint=[origin, secondary][index], worker=index), range(2)))
    assert all(result[0] == 202 for result in results), results
    request_id = results[0][1]["request_id"]
    assert results[1][1]["request_id"] == request_id and sql("SELECT COUNT(*) FROM email_api_requests") == "1"
    assert call("email/send", email | {"variables": {"name": "altered"}}, "same-receipt")[0] == 409
    status = "email/status&request_id=" + request_id
    assert call(status, token=foreign)[0] == 404
    run(str(cli), "work", "retry")
    assert call(status)[1]["state"] == "queued" and call(status)[1]["attempts"] == 1
    sql("UPDATE email_api_requests SET available_at=UTC_TIMESTAMP()")
    run(str(cli), "work", "uncertain")
    run(str(cli), "work", "accepted")
    assert call(status)[1]["state"] == "uncertain" and call(status)[1]["attempts"] == 2
    reconcile = "email/reconcile&request_id=" + request_id
    assert call(reconcile, {"decision": "retry", "evidence": "Provider confirmed absence QA"})[0] == 200
    run(str(cli), "work", "accepted")
    assert call(status)[1]["state"] == "accepted" and call(status)[1]["attempts"] == 3
    assert call(reconcile, {"decision": "retry", "evidence": "Repeated QA evidence"})[0] == 409
    assert sql("SELECT COUNT(*) FROM email_api_requests WHERE payload IS NULL") == "1"
    assert sql("SELECT COUNT(*) FROM email_api_events") == "5"
    webhook = json.loads(run(str(cli), "events", str(fixture["integration"])))
    assert len(webhook) == 5 and {event["status"] for event in webhook} == {"queued", "uncertain", "accepted"}
    assert all(event["type"] == "email.status" and event["request_id"] == request_id and event["environment"] == "test"
               and "to" not in event and "attachments" not in event for event in webhook)

    new = "zk_mailnext." + secrets.token_hex(20)
    import hashlib
    digest = hashlib.sha256(new.encode()).hexdigest()
    integration = int(fixture["integration"])
    sql(f"""UPDATE api_keys SET revoked_at=NOW() WHERE id={integration};
        INSERT INTO api_keys(tenant_id,uuid,name,key_prefix,key_hash,scopes_json,delivery_mode,integration_id)
        SELECT tenant_id,UUID(),name,'zk_mailnext','{digest}',scopes_json,delivery_mode,id FROM api_keys WHERE id={integration};
        INSERT INTO api_client_policies(api_key_id,tenant_id,allowed_ips_json,require_https,active)
        VALUES(LAST_INSERT_ID(),1,JSON_ARRAY('127.0.0.1'),1,1);""")
    assert call(status)[0] == 401
    assert call("requests/status&operation=v1/email/send", idem="same-receipt", token=new)[1]["request_id"] == request_id
    print("OK HTTPS policy, identities, immutable templates, attachments, idempotency, attempts, reconciliation, isolation and rotation")
