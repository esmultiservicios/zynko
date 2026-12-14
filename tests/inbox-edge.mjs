// Exercises the real authenticated Laragon application with Microsoft Edge.
import { spawn } from 'node:child_process';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const [edge, origin, evidence] = process.argv.slice(2);
let input = '';
for await (const chunk of process.stdin) input += chunk;
const { password, incoming, echoes } = JSON.parse(input);
const profile = await mkdtemp(join(tmpdir(), 'zynko-edge-'));
const browser = spawn(edge, ['--headless=new', '--no-first-run', '--no-proxy-server',
    '--disable-background-networking', '--disable-extensions', '--disable-breakpad',
    '--disable-crash-reporter', '--remote-debugging-port=0',
    '--user-data-dir=' + profile, 'about:blank'], { stdio: 'ignore' });
let ws;
let command;

async function until(query, label) {
    for (let attempt = 0; attempt < 80; attempt++) {
        const value = await query();
        if (value) return value;
        await delay(250);
    }
    throw new Error('Timed out waiting for ' + label);
}

try {
    const port = await until(async () => (await readFile(join(profile, 'DevToolsActivePort'), 'utf8')
        .catch(() => '')).split(/\r?\n/)[0], 'Edge debugging port');
    const targets = await (await fetch('http://127.0.0.1:' + port + '/json/list')).json();
    ws = new WebSocket(targets.find(target => target.type === 'page').webSocketDebuggerUrl);
    const tasks = new Map();
    const errors = [];
    let receivedLiveMessage=false;
    let next = 0;
    ws.addEventListener('message', ({ data }) => {
        const event = JSON.parse(data);
        if (event.id && tasks.has(event.id)) {
            const { resolve, reject, timer } = tasks.get(event.id);
            clearTimeout(timer);
            tasks.delete(event.id);
            if (event.error) reject(Error(event.error.message));
            else resolve(event.result);
        } else if (event.method === 'Runtime.exceptionThrown') {
            errors.push(event.params.exceptionDetails.exception?.description ?? event.params.exceptionDetails.text);
        } else if (event.method === 'Network.responseReceived' &&
            event.params.response.url.startsWith(origin) && event.params.response.status >= 500) {
            errors.push('HTTP ' + event.params.response.status + ' ' + event.params.response.url);
        } else if (event.method === 'Network.webSocketFrameReceived') {
            const payload=event.params.response.payloadData;
            if (payload.includes('QA entrada durante lectura')) receivedLiveMessage=true;
        }
    });
    await new Promise((resolve, reject) => {
        ws.addEventListener('open', resolve, { once: true });
        ws.addEventListener('error', reject, { once: true });
    });
    command = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++next;
        const timer = setTimeout(() => {
            tasks.delete(id);
            reject(Error('DevTools timeout: ' + method));
        }, 15000);
        tasks.set(id, { resolve, reject, timer });
        ws.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await command('Runtime.evaluate', { expression, returnByValue: true, userGesture: true });
        if (result.exceptionDetails) throw Error(result.exceptionDetails.exception?.description ?? 'Evaluation failed');
        return result.result.value;
    };
    const waitFor = (expression, label) => until(() => evaluate(expression), label);
    const navigate = path => command('Page.navigate', { url: origin + path });
    await command('Runtime.enable');
    await command('Network.enable');
    await command('Page.enable');
    await command('Browser.grantPermissions', { origin, permissions: ['notifications'] });
    await navigate('?page=login');
    await waitFor("Boolean(document.querySelector('input[name=password]'))", 'real login form');
    await evaluate(`(() => {
        const form = document.querySelector('input[name=password]').form;
        form.elements.email.value = 'inbox@example.invalid';
        form.elements.password.value = ${JSON.stringify(password)};
        form.requestSubmit();
        return true;
    })()`);
    await waitFor("location.search.includes('dashboard') && document.readyState === 'complete'", 'authenticated dashboard');
    for (const [width, height, dark] of [[1440, 900, false], [820, 1024, false], [390, 844, true],[1440,900,true],[390,844,false],[820,1024,true]]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width === 390 });
        await command('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: dark ? 'dark' : 'light' }] });
        await navigate('?page=inbox&conversation=1');
        await waitFor(`Boolean(document.querySelector('#messages [data-message-id]') &&
            document.querySelector('#messageInput') && document.querySelector('#contactProfileForm') &&
            document.querySelector('.inbox-browser-notification-toggle') &&
            document.querySelector('.inbox-browser-notification-sound') &&
            document.querySelector('#messages [data-message-action="menu"]') &&
            document.querySelector('#messages').textContent.includes('QA entrada firmada') &&
            document.querySelector('#messages').textContent.includes('QA salida WhatsApp Business'))`, 'complete Inbox at ' + width);
        if (width === 1440 && !dark) {
            await evaluate("document.querySelector('.inbox-browser-notification-toggle').click()");
            await waitFor("!document.querySelector('.inbox-browser-notification-sound').hidden", 'enabled alerts and sound control');
            await evaluate("document.querySelector('.inbox-browser-notification-sound').click()");
            await waitFor("document.querySelector('.inbox-browser-notification-sound').getAttribute('aria-pressed') === 'false'", 'mute control');
        }
        if (dark) await waitFor("document.documentElement.classList.contains('theme-dark')", 'dark theme');
        if (evidence) {
            await mkdir(evidence, { recursive: true });
            const screenshot = await command('Page.captureScreenshot', { format: 'png' });
            await writeFile(join(evidence, 'bandeja-' + width + (dark ? '-oscuro' : '') + '.png'),
                Buffer.from(screenshot.data, 'base64'));
        }
        await evaluate(`(()=>{
            const editor=document.querySelector('#messageForm .zynko-rte-editor');
            editor.innerHTML='<b>AB</b>';editor.focus();getSelection().collapse(editor.firstChild.firstChild,1);
        })()`);
        for(const expanded of [false,true]){
          if(expanded)await evaluate("document.querySelector('#chatExpandBtn').click()");
          await delay(200);
          await evaluate(`(()=>{
             const f=document.querySelector('#messageForm'),box=document.querySelector('#messages');
             const toggle=f.querySelector('[data-fold-editor]');
             if(toggle.scrollWidth>toggle.clientWidth+1)throw Error('clipped editor control');
             const files=new DataTransfer();files.items.add(new File(['synthetic'],'draft.txt',{type:'text/plain'}));
             f.querySelector('#chatFile').files=files.files;
             f.elements.quote_message_id.value='2';
             window.beforeFold=box.clientHeight;
             f.querySelector('[data-fold-editor]').click();
          })()`);
          await waitFor("document.querySelector('#composerClosed').offsetHeight>0 && !document.querySelector('#messageForm').offsetHeight && document.querySelector('#messages').clientHeight>window.beforeFold",'fold '+width);
          if(evidence&&!expanded)await writeFile(join(evidence,'fold-'+width+'-'+dark+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
          await evaluate("document.querySelector('#composerClosed button').click()");
          await waitFor("document.querySelector('#messageForm .zynko-rte-editor b')?.textContent==='AB' && getSelection().anchorOffset===1",'draft '+width);
          await evaluate(`(()=>{
            const form=document.querySelector('#messageForm');
            if(form.elements.quote_message_id.value!=='2'||form.querySelector('#chatFile').files[0]?.name!=='draft.txt')throw Error('lost draft');
            form.elements.quote_message_id.value='';form.querySelector('#chatFile').value='';
          })()`);
          if(expanded)await evaluate("document.querySelector('#chatExpandBtn').click()");
        }
        await evaluate(`(()=>{
            document.querySelector('#emojiBtn').click();
        })()`);
        await waitFor("!!document.querySelector('.zy-symbols [data-tone]')",'emoji catalog');
        await waitFor("document.querySelector('.zy-symbols section img')?.naturalWidth>0",'local Unicode glyph');
        await delay(160);
        if(evidence)await writeFile(join(evidence,'catalog-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await evaluate(`(()=>{
            const p=document.querySelector('.zy-symbols'),q=p.querySelector('input');
            p.querySelector('[data-tone="3"]').click();
            q.value='mano saludando';q.dispatchEvent(new Event('input'));
        })()`);
        await waitFor("!!document.querySelector('[data-emoji=\"👋🏽\"]')",'Spanish toned search');
        if(!await evaluate(`(()=>{
            const p=document.querySelector('.zy-symbols'),q=p.querySelector('input'),r=p.getBoundingClientRect();
            q.value='waving hand';q.dispatchEvent(new Event('input'));
            return !!p.querySelector('[data-emoji="👋🏽"]') && r.left>=0 && r.right<=innerWidth && r.top>=0 && r.bottom<=innerHeight;
        })()`))throw Error('Emoji search or overflow');
        if(evidence)await writeFile(join(evidence,'emoji-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await evaluate(`document.querySelector('[data-emoji="👋🏽"]').click()`);
        await waitFor(`document.querySelector('#messageInput').value.includes('A👋🏽B') && !!document.querySelector('#messageForm .zynko-rte-editor b')`,'caret formatting');
        await evaluate(`(()=>{const e=document.querySelector('#messageForm .zynko-rte-editor');e.replaceChildren();e.dispatchEvent(new Event('input'))})()`);
        console.log('OK Edge authenticated Inbox', width, dark ? 'dark' : 'light');
    }
    await command('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    const click = selector => evaluate(`document.querySelector(${JSON.stringify(selector)}).click(); true`);
    await waitFor("Boolean(document.querySelector('#messages[data-history-ready]'))", 'ready conversation history');
    await waitFor("document.querySelector('#realtimePill')?.textContent.includes('Tiempo real')", 'authenticated WebSocket');
    const samples = [];
    for(const [i, echo] of echoes.entries()){
        const start = performance.now();
        const response = await fetch(origin+'provider-webhook.php',{method:'POST',body:echo.body,
            headers:{'Content-Type':'application/json','X-Hub-Signature-256':echo.signature}});
        if(!response.ok) throw Error('Echo HTTP '+response.status);
        await waitFor("document.querySelector('#messages').textContent.includes('Speed QA #"+String(i).padStart(2,'0')+"')", 'live Business echo');
        samples.push(Math.round(performance.now()-start));
    }
    samples.sort((a,b)=>a-b);
    console.log('Echo HTTP to Edge DOM ms', samples,'p50',samples[9],'p95',samples[18]);
    if(samples[18]>=2000)throw Error('Echo p95 >= 2s');
    await evaluate("document.querySelector('#messages').scrollTop = 0");
    const delivered = await fetch(origin + 'provider-webhook.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Hub-Signature-256': incoming.signature },
        body: incoming.body,
    });
    if (!delivered.ok) throw Error('Signed QA ingress failed: ' + delivered.status);
    await until(() => receivedLiveMessage, 'signed ingress on WebSocket');
    await waitFor("document.querySelector('#messages').textContent.includes('QA entrada durante lectura') && !document.querySelector('[data-inbox-latest]').hidden", 'new message shortcut while reading earlier messages');
    if (await evaluate("document.querySelector('#messages').scrollTop > 20")) throw Error('Earlier reading position was lost');
    await click('[data-inbox-latest]');
    await waitFor("document.querySelector('[data-inbox-latest]').hidden", 'jump to newest message');
    console.log('OK Edge kept the reading position and exposed the newest-message shortcut');
    const echoMenu = "[...document.querySelectorAll('#messages .message-wrap')].find(row=>row.textContent.includes('QA salida WhatsApp Business')).querySelector('[data-message-action=menu]')";
    await evaluate(echoMenu + ".scrollIntoView({block:'nearest'})");
    await waitFor(`(() => {
        const menu=document.querySelector('#inboxMessageContextMenu');
        if(menu.getAttribute('aria-hidden')==='true') ${echoMenu}.click();
        return menu.getAttribute('aria-hidden')==='false';
    })()`, 'message menu on delivered Business App echo');
    await click('#inboxMessageContextMenu [data-message-action="info"]');
    await waitFor("Boolean(document.querySelector('#inboxMessageInfoRows [data-delivery=delivered]'))", 'delivery record in modal');
    console.log('OK Edge message menu and actual delivery trace');
    await click('#inboxMessageInfoModal .modal-close');
    await click('.conversation[data-conversation-id="2"]');
    await waitFor("document.querySelector('#messages')?.textContent.includes('QA salida local')", 'second thread with sent message');
    console.log('OK Edge opened the second thread from the list');
    await evaluate("(document.querySelector('#messageForm .zynko-rte-editor') || document.querySelector('#messageInput')).focus()");
    await command('Input.insertText', { text: 'QA envío desde Edge' });
    await waitFor("document.querySelector('#messageInput').value.includes('QA envío desde Edge')", 'rich editor synchronized with form');
    await click('#messageForm .composer-send-btn');
    await waitFor("document.querySelector('#messages')?.textContent.includes('QA envío desde Edge')", 'send from composer');
    await navigate('?page=channels');
    await waitFor("document.querySelector('[data-channel-type=messenger]')?.textContent.includes('Messenger')",'Messenger card');
    if(evidence)await writeFile(join(evidence,'channels.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
    await click('#openChannelCatalog');
    await waitFor("document.querySelector('#channelCatalogModal').classList.contains('open')",'link catalog');
    await delay(300);
    if(evidence)await writeFile(join(evidence,'link.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
    await navigate('?page=chatbot#conversation-flows');
    await waitFor("document.readyState==='complete' && !!document.querySelector('[data-flow-empty] [data-flow-action=new]')",'NIVO editor');
    await click('[data-flow-empty] [data-flow-action=new]');
    await waitFor("document.querySelector('[data-flow-action=simulate]')?.getClientRects().length>0",'draft open');
    await click('[data-flow-action=simulate]');
    const pickerButton='.nivo-sim-compose-field button[aria-haspopup=dialog]';
    await waitFor("!!document.querySelector('"+pickerButton+"')",'NIVO composer');
    await click(pickerButton);
    await waitFor("!!document.querySelector('.zy-symbols [data-emoji]')",'shared emoji picker');
    await click('.zy-symbols [data-emoji]');
    await waitFor("document.querySelector('.nivo-sim-compose-field input').value.includes('😀')",'NIVO emoji insertion');
    console.log('OK NIVO shared picker');
    if (errors.length) throw Error(errors.join('\n'));
    console.log('OK Edge switched threads and sent from the composer without JavaScript exceptions');
} catch (error) {
    console.error(error);
    process.exitCode = 1;
} finally {
    // Close the complete browser before deleting the profile, including Chromium's child processes.
    if (command && ws?.readyState === WebSocket.OPEN) {
        await Promise.race([
            command('Browser.close').catch(() => {}),
            new Promise(resolve => ws.addEventListener('close', resolve, { once: true })),
            delay(2000),
        ]);
    }
    ws?.close();
    if (browser.exitCode === null) {
        await Promise.race([new Promise(resolve => browser.once('exit', resolve)), delay(2000)]);
        if (browser.exitCode === null) browser.kill();
    }
    await rm(profile, { recursive: true, force: true, maxRetries: 3, retryDelay: 200 });
}
