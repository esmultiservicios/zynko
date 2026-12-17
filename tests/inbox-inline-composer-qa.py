"""Directed QA for private attachment preparation, streaming and provider receipts."""
import base64
import hashlib
import http.cookiejar
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import io
import json
from pathlib import Path
import re
import secrets
import subprocess
import threading
import urllib.error
import urllib.parse
import urllib.request
import uuid
import zipfile


def pdf_bytes():
    stream = b"BT /F1 18 Tf 24 80 Td (ZYNKO QA) Tj ET"
    objects = [
        b"<< /Type /Catalog /Pages 2 0 R >>",
        b"<< /Type /Pages /Count 1 /Kids [3 0 R] >>",
        b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 180 120] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>",
        b"<< /Length " + str(len(stream)).encode() + b" >>\nstream\n" + stream + b"\nendstream",
        b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ]
    data = b"%PDF-1.4\n"
    offsets = []
    for index, document in enumerate(objects, 1):
        offsets.append(len(data))
        data += f"{index} 0 obj\n".encode() + document + b"\nendobj\n"
    xref = b"xref\n0 6\n0000000000 65535 f \n" + b"".join(f"{offset:010d} 00000 n \n".encode() for offset in offsets)
    return data + xref + b"trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" + str(len(data)).encode() + b"\n%%EOF\n"


def office_bytes():
    sample = io.BytesIO()
    with zipfile.ZipFile(sample, "w", zipfile.ZIP_DEFLATED) as package:
        package.writestr("[Content_Types].xml", '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>')
        package.writestr("_rels/.rels", '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>')
        package.writestr("xl/workbook.xml", '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets/></workbook>')
    return sample.getvalue()


