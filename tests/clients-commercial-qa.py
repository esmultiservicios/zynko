"""Authenticated and isolated QA of the existing Inbox and commercial workflow."""
import concurrent.futures
import datetime
import http.cookiejar
import json
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request


def check(origin, sql, password, run_qa, env_file):
    assert urllib.parse.urlsplit(origin).hostname == "127.0.0.1"
    sql("UPDATE tenants SET timezone='UTC' WHERE id=1;")

    def browser():
        return urllib.request.build_opener(urllib.request.ProxyHandler({}),
            urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def call(client, path, body=None, ajax=False):
        headers = {"X-ZYNKO-AJAX": "1", "Accept": "application/json"} if ajax else {}
        data = urllib.parse.urlencode(body, doseq=True).encode() if body is not None else None
        try:
            response = client.open(urllib.request.Request(origin + path, data, headers), timeout=30)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            return response.status, response.read().decode("utf-8")

    def login():
        client = browser()
        _, page = call(client, "?page=login")
        csrf = re.search(r'name="csrf" value="([^"]+)"', page)[1]
        status, _ = call(client, "?page=login", dict(action="login", email="inbox@example.invalid", password=password, csrf=csrf))
        assert status == 200
        status, directory = call(client, "?page=clients")
        assert status == 200 and "client-workspace" in directory, (status, directory[-500:])
        return client, re.search(r'name="csrf" value="([^"]+)"', directory)[1]

    primary = login()
    parallel = login()

    def post(action, client=primary, expect=True, **data):
        session, csrf = client
        fields = dict(action=action, csrf=csrf, request_key=secrets.token_hex(16))
        fields.update(data)
        status, raw = call(session, "?page=clients", fields, ajax=True)
        body = json.loads(raw)
        assert body["ok"] == expect, (action, status, body)
        return body.get("data", {})

    create = dict(name="Cliente comercial QA", phone="15555550199", email="inbox@example.invalid", request_key=secrets.token_hex(16))
    with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
        responses = list(pool.map(lambda session: post("client_save", client=session, **create), (primary, parallel)))
    contact = responses[0]["contact_id"]
    assert responses[1]["contact_id"] == contact and sql("SELECT COUNT(*) FROM contacts WHERE name='Cliente comercial QA'") == "1"
    post("client_save", contact_id=3, revision=1, name="Cambio no autorizado", expect=False)
    assert call(primary[0], "?page=clients&contact=3")[0] == 404
    post("client_save", name="Sin CSRF", csrf="", expect=False)
    post("client_save", contact_id=contact, revision=1, **create)
    post("client_save", contact_id=contact, revision=1, expect=False, **create)
    post("client_product", name="Servicio QA")
    product = int(sql("SELECT id FROM nivo_solutions WHERE tenant_id=1 AND name='Servicio QA'"))
    post("client_interests", contact_id=contact, revision=2, **{"products[]": [product]})
    offer = dict(contact_id=contact, title="Oportunidad QA", solution_id=product, responsible=1,
                 state="open", tentative_date="2027-01-15", note="Observación QA", request_key=secrets.token_hex(16))
    opportunity = post("client_opportunity", **offer)["opportunity_id"]
    assert post("client_opportunity", **offer)["opportunity_id"] == opportunity
    post("client_opportunity", opportunity_id=opportunity, revision=1, **(offer | {"state": "proposal"}))
    post("client_opportunity", opportunity_id=opportunity, revision=1, expect=False, **offer)
    assert "Cliente comercial QA" in call(primary[0], f"?page=clients&q=comercial&product={product}")[1]
    assert "Oportunidad QA" in call(primary[0], f"?page=clients&contact={contact}")[1]
    assert 'id="client-activities"' in call(primary[0], "?page=inbox&conversation=1")[1]
    print("OK authenticated directory, company isolation, CSRF, concurrent create, stale revisions, interests, opportunity history and shared Inbox view", flush=True)

    when = datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(days=2)
    reminder = dict(contact_id=contact, responsible=1, follow_up_at=when.strftime("%Y-%m-%dT%H:%M"),
                    follow_up_note="Primera agenda QA", request_key=secrets.token_hex(16))
    first = post("client_followup_save", **reminder)["followup_id"]
    assert post("client_followup_save", **reminder)["followup_id"] == first
    assert "Primera agenda QA" in call(primary[0], "?page=clients&view=agenda&bucket=next")[1]
    second = post("client_followup_save", followup_id=first, **(reminder | {
        "follow_up_note": "Actividad reprogramada QA", "request_key": secrets.token_hex(16)}))["followup_id"]
    assert sql(f"SELECT COUNT(*) FROM conversation_followups WHERE (id={first} AND status='cancelled') OR (id={second} AND replaces_id={first} AND status='pending')") == "2"
    sql(f"UPDATE conversation_followup_delivery SET due_utc=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE followup_id={second};")
    assert "Actividad reprogramada QA" in call(primary[0], "?page=clients&view=agenda&bucket=late")[1]
    assert "internal ready" in run_qa("bin/inbox-followups.php")
    assert "internal ready" not in run_qa("bin/inbox-followups.php")
    assert sql(f"SELECT COUNT(*) FROM conversation_followup_delivery WHERE followup_id={second} AND medium='internal' AND state='ready'") == "1"
    status, feed = call(primary[0], "?page=inbox&browser_notifications=1", ajax=True)
    assert status == 200 and any(int(item["followup_id"]) == second and int(item["contact_id"]) == contact
        and item["conversation_id"] is None for item in json.loads(feed)["followups"])
    status, seen = call(primary[0], "?page=inbox", dict(action="followup_seen", csrf=primary[1],
        conversation_id=0, followup_id=second), ajax=True)
    assert status == 200 and json.loads(seen)["ok"]
    assert sql(f"SELECT COUNT(*) FROM conversation_followup_delivery WHERE followup_id={second} AND state='seen'") == "1"
    post("client_followup_done", contact_id=contact, followup_id=second)
    post("client_followup_done", contact_id=contact, followup_id=second)
    assert "Actividad reprogramada QA" in call(primary[0], "?page=clients&view=agenda&bucket=done")[1]
    assert sql(f"SELECT COUNT(*) FROM contact_activity WHERE contact_id={contact} AND action='followup_completed'") == "1"
    print("OK reprogramming, due deadline, internal delivery deduplication and completed activity history", flush=True)

    # No provider credentials exist. Both external destinations equal the synthetic prospect.
    agent = sql("SELECT uuid FROM users WHERE id=1")
    grant = dict(agent=agent, company="db3ff951-e88a-4631-a664-0321dfa24982", verified=True,
        authorized=True, until=int((when + datetime.timedelta(days=1)).timestamp()),
        phone="15555550199", channel=1, template="synthetic_private_reminder")
    with env_file.open("a", encoding="utf-8") as config:
        config.write("\nZYNKO_FOLLOWUP_EMAIL=1\nZYNKO_FOLLOWUP_WHATSAPP=1\nZYNKO_FOLLOWUP_GRANT_1_1=" + json.dumps(grant, separators=(",", ":")) + "\n")
    guarded = post("client_followup_save", notify_email=1, notify_whatsapp=1, whatsapp_sender=1, **(reminder | {
        "follow_up_note": "Destinos coincidentes QA", "request_key": secrets.token_hex(16)}))["followup_id"]
    sql(f"UPDATE conversation_followup_delivery SET due_utc=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE followup_id={guarded};")
    outcome = run_qa("bin/inbox-followups.php")
    assert "email blocked" in outcome and "whatsapp blocked" in outcome, outcome
    assert sql(f"SELECT COUNT(*) FROM conversation_followup_delivery WHERE followup_id={guarded} AND medium IN ('email','whatsapp') AND state='blocked'") == "2"
    post("client_archive", contact_id=contact, revision=3)
    assert "Cliente comercial QA" in call(primary[0], "?page=clients&state=archived")[1]
    post("client_restore", contact_id=contact, revision=4)
    print("OK no email or WhatsApp addressed to prospect, archive and restore", flush=True)
    return contact