def check(origin,sql,password,run_qa,app,edge,evidence,baseline,closing=False,visual=False):
    assert urllib.parse.urlsplit(origin).hostname == "127.0.0.1"
    root = Path(__file__).resolve().parent.parent
    if baseline:
        run_qa("-r", """
            require 'app/Support/DeploymentHealth.php'; require 'app/Support/DeploymentMigrations.php';
            function releaseRead(string $file):string{return file_get_contents($file);}
            $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
            ZynkoDeploymentMigrations::plan(ZynkoDeploymentHealth::database($env),getcwd(),dirname(getcwd()).'/previous','2.31.198',false);
        """)
    pdf=pdf_bytes()
    png=base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aemQAAAAASUVORK5CYII=")
    office=office_bytes()
    expected=[("Factura.pdf","application/pdf",pdf),("Comprobante.png","image/png",png),
              ("Detalle.xlsx","application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",office)]
    if visual:
        assert edge,"The visual suite requires Edge"
        fixtures=[dict(name=("Documento_"*19)+name,mime=mime,data=base64.b64encode(value).decode())
                  for name,mime,value in expected]
        fixtures.extend([dict(fixtures[0],name="Factura.pdf"),dict(fixtures[1],name="Comprobante.png")])
        if visual=="recovery":
            folder=app/"storage/uploads/chat/1/2"
            journal=app/"storage/tmp/inbox-uploads"
            folder.mkdir(parents=True,exist_ok=True);journal.mkdir(parents=True,exist_ok=True)
            files=[]
            scope=hashlib.sha256(b"1:1:2:2").hexdigest()
            for name,mime,data in expected:
                file=secrets.token_hex(16)+Path(name).suffix
                (folder/file).write_bytes(data)
                url="uploads/chat/1/2/"+file
                (journal/(file+".pending")).write_text(url+"\nzynko_draft_"+scope[:48],encoding="ascii")
                files.append(dict(id=secrets.token_hex(16),name=name,mime=mime,size=len(data),recorded=False,url=url))
            (journal/f"draft-{scope}.json").write_text(json.dumps(dict(revision=secrets.token_hex(16),files=files)),encoding="ascii")
        subprocess.run(["node",str(root/"tests/inbox-edge.mjs"),edge,origin,str(evidence or "")],
            input=json.dumps(dict(password=password,inlineComposer=fixtures,composerVisual=visual)),text=True,check=True,timeout=155)
        if visual=="before":
            return
        journal=app/"storage/tmp/inbox-uploads"
        journal.mkdir(parents=True,exist_ok=True)
        obsolete=journal/("thumb-"+"a"*32+".png")
        unrelated=journal/"other-module.png"
        for fixture in [obsolete,unrelated]:
            fixture.write_bytes(png)
        import os,time
        past=time.time()-86410
        os.utime(obsolete,(past,past))
        os.utime(unrelated,(past,past))
        drafts=list(journal.glob("draft-*.json"))
        assert drafts,"Edge did not prepare a live draft"
        run_qa("-r","""
            require 'app/Support/DeploymentHealth.php'; require 'app/Support/InboxSendMedia.php';
            $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
            InboxSendMedia::cleanUploads(ZynkoDeploymentHealth::database($env),getcwd());
        """)
        assert not obsolete.exists() and unrelated.is_file() and all(draft.is_file() for draft in drafts)
        print("OK maintenance removes retired composer thumbnails and preserves unrelated PNGs",flush=True)
        return
    opener=urllib.request.build_opener(urllib.request.ProxyHandler({}),urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def request(path,data=None,headers=None):
        try:
            response=opener.open(urllib.request.Request(origin+path,data=data,headers=headers or {}),timeout=30)
        except urllib.error.HTTPError as error:
            response=error
        with response:
            return response.status,response.headers,response.read()

    def fields(path,values):
        return request(path,urllib.parse.urlencode(values).encode(),{"X-ZYNKO-AJAX":"1"})

    _,_,login=request("?page=login")
    csrf=re.search(rb'name="csrf" value="([^"]+)"',login)[1].decode()
    fields("?page=login",dict(action="login",csrf=csrf,email="inbox@example.invalid",password=password))
    status,_,page=request("?page=inbox&conversation=2")
    assert status==200 and b"inbox-premium-compose" in page
    csrf=re.search(rb'id="messageForm".*?name="csrf" value="([^"]+)"',page,re.S)[1].decode()

    if closing:
        close_gaps(fields,request,csrf,pdf,png,sql,app,run_qa,edge,evidence,root,origin,password)
        return

    def send(files,request_id=None,conversation=2,text="QA inline conjunto"):
        boundary=secrets.token_hex(16)
        chunks=[]
        values={"action":"message_send","csrf":csrf,"conversation_id":str(conversation),"body":text,"send_request":request_id or str(uuid.uuid4())}
        for key,value in values.items():
            chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
        for name,mime,value in files:
            chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="attachments[]"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n'.encode()+value+b"\r\n")
        chunks.append(f"--{boundary}--\r\n".encode())
        response=request("?page=inbox",b"".join(chunks),
            {"Content-Type":f"multipart/form-data; boundary={boundary}","X-ZYNKO-AJAX":"1"})
        return json.loads(response[2])

    key=str(uuid.uuid4())
    result=send(expected,key)
    assert result["ok"],result
    mid=result["data"]["message_id"]
    assert send(expected,key)["data"]["message_id"]==mid
    assert sql("SELECT COUNT(*) FROM messages WHERE body='QA inline conjunto'")=="1"
    assert not send([("malicioso.pdf","application/pdf",b"<html><script>alert(1)</script></html>")])["ok"]
    assert not send(expected,conversation=3)["ok"]
    assets=json.loads(sql(f"SELECT media_json FROM messages WHERE id={mid}"))
    assert [asset["name"] for asset in assets]==[row[0] for row in expected]
    route=f"channel-media.php?message_id={mid}&index=0"
    status,headers,payload=request(route,headers={"Range":"bytes=0-7"})
    assert status==206 and payload==pdf[:8] and headers["Content-Type"]=="application/pdf" and headers["Content-Disposition"].startswith("inline")
    assert request(route+"&download=1")[1]["Content-Disposition"].startswith("attachment")
    print("OK authenticated multipart PDF, image and Office, invalid MIME, replay, tenant isolation and private PDF range",flush=True)

    sent=[]
    class Provider(BaseHTTPRequestHandler):
        def log_message(self,*_):
            pass
        def do_POST(self):
            body=self.rfile.read(int(self.headers["Content-Length"]))
            if self.path.endswith("/media"):
                response={"id":"900000001"}
            else:
                message=json.loads(body)
                sent.append(message["type"])
                response={"messages":[{"id":f"wamid.qa_composer_{len(sent)}"}]}
            data=json.dumps(response).encode()
            self.send_response(200);self.send_header("Content-Type","application/json")
            self.send_header("Content-Length",str(len(data)));self.end_headers();self.wfile.write(data)

    server=ThreadingHTTPServer(("127.0.0.1",0),Provider)
    thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
    try:
        (app/"storage/qa-provider-port").write_text(str(server.server_port),encoding="ascii")
        sql("""UPDATE channels SET settings_json=JSON_OBJECT('provider_mode','meta_cloud'), token_ciphertext='qa-token' WHERE id=1;
            INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(1,1,1,'15555550102');""")
        meta=send(expected[:2],conversation=1,text="QA secuencia de WhatsApp")
        assert meta["data"]["message_id"] and meta["ok"],meta
        provider_mid=meta["data"]["message_id"]
        assert sent==["text","document","image"],sent
        receipt_indexes=sql(f"SELECT attachment_index FROM channel_message_receipts WHERE message_id={provider_mid} AND attachment_index IS NOT NULL ORDER BY attachment_index").splitlines()
        assert receipt_indexes==["0","1"],receipt_indexes
        _,_,info=fields("?page=inbox",dict(action="inbox_message_info",csrf=csrf,conversation_id=1,message_id=provider_mid))
        assert [part["status"] for part in json.loads(info)["data"]["attachments"]]==["sent","sent"]
        print("OK provider loopback text-first sequence, per-file receipts and message info",flush=True)
    finally:
        server.shutdown();server.server_close();thread.join(timeout=5)

    orphan="a"*32+".pdf"
    folder=app/"storage/uploads/chat/1/2"
    (folder/orphan).write_bytes(pdf)
    journal=app/"storage/tmp/inbox-uploads"
    (journal/(orphan+".pending")).write_text("uploads/chat/1/2/"+orphan)
    keep=assets[0]["url"].split("/")[-1]
    (journal/(keep+".pending")).write_text(assets[0]["url"])
    run_qa("-r", """
        require 'app/Support/DeploymentHealth.php'; require 'app/Support/InboxSendMedia.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        InboxSendMedia::cleanUploads(ZynkoDeploymentHealth::database($env),getcwd(),time()+86410);
    """)
    assert not (folder/orphan).exists() and (folder/keep).exists()
    print("OK interrupted-upload cleanup preserves persisted attachments",flush=True)
    if edge:
        sql("INSERT INTO conversations(id,tenant_id,uuid,channel_id,contact_id,status,last_message_at) VALUES(20,1,UUID(),1,2,'open',NOW());")
        fixtures=[dict(name=name,mime=mime,data=base64.b64encode(value).decode()) for name,mime,value in expected]
        subprocess.run(["node",str(root/"tests/inbox-edge.mjs"),edge,origin,str(evidence or "")],
            input=json.dumps(dict(password=password,inlineComposer=fixtures)),text=True,check=True,timeout=155)


def close_gaps(fields,request,csrf,pdf,png,sql,app,run_qa,edge,evidence,root,origin,password):
    footer=dict(action="inbox_composer_draft",csrf=csrf,conversation_id=2)

    def draft(operation,**values):
        return fields("?page=inbox",dict(footer,operation=operation,**values))

    def prepare(asset,revision="",name="Factura.pdf",mime="application/pdf",contents=pdf):
        boundary=secrets.token_hex(16)
        values=dict(footer,operation="save",revision=revision)
        values["file_ids[]"]=asset
        parts=[f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
               for key,value in values.items()]
        parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="draft_files[0]"; filename="{name}"\r\n'
                     f'Content-Type: {mime}\r\n\r\n'.encode()+contents+b"\r\n")
        parts.append(f"--{boundary}--\r\n".encode())
        return json.loads(request("?page=inbox",b"".join(parts),
            {"Content-Type":f"multipart/form-data; boundary={boundary}","X-ZYNKO-AJAX":"1"})[2])

    asset=secrets.token_hex(16)
    registered=prepare(asset)
    assert registered["ok"],registered
    revision=registered["data"]["revision"]
    assert "url" not in registered["data"]["files"][0]
    assert not prepare(asset)["ok"]
    assert draft("file",file_id=asset)[2]==pdf
    assert not json.loads(fields("?page=inbox",dict(footer,operation="read",conversation_id=3))[2])["ok"]
    assert not json.loads(fields("?page=inbox",dict(footer,operation="read",csrf="invalid"))[2])["ok"]
    previous=app/"storage/uploads/chat/1/2"
    assert len(list(previous.iterdir()))==1
    if edge:
        fixture=dict(name="Factura.pdf",mime="application/pdf",data=base64.b64encode(pdf).decode())
        subprocess.run(["node",str(root/"tests/inbox-edge.mjs"),edge,origin,str(evidence or "")],
            input=json.dumps(dict(password=password,inlineComposer=[fixture],composerClose=True)),
            text=True,check=True,timeout=155)
    # Browser discards the audio and PDF. Restage a fresh fixture to test reference promotion.
    current=json.loads(draft("read")[2])["data"]
    if current["files"]:
        cleared=json.loads(draft("save",revision=current["revision"])[2])
        assert cleared["ok"],cleared
        current=cleared["data"]
    asset=secrets.token_hex(16)
    registered=prepare(asset,current["revision"])
    assert registered["ok"],registered
    revision=registered["data"]["revision"]
    before={file.name for file in previous.iterdir()}
    result=json.loads(fields("?page=inbox",dict(action="message_send",csrf=csrf,conversation_id=2,
        body="QA referencias persistentes",draft_revision=revision,send_request=str(uuid.uuid4())))[2])
    assert result["ok"],result
    assert before=={file.name for file in previous.iterdir()}
    sent_draft=json.loads(draft("read")[2])["data"]
    assert not sent_draft["files"]
    leased=prepare(secrets.token_hex(16),sent_draft["revision"])
    assert leased["ok"],leased
    journal=app/"storage/tmp/inbox-uploads"
    stale=journal/("thumb-"+"a"*32+".png");stale.write_bytes(b"temporary")
    import os,time
    past=time.time()-86410;os.utime(stale,(past,past))
    run_qa("-r","""
        require 'app/Support/DeploymentHealth.php'; require 'app/Support/InboxSendMedia.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        InboxSendMedia::cleanUploads(ZynkoDeploymentHealth::database($env),getcwd());
    """)
    assert not stale.exists()
    remaining=list(previous.iterdir())
    assert len(remaining)==2,remaining
    for temporary in [*journal.glob("draft-*.json"),*journal.glob("*.pending")]:
        os.utime(temporary,(past,past))
    assert not json.loads(draft("read")[2])["data"]["files"]
    run_qa("-r","""
        require 'app/Support/DeploymentHealth.php'; require 'app/Support/InboxSendMedia.php';
        $env=parse_ini_file(getenv('ZYNKO_ENV_FILE'),false,INI_SCANNER_RAW);
        InboxSendMedia::cleanUploads(ZynkoDeploymentHealth::database($env),getcwd());
    """)
    assert len(list(previous.iterdir()))==1 and not list(journal.glob("draft-*.json"))
    print("OK scoped draft revision, promotion with no file duplication, selective cleanup",flush=True)

    received=[]
    class Instagram(BaseHTTPRequestHandler):
        def log_message(self,*_):
            pass
        def respond(self,data):
            body=json.dumps(data).encode()
            self.send_response(200);self.send_header("Content-Type","application/json")
            self.send_header("Content-Length",str(len(body)));self.end_headers();self.wfile.write(body)
        def do_GET(self):
            self.respond({"id":"90001","instagram_business_account":{"id":"90002"}})
        def do_POST(self):
            received.append((self.path,self.rfile.read(int(self.headers["Content-Length"]))))
            self.respond({"message_id":"qa.ig.media","attachment_id":"qa.ig.file"})

    server=ThreadingHTTPServer(("127.0.0.1",0),Instagram)
    thread=threading.Thread(target=server.serve_forever,daemon=True);thread.start()
    try:
        (app/"storage/qa-provider-port").write_text(str(server.server_port),encoding="ascii")
        sql("""UPDATE channels SET type='instagram', settings_json=JSON_OBJECT('provider_mode','instagram'),
            external_phone_id=NULL,external_account_id='90002',token_ciphertext='qa-token' WHERE id=1;
            INSERT INTO contact_identities(tenant_id,contact_id,channel_id,external_id) VALUES(1,1,1,'1234567');""")
        boundary=secrets.token_hex(16)
        values=dict(action="message_send",csrf=csrf,conversation_id=1,send_request=str(uuid.uuid4()))
        params=b"".join(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode()
                        for key,value in values.items())
        data=params+f'--{boundary}\r\nContent-Disposition: form-data; name="attachments[]"; filename="factura.pdf"\r\n\r\n'.encode()+pdf+f"\r\n--{boundary}--\r\n".encode()
        content_type={"Content-Type":f"multipart/form-data; boundary={boundary}","X-ZYNKO-AJAX":"1"}
        result=json.loads(request("?page=inbox",data,content_type)[2])
        assert result["ok"],result
        assert len(received)==1 and received[0][0].endswith("/90001/messages"),received
        assert b'name="filedata"' in received[0][1] and pdf in received[0][1] and b'"type":"file"' in received[0][1]
        assert b"uploads/chat" not in received[0][1]
        sql("UPDATE channels SET external_account_id='99001' WHERE id=1")
        retry=data.replace(values["send_request"].encode(),str(uuid.uuid4()).encode())
        result=json.loads(request("?page=inbox",retry,content_type)[2])
        assert not result["ok"] and len(received)==1,result
        print("OK Instagram Page binding and multipart private bytes via simulated Meta",flush=True)
    finally:
        server.shutdown();server.server_close();thread.join(timeout=5)
