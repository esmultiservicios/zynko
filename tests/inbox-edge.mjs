// Exercises the real authenticated Laragon application with Microsoft Edge.
import { spawn } from 'node:child_process';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';

const [edge, origin, evidence] = process.argv.slice(2);
let input = '';
for await (const chunk of process.stdin) input += chunk;
const { password, incoming, echoes, sessionKey, listOnly, mediaOnly, sample, realAudio, composeMedia, noticeReply, reminder, channelPremium, threads, threadsCatalog, outgoingEvents, navigationOnly, mailCenter, emailApiVisual, nivoPresence, nivoUniversal, webchatUniversal, clientsCommercial, whatsAppFactor, inlineComposer, composerClose, composerVisual, inboxViewsVisual, premiumLayout, premiumLayoutBaseline } = JSON.parse(input);
const profile = await mkdtemp(join(tmpdir(), 'zynko-edge-'));
const browser = spawn(edge, ['--headless=new', '--no-first-run', '--no-proxy-server',
    '--disable-background-networking', '--disable-extensions', '--disable-breakpad',
    '--disable-crash-reporter', '--remote-debugging-port=0',
    ...(outgoingEvents||webchatUniversal?['--ignore-certificate-errors']:[]),
    ...(webchatUniversal?['--host-resolver-rules=MAP zynko.test 127.0.0.1']:[]),
    ...(composeMedia||inlineComposer?['--use-fake-device-for-media-stream','--use-fake-ui-for-media-stream']:[]),'--user-data-dir=' + profile, 'about:blank'], { stdio: 'ignore' });
let ws;
let command;
let expectedMaintenance=false;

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
    const widgetResponses=[];
    let receivedLiveMessage=false;
    let next = 0;
    ws.addEventListener('message', ({ data }) => {
        const event = JSON.parse(data);
        if(webchatUniversal&&event.method==='Network.responseReceived'){
            const url=new URL(event.params.response.url);
            if(/^\/(?:_qa_webchat_site\.html|nivo-widget\.js|webchat-api\.php)$/.test(url.pathname))
                widgetResponses.push(`${event.params.response.status} ${url.pathname}`);
        }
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
            if(!(expectedMaintenance&&event.params.response.status===503))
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
    let handoffStep='';
    command = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++next;
        const timer = setTimeout(() => {
            tasks.delete(id);
            reject(Error('DevTools timeout: ' + method + (method==='Page.navigate' ? ' ' + new URL(params.url).search : '')+(handoffStep?' · '+handoffStep:'')));
        }, nivoUniversal||navigationOnly||premiumLayout==='handoff'?30000:15000);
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
    if(navigationOnly||mailCenter||emailApiVisual||nivoUniversal||premiumLayout)await command('Network.setBlockedURLs',{urls:['https://*']});
    await command('Page.enable');
    if(webchatUniversal){
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
        await navigate('_qa_webchat_site.html');
        const shadow="document.getElementById('zynko-nivo-host')?.shadowRoot";
        try{
            await waitFor(`${shadow}?.querySelector('.box.open .head-copy b')?.textContent==='Mobile English QA'`,'public mobile widget rendered');
        }catch(error){throw Error(`${error.message}. ${widgetResponses.join(', ')} ${errors.join(', ')}`);}
        await waitFor(`${shadow}.querySelector('.send').getAttribute('aria-label')==='Send'`,'English accessible controls');
        const fit=await evaluate(`(()=>{const s=${shadow},box=s.querySelector('.box');const r=box.getBoundingClientRect();
            return r.left>=0 && r.right<=innerWidth+1 && s.querySelector('.wrap').dataset.theme==='dark';})()`);
        if(!fit)throw Error('Public widget mobile width or dark theme failed');
        await waitFor(`!!${shadow}.querySelector('#zynkoPremiumTooltip') && getComputedStyle(${shadow}.querySelector('.head .expand')).backgroundColor==='rgb(183, 124, 32)'`,'shared Web Chat assets').catch(async error=>{
            const diagnostic=await evaluate(`(()=>{const s=${shadow};return [!!s.querySelector('#zynkoPremiumTooltip'),!!s.querySelector('link')?.sheet,getComputedStyle(s.querySelector('.head .expand')).backgroundColor]})()`);
            throw Error(error.message+' '+JSON.stringify(diagnostic)+' '+errors.join(' '));
        });
        for(const width of [320,390,820,1440]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:844,deviceScaleFactor:1,mobile:width<761});
            const result=await evaluate(`(()=>{
                const root=${shadow},box=root.querySelector('.box'),expand=root.querySelector('.head .expand'),close=root.querySelector('.head .close');
                const first=expand.getBoundingClientRect(),second=close.getBoundingClientRect();
                const size=()=>[box.offsetWidth,box.offsetHeight].join('x');
                const initial=size();
                expand.click();
                const ok=box.offsetWidth===innerWidth&&box.offsetHeight===innerHeight&&expand.dataset.zynkoTooltip==='Restore';
                expand.click();
                return ok && initial===size() && first.width===36&&first.height===36&&second.x-first.x===44&&getComputedStyle(close).backgroundColor==='rgb(71, 85, 105)';
            })()`);
            if(!result)throw Error('Web Chat window controls '+width);
        }
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
        await evaluate(`${shadow}.querySelector('.close').click()`);
        await waitFor(`!${shadow}.querySelector('.box').classList.contains('open')`,'minimize');
        await evaluate(`${shadow}.querySelector('.launch').click()`);
        await waitFor(`${shadow}.querySelector('.box').classList.contains('open')`,'reopen');
        await evaluate(`(()=>{const s=${shadow},input=s.querySelector('.text');input.value='Hello mobile QA';s.querySelector('.composer').requestSubmit();})()`);
        await waitFor(`${shadow}.querySelector('.msgs').textContent.includes('Hello mobile QA')`,'mobile message rendered');
        if(evidence){
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,'nivo-webchat-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        for(const width of [820,1440]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===820});
            const layout=await evaluate(`(()=>{const r=${shadow}.querySelector('.box').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1&&r.width>0;})()`);
            if(!layout)throw Error('Public widget overflows at '+width+' px');
        }
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge public Web Chat at 390, 820 and 1440 px, English, dark theme, minimize and reopen');
        throw Error('QA_WEBCHAT_UNIVERSAL_COMPLETE');
    }
    if(nivoPresence){
        await navigate('_qa_nivo_presence.php');
        const find=selector=>"document.getElementById('zynko-nivo-host')?.shadowRoot?.querySelector("+JSON.stringify(selector)+")";
        const presence=find('.presence-text');
        const messages=find('.msgs');
        const composer=find('.composer');
        await waitFor("!!"+composer+" && "+messages+".innerText.includes('Respuesta anterior')",'native widget ready after bootstrap');
        const send=async text=>evaluate(`(()=>{
            const form=${composer};
            const input=form.querySelector('.text');
            if(input.isContentEditable)input.textContent=${JSON.stringify(text)};
            else input.value=${JSON.stringify(text)};
            input.dispatchEvent(new Event('input',{bubbles:true}));
            form.requestSubmit();
        })()`);
        await send('inmediata');
        await waitFor(messages+".innerText.includes('Respuesta nueva para inmediata') && "+presence+".textContent==='Esperando tu respuesta'",'immediate response settles state');
        await send('diferida');
        await waitFor(presence+".textContent==='Enviado · esperando respuesta'",'old reply does not settle new turn');
        await waitFor(messages+".innerText.includes('Respuesta nueva para diferida') && "+presence+".textContent==='Esperando tu respuesta'",'reconciled response settles state');
        await send('sin respuesta');
        await waitFor(presence+".textContent==='Mensaje enviado'",'bounded reconciliation without a reply');
        if(errors.length)throw Error(errors.join('\n'));
        if(evidence){
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,'nivo-respuesta.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        console.log('OK Edge native widget immediate, reconciled and unanswered turn');
        throw Error('QA_NIVO_PRESENCE_COMPLETE');
    }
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
    if(whatsAppFactor){
        await command('Network.setBlockedURLs',{urls:['https://*']});
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'}]});
        await waitFor("!!document.querySelector('[value=security_whatsapp_send]')",'preferred WhatsApp challenge');
        await evaluate("document.querySelector('[value=security_whatsapp_send]').click();true");
        await waitFor("!!document.querySelector('.security-otp-slots') && document.readyState==='complete'",'OTP form after accepted request');
        const capture=async name=>{
            if(await evaluate("document.documentElement.scrollWidth>innerWidth+1"))throw Error(name+' overflows');
            if(evidence){
                await mkdir(evidence,{recursive:true});
                await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
        };
        const viewport=width=>command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
        for(const width of [1440,820,390]){
            await viewport(width);
            await capture('verificacion-whatsapp-'+width);
        }
        await evaluate("document.querySelector('.security-otp-alternatives').open=true;document.querySelector('[name=factor_method][value=totp]').click();true");
        await waitFor("!!document.querySelector('#securityLoginCode') && document.readyState==='complete'",'authorized alternative TOTP');
        await evaluate(`(()=>{const input=document.querySelector('#securityLoginCode');input.value=${JSON.stringify(whatsAppFactor.totp)};input.form.requestSubmit();})()`);
        await waitFor("location.search.includes('dashboard') && document.readyState==='complete'",'authenticated with TOTP');
        for(const width of [1440,820,390]){
            await viewport(width);
            await navigate('?page=security&security_panel=metodos');
            await waitFor("document.readyState==='complete' && !!document.querySelector('.security-method-list')",'methods available');
            await capture('administrar-metodos-'+width);
        }
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
        await navigate('?page=security&security_panel=metodos');
        await waitFor("document.documentElement.classList.contains('theme-dark') && !!document.querySelector('.security-method-list')",'dark theme methods');
        await capture('administrar-metodos-390-oscuro');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge authenticated, WhatsApp challenge, fallback and methods at 1440, 820 and 390 px');
        throw Error('QA_WHATSAPP_FACTOR_COMPLETE');
    }
    await waitFor("location.search.includes('dashboard') && document.readyState === 'complete'", 'authenticated dashboard');
    if(premiumLayout){
        const metrics=(width,height=920)=>command('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width<761});
        const capture=async name=>{
            if(!evidence)return;
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        };
        if(premiumLayout==='controls'){
            const { check }=await import('./premium-controls.mjs');
            await check({command,metrics,navigate,evaluate,waitFor,capture,delay,evidence,baseline:premiumLayoutBaseline});
            if(errors.length)throw Error(errors.join('\n'));
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        if(premiumLayout==='handoff'){
            const sample=`(()=>{
                window.qaHandoffFrames=[];
                if(new URLSearchParams(location.search).get('page')!=='inbox')return;
                const deadline=performance.now()+12000;
                const tick=()=>{
                    const form=document.querySelector('#messageForm');
                    if(form?.getClientRects().length)qaHandoffFrames.push({
                        form:form.offsetHeight,context:form.querySelector('.inbox-compose-context')?.offsetHeight,
                        area:form.querySelector('.composer-line')?.offsetHeight,rich:!!form.querySelector('.zynko-rte-editor')
                    });
                    if(qaHandoffFrames.length<150&&performance.now()<deadline)requestAnimationFrame(tick);
                };
                requestAnimationFrame(tick);
            })()`;
            await command('Page.addScriptToEvaluateOnNewDocument',{source:sample});
            const measurements={};
            for(const [width,theme] of premiumLayoutBaseline?[[1440,'light']]:[[1440,'light'],[1440,'dark'],[820,'light'],[820,'dark'],[390,'light'],[390,'dark']]){
                console.log('QA Bandeja y Cliente 360° '+width+' '+theme);
                handoffStep='primer render '+width+' '+theme;
                await command('Page.navigate',{url:'about:blank'});
                await waitFor("location.href==='about:blank'",'blank viewport before resizing');
                await metrics(width);
                await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
                await command('Network.emulateNetworkConditions',{offline:false,latency:80,downloadThroughput:1600000,uploadThroughput:1600000});
                await navigate('?page=inbox&conversation=1');
                await waitFor("document.readyState==='complete'&&document.querySelector('#messages .message-wrap')&&qaHandoffFrames.length>5",'authenticated composer');
                const frames=await evaluate('qaHandoffFrames');
                measurements[width+'-'+theme]=frames.filter((frame,index)=>!index||JSON.stringify(frame)!==JSON.stringify(frames[index-1]));
                if(!premiumLayoutBaseline&&frames.some(frame=>!frame.rich||Math.abs(frame.form-frames.at(-1).form)>1))throw Error('Initial editor dimensions changed '+JSON.stringify(measurements));
                await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
                await capture((premiumLayoutBaseline?'local-8cdf-':'candidato-')+'editor-'+width+'-'+theme);
                handoffStep='resumen '+width+' '+theme;
                await evaluate("document.querySelector('[data-compose-summary]').click()");
                await waitFor("document.querySelector('#nivoSummary:not([hidden]) p')?.textContent.includes('QA mensaje')",'quick handoff summary');
                if(premiumLayoutBaseline){
                    await capture('local-8cdf-resumen-1440');
                    await evaluate("window.ZynkoModal.open('#client360DetailsModal');true");
                    await waitFor("!!document.querySelector('#client360DetailsModal.open')",'published Client 360 dialog');
                    await capture('local-8cdf-cliente360-1440');
                    break;
                }
                const testAttachment=width===1440&&theme==='light';
                if(testAttachment){
                    await evaluate(`(()=>{
                        const input=document.querySelector('#chatFile'),transfer=new DataTransfer();
                        transfer.items.add(new File(['%PDF-1.4','%%EOF'],'Resumen-QA.pdf',{type:'application/pdf'}));
                        input.files=transfer.files;
                        input.dispatchEvent(new Event('change',{bubbles:true}));
                    })()`);
                    await waitFor("document.querySelector('#attachmentPreview .inbox-stage-card')?.textContent.includes('Resumen-QA.pdf')",'synthetic staged attachment');
                }
                const before=await evaluate(`(()=>{
                   const messages=document.querySelector('#messages'), box=document.querySelector('#nivoSummary');
                   messages.scrollTop=Math.min(100,messages.scrollHeight-messages.clientHeight);
                   window.qaHandoffText=box.querySelector('p');
                   window.qaHandoffValue=qaHandoffText.textContent;
                   window.qaNoNetwork=0;
                   const original=window.fetch;
                   window.fetch=(url,options)=>{if(options?.method==='POST')qaNoNetwork++;return original(url,options)};
                   document.querySelector('#messageInput').value='Borrador sintético';
                   document.querySelector('#messageInput').zynkoRender();
                   return {height:messages.clientHeight, top:messages.scrollTop, summary:box.offsetHeight, overflow:box.scrollWidth>box.clientWidth+1};
                })()`);
                if(before.top<10||before.overflow)throw Error('Summary or history initial geometry '+JSON.stringify(before));
                await capture('resumen-visible-'+width+'-'+theme);
                await evaluate("document.querySelector('#nivoSummary .zynko-fold-button').click()");
                await waitFor("document.querySelector('#inboxSummaryContent').hidden && document.querySelector('#nivoSummary .zynko-fold-button').dataset.zynkoTooltip.startsWith('Mostrar')",'summary collapsed');
                const after=await evaluate("({height:document.querySelector('#messages').clientHeight,top:document.querySelector('#messages').scrollTop,summary:document.querySelector('#nivoSummary').offsetHeight})");
                if(after.height<=before.height||after.summary>=before.summary||Math.abs(after.top-before.top)>1)throw Error('Collapsed summary did not restore history space '+JSON.stringify({before,after}));
                await capture('resumen-plegado-'+width+'-'+theme);
                await evaluate("document.querySelector('#nivoSummary .zynko-fold-button').click()");
                await waitFor("!document.querySelector('#inboxSummaryContent').hidden && qaHandoffText===document.querySelector('#nivoSummary p') && qaHandoffText.textContent===qaHandoffValue && qaNoNetwork===0 && document.querySelector('#messageInput').value==='Borrador sintético'",'same summary and draft restored without network');
                if(testAttachment&&!await evaluate("document.querySelector('#attachmentPreview .inbox-stage-card')?.textContent.includes('Resumen-QA.pdf')"))throw Error('Folding discarded a staged attachment');
                if(width===1440&&theme==='light'){
                    await evaluate("document.querySelector('#attachmentPreview [data-remove-chat-file]').click()");
                    await waitFor("!document.querySelector('#attachmentPreview .inbox-stage-card')",'discard synthetic attachment before the next first-frame measurement');
                    await evaluate(`document.querySelector('#nivoSummary .zynko-fold-button').click();document.querySelector('.conversation[data-conversation-id="2"]').click()`);
                    await waitFor("document.querySelector('.chat').dataset.currentConversation==='2'&&document.querySelector('#nivoSummary').hidden",'other thread has no summary');
                    await evaluate(`document.querySelector('.conversation[data-conversation-id="1"]').click()`);
                    await waitFor("document.querySelector('.chat').dataset.currentConversation==='1'&&!document.querySelector('#nivoSummary').hidden&&document.querySelector('#inboxSummaryContent').hidden&&document.querySelector('#nivoSummary p').textContent===qaHandoffValue",'thread summary and preference restored');
                }
                await evaluate("document.querySelector('#nivoSummary .zynko-fold-button[aria-expanded=false]')?.click()");
                handoffStep='modal Cliente 360 '+width+' '+theme;
                await evaluate("document.querySelector('.client360-more-launch').click()");
                await waitFor("document.querySelector('#client360DetailsModal.open .premium-kpis')?.childElementCount===3",'Client 360 KPI');
                const geometry=await evaluate(`(()=>{
                    const modal=document.querySelector('#client360DetailsModal'),body=modal.querySelector('.client360-details-body');
                    const kpis=[...modal.querySelectorAll('.premium-kpis article')].map(card=>{
                        const style=getComputedStyle(card),icon=card.querySelector('.kpi-icon'),rect=icon.getBoundingClientRect();
                        return {padding:style.padding,gap:style.gap,width:rect.width,height:rect.height,top:card.offsetTop,cardHeight:card.offsetHeight,tone:icon.dataset.tone};
                    });
                    const buttons=[...modal.querySelectorAll('.client360-modal-footer button')].map(button=>getComputedStyle(button).borderRadius);
                    return {kpis,buttons,actionGap:getComputedStyle(modal.querySelector('.client360-modal-footer')).gap,scroll:body.scrollWidth<=body.clientWidth+1,sections:modal.querySelectorAll('details.client360-modal-section:not([open])').length};
                })()`);
                measurements[width+'-'+theme+'-cliente360']=geometry;
                if(geometry.sections!==3||!geometry.scroll||geometry.actionGap!=='8px'||geometry.buttons.some(x=>x!=='8px')||geometry.kpis.some(k=>k.padding!=='16px'||k.gap!=='12px'||k.width!==44||k.height!==44))throw Error('Client 360 geometry '+JSON.stringify(geometry));
                await capture('cliente360-'+width+'-'+theme);
                if(width===390||width===1440){
                    handoffStep='selectores '+width+' '+theme;
                    await evaluate(`(()=>{
                       const modal=document.querySelector('#client360DetailsModal'),select=modal.querySelector('select[multiple][name="products[]"]');
                       window.qaProfileSelect=select;
                       const options=[...select.options].filter(o=>o.text.includes('sintético'));
                       if(options.length!==2||[...select.options].some(o=>o.text.includes('privado QA')))throw Error('Unexpected tenant options');
                       jQuery(select).val(options.map(o=>o.value)).trigger('change');
                       const follow=modal.querySelector('#followAgent');
                       follow.closest('details').open=true;
                       jQuery(follow).select2('open');
                    })()`);
                    await waitFor("!!document.querySelector('#client360DetailsModal>.select2-container .select2-dropdown .select2-search__field')",'shared Select2 modal search');
                    handoffStep='expandir '+width+' '+theme;
                    await evaluate("jQuery(document.querySelector('#followAgent')).select2('close');document.querySelector('#client360DetailsModal .zynko-modal-size').click()");
                    await waitFor(`(()=>{
                       const card=document.querySelector('#client360DetailsModal [data-zynko-full-card]'),r=card?.getBoundingClientRect();
                       const rendered=qaProfileSelect.nextElementSibling.querySelectorAll('.select2-selection__choice');
                       return r&&Math.abs(r.width-innerWidth)<2&&Math.abs(r.height-innerHeight)<2&&qaProfileSelect.selectedOptions.length===2&&rendered.length===2;
                    })()`,'expanded viewport and retained selections');
                    await capture('cliente360-expandido-'+width+'-'+theme);
                    handoffStep='restaurar '+width+' '+theme;
                    await evaluate("document.querySelector('#client360DetailsModal .zynko-modal-size').click();true");
                    await waitFor("!document.querySelector('#client360DetailsModal [data-zynko-full-card]')&&qaProfileSelect.selectedOptions.length===2",'restored modal keeps selections');
                }
                handoffStep='cerrar Cliente 360 '+width+' '+theme;
                await evaluate("document.querySelector('#client360DetailsModal .modal-close').click()");
                await waitFor("!document.querySelector('#client360DetailsModal.open')",'Client 360 close');
                if(width===1440&&theme==='light'){
                    await evaluate("document.querySelector('[data-compose-note]').click()");
                    await waitFor("document.querySelector('#client360DetailsModal.open #noteForm')?.closest('details').open&&!!document.activeElement.closest('#noteForm')",'composer note opens the fold and focuses the editor');
                    await evaluate("window.qaInterestBeforeReload=true;qaProfileSelect.form.requestSubmit()");
                    await waitFor("!window.qaInterestBeforeReload&&document.readyState==='complete'&&document.querySelector('#client360DetailsModal select[multiple]').selectedOptions.length===2",'saved interests restored after authenticated reload');
                    await evaluate("document.querySelector('.client360-more-launch').click()");
                    await evaluate("document.querySelector('#client360DetailsModal .modal-close').click()");
                }
            }
            handoffStep='catálogo';
            await command('Page.navigate',{url:'about:blank'});
            await waitFor("location.href==='about:blank'",'blank viewport before desktop catalog');
            await metrics(1440);
            await navigate('?page=clients&view=catalog');
            await waitFor("document.readyState==='complete'&&document.querySelector('.client-catalog-grid')",'authenticated catalog');
            const selector=await evaluate("!!document.querySelector('[data-directory=products]')");
            if(selector===premiumLayoutBaseline)throw Error('Unexpected published-template marker in catalog');
            await capture((premiumLayoutBaseline?'local-8cdf-':'candidato-')+'catalogo');
            if(!premiumLayoutBaseline){
                for(const [name,route,target] of [['dashboard','?page=dashboard','#operational-metrics'],['agenda','?page=clients&view=agenda','.client-workspace .premium-kpis']]){
                    await navigate(route);
                    const selector=JSON.stringify(target);
                    await waitFor(`document.querySelector(${selector})?.getClientRects().length`,name+' indicators');
                    const data=await evaluate(`(()=>{
                        const group=document.querySelector(${selector}),style=getComputedStyle(group);
                        const cards=[...group.children].map(card=>{const box=getComputedStyle(card),rect=card.firstElementChild.getBoundingClientRect();return {gap:box.gap,padding:box.padding,width:rect.width,height:rect.height,top:card.offsetTop,cardHeight:card.offsetHeight};});
                        const main=document.querySelector('.app .main'),header=main.querySelector('header'),body=main.querySelector('main');
                        return {gap:style.gap,cards,height:body.offsetHeight,available:innerHeight-header.offsetHeight,overflow:main.scrollWidth>main.clientWidth+1};
                    })()`);
                    if(data.gap!=='12px'||data.overflow||data.height<data.available-2||data.cards.some(k=>k.width!==44||k.height!==44||k.padding!=='16px'||k.gap!=='12px'||k.top!==data.cards[0].top||k.cardHeight!==data.cards[0].cardHeight))throw Error('Global KPI and height '+name+' '+JSON.stringify(data));
                    measurements[name]=data;
                    await capture('candidato-'+name+'-1440');
                }
            }
            if(evidence)await writeFile(join(evidence,premiumLayoutBaseline?'dom-local-8cdf.json':'dom-candidato.json'),JSON.stringify({measurements,selector},null,2));
            if(errors.length)throw Error(errors.join('\n'));
            console.log(premiumLayoutBaseline?'OK matching old authenticated template and first-frame reproduction':'OK handoff summary, scroll, draft, local reuse and layout at 1440/820/390 in both themes');
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        if(premiumLayout==='admin-views'){
            await metrics(1440);
            for(const [module,target] of [['companies','companyGrid'],['billing','billingPlanDirectory']]){
                await navigate('?page='+module);
                const selector=`[data-directory="${module}"]`;
                await waitFor(`document.readyState==='complete' && document.querySelector('${selector}') && document.querySelector('#${target} article')`,'administrative record list '+module);
                await evaluate(`window.qaFirstRecord=document.querySelector('#${target} article')`);
                for(const mode of ['mini','detail']){
                    await evaluate(`document.querySelector('${selector} [data-view=${mode}]').click()`);
                    await waitFor(`document.querySelector('#${target}.view-${mode} article')===qaFirstRecord && document.querySelector('${selector} [data-view=${mode}]').getAttribute('aria-pressed')==='true'`,'same administrative record '+module+' '+mode);
                    if(!await evaluate(`[...document.querySelectorAll('${selector} button')].every(button=>!button.hasAttribute('title')&&button.dataset.zynkoTooltip)`))throw Error('Missing Premium tooltip '+module);
                    await evaluate(`scrollBy(0,document.querySelector('${selector}').getBoundingClientRect().top-105)`);
                    await capture(module+'-'+mode+'-1440');
                    await delay(180);
                }
                await navigate('?page='+module);
                await waitFor(`window.ZYNKO_UI_PREFS?.['directory.${module}']==='detail' && document.querySelector('#${target}.view-detail')`,'stored administrative preference '+module);
            }
            if(errors.length)throw Error(errors.join('\n'));
            console.log('OK Companies and Plans share the selector, mounted records and persistent preferences');
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        if(premiumLayout==='finish'){
            await command('Page.addScriptToEvaluateOnNewDocument',{source:`(()=>{
              if(!location.search.includes('page=inbox'))return;
              window.qaEditorFrames=[];
              const sample=()=>{
                if(window.qaEditorFrames.length>=180)return;
                const form=document.querySelector('#messageForm');
                if(form?.getClientRects().length){
                  const editor=form.querySelector('.zynko-rte-editor');
                  const shell=form.querySelector('.composer-line').getBoundingClientRect();
                  const toolbar=form.querySelector('.zynko-rte-toolbar');
                  window.qaEditorFrames.push({ready:!!editor, h:form.getBoundingClientRect().height,
                    y:form.getBoundingClientRect().top, area:shell.height, format:!!toolbar?.getClientRects().length,
                    writing:editor?.getBoundingClientRect().height, status:document.readyState,
                    children:[...form.children].filter(el=>el.getClientRects().length).map(el=>[el.id||el.className,el.getBoundingClientRect().height]),
                    footer:[...form.querySelector('.inbox-compose-footer')?.children||[]].map(el=>[el.className,el.offsetWidth,el.offsetHeight])});
                }
                requestAnimationFrame(sample);
              };
              requestAnimationFrame(sample);
            })()`});
            const inboxReady=()=>waitFor("document.readyState==='complete' && document.querySelector('#messageInput')?.zynkoRender && window.qaEditorFrames?.length>6",'editor measurements');
            const assertFirstPaint=async width=>{
                await inboxReady();
                await delay(250);
                const frames=await evaluate("qaEditorFrames");
                const first=frames[0], last=frames.at(-1);
                if(!first.ready||frames.some(frame=>!frame.ready||Math.abs(frame.area-last.area)>1||Math.abs(frame.h-last.h)>1||
                    Math.abs(frame.y-last.y)>1||frame.format!==last.format)){
                    throw Error('Editor changed its first painted geometry at '+width+' '+JSON.stringify([...new Map(frames.map(f=>[JSON.stringify(f),f])).values()]));
                }
                console.log('OK first frames',width,JSON.stringify({first,last,samples:frames.length}));
            };
            const buttonStyle=selector=>evaluate(`(()=>{
              const area=document.querySelector(${JSON.stringify(selector)});
              const buttons=[...area.querySelectorAll('button')].filter(b=>b.getClientRects().length);
              const styles=buttons.map(b=>{const s=getComputedStyle(b);return {radius:s.borderRadius,height:b.offsetHeight,bg:s.backgroundColor}});
              return {styles,gap:getComputedStyle(area).columnGap};
            })()`);
            const checkActions=async selector=>{
                const {styles,gap}=await buttonStyle(selector);
                if(styles.length!==2||gap!=='8px'||styles.some(s=>s.radius!=='8px'||s.height<42||['rgb(255, 255, 255)','rgba(0, 0, 0, 0)'].includes(s.bg))||styles[0].bg===styles[1].bg)throw Error('Shared actions '+selector+' '+JSON.stringify({styles,gap}));
            };
            for(const [width,height,theme] of [[1440,920,'light'],[820,820,'dark'],[390,844,'light']]){
                await metrics(width,height);
                await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
                await command('Network.emulateNetworkConditions',{offline:false,latency:80,downloadThroughput:1600000,uploadThroughput:1600000});
                await navigate('?page=inbox&conversation=2');await assertFirstPaint(width);
                if(width===1440){const before=await evaluate('performance.timeOrigin');await command('Page.reload',{ignoreCache:true});await waitFor(`performance.timeOrigin!==${before}`,'full reload');await assertFirstPaint(width);}
                await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
                await evaluate("document.querySelector('#messageInput').value='Borrador de acabado';document.querySelector('#messageInput').zynkoRender();");
                await evaluate("document.querySelector('#messageForm [data-fold-editor]').click();document.querySelector('#composerClosed button').click()");
                await waitFor("document.activeElement.matches('.zynko-rte-editor') && document.querySelector('#messageInput').value==='Borrador de acabado'",'composer restored with draft');
                await capture('editor-'+width+'-'+theme);
                await navigate('?page=clients&view=agenda');
                await waitFor("document.readyState==='complete'&&document.querySelectorAll('.client-kpi>article').length===4",'four agenda KPIs');
                const kpi=await evaluate(`(()=>{
                   const grid=document.querySelector('.client-kpi'), main=document.querySelector('.main>main');
                   const cards=[...grid.children].map(item=>{const r=item.getBoundingClientRect();return {y:r.top,h:r.height,w:r.width,t:getComputedStyle(item.firstElementChild).color}});
                   return {cards,gap:getComputedStyle(grid).gap, bottom:main.getBoundingClientRect().bottom,overflow:main.scrollWidth>main.clientWidth+1};
                })()`);
                if(kpi.overflow||kpi.bottom<height-1||new Set(kpi.cards.map(c=>c.t)).size!==4||parseInt(kpi.gap)<12||
                    kpi.cards.some(c=>kpi.cards.some(other=>Math.abs(c.y-other.y)<1&&(Math.abs(c.w-other.w)>1||Math.abs(c.h-other.h)>1))))throw Error('KPI geometry or tones '+JSON.stringify(kpi));
                await capture('seguimientos-'+width+'-'+theme);
                await navigate('?page=clients&view=catalog');
                await waitFor("document.readyState==='complete'&&document.querySelectorAll('.client-catalog-item').length>=14",'expanded catalog');
                const catalog=await evaluate(`(()=>{
                   const grid=document.querySelector('.client-catalog-grid');
                   const rows=[...grid.children].map(item=>{const r=item.getBoundingClientRect();return {y:r.top,w:r.width,h:r.height}});
                   return {rows,gap:parseInt(getComputedStyle(grid).gap),scroll:document.scrollingElement.scrollHeight,overflow:grid.scrollWidth>grid.clientWidth+1};
                })()`);
                if(catalog.overflow||catalog.scroll<=height||catalog.gap<12||
                    catalog.rows.some(c=>catalog.rows.some(other=>Math.abs(c.y-other.y)<1&&(Math.abs(c.w-other.w)>1||Math.abs(c.h-other.h)>1))))throw Error('Catalog geometry '+JSON.stringify(catalog));
                await capture('catalogo-'+width+'-'+theme);
                await evaluate("document.querySelector('[data-open=clientProductModal]').click()");
                await waitFor("document.querySelector('#clientProductModal.open')",'product modal open');
                await checkActions('#clientProductModal .modal-actions');
                await capture('modal-'+width+'-'+theme);
                await evaluate("document.querySelector('#clientProductModal .modal-actions .modal-close').click();Swal.fire({title:'Confirmación QA',showCancelButton:true,confirmButtonText:'Guardar'})");
                await waitFor("document.querySelector('.zynko-dialog-overlay.open')",'shared confirmation');
                await checkActions('.zynko-dialog-actions');
                await capture('confirmacion-'+width+'-'+theme);
                await evaluate("document.querySelector('.zynko-dialog-cancel').click()");
            }
            for(const [module,route,target] of [['clients','?page=clients&q=QA','clientDirectoryList'],
                ['products','?page=clients&view=catalog&q=QA&status=active','clientProductList'],
                ['followups','?page=clients&view=agenda&bucket=today','clientFollowupList'],
                ['channels','?page=channels','channel-directory'],['users','?page=users','usersDirectoryList']]){
                await navigate(route);
                const toggle=`document.querySelector('[data-directory=${module}]')`;
                await waitFor(toggle,'shared view selector '+module);
                await evaluate(`window.qaRecordView={list:document.getElementById('${target}'), url:location.href, time:performance.timeOrigin};qaRecordView.first=qaRecordView.list.querySelector('article');qaRecordView.actions=qaRecordView.list.querySelector('[aria-haspopup=menu],.company-action-toggle');`);
                for(const mode of ['detail','mini']){
                    await evaluate(`${toggle}.querySelector('[data-view=${mode}]').click()`);
                    await waitFor(`${toggle}.querySelector('[data-view=${mode}]').getAttribute('aria-pressed')==='true' && qaRecordView.list.classList.contains('view-${mode}')`,'active '+module+' '+mode);
                    if(!await evaluate("qaRecordView.url===location.href && qaRecordView.time===performance.timeOrigin && qaRecordView.list.querySelector('article')===qaRecordView.first && qaRecordView.actions?.isConnected!==false && !qaRecordView.list.textContent.includes('Producto privado QA')"))throw Error('Record, actions, filter or isolation changed in '+module);
                    await evaluate(`scrollTo(0,scrollY+${toggle}.getBoundingClientRect().top-100)`);
                    await capture(module+'-'+mode+'-390');
                }
                await delay(350);
                await navigate(route);
                await waitFor(`${toggle}?.querySelector('[data-view=mini]')?.getAttribute('aria-pressed')==='true' && window.ZYNKO_UI_PREFS?.['directory.${module}']==='mini'`,'server view preference '+module);
            }
            await metrics(1440);
            await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
            for(const [module,route] of [['clients','?page=clients&q=QA'],['products','?page=clients&view=catalog&q=QA'],['channels','?page=channels']]){
                await navigate(route);
                const toggle=`document.querySelector('[data-directory=${module}]')`;
                await waitFor(toggle,'desktop controls '+module);
                for(const mode of ['detail','mini']){
                    await evaluate(`${toggle}.querySelector('[data-view=${mode}]').click();scrollTo(0,scrollY+${toggle}.getBoundingClientRect().top-105)`);
                    await capture(module+'-'+mode+'-1440-dark');
                }
                if(module==='products'){
                    if(!await evaluate("[...document.querySelectorAll('#clientProductList article')].some(card=>card.textContent.includes('Solución QA')&&!card.querySelector('.user-action-toggle'))"))throw Error('Read-only solution exposed edit actions');
                    await evaluate("document.querySelector('#clientProductList .user-action-toggle').click()");
                    await waitFor("!!document.querySelector('.zynko-action-portal [data-client-product]')",'same authenticated product action after switching');
                    await evaluate("document.querySelector('.zynko-action-portal [data-client-product]').click()");
                    await waitFor("document.querySelector('#clientProductModal.open input[name=name]').value.startsWith('Producto QA')",'authorized product edit opens');
                    await evaluate("document.querySelector('#clientProductModal .modal-actions .modal-close').click()");
                }
            }
            await metrics(390,844);
            await navigate('?page=inbox&conversation=2');await assertFirstPaint(390);
            if(errors.length)throw Error(errors.join('\n'));
            console.log('OK authenticated finish: first paint, reload, module navigation, flex height, grid tones, modal and confirmation controls');
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        if(premiumLayoutBaseline){
            for(const width of [1440,390]){
                await metrics(width);
                await navigate('?page=inbox&conversation=1');
                await waitFor("document.readyState==='complete' && !!document.querySelector('#messageForm .zynko-rte-editor')",'baseline Inbox');
                if(width===1440){
                    await capture('antes-menu-expandido-1440');
                    await evaluate("document.querySelector('#sideCollapse').click()");
                    await waitFor("document.body.classList.contains('sidebar-collapsed')",'baseline collapsed');
                    await capture('antes-menu-contraido-1440');
                }else await capture('antes-bandeja-390');
            }
            if(errors.length)throw Error(errors.join('\n'));
            console.log('OK authenticated baseline screenshots');
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        if(premiumLayout!=='consumers'){
        const panelIds=['inboxListPanel','inboxChatPanel','inboxClientPanel'];
        const controls=['list','chat','client'];
        const rendered=id=>`document.getElementById(${JSON.stringify(id)})?.getClientRects().length>0`;
        const change=name=>evaluate(`document.querySelector('.inbox-panel-control[data-inbox-toggle="${name}"]').click(); true`);
        const mask=()=>evaluate(`[${panelIds.map(rendered).join(',')}].reduce((n,x,i)=>n+(x?1<<i:0),0)`);
        const layout=async expected=>{
            await waitFor(`[${panelIds.map(rendered).join(',')}].reduce((n,x,i)=>n+(x?1<<i:0),0)===${expected}`,'panel mask '+expected);
            const state=await evaluate("Array.from(document.querySelectorAll('.inbox-panel-control'),b=>b.getAttribute('aria-expanded')==='true')");
            if(state.slice(0,3).some((visible,i)=>visible!==Boolean(expected&1<<i)))throw Error('Panel label differs from rendered viewport '+expected);
        };
        const ready=()=>waitFor("document.readyState==='complete' && !!document.querySelector('#inboxChatPanel .zynko-rte-editor')",'Inbox loaded');
        if(premiumLayout==='panels'){
            const geometry=()=>evaluate(`(()=>{
                const root=document.querySelector('.inbox-layout'), box=root.getBoundingClientRect();
                const visible=[...root.querySelectorAll(':scope > .panel')].filter(node=>node.getClientRects().length);
                const items=visible.map(node=>node.getBoundingClientRect());
                const gap=parseFloat(getComputedStyle(root).columnGap)||0;
                return items.length>0&&Math.abs(items.reduce((sum,r)=>sum+r.width,0)+gap*(items.length-1)-box.width)<2
                    && items.every((r,i)=>r.width>0&&r.height>0&&r.left>=box.left-1&&r.right<=box.right+1
                        && (!i||r.left>=items[i-1].right-1))
                    && root.scrollWidth<=root.clientWidth+1;
            })()`);
            for(const [width,theme] of [[1440,'light'],[820,'dark']]){
                await metrics(width);
                await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
                await navigate('?page=inbox&conversation=2');await ready();
                for(let target=0;target<8;target++){
                    const current=await mask();
                    for(let i=0;i<3;i++)if((current^target)&1<<i)await change(controls[i]);
                    await layout(target);
                    if(!await geometry())throw Error('Panel tracks overflow or waste width at '+width+' mask '+target);
                    await capture('paneles-'+width+'-'+target);
                    if(!target){
                        await evaluate("document.querySelector('.inbox-panel-recovery button').click()");
                        await layout(7);
                    }
                }
            }
            const pdf=`(()=>{const input=document.querySelector('#chatFile'),files=new DataTransfer();
                files.items.add(new File(['%PDF-1.4 QA visual'],'Factura-QA.pdf',{type:'application/pdf'}));
                input.files=files.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()`;
            for(const [width,theme] of [[1440,'dark'],[820,'light'],[390,'light'],[390,'dark'],[320,'light']]){
                await metrics(width);
                await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
                await navigate('?page=inbox&conversation=2');await ready();
                await evaluate("document.querySelector('#messageInput').value='Borrador QA';document.querySelector('#messageInput').zynkoRender()");
                if(!await evaluate("!!document.querySelector('.inbox-stage-card')"))await evaluate(pdf);
                await waitFor("!!document.querySelector('.inbox-stage-card') && !document.querySelector('.inbox-stage-card img')",'compact attachment');
                const dimensions=await evaluate(`(()=>{
                    const form=document.querySelector('#messageForm'), header=document.querySelector('#inboxConversationHeader');
                    const within=(node,parent)=>{const box=node.getBoundingClientRect(),r=parent.getBoundingClientRect();return box.width>0&&box.left>=r.left-1&&box.right<=r.right+1};
                    const calls=[...header.querySelectorAll('.chat-communication')];
                    const colors=new Set(calls.map(b=>getComputedStyle(b).backgroundColor));
                    return {calls:calls.length===3&&colors.size===3&&calls.every(b=>within(b,header)&&b.getAttribute('aria-disabled')==='true'&&!b.hasAttribute('title')),
                        editor:[...form.querySelectorAll('button,.zynko-rte-editor')].filter(el=>el.getClientRects().length).every(el=>within(el,form)),
                        client:!document.querySelector('#inboxClientPanel').getClientRects().length||
                            (getComputedStyle(document.querySelector('#inboxClientPanel .info-title')).backgroundColor!=='rgb(255, 255, 255)'),
                        fold:!['rgb(255, 255, 255)','rgba(0, 0, 0, 0)'].includes(getComputedStyle(form.querySelector('[data-fold-editor]')).backgroundColor)};
                })()`);
                if(!Object.values(dimensions).every(Boolean))throw Error('Controls at '+width+' '+theme+' '+JSON.stringify(dimensions));
                await capture('editor-'+width+'-'+theme);
                await evaluate("document.querySelector('#messageForm [data-fold-editor]').click()");
                await waitFor("getComputedStyle(document.querySelector('#messageForm')).display==='none' && document.activeElement.matches('#composerClosed button')",'editor hidden and recovery focused');
                await capture('editor-oculto-'+width+'-'+theme);
                await evaluate("document.querySelector('#composerClosed button').click()");
                await waitFor("document.activeElement.matches('#messageForm .zynko-rte-editor')&&document.querySelector('#messageInput').value==='Borrador QA'&&!!document.querySelector('.inbox-stage-card')",'draft and attachment retained');
                if(width===1440){
                    const toggle="document.querySelector('.inbox-client-hide')";
                    await evaluate(`${toggle}.focus()`);
                    await waitFor("document.querySelector('#zynkoPremiumTooltip.is-visible')?.textContent.includes('Ocultar Cliente')",'keyboard premium tooltip');
                    await capture('tooltip-cliente');
                    await evaluate(`${toggle}.click()`);await layout(3);
                    await waitFor("document.querySelector('#zynkoPremiumTooltip.is-visible')?.textContent.includes('Mostrar Cliente') && !document.querySelector('[data-inbox-toggle=client][title]')",'updated tooltip without native title');
                    await evaluate("document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))");
                    await waitFor("!document.querySelector('#zynkoPremiumTooltip.is-visible')",'dismissed tooltip');
                    await evaluate("document.querySelector('.chat-communication').focus()");
                    await waitFor("document.querySelector('#zynkoPremiumTooltip.is-visible')?.textContent.includes('disponible')",'unavailable operation reason');
                    await capture('comunicaciones-no-disponibles');
                    await evaluate("document.querySelector('#chatExpandBtn').click()");await layout(2);
                    await capture('conversacion-expandida');
                    await evaluate("document.querySelector('#chatExpandBtn').click()");await layout(3);
                    await change('client');await layout(7);
                }
                if(width<761){
                    await evaluate("document.querySelector('.phone-chat-nav button:last-child').click()");
                    await waitFor(rendered('inboxClientPanel'),'mobile Client 360');
                    await evaluate("document.querySelector('.phone-info-back').click()");
                    await waitFor(rendered('inboxChatPanel'),'mobile chat restored');
                }
            }
            if(errors.length)throw Error(errors.join('\n'));
            console.log('OK Edge Inbox panel geometry, editor folding with draft and PDF, expand/restore, accessible tooltips and responsive communication controls');
            throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
        }
        await metrics(1440);
        await navigate('?page=inbox&conversation=1');
        await ready();
        const filters="document.querySelector('[data-inbox-toggle=filters]')";
        await evaluate(`if(${filters}.getAttribute('aria-expanded')==='true') ${filters}.click()`);
        await layout(7);
        const formats=[['[data-rte-cmd=strikeThrough]','~Formato QA~'],
            ['[data-rte-block=BLOCKQUOTE]','> Formato QA'],['[data-rte-block=PRE]','```Formato QA```']];
        for(const [button,expected] of formats){
            const value=await evaluate(`(()=>{
                const editor=document.querySelector('#inboxChatPanel .zynko-rte-editor');
                editor.textContent='Formato QA';editor.focus();
                const range=document.createRange();range.selectNodeContents(editor);
                getSelection().removeAllRanges();getSelection().addRange(range);
                document.querySelector('#messageForm ${button}').click();
                return document.getElementById('messageInput').value.trim();
            })()`);
            if(value!==expected)throw Error('Unexpected composer format '+button+': '+value);
        }
        await evaluate("document.querySelector('#inboxChatPanel .zynko-rte-editor').textContent=''");
        await evaluate("document.querySelector('#inboxChatPanel .zynko-rte-editor').focus()");
        await command('Input.insertText',{text:'Borrador QA Premium'});
        for(let target=0;target<8;target++){
            const current=await mask();
            for(let i=0;i<3;i++)if((current^target)&1<<i)await change(controls[i]);
            await layout(target);
        }
        await change('client');
        await layout(3);
        await evaluate("document.querySelector('#chatExpandBtn').click()");
        await layout(2);
        await capture('bandeja-expandida-1440');
        await evaluate("document.querySelector('#chatExpandBtn').click()");
        await layout(3);
        await change('client');
        await layout(7);
        if(!await evaluate("document.querySelector('#messageInput').value==='Borrador QA Premium' && document.querySelector('#messageForm [name=conversation_id]').value==='1'"))throw Error('Draft or conversation lost');
        await evaluate("document.querySelector('#sideCollapse').click()");
        await waitFor("document.body.classList.contains('sidebar-collapsed') && document.querySelector('#sideCollapse').getAttribute('aria-expanded')==='false'",'collapsed');
        for(const height of [1000,530]){
            await metrics(1440,height);
            await waitFor('innerHeight==='+height,'sidebar geometry');
            const state=await evaluate("(()=>{const rail=document.querySelector('#sidebar'), nav=rail.querySelector('nav'), item=nav.querySelector('a'), icon=item.querySelector('span').getBoundingClientRect();return {overflow:nav.scrollHeight>nav.clientHeight,gap:nav.getBoundingClientRect().right-icon.right,hidden:Array.from(rail.querySelectorAll('nav a b,.aside-company-identity,.aside-company-plan,.aside-company-status span,.app-version span,.aside-institutional-note span')).every(e=>e.getClientRects().length===0)}})()");
            if(state.overflow!==(height===530)||state.gap<7||!state.hidden)throw Error('Sidebar overflow, spacing or text '+JSON.stringify(state));
        }
        await metrics(1440);
        await navigate('?page=clients');
        await waitFor("!!document.querySelector('.client-workspace') && document.body.classList.contains('sidebar-collapsed')",'rail persisted outside Inbox');
        await evaluate("document.querySelector('[data-menu=channels]').focus();document.querySelector('[data-menu=channels]').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));true");
        await waitFor("!!document.querySelector('#flyout.open a')",'collapsed submenu');
        await evaluate("document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));true");
        await navigate('?page=inbox&conversation=1');await ready();
        await capture('bandeja-menu-contraido-1440');
        await evaluate("document.querySelector('#sideCollapse').click()");
        for(const theme of ['light','dark']){
            await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
            for(const width of [320,390,820,1440,1920]){
                await metrics(width);
                await navigate('?page=inbox&conversation=1');await ready();
                if(width===820){
                    await layout(7);await capture('cliente360-tablet-'+theme);
                    await evaluate("document.querySelector('.inbox-client-hide').click()");await layout(3);
                    await change('client');await layout(7);
                }
                if(width<761){
                    await waitFor("document.querySelector('.inbox-layout')?.dataset.phoneView==='chat'",'phone conversation');
                    await evaluate("document.querySelector('.phone-chat-nav button:last-child').click()");
                    await waitFor(rendered('inboxClientPanel'),'phone Client 360');
                    await evaluate("document.querySelector('.phone-info-back').click()");
                }
                const bounds=await evaluate("(()=>{const form=document.querySelector('#messageForm'),r=form.getBoundingClientRect();return [...form.querySelectorAll('button,textarea,.zynko-rte-editor')].filter(el=>el.getClientRects().length&&!el.closest('[hidden]')).map(el=>[el.id||el.className,el.getBoundingClientRect()]).filter(([,box])=>box.width>0&&(box.left<r.left-1||box.right>r.right+1)).map(([label])=>label)})()");
                if(bounds.length)throw Error('Composer control overflow '+width+' '+theme+' '+bounds);
                if(await evaluate("document.querySelectorAll('button.chat-communication[aria-disabled=true]').length!==3"))throw Error('Missing disabled call controls');
                await capture('bandeja-'+theme+'-'+width);
            }
        }
        }
        await metrics(390);
        for(const [path,name] of [['?page=clients','directorio'],['?page=clients&view=agenda','seguimientos'],['?page=clients&view=catalog','catalogo'],['?page=channels','canales']]){
            await navigate(path);
            await waitFor("document.readyState==='complete' && !!document.querySelector('.client-workspace,#channel-directory')",name);
            await capture(name+'-390');
        }
        const button="[data-channel-type=whatsapp] .channel-validate[data-id='4']";
        await waitFor(`!!document.querySelector(${JSON.stringify(button)})`,'Coexistence QA validation');
        await evaluate(`document.querySelector(${JSON.stringify(button)}).click()`);
        await waitFor("Array.from(document.querySelectorAll('[data-meta-validation]')).some(node=>node.dataset.metaValidation===String(4)&&node.open)",'local diagnostic shown');
        await evaluate("document.querySelector('[data-meta-validation=\"4\"]').scrollIntoView({block:'center'});true");
        await capture('diagnostico-390');
        await navigate('?page=inbox&assignment=unassigned');
        await waitFor("document.querySelector('.conversation[data-conversation-id=\"2\"]')&&!document.querySelector('.conversation[data-conversation-id=\"1\"]')",'unassigned results');
        await metrics(1440);
        await evaluate("document.querySelector('[data-menu=inbox]').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));true");
        await waitFor("[...document.querySelectorAll('#flyout a[aria-current]')].map(a=>a.href).join(',').endsWith('assignment=unassigned') && document.querySelectorAll('#flyout a[aria-current]').length===1",'one current submenu entry');
        await navigate('?page=inbox&conversation=1');
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'}]});
        await waitFor("document.readyState==='complete' && !!document.querySelector('#messageForm .zynko-rte-editor')",'conversation header');
        const headerBounds="(()=>{const h=document.querySelector('#inboxConversationHeader'),id=h.querySelector('.chat-identity-copy'),a=h.querySelector('.chat-actions');const x=id.getBoundingClientRect(),y=a.getBoundingClientRect();return x.width>90 && (y.top>=x.bottom-1||y.left>=x.right-1);})()";
        await waitFor(headerBounds,'visible contact name and non-overlapping actions');
        await evaluate("(()=>{const button=document.querySelector('[data-inbox-toggle=filters]');if(button.getAttribute('aria-expanded')==='false')button.click();})()");
        await capture('bandeja-cabecera-filtros-1440');
        await evaluate("document.querySelector('.inbox-conversation-actions .user-action-toggle').click();true");
        await waitFor("!!document.querySelector('.zynko-action-portal [data-followup-focus]')",'shared conversation actions');
        await capture('bandeja-acciones-1440');
        await navigate('?page=clients&view=catalog');
        await waitFor("!!document.querySelector('.client-catalog-grid [data-client-product]')",'owned product card');
        if(await evaluate("document.body.textContent.includes('Producto privado QA')"))throw Error('Cross-tenant catalog exposed');
        await evaluate("document.querySelector('.client-catalog-grid .user-action-toggle').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));true");
        await waitFor("document.activeElement.matches('.zynko-action-portal [data-client-product]')",'shared keyboard action');
        await capture('catalogo-acciones-1440');
        await evaluate("document.activeElement.click();true");
        await waitFor("document.querySelector('#clientProductModal.open input[name=name]')?.value==='Servicio QA'",'product dialog with existing data');
        await evaluate("(()=>{const f=document.querySelector('#clientProductModal form');f.elements.name.value='Servicio QA editado';f.elements.active.checked=false;f.requestSubmit();})()");
        await waitFor("document.querySelector('.client-catalog-grid')?.textContent.includes('Servicio QA editado')",'saved catalog edit');
        await navigate('?page=clients&view=catalog&status=inactive');
        await waitFor("document.querySelector('.client-catalog-grid')?.textContent.includes('Servicio QA editado')&&!document.querySelector('.client-catalog-grid').textContent.includes('Solución QA')",'inactive filter and catalog ownership');
        if(await evaluate("document.body.textContent.includes('QA secreto ajeno')"))throw Error('Cross-tenant fixture exposed');
        if(errors.length)throw Error(errors.join('\n'));
        if(premiumLayout!=='consumers')console.log('OK Edge 320/390/820/1440/1920 light and dark, 8 panel states and sidebar overflow and persistence');
        console.log('OK Edge shared actions, CRM, Coexistence diagnosis and unassigned navigation');
        throw Error('QA_PREMIUM_LAYOUT_COMPLETE');
    }
    if(inboxViewsVisual){
        await navigate('?page=inbox&conversation=2');
        await waitFor("!!document.querySelector('#messageForm .zynko-rte-editor')",'inbox composer');
        await evaluate("document.querySelector('#messageForm .zynko-rte-editor').focus()");
        await command('Input.insertText',{text:'Borrador QA clasificaciones'});
        await evaluate("document.querySelector('[data-open=inboxViewsModal]').click()");
        await waitFor("!!document.querySelector('[data-view-key=mine]')",'classification counts');
        await evaluate("document.querySelector('[data-view-key=mine]').click()");
        await waitFor("document.querySelector('a.conversation[data-conversation-id=\"1\"]') && !document.querySelector('a.conversation[data-conversation-id=\"2\"]')",'filtered conversation list');
        if(!await evaluate("document.querySelector('#messageInput').value==='Borrador QA clasificaciones' && document.querySelector('#messageForm [name=conversation_id]').value==='2'"))throw Error('Classification replaced the active draft');
        for(const width of [1440,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await waitFor('innerWidth==='+width,'viewport '+width);
            if(!await evaluate("!!document.querySelector('#inboxViewsModal.open')")){
                if(width===390)await evaluate("document.querySelector('.phone-chat-nav button')?.click()");
                await evaluate("document.querySelector('[data-open=inboxViewsModal]').click()");
            }
            await waitFor("!!document.querySelector('#inboxViewsModal.open [data-view-key=mine]')",'open panel');
            const fits=await evaluate("(()=>{const r=document.querySelector('#inboxViewsModal .modal-card').getBoundingClientRect();return r.left>=0 && r.right<=innerWidth+1 && r.bottom<=innerHeight+1})()");
            if(!fits)throw Error('Classification bounds '+width);
            if(width===820)await evaluate("applyZynkoTheme('dark');true");
            if(evidence){await mkdir(evidence,{recursive:true});await delay(200);await writeFile(join(evidence,'clasificaciones-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
        }
        await evaluate("document.querySelector('[data-inbox-view-new]').click()");
        await waitFor("document.activeElement.matches('[data-inbox-view-form] [name=name]')",'view name focus');
        if(evidence){await delay(200);await writeFile(join(evidence,'nueva-bandeja-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge retained active conversation and editor draft while changing classification');
        throw Error('QA_INLINE_COMPOSER_COMPLETE');
    }
    if(inlineComposer){
        await command('Network.setBlockedURLs',{urls:['https://*']});
        await navigate('?page=inbox&conversation=2');
        await waitFor("!!document.querySelector('#messageForm .zynko-rte-editor') && !!window.ZynkoComposeFiles",'inline composer');
        const addFiles = `(()=>{const target=document.querySelector('#messageForm .zynko-rte-editor');const transfer=new DataTransfer();
            for(const asset of ${JSON.stringify(inlineComposer)}){
                const bytes=Uint8Array.from(atob(asset.data),char=>char.charCodeAt(0));
                transfer.items.add(new File([bytes],asset.name,{type:asset.mime}));
            }
            target.dispatchEvent(new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:transfer}));})()`;
        const capture=async name=>{
            await delay(200);
            if(evidence){
                await mkdir(evidence,{recursive:true});
                await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
        };
        if(composerVisual==='before'){
            await evaluate(addFiles);
            await waitFor("document.querySelectorAll('.inbox-stage-card').length===5 && !!document.querySelector('#attachmentPreview img')",'legacy images and cards');
            for(const width of [360,390,412,820,1440]){
                await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<600});
                await waitFor("innerWidth==="+width,'legacy viewport '+width);
                await evaluate("document.querySelector('#messageForm').scrollIntoView({block:'nearest'});true");
                await capture('antes-'+width);
                await evaluate("document.querySelector('#chatExpandBtn').click();true");
                await waitFor("document.querySelector('.inbox-layout').classList.contains('chat-expanded')",'legacy expanded');
                await capture('antes-'+width+'-expandida');
                await evaluate("document.querySelector('#chatExpandBtn').click();true");
            }
            console.log('OK captured the reproduced legacy editor');
            throw Error('QA_INLINE_COMPOSER_COMPLETE');
        }
        if(composerVisual){
            const recovering=composerVisual==='recovery';
            if(recovering){
                const resources=await evaluate(`[...document.querySelectorAll('link[href],script[src]')].map(e=>e.href||e.src)
                    .filter(value=>/assets\\/(?:css\\/(?:app|zynko-ui|inbox-composer)\\.css|js\\/(?:app|zynko-ui|inbox-media|inbox-send-media)\\.js)\\?/.test(value))
                    .map(value=>new URL(value).searchParams.get('v'))`);
                if(resources.length!==7||new Set(resources).size!==1||!(/^[0-9a-f]{64}$/).test(resources[0]))throw Error('Mixed Inbox bundle');
                await waitFor("document.querySelectorAll('.inbox-stage-card').length===3",'recover legacy draft');
                if(await evaluate("!!document.querySelector('#attachmentPreview img')"))throw Error('Legacy draft still has thumbnails');
                await evaluate("document.querySelector('[data-remove-chat-file]').click();location.reload();true");
                await waitFor("!document.querySelector('#messageForm')?.dataset.recoveringAttachments && document.querySelectorAll('.inbox-stage-card').length===2",'immediate reload after individual removal');
                await evaluate("document.querySelector('[data-compose-remove-all]').click();location.assign('about:blank');true");
                await waitFor("location.href==='about:blank'",'left the conversation');
                await navigate('?page=inbox&conversation=2');
                await waitFor("window.ZynkoComposeFiles && !document.querySelector('#messageForm')?.dataset.recoveringAttachments && !!document.querySelector('#chatFile')",'reopened conversation');
                if(await evaluate("document.querySelector('#chatFile').files.length"))throw Error('Discarded attachments returned after leaving');
                await evaluate(addFiles);
                await waitFor("document.querySelectorAll('.inbox-stage-card').length===5",'new draft after discarding previous files');
                await evaluate("document.querySelector('#messageForm .zynko-rte-editor').focus()");
                await command('Input.insertText',{text:'Texto para descartar'});
                const saved=await command('Runtime.evaluate',{expression:"window.ZynkoComposeFiles.saveDraft(document.querySelector('#messageForm'))",awaitPromise:true,returnByValue:true});
                if(!saved.result.value)throw Error('New draft not saved');
                await evaluate("document.querySelector('[data-compose-discard]').click();location.reload();true");
                await waitFor("window.ZynkoComposeFiles && !document.querySelector('#messageForm')?.dataset.recoveringAttachments && !!document.querySelector('#chatFile')",'reopen discarded draft');
                if(await evaluate("document.querySelector('#chatFile').files.length||document.querySelector('#messageInput').value"))throw Error('Discarded draft returned');
            }
            await evaluate(addFiles);
            await waitFor("document.querySelectorAll('.inbox-stage-card').length===5",'five staged files');
            const bounds=`(()=>{
                const form=document.querySelector('#messageForm'),errors=[];
                const check=(child,parent)=>{
                    const a=child.getBoundingClientRect(),b=parent.getBoundingClientRect();
                    if(a.width&&a.height&&(a.left<b.left-1||a.right>b.right+1))
                        errors.push([child.id||child.className||child.tagName,a.left,a.right,b.left,b.right]);
                };
                for(const group of form.querySelectorAll('.inbox-compose-head,.inbox-compose-footer,.inbox-compose-metrics,.inbox-compose-context,.inbox-stage-card,.inbox-stage-heading,.zynko-rte-toolbar')) {
                    check(group,form);for(const control of group.children)check(control,group);
                }
                for(const control of form.querySelectorAll('.inbox-stage-actions button,.composer-tools button')) {
                    if(control.offsetWidth){
                        const parent=control.closest('.inbox-stage-actions,.inbox-compose-tools-extra,.composer-tools');
                        check(control,parent.offsetWidth?parent:parent.parentElement);
                    }
                }
                for(const label of form.querySelectorAll('.inbox-stage-name'))for(const node of label.childNodes){
                    const range=document.createRange();range.selectNodeContents(node);
                    const text=range.getBoundingClientRect(),area=label.getBoundingClientRect();
                    if(node.nodeType===3&&text.right>area.right+1)errors.push(['extension',label.textContent]);
                }
                if(form.querySelector('#attachmentPreview img,#attachmentPreview video,#attachmentPreview iframe'))
                    errors.push(['automatic media preview']);
                const more=form.querySelector('[data-compose-more]');
                if(innerWidth<=900&&(!more.offsetWidth||!more.querySelector('i').offsetWidth||
                    getComputedStyle(more.querySelector('i')).visibility!=='visible'))errors.push(['missing more-tools icon']);
                const line=form.querySelector('.composer-line');
                if(line.clientWidth-line.firstElementChild.getBoundingClientRect().width>3)errors.push(['editor leaves a horizontal gap']);
                if(form.getBoundingClientRect().right>innerWidth+1)errors.push(['viewport']);
                return errors;
            })()`;
            const verify=async label=>{
                const errors=await evaluate(bounds);
                if(errors.length)throw Error(label+': '+JSON.stringify(errors));
            };
            for(const width of [320,360,390,412,820,1440,1920]){
                await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width<=560});
                await waitFor("innerWidth==="+width,'viewport '+width);
                for(const theme of ['light','dark']){
                    await evaluate(`applyZynkoTheme(${JSON.stringify(theme)});true`);
                    await evaluate("document.querySelector('#messageForm').scrollIntoView({block:'nearest'});true");
                    await verify(width+' '+theme);
                    await capture((recovering?'despues-':'editor-')+width+'-'+theme);
                }
                if(width<=900){
                    await evaluate("document.querySelector('[data-compose-more]').click();true");
                    await waitFor("document.activeElement.matches('[data-compose-format]')",'more tools focus');
                    await verify(width+' tools menu');
                    if(width===390)await capture('editor-390-herramientas');
                    await evaluate("document.querySelector('[data-compose-format]').click();true");
                    await waitFor("document.querySelector('#messageForm').classList.contains('compose-format-open')",'format tools open');
                    await verify(width+' rich formatting');
                    await evaluate("document.querySelector('[data-compose-more]').click();document.querySelector('[data-compose-format]').click();true");
                }
                await evaluate("document.querySelector('#chatExpandBtn').click();true");
                await waitFor("document.querySelector('.inbox-layout').classList.contains('chat-expanded')",'expand '+width);
                await verify(width+' expanded');
                if(recovering)await capture('despues-'+width+'-expandida');
                await evaluate("document.querySelector('#chatExpandBtn').click();true");
                await waitFor("!document.querySelector('.inbox-layout').classList.contains('chat-expanded')",'restore '+width);
                if(await evaluate("document.querySelectorAll('.inbox-stage-card').length")!==5)throw Error('Expand changed the draft');
            }
            await command('Emulation.setDeviceMetricsOverride',{width:390,height:480,deviceScaleFactor:1,mobile:true});
            await waitFor("innerWidth===390 && innerHeight===480",'keyboard-sized viewport');
            await evaluate("document.querySelector('#messageForm .zynko-rte-editor').focus({preventScroll:true});true");
            await verify('keyboard-sized viewport');
            const visible=await evaluate("(()=>{const button=document.querySelector('.composer-send-btn').getBoundingClientRect();return button.top>=0&&button.bottom<=innerHeight+1})()");
            if(!visible)throw Error('Send is outside the keyboard-sized viewport');
            await capture('editor-390-teclado-simulado');
            await command('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true});
            await waitFor("innerHeight===900",'portrait layout viewport');
            await evaluate("Object.defineProperty(visualViewport,'height',{configurable:true,value:480});visualViewport.dispatchEvent(new Event('resize'));true");
            await waitFor("document.documentElement.style.getPropertyValue('--inbox-visible-height')==='480px'",'overlay keyboard fit');
            if(await evaluate("document.querySelector('.composer-send-btn').getBoundingClientRect().bottom>481"))
                throw Error('Send is below the simulated overlay keyboard');
            await evaluate("delete visualViewport.height;visualViewport.dispatchEvent(new Event('resize'));true");
            await command('Emulation.setDeviceMetricsOverride',{width:820,height:390,deviceScaleFactor:1,mobile:true,
                screenOrientation:{type:'landscapePrimary',angle:90}});
            await waitFor("innerWidth===820 && innerHeight===390",'landscape viewport');
            await verify('landscape viewport');
            await capture('editor-820-horizontal');
            await evaluate("document.querySelector('.inbox-stage-card button[aria-label*=\\\"Factura.pdf\\\"]:not([data-remove-chat-file])').click();true");
            await waitFor("!!document.querySelector('#messageMediaModal.open')",'requested PDF reader');
            await evaluate("document.querySelector('#messageMediaModal .modal-close').click();true");
            if(recovering){
                const saves=await command('Runtime.evaluate',{expression:"window.ZynkoComposeFiles.saveDraft(document.querySelector('#messageForm'))",awaitPromise:true,returnByValue:true});
                if(!saves.result.value)throw Error('No saved draft to test tab closure');
                const debug='http://127.0.0.1:'+port;
                const next=await fetch(debug+'/json/new?about:blank',{method:'PUT'}).then(r=>r.json());
                const replacement=new WebSocket(next.webSocketDebuggerUrl);
                await new Promise((resolve,reject)=>{replacement.addEventListener('open',resolve,{once:true});replacement.addEventListener('error',reject,{once:true});});
                let number=0;
                const onNewTab=(method,params)=>new Promise((resolve,reject)=>{
                    const id=++number;
                    const receive=event=>{
                        const message=JSON.parse(event.data);
                        if(message.id!==id)return;
                        replacement.removeEventListener('message',receive);
                        if(message.error)reject(Error(message.error.message));else resolve(message.result);
                    };
                    replacement.addEventListener('message',receive);
                    replacement.send(JSON.stringify({id,method,params}));
                });
                await evaluate("document.querySelector('[data-compose-discard]').click();true");
                const closed=await fetch(debug+'/json/close/'+targets.find(target=>target.type==='page').id);
                if(!closed.ok)throw Error('Could not close the original tab');
                await onNewTab('Page.navigate',{url:origin+'?page=inbox&conversation=2'});
                try{
                    await until(async()=>{
                        const result=await onNewTab('Runtime.evaluate',{expression:`(() => {
                            const form=document.querySelector('#messageForm');
                            if(!form||!window.ZynkoComposeFiles||form.dataset.recoveringAttachments)return false;
                            if(form.querySelector('#chatFile').files.length||form.querySelector('#messageInput').value)
                                throw Error('Discarded draft returned in a new tab');
                            return true;
                        })()`,returnByValue:true});
                        if(result.exceptionDetails)throw Error('Discarded draft returned in a new tab');
                        return result.result.value;
                    },'verified discard after closing the original tab');
                }finally{
                    await Promise.race([onNewTab('Browser.close').catch(()=>{}),
                        new Promise(resolve=>replacement.addEventListener('close',resolve,{once:true})),delay(2000)]);
                    replacement.close();
                }
                console.log('OK legacy recovery, individual and total discard, immediate reload and actual tab closure');
            }
            console.log('OK Edge bounds, 7 widths, 2 themes, 5 files, keyboard simulation, landscape, expansion and optional preview');
            throw Error('QA_INLINE_COMPOSER_COMPLETE');
        }
        if(composerClose){
            await waitFor("document.querySelector('#chatFile')?.files.length===1",'recovered PDF');
            await evaluate("document.querySelector('#messageForm .zynko-rte-editor').focus()");
            await command('Input.insertText',{text:'QA texto recuperado'});
            await evaluate("document.querySelector('[data-inbox-record]').click()");
            await waitFor("/00:0[2-9]/.test(document.querySelector('[data-compose-recording] output')?.textContent)",'recorded two seconds');
            await command('Network.emulateNetworkConditions',{offline:false,latency:500,downloadThroughput:50000,uploadThroughput:100});
            await evaluate("document.querySelector('[data-compose-recording] .fa-stop').closest('button').click()");
            await waitFor("document.querySelector('#chatFile')?.files.length===2",'audio and PDF prepared');
            await waitFor("!!document.querySelector('[data-compose-upload]:not([hidden]) button:not([hidden])')",'cancelable draft upload');
            await evaluate("document.querySelector('[data-compose-upload] button').click()");
            await command('Network.emulateNetworkConditions',{offline:false,latency:0,downloadThroughput:-1,uploadThroughput:-1});
            const saved=await command('Runtime.evaluate',{
                expression:"window.ZynkoComposeFiles.saveDraft(document.querySelector('#messageForm'))",
                awaitPromise:true,returnByValue:true
            });
            if(saved.exceptionDetails||!saved.result.value)throw Error('Draft retry failed: '+(saved.exceptionDetails?.exception?.description||saved.exceptionDetails?.text||'no revision'));
            await navigate('?page=inbox&conversation=2');
            await waitFor("document.querySelector('#chatFile')?.files.length===2 && document.querySelector('#messageInput')?.value.includes('QA texto recuperado')",'recovered text, PDF and audio after reload');
            await evaluate("document.querySelector('.inbox-stage-card.is-voice .av-bar button').click()");
            await waitFor("document.querySelector('.inbox-stage-card.is-voice audio').currentTime>0.1",'recovered audio playback');
            for(const width of [1440,820,390]){
                await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
                await waitFor("innerWidth==="+width,'draft viewport '+width);
                await evaluate("document.querySelector('#messageForm').scrollIntoView({block:'center'});true");
                const fits=await evaluate("(()=>{const r=document.querySelector('#messageForm').getBoundingClientRect();return r.width>0&&r.left>=0&&r.right<=innerWidth+1})()");
                if(!fits)throw Error('Draft exceeds viewport '+width);
                await capture('borrador-recuperado-'+width);
            }
            await evaluate("document.querySelector('.inbox-stage-card.is-voice').scrollIntoView({block:'nearest'});true");
            await capture('audio-recuperado-390');
            await evaluate("document.querySelector('[data-compose-remove-all]').click()");
            await delay(1500);
            await navigate('?page=inbox&conversation=2');
            await waitFor("!!document.querySelector('#chatFile') && document.readyState==='complete'",'reopened composer');
            await delay(1200);
            if(await evaluate("document.querySelector('#chatFile').files.length!==0"))throw Error('Discarded files were recovered');
            if(errors.length)throw Error(errors.join('\n'));
            console.log('OK Edge restored PDF and voice bytes after authenticated reload');
            throw Error('QA_INLINE_COMPOSER_COMPLETE');
        }
        await evaluate(addFiles);
        await waitFor("document.querySelectorAll('.inbox-stage-card').length===3 && !document.querySelector('#inboxShareModal.open')",'files staged without modal');
        await evaluate("document.querySelector('[data-compose-format]').click();document.querySelector('#messageForm .zynko-rte-editor').focus()");
        await command('Input.insertText',{text:'QA texto con adjuntos'});
        await waitFor("document.querySelector('#messageInput').value.includes('QA texto')",'text with attached batch');
        await evaluate("document.querySelector('[data-compose-format]').click();document.querySelector('.inbox-compose-channel summary').click();document.querySelector('[data-compose-conversation]').click()");
        await waitFor("document.querySelector('#messageForm [name=conversation_id]')?.value==='20'",'change authorized account');
        await evaluate("document.querySelector('.inbox-compose-channel summary').click();document.querySelector('[data-compose-conversation]').click()");
        await waitFor("document.querySelector('#messageForm [name=conversation_id]')?.value==='2' && document.querySelector('#messageInput').value.includes('QA texto') && document.querySelectorAll('.inbox-stage-card').length===3",'restored draft text and files');
        await evaluate("document.querySelector('.inbox-stage-card [aria-label*=\"Factura.pdf\"]:not([data-remove-chat-file])').click()");
        await waitFor("document.querySelector('#messageMediaModal.open #messageMediaModalPdf[src^=\"blob:\"]') || document.querySelector('#messageMediaModal.open #messageMediaModalFiles:not([hidden])')",'optional PDF native view or informative fallback');
        if(await evaluate("document.querySelector('#messageMediaModalPdf').hasAttribute('sandbox')"))throw Error('PDF remains sandboxed');
        await evaluate("document.querySelector('#messageMediaModal .modal-close').click()");
        for(const width of [1440,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await waitFor("innerWidth==="+width,'viewport '+width);
            for(const theme of ['light','dark']){
                await evaluate(`applyZynkoTheme(${JSON.stringify(theme)});true`);
                const fits=await evaluate("(()=>{const c=document.querySelector('#messageForm');const r=c.getBoundingClientRect();return r.width>0 && r.left>=0 && r.right<=innerWidth+1 && document.documentElement.scrollWidth<=innerWidth+1})()");
                if(!fits)throw Error('Composer exceeds '+width+' '+theme);
                await capture('editor-'+width+'-'+theme);
            }
        }
        await evaluate("document.querySelector('#chatExpandBtn').click();true");
        await waitFor("document.querySelectorAll('.inbox-stage-card').length===3",'expanded draft');
        await evaluate("document.querySelector('#chatExpandBtn').click();document.querySelector('[data-remove-chat-file]').click();true");
        await waitFor("document.querySelectorAll('.inbox-stage-card').length===2",'remove one file');
        await evaluate("document.querySelector('#messageForm').requestSubmit()");
        await waitFor("!document.querySelector('#messageForm').dataset.sending && !document.querySelector('#chatFile').files.length && [...document.querySelectorAll('.message-text')].some(m=>m.textContent.includes('QA texto con adjuntos'))",'text and files sent together');
        await evaluate("document.querySelector('[data-inbox-record]').click()");
        await waitFor("!!document.querySelector('[data-compose-recording] canvas')",'inline recording');
        await capture('grabacion-390');
        await waitFor("/00:0[2-9]/.test(document.querySelector('[data-compose-recording] output')?.textContent)",'two seconds of captured audio');
        await evaluate("document.querySelector('[data-compose-recording] .fa-stop').closest('button').click()");
        await waitFor("!!document.querySelector('.inbox-stage-card.is-voice audio') && !document.querySelector('#inboxShareModal.open')",'voice prepared with no modal');
        await evaluate("document.querySelector('.inbox-stage-card.is-voice .av-bar button').click()");
        await waitFor("document.querySelector('.inbox-stage-card.is-voice audio').currentTime>0.1",'voice playback');
        await capture('nota-de-voz-390');
        await evaluate("document.querySelector('[data-compose-remove-all]').click()");
        await waitFor("!document.querySelector('#chatFile').files.length",'discard recorded audio');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge inline draft, optional PDF view, channel switching, both themes 1440/820/390, text with files, recording and playback');
        throw Error('QA_INLINE_COMPOSER_COMPLETE');
    }
    if(clientsCommercial){
        await command('Network.setBlockedURLs',{urls:['https://*']});
        const pages = {
            directorio: ['?page=clients', '.client-list-row'],
            cliente360: ['?page=clients&contact='+clientsCommercial, '#client-activities'],
            agenda: ['?page=clients&view=agenda&bucket=done', '.client-list-row'],
        };
        if(evidence)await mkdir(evidence,{recursive:true});
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'light'}]});
        for(const width of [1440,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            for(const [name,[url,selector]] of Object.entries(pages)){
                await navigate(url);
                await waitFor(`document.readyState==='complete' && !!document.querySelector(${JSON.stringify(selector)})`,name);
                const overflow=await evaluate("document.documentElement.scrollWidth>window.innerWidth+1");
                if(overflow)throw Error(name+' overflow at '+width);
                if(name==='directorio'){
                    await evaluate("document.querySelector('.client-list-row .user-action-toggle').click();true");
                    await waitFor("document.querySelector('.client-list-row .user-action-toggle').getAttribute('aria-expanded')==='true'",'directory actions');
                    await evaluate("document.querySelector('.client-list-row .user-action-toggle').click();true");
                }
                if(evidence)await writeFile(join(evidence,name+'-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
        }
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:'dark'}]});
        await navigate(pages.cliente360[0]);
        await waitFor("document.readyState==='complete' && document.documentElement.classList.contains('theme-dark') && !!document.querySelector('#client-activities')",'mobile dark Client 360');
        if(await evaluate("document.documentElement.scrollWidth>window.innerWidth+1"))throw Error('Client 360 overflows in dark mobile theme');
        if(evidence)await writeFile(join(evidence,'cliente360-390-oscuro.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK authenticated Edge directory, Client 360 and agenda at 1440, 820 and 390 px');
        throw Error('QA_CLIENTS_COMMERCIAL_COMPLETE');
    }
    if(nivoUniversal){
        console.log('Edge authenticated for private NIVO');
        const view='?page=integrations&connections=1#nivo-private';
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:960,deviceScaleFactor:1,mobile:false});
        await navigate(view);
        const form="[...document.querySelectorAll('#nivo-private form')].find(f=>f.installation_ref.value==='qa-browser')";
        await waitFor(`!!(${form})`,'private NIVO authorization form');
        console.log('Edge opened private NIVO administration');
        await evaluate(`(()=>{const f=${form}; f.closest('details').open=true;
            f.querySelector('[value="nivo:facturas"]').checked=true;
            f.querySelector('[value="nivo:facturas:invoice.balance"]').checked=true;
            f.querySelector('[name=enabled]').checked=true;
            f.querySelector('[value=nivo_policy]').click();})()`);
        await waitFor(`(${form})?.revision.value==='1'`,'authorization saved via Premium form');
        console.log('Edge saved private NIVO policy');
        await navigate(view);
        await waitFor(`(${form})?.querySelector('[value="nivo:facturas:invoice.balance"]').checked`,'authorization persisted');
        await evaluate(`(${form}).closest('details').open=true`);
        if(evidence){
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,'nivo-universal-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true});
        const fits=await evaluate(`(()=>{const panel=document.querySelector('#nivo-private');return panel.scrollWidth<=panel.clientWidth+2;})()`);
        if(!fits||errors.length)throw Error(errors.join('\n')||'Private NIVO overflows in mobile');
        console.log('OK Edge authenticated NIVO Universal, Premium form and mobile width');
        throw Error('QA_NIVO_UNIVERSAL_COMPLETE');
    }
    if(emailApiVisual){
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:900,deviceScaleFactor:1,mobile:true});
        for(const [page,anchor,target] of [['chatbot','#behavior','#behavior'],['webchat','','.webchat-toggle-grid'],['integrations','#api-email','#api-email']]){
            await navigate('?page='+page+anchor);
            await waitFor("location.search==='?page="+page+"'&&document.readyState==='complete'",page);
            await waitFor("!!document.querySelector("+JSON.stringify(target)+")",'required section');
            const size=await evaluate(`(() => {
                const section=document.querySelector(${JSON.stringify(target)});
                const elements=[...section.querySelectorAll('input,select,button,label,.switch-label-text,.premium-card-head span')];
                return {viewport:innerWidth,document:document.documentElement.scrollWidth,
                    overflow:elements.filter(e=>e.getClientRects().length&&e.getBoundingClientRect().right>innerWidth+2)
                    .map(e=>[e.tagName,e.className,e.getAttribute('name'),e.closest('[id]')?.id,e.parentElement.className]).slice(0,10)};
            })()`);
            console.log('Email API visual',page,JSON.stringify(size));
            if(size.viewport!==390||size.document>392||size.overflow.length)throw Error('Horizontal control overflow: '+page);
            await evaluate("document.querySelector("+JSON.stringify(target)+").scrollIntoView({block:'start',behavior:'instant'})");
            await delay(450);
            if(evidence){
                await mkdir(evidence,{recursive:true});
                await writeFile(join(evidence,page+'-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
        }
        if(errors.length)throw Error(errors.join('\n'));
        throw Error('QA_EMAIL_API_VISUAL_COMPLETE');
    }
    if(mailCenter){
        const screenshots=[['chatbot','nivo'],['webchat','webchat'],['integrations','integraciones'],['email','correo']];
        for(const width of [1440,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            for(const [page,name] of screenshots){
                await navigate('?page='+page);
                await waitFor("location.search==='?page="+page+"'&&document.readyState==='complete'",page);
                if(page==='email'){
                    await waitFor("!!document.getElementById('mail-diagnostics') && !!document.getElementById('mail-applications')",'mail center');
                    const result=await command('Runtime.evaluate',{expression:`(async()=>{
                        const body=new FormData(document.querySelector('#mailIdentityModal form'));
                        body.set('transport',document.querySelector('#mailIdentityModal select option[value]:not([value=""])').value);
                        body.set('mailbox','browser-qa@example.invalid');
                        const result=await fetch('?page=email',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body});
                        return (await result.json()).ok;
                    })()`,awaitPromise:true,returnByValue:true});
                    if(result.result.value!==true)throw Error('Authenticated sender save failed');
                    await navigate('?page=email#mail-identities');
                    await command('Page.reload');
                    await waitFor("document.getElementById('mail-identities')?.innerText.includes('browser-qa@example.invalid')",'saved sender');
                    await evaluate("window.scrollTo({top:0,behavior:'instant'})");
                    if(evidence&&width===1440){
                        for(const section of ['mail-transports','mail-identities','mail-applications','mail-templates','mail-history','mail-diagnostics']){
                            await evaluate("document.getElementById("+JSON.stringify(section)+").scrollIntoView({block:'start',behavior:'instant'})");
                            await delay(350);
                            await writeFile(join(evidence,section+'-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
                        }
                        await evaluate("window.scrollTo({top:0,behavior:'instant'})");
                    }
                }
                const bounds=await evaluate(`(() => ({
                    width:innerWidth,scroll:document.documentElement.scrollWidth,
                    outside:Array.from(document.querySelectorAll('main *')).filter(e=>e.getClientRects().length&&e.getBoundingClientRect().right>innerWidth+2).slice(0,7).map(e=>[e.tagName,e.getAttribute('type'),e.getAttribute('name'),e.parentElement.className,getComputedStyle(e).position,Math.round(e.getBoundingClientRect().right)])
                }))()`);
                console.log(page,width,JSON.stringify(bounds));
                if(bounds.width!==width || bounds.scroll>width+2)throw Error('Horizontal overflow: '+page+' '+width);
                await delay(450);
                if(evidence){
                    await mkdir(evidence,{recursive:true});
                    await writeFile(join(evidence,name+'-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
                }
            }
        }
        await evaluate("applyZynkoTheme('dark');document.querySelector('#mail-identities button[data-open]').click()");
        await waitFor("document.documentElement.classList.contains('theme-dark')&&!!document.querySelector('#mailIdentityModal.open')",'dark sender modal');
        await delay(450);
        if(evidence)await writeFile(join(evidence,'remitente-390-oscuro.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        const saveStatus=async token=>await command('Runtime.evaluate',{expression:`(async()=>{
            const body=new FormData();body.set('action','mail_center_identity');body.set('csrf',${JSON.stringify(token)});
            const result=await fetch('?page=email',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body});
            return (await result.json()).ok===false;
        })()`,awaitPromise:true,returnByValue:true});
        if(!(await saveStatus('invalid')).result.value)throw Error('Invalid CSRF accepted');
        await command('Network.clearBrowserCookies');
        await navigate('?page=login');
        await waitFor("location.search==='?page=login' && !!document.querySelector('input[name=password]')",'agent login');
        await evaluate(`(()=>{const form=document.querySelector('input[name=password]').form;form.elements.email.value='agent@example.invalid';form.elements.password.value=${JSON.stringify(password)};form.requestSubmit()})()`);
        await waitFor("location.search.includes('dashboard') && document.readyState==='complete'",'agent authenticated');
        if(!(await saveStatus('invalid')).result.value)throw Error('Agent mail mutation accepted');
        if(errors.length)throw Error(errors.join('\n'));
        throw Error('QA_MAIL_CENTER_COMPLETE');
    }
    if(navigationOnly==='mobile-pending'){
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true});
        for(const [route,key] of [['settings#identity','settings'],['incidents','platform'],['documentation','help']]){
            await navigate('?page='+route);
            await waitFor(`document.readyState==='complete' && document.querySelector('#sidebar nav .active')?.dataset.menu===${JSON.stringify(key)}`,key);
            if(evidence){await mkdir(evidence,{recursive:true});await writeFile(join(evidence,key+'-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));}
        }
        await navigate('?page=inbox&conversation=2');
        await waitFor("!!window.ZynkoComposeFiles && !!document.querySelector('#messageForm .zynko-rte-editor')",'composer');
        await evaluate(`(()=>{const editor=document.querySelector('#messageForm .zynko-rte-editor'), files=new DataTransfer();
            files.items.add(new File(['%PDF-1.4 QA solo vista previa'],'Factura.pdf',{type:'application/pdf'}));
            editor.dispatchEvent(new DragEvent('drop',{bubbles:true,cancelable:true,dataTransfer:files}));})()`);
        await waitFor("document.querySelector('.inbox-stage-card')?.textContent.includes('Factura.pdf')",'prepared PDF');
        await command('Emulation.setDeviceMetricsOverride',{width:390,height:480,deviceScaleFactor:1,mobile:true});
        const bounds=`(()=>{const form=document.querySelector('#messageForm');const r=form.querySelector('.composer-send-btn').getBoundingClientRect();
            const channel=form.querySelector('.inbox-compose-channel > summary').getBoundingClientRect();
            const head=document.getElementById('inboxConversationHeader').getBoundingClientRect();
            return {width:innerWidth,height:innerHeight,channelTop:channel.top,headerBottom:head.bottom,sendWidth:r.width,sendRight:r.right,sendBottom:r.bottom};})()`;
        try{
            await waitFor(`(b=>b.height===480 && b.channelTop>=b.headerBottom-1 && b.sendWidth>0 && b.sendRight<=b.width && b.sendBottom<=b.height+1)(${bounds})`,
                'channel and send visible above virtual keyboard');
        }catch(error){throw Error(error.message+' '+JSON.stringify(await evaluate(bounds)));}
        if(evidence)await writeFile(join(evidence,'adjunto-teclado-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        console.log('OK pending mobile navigation and composer with prepared PDF and simulated keyboard');
        throw Error('QA_NAVIGATION_COMPLETE');
    }
    if(navigationOnly){
        const groups=['dashboard','inbox','clients','channels','chatbot','webchat','automations','integrations',
                      'reports','billing','settings','platform','help'];
        const routes=[
            ['inicio','dashboard','dashboard'],['bandeja','inbox&conversation=1','inbox'],
            ['clientes','clients','clients'],['comunicaciones','channels','channels'],
            ['nivo','chatbot','chatbot'],['webchat','webchat','webchat'],
            ['automatizacion','chatbot#conversation-flows','automations'],
            ['integraciones','integrations#api-credentials','integrations'],
            ['reportes','surveys','reports'],['facturacion','billing','billing'],
            ['organizacion','settings#identity','settings'],['plataforma','incidents','platform'],
            ['ayuda','documentation','help'],
        ];
        const ready=()=>waitFor("document.readyState==='complete' && !!window.ZYNKO_MENUS",'navigation ready');
        const capture=async name=>{
            if(!evidence)return;
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        };
        const sidebarKeys=()=>evaluate("Array.from(document.querySelectorAll('#sidebar nav [data-menu]'),e=>e.dataset.menu)");
        const active=key=>waitFor("document.querySelector('#sidebar nav .active')?.dataset.menu==="+JSON.stringify(key),'active '+key);
        if(JSON.stringify(await sidebarKeys())!==JSON.stringify(groups))throw Error('Unexpected owner navigation order');
        for(const width of [1440,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await navigate('?page=dashboard');
            await ready();
            if(width===390){
                await evaluate("document.getElementById('menu').click()");
                await waitFor("Math.abs(document.getElementById('sidebar').getBoundingClientRect().left)<1",'mobile navigation settled');
            }
            await capture("navegacion-"+width);
            if(width===390){
                await evaluate("document.querySelector('[data-menu=channels]').dispatchEvent(new PointerEvent('click',{bubbles:true,cancelable:true,pointerType:'touch'}))");
                await waitFor("!!document.querySelector('#flyout.open a')",'touch navigation');
                await capture('submenu-comunicaciones-390');
                await evaluate("document.getElementById('menu').click()");
            }
            for(const [name,route,key] of routes){
                await navigate('?page='+route);
                await ready();
                await active(key);
                await capture(name+'-'+width);
                const overflow=await evaluate("document.documentElement.scrollWidth>innerWidth+2 ? Array.from(document.querySelectorAll('body *')).filter(e=>e.getBoundingClientRect().right>innerWidth+2 && e.getBoundingClientRect().width>0).slice(0,8).map(e=>e.id||e.className).join(' | ') : ''");
                if(overflow)console.log('Layout overflow to inspect',route,width,overflow);
            }
        }
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=dashboard');await ready();
        await evaluate("document.querySelector('[data-menu=channels]').focus();document.querySelector('[data-menu=channels]').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}))");
        await waitFor("!!document.querySelector('#flyout.open a') && document.activeElement.closest('#flyout')!==null",'flyout keyboard');
        await evaluate("document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))");
        await waitFor("document.activeElement.dataset.menu==='channels'",'focus restored');
        await evaluate("document.getElementById('sideCollapse').click()");
        await waitFor("document.body.classList.contains('sidebar-collapsed')",'collapsed sidebar');
        await evaluate("document.getElementById('sideCollapse').click()");
        await evaluate("document.querySelector('[data-menu=channels]').focus();document.querySelector('[data-menu=channels]').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));document.querySelector('#flyout a[href=\"?page=channels#connection\"]').click()");
        await waitFor("location.hash==='#connection' && !!document.getElementById('connection')",'direct connection anchor');
        await active('channels');
        await evaluate("history.back()");await waitFor("location.search==='?page=dashboard'",'browser back');await active('dashboard');
        await evaluate("history.forward()");await waitFor("location.hash==='#connection'",'browser forward');await active('channels');
        await navigate('?page=inbox&conversation=1#client-activities');
        await waitFor("!!document.querySelector('#client360DetailsModal.open #noteForm')",'existing Client 360 activity');
        await capture('cliente-360-actividades-1440');
        await navigate('?page=integrations&connections=1#integration-connections');await ready();
        await waitFor("document.readyState==='complete' && !!document.querySelector('.ic-tabs a.active[href*=connections]')",'existing connections tab');
        await evaluate("document.getElementById('userMenuBtn').dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true,cancelable:true}))");
        await waitFor("document.querySelector('#userMenuBtn').getAttribute('aria-expanded')==='true'",'account menu');
        await capture('mi-cuenta-1440');
        await evaluate("document.querySelector('#userDropdown a[href=\"?page=security#account-profile\"]').click()");
        await waitFor("location.hash==='#account-profile' && !!document.getElementById('account-profile')",'existing account screen');
        await navigate('?page=chatbot&flow_view=presets#conversation-flows');
        await waitFor("!!document.querySelector('.nivo-flow-presets')",'existing flow templates');
        await navigate('?page=chatbot&flow_view=simulation#conversation-flows');
        await waitFor("!!document.querySelector('.nivo-sim-layout')",'existing simulator');
        await capture('simulador-1440');
        await navigate('?action=lang&lang=en&page=dashboard');await ready();
        await waitFor("document.documentElement.lang==='en' && document.querySelector('[data-menu=dashboard]').innerText.includes('Home') && document.querySelector('[data-menu=platform]').innerText.includes('Platform administration')",'English navigation');
        await evaluate("applyZynkoTheme('dark'); document.getElementById('globalSearch').click()");
        await waitFor("!!document.querySelector('#searchModal.open .command-item[data-url=\"?page=integrations#api-credentials\"]')",'permission-filtered command palette');
        await capture('buscador-global-1440-oscuro-en');
        const relogin=async email=>{
            await command('Network.clearBrowserCookies');
            await navigate('?page=login');
            await waitFor("!!document.querySelector('input[name=password]')",'login');
            await evaluate(`(()=>{const form=document.querySelector('input[name=password]').form;form.elements.email.value=${JSON.stringify(email)};form.elements.password.value=${JSON.stringify(password)};form.requestSubmit()})()`);
            await waitFor("location.search.includes('dashboard') && document.readyState==='complete'",'authenticated account');
        };
        await relogin('agent@example.invalid');
        const agent=await sidebarKeys();
        if(agent.includes('integrations')||agent.includes('platform'))throw Error('Agent navigation exposed administrative items');
        await navigate('?page=integrations');
        await waitFor("document.body.innerText.trim()==='No autorizado.'",'direct agent denial');
        if((await command("Runtime.evaluate",{expression:"fetch('?page=integrations').then(r=>r.status)",awaitPromise:true,returnByValue:true})).result.value!==403)throw Error('Agent direct route must return 403');
        await relogin('api@example.invalid');
        const api=await sidebarKeys();
        if(!api.includes('integrations')||api.includes('inbox')||api.includes('chatbot')||api.includes('webchat'))throw Error('API-only navigation exposed forbidden areas: '+api.join());
        await navigate('?page=inbox');
        await waitFor("location.search==='?page=inbox' && document.readyState==='complete' && !document.querySelector('.inbox-layout')",'direct plan denial');
        if((await command("Runtime.evaluate",{expression:"fetch('?page=inbox').then(r=>r.status)",awaitPromise:true,returnByValue:true})).result.value!==403)throw Error('API-only direct route must return 403');
        if(errors.length)throw Error(errors.filter(message=>!message.includes('net::ERR')).join('\n')||errors.join('\n'));
        console.log('OK navigation, direct anchors, history, keyboard, collapse, responsive, English, dark, agent and API-only');
        throw Error('QA_NAVIGATION_COMPLETE');
    }
    if(outgoingEvents){
        await navigate('?page=integrations');
        await waitFor("document.readyState==='complete' && !!document.querySelector('#integrationForm')",'integration page');
        for(const width of [1440,820,390])for(const dark of [false,true]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
            await evaluate("applyZynkoTheme('"+(dark?'dark':'light')+"');document.querySelector('[data-open=integrationModal]').click()");
            await waitFor("document.querySelector('#integrationModal .modal-card').getBoundingClientRect().width>0 && document.querySelector('#integrationModal .modal-card').getBoundingClientRect().height>0",'webhook modal');
            await waitFor("document.activeElement===document.querySelector('#integrationModal input[name=name]')",'webhook name focus');
            const fits=await evaluate(`(()=>{
                const shell=document.querySelector('#integrationModal');
                const r=shell.querySelector('.modal-card').getBoundingClientRect();
                return r.left>=0 && r.right<=innerWidth+1 && r.bottom<=innerHeight+1
                    && !!shell.querySelector('#webhookApiKey option[value="54"]')
                    && document.activeElement===shell.querySelector('input[name="name"]');
            })()`);
            if(!fits)throw Error('Webhook modal geometry or key at '+width);
            await evaluate("document.querySelector('#integrationModal .modal-close').click()");
            await waitFor("document.querySelector('#integrationModal .modal-card').getBoundingClientRect().width===0",'webhook modal closed');
            await delay(120);
            console.log('OK Edge webhook modal',width,dark?'dark':'light');
        }
        if(errors.length)throw Error(errors.join('\n'));
        throw Error('QA_EVENTS_COMPLETE');
    }
    if(threadsCatalog){
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=channels');
        await waitFor("document.readyState==='complete' && !!document.getElementById('openChannelAdmin')",'channel catalog admin');
        await evaluate("document.getElementById('openChannelAdmin').click()");
        await waitFor(`(() => {
            const row=document.querySelector('#channelAdminModal.open .channelCatalogForm:has([name=code][value=threads])');
            return row?.querySelector('[name=linkable]:checked:not(:disabled)') && row.innerText.includes('autorización de Meta');
        })()`,'enabled Threads catalog');
        await evaluate("document.querySelector('#channelAdminModal .channelCatalogForm:has([name=code][value=threads])').scrollIntoView({block:'center'})");
        if(evidence){
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,'threads-catalogo-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        if(errors.length)throw Error(errors.join('\n'));
        throw Error('QA_THREADS_CATALOG_COMPLETE');
    }
    if(threads){
        if(evidence)await mkdir(evidence,{recursive:true});
        const capture=async name=>{
            if(evidence)await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        };
        const viewport=async(width,dark)=>{
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await evaluate("applyZynkoTheme('"+(dark?'dark':'light')+"')");
        };
        for(const width of [1440,820,390])for(const dark of [false,true]){
            const suffix=width+(dark?'-dark':'');
            await navigate('?page=channels&threads_channel='+threads.id+'#threads-activity');
            await waitFor("document.readyState==='complete' && Boolean(document.querySelector('#threads-activity [data-threads-publish]'))",'Threads workspace');
            await viewport(width,dark);
            await evaluate("document.querySelector('#threads-activity').scrollIntoView()");
            await capture('threads-activity-'+suffix);
            const geometry=await evaluate("(()=>{const p=document.querySelector('#threads-activity'),r=p.getBoundingClientRect();return {viewport:innerWidth,left:r.left,right:r.right,width:r.width,scroll:p.scrollWidth,doc:document.documentElement.scrollWidth,wide:[...document.querySelectorAll('main *')].filter(el=>el.getClientRects().length && el.getBoundingClientRect().right>innerWidth+1).slice(0,5).map(el=>el.className||el.id||el.tagName)}})()");
            if(geometry.left < -1||geometry.right>geometry.viewport+1||geometry.scroll>geometry.width+2)throw Error('Threads workspace overflow at '+suffix+' '+JSON.stringify(geometry));
            await evaluate("document.querySelector('.channel-config[data-channel=threads]').click();true");
            await waitFor("document.querySelector('#channelModal.open') && !document.querySelector('#threadsOAuthStart').hidden",'Premium Threads configuration');
            if(!await evaluate("(()=>{const r=document.querySelector('#channelModal .modal-card').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1})()"))throw Error('Threads modal overflow at '+suffix);
            await capture('threads-config-'+suffix);
            await evaluate("document.querySelector('#channelModal .modal-close').click();true");
            await navigate('?page=inbox&conversation='+threads.conversation);
            await waitFor("document.readyState==='complete' && Boolean(document.querySelector('#messageForm[data-threads-public] .zynko-rte-editor'))",'Threads public Inbox');
            await viewport(width,dark);
            if(!await evaluate("(()=>{const f=document.querySelector('#messageForm'),b=f.querySelector('.composer-send-btn');return !f.querySelector('#attachBtn')&&!b.disabled&&b.scrollWidth<=b.clientWidth+2})()"))throw Error('Incorrect public composer layout at '+suffix);
            await capture('threads-inbox-'+suffix);
        }
        await evaluate("(()=>{const f=document.querySelector('#messageForm');const input=f.elements.body;input.value='QA confirmación pública';input.zynkoRender();f.requestSubmit();return true})()");
        await waitFor("Boolean(document.querySelector('.zynko-dialog[aria-modal]'))",'public reply confirmation');
        await capture('threads-confirmacion-390-dark');
        await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await waitFor("!document.querySelector('.zynko-dialog[aria-modal]') && document.querySelector('#messageInput').value==='QA confirmación pública'",'cancel retains public draft');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK authenticated Edge Threads Channels and Inbox at 1440/820/390 in both themes, public confirmation and cancel');
        throw Error('QA_MEDIA_COMPLETE');
    }
    if(channelPremium){
        if(evidence)await mkdir(evidence,{recursive:true});
        await navigate('?page=channels');
        await waitFor("document.readyState==='complete' && document.querySelector('.channel-config[data-channel=instagram]')",'Instagram settings');
        for(const width of [1920,1440,1024,820,390])for(const dark of [false,true]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await evaluate("applyZynkoTheme('"+(dark?'dark':'light')+"');document.querySelector('.channel-config[data-channel=instagram]').click()");
            await waitFor("document.querySelector('#channelModal.open') && document.querySelector('#channelAttentionMode + .select2-container .select2-selection')",'visible Select2');
            if(!await evaluate("(()=>{const q=s=>document.querySelector(s),h=s=>q(s).getBoundingClientRect().height;const box=q('#channelModal .modal-card').getBoundingClientRect();return h('#channelConfigName')===40&&h('#channelAttentionMode + .select2-container .select2-selection')===40&&h('#channelAccessToken')===40&&box.left>=0&&box.right<=innerWidth+1&&!q('#channelExternalPhone').getClientRects().length})()"))throw Error('Unequal channel control dimensions or Instagram overflow at '+width);
            if(evidence)await writeFile(join(evidence,'instagram-'+width+(dark?'-dark':'')+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            await evaluate("document.querySelector('#channelModal .modal-close').click()");
        }
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await evaluate("document.querySelector('.channel-config[data-channel=instagram]').click();true");
        for(const [token,state] of [['qa-invalid-token','Autorización'],['qa-forbidden-token','permisos'],['qa-outage-token','HTTP'],['qa-valid-token','intercambio real']]){
            await evaluate("document.querySelector('#channelAccessToken').value="+JSON.stringify(token)+";document.querySelector('#channelForm').requestSubmit();true");
            await waitFor("document.querySelector('[name=current_password]:focus') || (!document.querySelector('#channelConfigSubmit').disabled && document.querySelector('#channelConnectionDetail').textContent)",'authorization or automatic result');
            if(await evaluate("document.activeElement.name==='current_password'")){
                await evaluate("document.activeElement.value="+JSON.stringify(password)+";true");
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
            }
            try{await waitFor("document.querySelector('#channelConnectionDetail').textContent.includes("+JSON.stringify(state)+") && !document.querySelector('#channelConfigSubmit').disabled",'automatic provider validation for '+state);}
            catch(error){throw Error(error.message+' '+JSON.stringify(await evaluate("({url:location.search, dialog:document.querySelector('.zynko-dialog-validation:not([hidden])')?.textContent, dialogTitle:document.querySelector('.zynko-dialog[aria-modal] [id^=zynko-dialog-title]')?.textContent, state:document.querySelector('#channelConnectionDetail')?.textContent,notice:[...document.querySelectorAll('.zynko-notify-copy')].map(x=>x.textContent)})"))+' '+errors.join(' '));}
        }
        await evaluate("document.querySelector('#channelValidateCurrent').click()");
        await waitFor("document.querySelector('#channelConnectionState').textContent==='Conexión verificada'",'manual retry');
        if(evidence)await writeFile(join(evidence,'instagram-validado.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await navigate('?page=channels');
        await waitFor("document.readyState==='complete' && document.querySelector('.channel-config[data-channel=telegram]')",'configured channels');
        for(const [provider,mode] of [['whatsapp','meta_cloud'],['whatsapp','meta_coexistence'],['messenger','messenger'],['telegram','telegram']]){
            await evaluate("Array.from(document.querySelectorAll('.channel-config')).find(b=>b.dataset.channel==="+JSON.stringify(provider)+" && JSON.parse(b.dataset.config).provider_mode==="+JSON.stringify(mode)+").click()");
            await waitFor("document.querySelector('#channelModal.open') && document.querySelector('#channelProviderMode').value==="+JSON.stringify(mode),'provider-specific form '+mode);
            if(!await evaluate("Boolean(document.querySelector('#channelBusinessId').getClientRects().length)==="+String(provider==='whatsapp')))throw Error('Wrong business ID visibility for '+mode);
            if(evidence)await writeFile(join(evidence,mode+'-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            await evaluate("document.querySelector('#channelModal .modal-close').click()");
        }
        await evaluate("document.querySelector('.channel-config[data-channel=telegram]').click()");
        await evaluate("(()=>{const f=document.querySelector('#channelForm');f.elements.id.value='0';f.elements.name.value='QA Telegram retry';f.elements.token.value='qa-telegram-token';f.requestSubmit();return true})()");
        await waitFor("!document.querySelector('#channelInstallWebhook').hidden && !document.querySelector('#channelConfigSubmit').disabled",'new Telegram config requires explicit webhook action');
        const firstId=await evaluate("document.querySelector('#channelForm [name=id]').value");
        await evaluate("(()=>{const f=document.querySelector('#channelForm');f.elements.id.value='0';f.elements.token.value='qa-telegram-token';f.requestSubmit();return true})()");
        await waitFor("!document.querySelector('#channelConfigSubmit').disabled && document.querySelector('#channelForm [name=id]').value==="+JSON.stringify(firstId),'same channel after retried create');
        await navigate('?page=dashboard');
        await waitFor("document.readyState==='complete' && window.Swal",'dashboard');
        const openIdentity="window.qaIdentity=null;zynkoConfirmOperationIdentity({requires_factor:false},document.querySelector('meta[name=zynko-identity-csrf]').content).then(result=>qaIdentity=result);true";
        await evaluate(openIdentity);
        await waitFor("document.activeElement.name==='current_password'",'automatic password focus');
        await evaluate("document.activeElement.value='qa-wrong-password';true");
        const enter={type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13};
        await command('Input.dispatchKeyEvent',enter);
        await waitFor("document.querySelector('.zynko-dialog-validation:not([hidden])')?.textContent && document.activeElement.name==='current_password'",'rejected password refocus');
        await evaluate("document.activeElement.value="+JSON.stringify(password)+";true");
        await command('Input.dispatchKeyEvent',enter);
        await waitFor("window.qaIdentity===true && !document.querySelector('.zynko-dialog-overlay')",'correct password by Enter');
        await evaluate(openIdentity);
        await waitFor("document.activeElement.name==='current_password'",'password focus on reopen');
        await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await waitFor("window.qaIdentity===false",'Escape cancels identity dialog');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK channel controls and provider outcomes via simulated transport, real identity confirmation via Enter');
        throw Error('QA_MEDIA_COMPLETE');
    }
    if(reminder){
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:990,deviceScaleFactor:1,mobile:false});
        await waitFor("document.querySelector('.zynko-notify-copy button')",'server reminder after sign-in');
        const capture=async name=>{
            if(!evidence)return;
            await mkdir(evidence,{recursive:true});
            await delay(380);
            await writeFile(join(evidence,name+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        };
        await capture('aviso');
        await evaluate("document.querySelector('.zynko-notify-copy button').click()");
        await waitFor("document.readyState==='complete' && window.ZynkoModal && document.querySelector('#messageForm [name=conversation_id]')?.value==='2'",'original reminder thread');
        await evaluate("document.querySelector('[data-open=client360DetailsModal]').click()");
        await waitFor("document.querySelector('#client360DetailsModal.open #followAgent')?.value==='1'",'saved reminder');
        await evaluate("document.querySelector('#followAgent').closest('.field').scrollIntoView({block:'center'})");
        await capture('seguimiento');
        await navigate('?page=inbox&conversation=1');
        await waitFor("document.readyState==='complete' && document.querySelector('#messageForm [name=conversation_id]')?.value==='1'",'reaction thread');
        await capture('ubicacion');
        if(!await evaluate("document.querySelectorAll('#messages .inbox-reaction').length===2 && !!document.querySelector('.message-wrap .inbox-reaction[data-zynko-tooltip]')"))throw Error('Unexpected reaction count: '+await evaluate("document.querySelectorAll('#messages .inbox-reaction').length"));
        await delay(1200);
        await evaluate("document.querySelector('.message-wrap .inbox-reaction:not([data-zynko-tooltip])').scrollIntoView({block:'center'})");
        await capture('reacciones');
        await evaluate("document.querySelector('#quickReplyBtn').click()");
        await waitFor("document.querySelector('[data-shortcut=bienvenida]')?.getClientRects().length",'institutional reply');
        await evaluate("document.querySelector('[data-shortcut=bienvenida]').nextElementSibling.querySelector('[data-edit-reply]').click()");
        await waitFor("document.querySelector('#quickReplyForm [name=shortcut]').value==='bienvenida' && document.querySelector('#quickReplyBody').value.includes('MULTISERVICIOS')",'editable reply');
        await evaluate("document.querySelector('#quickReplyBack').click();document.querySelector('[data-shortcut=bienvenida]').click()");
        await waitFor("document.activeElement.matches('.zynko-rte-editor') && document.activeElement.querySelector('b')?.textContent==='ES MULTISERVICIOS'",'formatted reply');
        await capture('bienvenida');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge server reminder, click through, saved agent and reactions');
        throw new Error('QA_MEDIA_COMPLETE');
    }
    if(noticeReply){
        const dispatch = action=>evaluate(`navigator.serviceWorker.dispatchEvent(new MessageEvent('message',{data:{...noticeQA,type:'zynko-inbox-notice',action:${JSON.stringify(action)}}}));true`);
        await navigate('?page=inbox&conversation=2');
        await waitFor("window.ZynkoInboxNotices && document.querySelector('#messages .message-wrap.in')",'source message');
        await evaluate("window.noticeQA={scope:ZynkoInboxNotices.scope,conversation:'2',message:document.querySelector('#messages .message-wrap.in').dataset.messageId};sessionStorage.setItem('noticeQA',JSON.stringify(noticeQA))");
        await navigate('?page=inbox&conversation=1');
        await waitFor("window.ZynkoInboxNotices",'notices loaded');
        await evaluate("window.noticeQA=JSON.parse(sessionStorage.getItem('noticeQA'));navigator.serviceWorker.ready.then(async reg=>{await reg.showNotification('QA notice',{tag:'qa-notice',data:noticeQA});window.nativeQA=(await reg.getNotifications()).some(n=>n.tag==='qa-notice')});ZynkoInboxNotices.prepare();true");
        await waitFor("window.nativeQA===true",'real browser notification');
        await dispatch('read');
        await waitFor("document.querySelector('.zynko-notify[data-kind=success]')",'read acknowledgement');
        if(await evaluate("!!document.querySelector('.inbox-notice-response')"))throw Error('Read opened reply');
        await dispatch('open');
        await waitFor("document.querySelector('.chat')?.dataset.currentConversation==='2'",'notification opened original thread');
        for(const width of [1440,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:800,deviceScaleFactor:1,mobile:width===390});
            await dispatch('reply');
            try{await waitFor("document.activeElement.matches('.inbox-notice-compose .zynko-rte-editor')",'reply focus');}
            catch(error){throw Error(error.message+' '+JSON.stringify(await evaluate("({active:document.activeElement.className,reply:document.querySelector('.inbox-notice-popup')?.innerText,toasts:[...document.querySelectorAll('.zynko-notify-copy')].map(x=>x.innerText)})")));}
            if(!await evaluate("(()=>{const r=document.querySelector('.inbox-notice-popup').getBoundingClientRect();return r.left>=0&&r.right<=innerWidth&&Math.abs(r.left+r.right-innerWidth)<=3})()"))throw Error('Reply overflow');
            if(evidence){
                await mkdir(evidence,{recursive:true});
                await writeFile(join(evidence,'respuesta-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
            if(width===1440){
                await command('Input.insertText',{text:'/cami'});
                await waitFor("!document.querySelector('.quick-reply-suggestions').hidden && document.querySelector('.quick-reply-suggestions .quick-reply-suggestion')?.textContent.includes('/cami')",'notice slash suggestions');
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
                await waitFor("document.querySelector('#inbox-notice-reply').value.startsWith('🏥 *CAMI*')",'notice shortcut inserted without sending');
                await evaluate("(()=>{const input=document.querySelector('#inbox-notice-reply');input.value='';input.zynkoRender();document.activeElement.dispatchEvent(new Event('input',{bubbles:true}));return true})()");
            }
            if(width!==390){
                await evaluate("document.querySelector('.inbox-notice-popup .zynko-workspace-close').click()");
                await waitFor("!document.querySelector('.inbox-notice-response')",'reply closed');
            }
        }
        await evaluate("(()=>{const area=document.activeElement;const d=new DataTransfer();d.setData('text/plain','**QA notice**');area.dispatchEvent(new ClipboardEvent('paste',{clipboardData:d,bubbles:true,cancelable:true}));document.querySelector('.inbox-notice-emoji').click()})()");
        await waitFor("document.querySelector('.zy-symbols [data-emoji]')",'reply emoji catalog');
        await evaluate("document.querySelector('.zy-symbols [data-emoji]').click()");
        await waitFor("!document.querySelector('.zy-symbols') && /[^\\x00-\\x7F]/.test(document.querySelector('#inbox-notice-reply').value) && document.querySelector('#inbox-notice-reply').value.includes('QA notice') && document.querySelector('#inbox-notice-reply').value.includes('*')",'formatted reply and emoji');
        await evaluate("window.replyPost=zynkoAuthenticatedFetch;zynkoAuthenticatedFetch=async (...args)=>{zynkoAuthenticatedFetch=window.replyPost;return new Response(JSON.stringify({ok:false,message:'QA rejection'}),{headers:{'Content-Type':'application/json'}})};document.querySelector('.inbox-notice-response').requestSubmit()");
        await waitFor("document.querySelector('.inbox-notice-result').textContent==='QA rejection'",'rejected reply retains draft');
        if(!await evaluate("document.querySelector('#inbox-notice-reply').value.includes('QA notice')"))throw Error('Reply lost on error');
        await evaluate("document.activeElement.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',ctrlKey:true,bubbles:true,cancelable:true}));true");
        await waitFor("!document.querySelector('.inbox-notice-response') && [...document.querySelectorAll('.zynko-notify[data-kind=success] b')].some(b=>b.textContent==='Respuesta registrada')",'accepted reply closes');
        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge native notice, read/open/reply actions, focus, format, emoji, error retention and accepted reply');
        throw new Error('QA_MEDIA_COMPLETE');
    }else if(composeMedia){
        if(evidence)await mkdir(evidence,{recursive:true});
        const sharedScrollbars = "()=>{const parts=[document.querySelector('.conversation-scroll'),document.querySelector('#messages'),document.querySelector('.client360-details-body'),document.querySelector('#inboxShareModal')];const colors=parts.map(el=>getComputedStyle(el,'::-webkit-scrollbar-thumb').backgroundColor);return colors.every(color=>color===colors[0]&&color!=='rgba(0, 0, 0, 0)')&&parts.every(el=>getComputedStyle(el).scrollbarWidth==='auto'&&getComputedStyle(el,'::-webkit-scrollbar').width==='9px')}";
        for(const width of [1920,1440,1024,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:880,deviceScaleFactor:1,mobile:false});
            await navigate('?page=inbox&conversation=2');
            await waitFor("document.querySelector('#attachBtn') && window.ZynkoSendInboxContent",'multimedia composer');
            if(width===1440){
                await evaluate("document.querySelector('#quickReplyBtn').click()");
                await waitFor("document.querySelector('#quickReplyCount').value==='1–5 / 10'",'first library page');
                await evaluate("document.querySelectorAll('[data-reply-page]')[1].click()");
                await waitFor("document.querySelector('#quickReplyCount').value==='6–10 / 10'",'second library page');
                await evaluate("document.querySelector('#quickReplySearch').value='sistemas';document.querySelector('#quickReplySearch').dispatchEvent(new Event('input',{bubbles:true}));document.querySelector('[data-shortcut=sistemas]').nextElementSibling.querySelector('[data-preview-reply]').click()");
                await waitFor("!!document.querySelector('.quick-reply-preview:not([hidden])') && document.querySelector('.quick-reply-preview strong')?.textContent==='IZZY:'",'formatted preview');
                if(evidence)await writeFile(join(evidence,'respuestas-vista.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
                await evaluate("document.querySelector('#quickReplyClose').click();document.querySelector('#messageForm .zynko-rte-editor').focus()");
                await command('Input.insertText',{text:'Fecha 14/12/2026 https://example.invalid/izzy'});
                if(!await evaluate("document.querySelector('.quick-reply-suggestions').hidden"))throw Error('Slash captured URL or date');
                await evaluate("(()=>{const input=document.querySelector('#messageInput');input.value='';input.zynkoRender();return true})()");
                await command('Input.insertText',{text:'/'});
                await waitFor("document.querySelectorAll('.quick-reply-suggestions .quick-reply-suggestion').length===10",'all slash shortcuts');
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowDown',code:'ArrowDown',windowsVirtualKeyCode:40});
                await waitFor("document.querySelector('.quick-reply-suggestions .quick-reply-suggestion:nth-of-type(2)').classList.contains('is-current')",'keyboard selection');
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                await waitFor("document.querySelector('.quick-reply-suggestions').hidden && document.querySelector('#messageInput').value==='/'",'Escape preserves command');
                await evaluate("(()=>{const input=document.querySelector('#messageInput');input.value='';input.zynkoRender();return true})()");
                await command('Input.insertText',{text:'Antes /izzy'});
                await waitFor("!document.querySelector('.quick-reply-suggestions').hidden && document.querySelector('.quick-reply-suggestions .quick-reply-suggestion')?.textContent.includes('/izzy')",'slash suggestions');
                if(evidence)await writeFile(join(evidence,'respuestas-slash.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
                await waitFor("document.querySelector('#messageInput').value.startsWith('Antes 🧾 *IZZY*') && document.querySelector('.quick-reply-suggestions').hidden",'slash insertion without sending');
                await evaluate("(()=>{const input=document.querySelector('#messageInput');input.value='';input.zynkoRender();document.querySelector('#quickReplyId').value='';return true})()");
            }
            await waitFor("Array.from(document.querySelectorAll('.chat-head .chat-communication')).filter(b=>b.offsetWidth===34&&b.getAttribute('aria-disabled')==='true').length===3",'three compact disabled communication controls');
            if(!await evaluate("(()=>{const boxes=[...document.querySelectorAll('.chat-communication,.inbox-more-menu summary')].map(b=>b.getBoundingClientRect());return boxes.every(b=>b.left>=0&&b.right<=innerWidth&&Math.abs(b.top-boxes[0].top)<=4)})()"))throw Error('Header buttons outside a single row at '+width);
            await evaluate("document.querySelector('.inbox-more-menu summary').click()");
            await waitFor("document.querySelector('.inbox-more-menu[open] [data-followup-focus]').getBoundingClientRect().width>0",'anchored conversation menu');
            if(evidence)await writeFile(join(evidence,'encabezado-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            if(width===1440){
                await evaluate("document.querySelector('[data-followup-focus]').click()");
                await waitFor("document.querySelector('#client360DetailsModal.open') && document.querySelectorAll('.followup-alert-row').length===3",'follow-up opens in Cliente 360');
                await evaluate("(()=>{const alert=document.querySelector('.followup-alerts'),body=alert.closest('.client360-details-body');body.scrollTop+=alert.getBoundingClientRect().top-body.getBoundingClientRect().top-10})()");
                if(evidence)await writeFile(join(evidence,'medios-seguimiento.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
                await evaluate("document.querySelector('#client360DetailsModal .modal-close').click()");
            }else{
                await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                await waitFor("!document.querySelector('.inbox-more-menu[open]')",'Escape closes conversation menu');
            }
            await evaluate("window.qaPick=0;document.addEventListener('click',e=>{if(e.target.type==='file'){qaPick++;e.preventDefault()}});document.querySelector('#attachBtn').click()");
            if(await evaluate("qaPick || !document.querySelector('.composer-tools [data-inbox-record]')"))throw Error('Clip opened file picker or microphone outside editor');;
            await waitFor("document.querySelectorAll('#inboxShareModal.open .inbox-share-tile').length>=5",'share menu');
            await delay(350);
            if(!await evaluate("document.querySelector('#inboxShareModal .modal-close').getBoundingClientRect().width>0 && document.querySelector('.inbox-share').offsetWidth<=425"))throw Error('Missing close control or oversized menu');
            if(!await evaluate("document.querySelector('.inbox-share').getBoundingClientRect().right<=innerWidth"))throw Error('Menu overflow');
            if(evidence){
                await mkdir(evidence,{recursive:true});
                await writeFile(join(evidence,'menu-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            }
            if(!await evaluate('('+sharedScrollbars+')()'))throw Error('Inconsistent shared light scrollbars');
            await evaluate("applyZynkoTheme('dark');true");
            if(!await evaluate('('+sharedScrollbars+')()'))throw Error('Inconsistent shared dark scrollbars');
            if(!await evaluate("document.querySelector('.inbox-share').getBoundingClientRect().right<=innerWidth"))throw Error('Dark menu overflow');
            if(evidence)await writeFile(join(evidence,'menu-'+width+'-dark.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            await evaluate("document.querySelector('#inboxShareModal .modal-close').click();applyZynkoTheme('light')");
            await waitFor("!document.querySelector('#inboxShareModal.open')",'close X');
            await evaluate("document.querySelector('#attachBtn').click()");
            await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await waitFor("!document.querySelector('#inboxShareModal.open')",'close Escape');
            await evaluate("document.querySelector('[data-open=assignModal]').click()");
            await waitFor("document.querySelector('#assignModal.open .agent-option')",'agent picker');
            await evaluate("document.querySelector('.agent-option input').click()");
            const capture=async name=>{
                await delay(280);
                if(evidence)await writeFile(join(evidence,name+'-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            };
            await capture('agente');
            if(!await evaluate("document.querySelector('#assignModal .modal-card').offsetWidth<=396"))throw Error('Oversized agent picker');
            await evaluate("document.querySelector('#assignModal .modal-close').click()");
            await navigate('?page=inbox&conversation=1');
            await waitFor("document.readyState==='complete' && document.querySelector('#messageForm [name=conversation_id]')?.value==='1' && document.querySelector('[data-message-id=\"2\"] [data-message-action=menu]')",'message with receipt');
            await delay(450);
            await evaluate("document.querySelector('[data-message-id=\"2\"] [data-message-action=menu]').click()");
            await waitFor("document.querySelector('#inboxMessageContextMenu[aria-hidden=false] [data-message-action=info]')",'info action');
            await evaluate("document.querySelector('#inboxMessageContextMenu [data-message-action=info]').click()");
            await waitFor("document.querySelector('#inboxMessageInfoModal.open [data-delivery=delivered]')",'message details');
            await capture('info');
            await evaluate("document.querySelector('#inboxMessageInfoModal .modal-close').click()");
            await capture('editor');
            if(width===390){
                await navigate('?page=inbox&conversation=2');
                await waitFor("document.querySelector('#messageForm [name=conversation_id]')?.value==='2' && document.querySelector('.composer-tools [data-inbox-record]') && window.ZynkoSendInboxContent",'return to web chat');
            }
        }
        await evaluate("(()=>{const get=navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);navigator.mediaDevices.getUserMedia=async constraints=>window.lastQaStream=await get(constraints);document.querySelector('[data-inbox-record]').click();})()");
        await waitFor("document.querySelector('#inboxShareModal canvas') && lastQaStream.active",'microphone active before cancellation');
        await evaluate("document.querySelector('#inboxShareModal footer .fa-trash').parentElement.click()");
        await waitFor("!lastQaStream.active && !document.querySelector('#inboxShareModal.open')",'microphone released on cancellation');
        await evaluate("document.querySelector('#messageInput').value='QA draft preserved';document.querySelector('[data-inbox-record]').click()");
        await waitFor("document.querySelector('#inboxShareModal canvas')",'recording waveform');
        await delay(1400);
        if(evidence)await writeFile(join(evidence,'grabacion-390.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await evaluate("document.querySelector('#inboxShareModal .fa-pause').parentElement.click()");
        await delay(300);
        await evaluate("document.querySelector('#inboxShareModal .fa-play').parentElement.click()");
        await delay(600);
        await evaluate("document.querySelector('#inboxShareModal .fa-stop').parentElement.click()");
        await waitFor("document.querySelector('.inbox-stage-card.is-voice audio')?.readyState>=1",'playable voice preview');
        await evaluate("document.querySelector('.inbox-stage-card.is-voice .av-bar button').click()");
        await waitFor("document.querySelector('.inbox-stage-card.is-voice audio').currentTime>0.1",'voice preview playback');
        const send = async comment=>{
            await evaluate(`(()=>{const f=document.querySelector('#messageInput');f.value=${JSON.stringify(comment)};f.zynkoRender?.();f.form.requestSubmit()})()`);
            await waitFor("!document.querySelector('#messageForm').dataset.sending && !document.querySelector('#chatFile').files.length",'send complete');
        };
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:2,mobile:false});
        await waitFor("document.querySelector('.inbox-stage-card.is-voice .av-wave-track canvas').width>=document.querySelector('.inbox-stage-card.is-voice .av-wave-track canvas').clientWidth*2",'DPR-aware waveform');
        const voiceHeight=await evaluate("document.querySelector('.inbox-stage-card.is-voice').getBoundingClientRect().height");
        if(evidence)await writeFile(join(evidence,'vista-audio.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        if(voiceHeight>190)throw Error('Voice panel not compact: '+voiceHeight);
        await send('QA multimedia audio');
        await evaluate("document.querySelector('#attachBtn').click();document.querySelector('.inbox-share-tile.tone-camera').click()");
        await waitFor("document.querySelector('#inboxShareModal video')?.videoWidth>0",'live camera preview');
        await evaluate("document.querySelector('#inboxShareModal footer .fa-camera').parentElement.click()");
        await waitFor("document.querySelector('.inbox-stage-card img')?.naturalWidth>0",'captured image');
        await send('QA multimedia camera');
        const recording = await command('Runtime.evaluate',{awaitPromise:true,returnByValue:true,expression:`new Promise((resolve,reject)=>{
            const canvas=document.createElement('canvas');canvas.width=160;canvas.height=120;
            const draw=canvas.getContext('2d');draw.fillStyle='teal';draw.fillRect(0,0,160,120);
            const stream=canvas.captureStream(12),recorder=new MediaRecorder(stream,{mimeType:'video/mp4;codecs=avc1.42001f'});
            const frames=[];
            recorder.ondataavailable=e=>frames.push(e.data);
            recorder.onerror=reject;
            recorder.onstop=()=>{clearInterval(timer);stream.getTracks().forEach(track=>track.stop());
                const reader=new FileReader();reader.onload=()=>resolve(reader.result.split(',')[1]);
                reader.readAsDataURL(new Blob(frames,{type:'video/mp4'}));};
            let x=0;
            const timer=setInterval(()=>{draw.fillStyle=++x%2?'navy':'teal';draw.fillRect(0,0,160,120);},100);
            recorder.start();setTimeout(()=>recorder.stop(),900);
        })`});
        if(!recording.result.value)throw Error('Could not generate synthetic video');
        await command('Page.setInterceptFileChooserDialog',{enabled:true});
        await evaluate("document.querySelector('#attachBtn').click();document.querySelector('.inbox-share-tile.tone-video').click()");
        await evaluate(`(()=>{
            const picker=document.querySelector('[data-share-picker="video"]');
            const bytes=Uint8Array.from(atob(${JSON.stringify(recording.result.value)}),character=>character.charCodeAt(0));
            const selection=new DataTransfer();
            selection.items.add(new File([bytes],'qa-video.mp4',{type:'video/mp4'}));
            picker.files=selection.files;
            picker.dispatchEvent(new Event('change',{bubbles:true}));
        })()`);
        await waitFor("document.querySelector('.inbox-stage-card video')?.readyState>=1",'selected video preview');
        await evaluate("document.querySelector('.inbox-stage-card video').play()");
        await waitFor("document.querySelector('.inbox-stage-card video').currentTime>0.1",'video preview playback');
        if(evidence)await writeFile(join(evidence,'vista-video.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await send('QA multimedia video');

        if(errors.length)throw Error(errors.join('\n'));
        console.log('OK Edge authenticated media menu and shared scrollbars at 1920/1440/1024/820/390, virtual microphone and camera, audio/video playback and private Web Chat sends');
        throw new Error('QA_MEDIA_COMPLETE');
    }else if(mediaOnly){
        if(evidence)await mkdir(evidence,{recursive:true});
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=chatbot#attention-policy');
        await waitFor("document.querySelector('#mediaPolicyForm [name=audio]')?.checked",'media policy');
        await navigate('?page=inbox&conversation=1');
        const count=realAudio?9:8;
        await waitFor("!!document.querySelector('#messages[data-history-ready]') && document.querySelectorAll('.av-player').length==="+count,'players');
        const downloads=[];
        ws.addEventListener('message',({data})=>{const event=JSON.parse(data);if(event.method==='Browser.downloadWillBegin')downloads.push(event.params)});
        await command('Browser.setDownloadBehavior',{behavior:'allow',downloadPath:profile,eventsEnabled:true});
        await delay(1700);
        await evaluate("window.ed=document.querySelector('#messageForm .zynko-rte-editor');ed.focus();true");
        for(const text of 'Hola **Omar** 😊')await command('Input.insertText',{text});

        if(!await evaluate("ed.querySelector('b,strong')?.textContent==='Omar' && document.querySelector('#messageInput').value==='Hola *Omar* 😊'"))throw Error('typed format');
        await evaluate("document.execCommand('undo');document.execCommand('redo');true");
        await evaluate("(()=>{const d=new DataTransfer();d.setData('text/plain',' *texto* _hola_ ~~bien~~\\n- uno\\n> cita\\n`a*b` 2*3*4 https://example.org');ed.dispatchEvent(new ClipboardEvent('paste',{clipboardData:d,bubbles:true,cancelable:true}));return true})()");

        if(!await evaluate("ed.querySelector('code')?.textContent==='a*b' && ed.querySelector('i,em') && ed.querySelector('s,del,strike') && ed.querySelector('a') && ed.textContent.includes('2*3*4') && ed.textContent.includes('😊')"))throw Error('paste format');
        await evaluate("ed.replaceChildren();ed.dispatchEvent(new Event('input',{bubbles:true}));true");

        await evaluate("window.av=[...document.querySelectorAll('.av-player')];true");
        for(let i=0;i<(realAudio?7:6);i++){
            await evaluate("window.av=[...document.querySelectorAll('.av-player')];window.a=av["+i+"];window.track=a.querySelector('audio,video');a.scrollIntoView({block:'center'});true");
            await delay(450);
            if(!await evaluate('track.isConnected && a.offsetWidth>0 && track.paused'))throw Error('Detached or autoplaying media');
            await waitFor("track.duration>0 || !!track.error",'metadata '+i);
            if(await evaluate('!!track.error'))throw Error('decode '+i+' '+await evaluate('track.error.message'));
            await evaluate("a.querySelector('.av-bar button').click();true");
            await waitFor('!track.paused && track.currentTime>0.1','play '+i);
            if(!(await evaluate("av.filter(b=>!b.querySelector('audio,video').paused).length===1")))throw Error('simultaneous players');
            await evaluate("a.querySelector('.av-actions button').click();a.querySelector('.av-bar button').click();true");
            await waitFor("track.paused && track.playbackRate===1.5",'pause + speed');
            await evaluate("(()=>{const seek=a.querySelector('.av-time input');seek.value=1.2;seek.dispatchEvent(new Event('input'));const vol=a.querySelector('.av-volume');vol.value=.25;vol.dispatchEvent(new Event('input'));return true})()");
            await waitFor("Math.abs(track.currentTime-1.2)<.1 && track.volume===.25",'seek + volume');
            console.log('Playback OK',i);
        }
        if(downloads.length)throw Error('Playback started an unsolicited download');
        if(realAudio){
            await waitFor("av[6].querySelector('audio').duration>40 && av[6].querySelector('audio').duration<65",'original recording duration');
            await evaluate("av[6].scrollIntoView({block:'center',inline:'nearest'});true");
            await waitFor("!av[6].querySelector('canvas').hidden",'real waveform decoded');
            if(evidence)await writeFile(join(evidence,'audio-opus-original.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            await evaluate("av[6].querySelector('a.av-download').click();true");
            await until(async()=>downloads.some(event=>event.suggestedFilename==='audio (1).ogg'),'correct explicit Ogg filename');
        }
        await evaluate("av[4].querySelector('.fa-up-right-and-down-left-from-center').click();true");
        await waitFor("!!document.querySelector('#expandedMedia video')",'expanded player');
        await evaluate("window.expanded=document.querySelector('#expandedMedia video');expanded.currentTime=0;expanded.play().catch(()=>{});true");
        await waitFor("expanded.currentTime>.15 && !expanded.paused",'expanded video actually plays');
        await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await waitFor("!!av[4].querySelector('video')",'restore player');
        for(const width of [1440,820,390])for(const dark of [false,true]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await evaluate("applyZynkoTheme('"+(dark?'dark':'light')+"');av[4].scrollIntoView({block:'center'});true");
            await delay(400);
            if(evidence)await writeFile(join(evidence,'media-'+width+'-'+dark+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            if(!await evaluate("av.every(b=>b.offsetWidth>0&&b.scrollWidth<=b.clientWidth+1)"))throw Error('AV overflow '+width);
        }
        await evaluate("av[0].querySelector('.av-nivo').click();true");
        await waitFor("av[0].textContent.includes('QA summary')",'stored result');
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=inbox&conversation=2');
        await waitFor("!!document.querySelector('#messageForm .zynko-rte-editor') && document.querySelector('#messages')?.dataset.channelType==='webchat'",'Web Chat editor');
        await evaluate("window.ed=document.querySelector('#messageForm .zynko-rte-editor');ed.focus();true");
        await evaluate("(()=>{const d=new DataTransfer();d.setData('text/html','<p><strong>QA rich</strong> <em>web</em></p><p>😊</p>');ed.dispatchEvent(new ClipboardEvent('paste',{clipboardData:d,bubbles:true,cancelable:true}));return true})()");
        const doc=await command('DOM.getDocument');
        const field=await command('DOM.querySelector',{nodeId:doc.root.nodeId,selector:'#chatFile'});
        await command('DOM.setFileInputFiles',{nodeId:field.nodeId,files:[sample]});
        await evaluate("document.querySelector('#messageForm').requestSubmit();true");
        await waitFor("[...document.querySelectorAll('.message-text.me strong')].some(el=>el.textContent==='QA rich')",'real local Web Chat rich send');
        await waitFor("document.querySelector('.message-wrap.out .av-player audio')?.duration>0",'new outgoing audio');
        await evaluate("document.querySelector('.message-wrap.out .av-bar button').click();true");
        await waitFor("document.querySelector('.message-wrap.out audio').currentTime>0",'new audio plays');
        console.log('OK Edge manual formatting, paste, AV, Escape, stored result, 1440/820/390 light + dark');
    }else if(listOnly){
        for(const width of [1440,820,390]){
            await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
            await navigate('?page=inbox&channel=webchat');
            await waitFor("document.querySelector('.conversation-scroll')?.dataset.total==='32' && !!document.querySelector('[data-inbox-page=\"2\"]')",'initial page');
            await evaluate(`document.querySelector('[data-inbox-page="2"]').click();true`);
            await waitFor("document.querySelector('.conversation-scroll').dataset.page==='2'",'page two');
            await evaluate(`const field${width}=document.querySelector('.conv-list .list-search');field${width}.value='ample 123';field${width}.dispatchEvent(new Event('input'));true`);
            await waitFor("document.querySelector('.conversation-scroll').dataset.total==='1' && document.querySelector('.conversation-scroll').textContent.includes('Sample 123')",'filtered page');
            console.log('OK Edge list',width);
        }
    }else if(sessionKey){
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=inbox&conversation=1');
        await waitFor("document.querySelector('#realtimePill')?.textContent.includes('Tiempo real') && !!document.querySelector('#messageInput')",'authenticated Inbox and WebSocket');
        await command('Page.bringToFront');
        const alerts=async expression=>evaluate("(()=>{"+expression+";return true})()");
        await waitFor("!!document.querySelector('#messages[data-history-ready] .av-player audio')",'private audio control rendered');
        await delay(1800);
        await alerts("document.querySelector('.av-player').scrollIntoView({block:'nearest',inline:'nearest'})");
        await delay(350);
        await alerts("window.qaAudio=document.querySelector('.av-player audio');document.querySelector('.av-player .av-bar button').click()");

        await waitFor("document.querySelector('.av-player audio')?.duration>0 || !!document.querySelector('.av-player audio')?.error",'local audio without AI or FFmpeg');
        if(await evaluate("!!document.querySelector('.av-player audio')?.error"))throw Error(await evaluate("document.querySelector('.av-player audio').error.message"));
        await waitFor("qaAudio.currentTime>0.05 && qaAudio.isConnected",'private audio playback without AI or FFmpeg');
        for(const width of [1920,1440,1024,820,390]){
          await command('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:width===390});
          await navigate('?page=inbox&conversation=1');
          await waitFor("!!document.querySelector('#messages[data-history-ready]')",'viewport Inbox ready');
          await waitFor(width===390?"!document.activeElement.matches('#messageForm .zynko-rte-editor')":"document.activeElement.matches('#messageForm .zynko-rte-editor')",'initial editor focus for '+width);
          for(const theme of ['light','dark']){
            await alerts("applyZynkoTheme("+JSON.stringify(theme)+")");
            await delay(350);
            await alerts("const box=document.querySelector('#messages');box.scrollTop=box.scrollHeight");
            await waitFor("(()=>{const box=s=>document.querySelector(s)?.getBoundingClientRect();const parts=['.inbox-layout','.chat','.composer','.composer-send-btn'];if(innerWidth>760)parts.push('.conv-list');return parts.every(s=>{const r=box(s);return r&&r.width>0&&r.left>=-1&&r.right<=innerWidth+1&&(s!=='.composer-send-btn'||r.bottom<=innerHeight+1)})})()",'complete Inbox horizontal bounds '+width+' '+theme);
            if(width>760)await waitFor("(()=>{const a=document.querySelector('.inbox-browser-notification-toggle').getBoundingClientRect(),b=document.querySelector('.inbox-browser-notification-sound').getBoundingClientRect();return a.height===32&&b.height===a.height&&b.width===32&&Math.abs(a.top-b.top)<1})()",'compact controls aligned');
            if(evidence){await mkdir(evidence,{recursive:true});await writeFile(join(evidence,'inbox-'+width+'-'+theme+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'))}
          }
        }
        await navigate('?page=inbox');
        await waitFor("document.querySelector('.inbox-browser-notification-sound')?.getBoundingClientRect().width===32",'mobile list controls');
        await waitFor("(()=>{const a=document.querySelector('.inbox-browser-notification-toggle').getBoundingClientRect(),b=document.querySelector('.inbox-browser-notification-sound').getBoundingClientRect();return a.width===32&&a.height===b.height&&Math.abs(a.top-b.top)<1})()",'mobile compact controls aligned');
        if(evidence)await writeFile(join(evidence,'avisos-390-oscuro.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await command('Emulation.setDeviceMetricsOverride',{width:820,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=inbox&conversation=1');
        await waitFor("!!document.querySelector('.inbox-client-toggle')",'tablet chat');
        await delay(350);
        await alerts("document.querySelector('.inbox-client-toggle').click()");
        await waitFor("document.querySelector('.info').getBoundingClientRect().width>0 && document.querySelector('.inbox-layout').classList.contains('tablet-client-visible')",'Cliente 360 on tablet');
        await alerts("document.querySelector('.inbox-client-hide').click()");
        await waitFor("!document.querySelector('.info').getBoundingClientRect().width",'fold Cliente 360 on tablet');
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await navigate('?page=email#browserAlertSettings');
        await waitFor("!!document.querySelector('#browserAlertSettings:not([hidden])')",'personal preferences form');
        for(const width of [1920,1440,1024,820,390])for(const theme of ['light','dark']){
          await command('Emulation.setDeviceMetricsOverride',{width,height:920,deviceScaleFactor:1,mobile:width===390});
          await alerts("applyZynkoTheme("+JSON.stringify(theme)+");document.querySelector('#browserAlertSettings').scrollIntoView({block:'start',inline:'nearest'})");
          await delay(350);
          await waitFor("(()=>{const f=document.querySelector('#browserAlertSettings'),r=f.getBoundingClientRect();return r.left>=-1 && r.right<=innerWidth+1 && f.querySelector('.browser-alert-columns').children.length===2 && (r.width<680 || f.querySelectorAll('.browser-alert-column')[0].getBoundingClientRect().top===f.querySelectorAll('.browser-alert-column')[1].getBoundingClientRect().top) && f.scrollWidth<=f.clientWidth+1 && [...f.querySelectorAll('.browser-alert-row .browser-alert-copy')].every(p=>p.querySelector('b').getBoundingClientRect().bottom<p.querySelector('small').getBoundingClientRect().top)})()",'preferences geometry '+width+' '+theme);
          if(evidence){
            await writeFile(join(evidence,'preferencias-'+width+'-'+theme+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
            if(theme==='light'){
              await alerts('window.scrollTo(0,0)');
              const layout=await command('Page.getLayoutMetrics');
              await writeFile(join(evidence,'correo-completo-'+width+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height:layout.cssContentSize.height,scale:1}})).data,'base64'));
            }
          }
        }
        await command('Emulation.setDeviceMetricsOverride',{width:1440,height:900,deviceScaleFactor:1,mobile:false});
        await alerts("const f=document.querySelector('#browserAlertSettings');f.elements.desktop.checked=true;f.elements.active.checked=true;f.elements.volume.value=42;f.requestSubmit(f.querySelector('[type=submit]'))");
        await waitFor("localStorage.getItem('zynko.inbox.alertPrefs.'+ZynkoInboxNotices.scope)==='11011:42:012'",'persisted preferences');
        await navigate('?page=email#browserAlertSettings');
        await waitFor("document.querySelector('#browserAlertSettings')?.elements.volume.value==='42'",'preferences restored from server');
        await alerts("window.nativeTags=[];window.soundCount=0;window.testGains=[];const gainConnect=GainNode.prototype.connect;GainNode.prototype.connect=function(...args){testGains.push(this.gain.value);return gainConnect.apply(this,args)}; const show=ServiceWorkerRegistration.prototype.showNotification; ServiceWorkerRegistration.prototype.showNotification=async function(title,options){await show.call(this,title,options);nativeTags.push(options.tag)};const start=AudioBufferSourceNode.prototype.start;AudioBufferSourceNode.prototype.start=function(...args){soundCount++;return start.apply(this,args)}; window.workerReady=false;ZynkoInboxNotices.prepare();navigator.serviceWorker.ready.then(()=>window.workerReady=true)");
        await waitFor("window.workerReady",'real service worker active');
        await alerts("const f=document.querySelector('#browserAlertSettings');f.elements.sound_incoming.value='3';f.elements.sound_sent.value='4';f.elements.sound_handoff.value='5';f.querySelector('[data-sound-preview=incoming]').click()");
        await waitFor("soundCount===1 && nativeTags.length===0 && testGains.some(g=>Math.abs(g-.42)<.001)",'individual local preview plays without desktop alert');
        await delay(400);
        await alerts("const f=document.querySelector('#browserAlertSettings');f.requestSubmit(f.querySelector('[type=submit]'))");
        await waitFor("localStorage.getItem('zynko.inbox.alertPrefs.'+ZynkoInboxNotices.scope)==='11011:42:345'",'independent selections persisted');
        await alerts("const f=document.querySelector('#browserAlertSettings');f.querySelector('[data-sound-restore]').click()");
        await waitFor("Array.from(document.querySelectorAll('[name^=sound_]')).map(el=>el.value).join('')==='012'",'original sounds restored');
        await alerts("const f=document.querySelector('#browserAlertSettings');f.requestSubmit(f.querySelector('[type=submit]'))");
        await waitFor("localStorage.getItem('zynko.inbox.alertPrefs.'+ZynkoInboxNotices.scope)==='11011:42:012'",'restored selections persisted');
        await alerts("window.soundCount=0;document.querySelector('[data-alert-test]').click()");
        await waitFor("!!document.querySelector('[data-alert-permission]')?.textContent.includes('Permitido')",'real Chromium permission granted');
        await waitFor("nativeTags.some(tag=>tag.startsWith('zynko-test-')) && soundCount===1",'notification API accepted and sound started');
        if(evidence)await writeFile(join(evidence,'preferencias.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await navigate('?page=inbox&conversation=1');
        await waitFor("!!window.ZynkoInboxNotices && !!document.querySelector('#messageInput')",'return to Inbox');
        await alerts("const link=[...document.querySelectorAll('.conversation')].find(a=>a.dataset.conversationId==='2');link.focus();link.click()");
        await waitFor("document.querySelector('.chat').dataset.currentConversation==='2' && document.activeElement.matches('#messageForm .zynko-rte-editor')",'switch and type immediately');
        for(const text of ['Primer envío de foco QA','Segundo envío de foco QA']){
          await command('Input.insertText',{text});
          await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13,modifiers:2});
          await waitFor("document.querySelector('#messages').textContent.includes("+JSON.stringify(text)+")&&document.activeElement.matches('.zynko-rte-editor')",'send and continue typing');
        }
        await command('Input.insertText',{text:'Borrador de foco QA'});
        await alerts("document.querySelector('#messageForm [data-fold-editor]').click()");
        await alerts("document.querySelector('#composerClosed button').click()");
        await waitFor("document.activeElement.matches('.zynko-rte-editor')&&document.querySelector('#messageInput').value==='Borrador de foco QA'",'unfold draft and focus');
        await alerts("getSelection().setBaseAndExtent(document.activeElement.firstChild,1,document.activeElement.firstChild,5)");
        await delay(100);
        for(const id of ['1','2']){
          await alerts("const link=[...document.querySelectorAll('.conversation')].find(a=>a.dataset.conversationId==="+JSON.stringify(id)+");link.focus();link.click()");
          await waitFor("document.querySelector('.chat').dataset.currentConversation==="+JSON.stringify(id)+"&&document.activeElement.matches('.zynko-rte-editor')",'draft round trip '+id).catch(async error=>{
            console.log(await evaluate("[location.search,document.querySelector('.chat').dataset.currentConversation,document.activeElement.tagName,document.activeElement.className,document.querySelector('#messageInput').value,getSelection().toString()]"),errors);
            throw error;
          });
        }
        await waitFor("getSelection().toString()==='orra'&&document.querySelector('#messageInput').value==='Borrador de foco QA'",'draft selection restored after thread change');
        if(evidence)await writeFile(join(evidence,'bandeja-foco-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        await alerts("const link=[...document.querySelectorAll('.conversation')].find(a=>a.dataset.conversationId==='1');link.focus();link.click()");
        await waitFor("document.querySelector('.chat').dataset.currentConversation==='1' && document.activeElement.matches('.zynko-rte-editor')",'return to first thread');
        await alerts("document.querySelector('#quickReplyBtn').click()");
        await waitFor("document.querySelector('.quick-reply-item')?.getClientRects().length",'quick reply visible');
        await alerts("document.querySelector('.quick-reply-item').click()");
        await waitFor("document.activeElement.matches('.zynko-rte-editor')&&document.activeElement.querySelector('b')?.textContent==='Respuesta QA'",'quick reply formatted and focused');
        await alerts("document.querySelector('#emojiBtn').click()");
        await waitFor("!!document.querySelector('.zy-symbols button[data-emoji]')",'emoji choices');
        await alerts("const b=document.querySelector('.zy-symbols button[data-emoji]');window.qaEmoji=b.dataset.emoji;b.click()");
        await waitFor("document.activeElement.matches('.zynko-rte-editor')&&document.querySelector('#messageInput').value.includes(qaEmoji)",'emoji and editor focus');
        await alerts("[...document.querySelectorAll('[data-message-id]')].find(row=>row.dataset.messageId==='1').querySelector('[data-message-action=menu]').click()");
        await waitFor("!document.querySelector('#inboxMessageContextMenu [data-message-action=reply]').hidden",'quote action available');
        await alerts("document.querySelector('#inboxMessageContextMenu [data-message-action=reply]').click()");
        await waitFor("document.activeElement.matches('.zynko-rte-editor')&&document.querySelector('#messageForm [name=quote_message_id]').value==='1'",'quote and editor focus');
        await alerts("document.querySelector('.inbox-browser-notification-sound').click()");
        await waitFor("document.querySelector('.inbox-browser-notification-sound').dataset.zynkoTooltip==='Activar sonido'",'mute incoming from header');
        await alerts("document.querySelector('.inbox-browser-notification-sound').click()");
        await waitFor("document.querySelector('.inbox-browser-notification-sound').dataset.zynkoTooltip==='Silenciar sonido'",'restore incoming from header');
        await alerts("window.peer=window.open('?page=inbox&conversation=2','_blank')");
        await waitFor("!!window.peer?.ZynkoInboxNotices",'peer notification controller');
        await delay(1000);
        await alerts("window.focusDraft=document.querySelector('#messageInput').value;document.querySelector('.zynko-rte-editor').focus()");
        await alerts("fetch('/__qa_session?mode=alerts',{headers:{'X-QA-Key':"+JSON.stringify(sessionKey)+"}})");
        await waitFor("(()=>{const k='zynko.inbox.alertLedger.'+ZynkoInboxNotices.scope;return Object.keys(JSON.parse(localStorage.getItem(k)||'{}')).length===2})()",'only one incoming and one handoff across tabs');
        await waitFor("(()=>{navigator.serviceWorker.ready.then(r=>r.getNotifications()).then(n=>window.received=n.filter(a=>a.tag.startsWith(ZynkoInboxNotices.scope+':')).map(a=>a.tag));return window.received?.length===2 && received.some(tag=>tag.includes(':handoff:'))})()",'real visual delivery and priority');
        await waitFor("document.querySelector('#messages').textContent.includes('QA event') && document.querySelector('#messageInput').value===focusDraft && document.activeElement.matches('.zynko-rte-editor')",'realtime message preserves draft and editor focus');
        console.log('OK complete Inbox bounds in six viewports/themes, saved preferences, notification permission, visual test, two tabs and tenant filtering');
        const request=code=>evaluate("(()=>{window.qaCode=null;"+code+".then(x=>window.qaCode=x);return true})()");
        await request("fetch('?page=dashboard&session_status=1',{method:'POST',body:new FormData()}).then(async r=>[r.status,(await r.json()).code])");
        await waitFor("JSON.stringify(window.qaCode)==='[403,\"CSRF_INVALID\"]' && !document.querySelector('.zynko-session-dialog')",'CSRF distinct from expiry');
        await evaluate("document.querySelector('#messageInput').value='Borrador local QA';window.qaEnded=0;document.addEventListener('zynko:session-ended',()=>window.qaEnded++);true");
        const fixture=mode=>"fetch('/__qa_session?mode="+mode+"',{headers:{'X-QA-Key':"+JSON.stringify(sessionKey)+"}}).then(r=>r.status)";
        expectedMaintenance=true;
        await request(fixture('maintenance-on'));
        await waitFor("window.qaCode===204",'maintenance enabled in isolated fixture');
        await request("fetch('?page=inbox&inbox_snapshot=1&conversation=1').then(r=>[r.status,r.headers.get('X-ZYNKO-Error'),r.headers.has('Retry-After')])");
        await waitFor("JSON.stringify(window.qaCode)==='[503,\"MAINTENANCE\",true]' && !ZynkoSession.ended",'maintenance distinct from expiry');
        await request(fixture('maintenance-off'));
        await waitFor("window.qaCode===204",'maintenance disabled in isolated fixture');
        expectedMaintenance=false;
        await command('Page.bringToFront');
        await waitFor('!document.hidden','foreground tab for session warning');
        await request(fixture('warn'));
        await waitFor("window.qaCode===204",'idle warning fixture');
        await evaluate("void ZynkoSession.check();true");
        await waitFor("Swal.getPopup()?.textContent.includes('Su sesión está por vencer')",'idle warning');
        await evaluate("Swal.getConfirmButton().click();true");
        await delay(350);
        await request("fetch('?page=dashboard&session_status=1').then(r=>r.json()).then(d=>d.remaining)");
        await waitFor("window.qaCode>1700",'valid explicit renewal within policy');
        await request(fixture('idle'));
        await waitFor("window.qaCode===204",'idle deadline and WebSocket authorization elapsed');
        await request("Promise.all([fetch('?page=inbox&conversation=2',{headers:{'X-ZYNKO-INBOX-NAV':'1'}}),fetch('channel-media.php?message_id=1'),fetch('?realtime_ticket=1'),peer.fetch('?page=inbox&inbox_snapshot=1&conversation=2')]).then(rs=>rs.map(r=>r.headers.get('X-ZYNKO-Error')))");
        await waitFor("window.qaCode?.every?.(v=>v==='SESSION_EXPIRED') && window.qaCode?.length===4",'canonical concurrent expiry responses');
        await waitFor("document.querySelectorAll('.zynko-session-dialog').length===1 && peer.document.querySelectorAll('.zynko-session-dialog').length===1 && qaEnded===1",'one dialog per tab');
        await waitFor("!document.querySelector('#realtimePill').textContent.includes('Tiempo real')",'expired WebSocket stopped');
        await waitFor("!document.querySelector('.zynko-session-dialog .zynko-workspace-close') && document.querySelector('.app').inert",'locked dialog without close control');
        await command('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await command('Input.dispatchMouseEvent',{type:'mousePressed',x:4,y:4,button:'left',clickCount:1});
        await command('Input.dispatchMouseEvent',{type:'mouseReleased',x:4,y:4,button:'left',clickCount:1});
        await waitFor("document.querySelectorAll('.zynko-expiry-dialog').length===1 && document.querySelector('.app').inert",'Escape and backdrop cannot dismiss expiry');
        for(const width of [1440,820,390])for(const theme of ['light','dark']){
            await command('Emulation.setDeviceMetricsOverride',{width,height:844,deviceScaleFactor:1,mobile:width===390});
            await evaluate("applyZynkoTheme('"+theme+"');true");
            await waitFor("(()=>{const d=document.querySelector('.zynko-expiry-dialog'),b=d.getBoundingClientRect();return b.width>=340&&b.width<=380&&b.left>=0&&b.top>=0&&b.right<=innerWidth&&b.bottom<=innerHeight&&d.scrollHeight<=d.clientHeight+1&&d.querySelector('h2').textContent==='Su sesión ha finalizado'&&d.querySelector('.zynko-expiry-brand').getBoundingClientRect().top>=b.top&&d.querySelector('.zynko-expiry-brand').getBoundingClientRect().right<=b.right&&!!d.querySelector('.zynko-expiry-brand img').naturalWidth})()",'expiry layout '+width+' '+theme);
            await delay(350);
            if(evidence)await writeFile(join(evidence,'sesion-expirada-'+width+'-'+theme+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        await evaluate("document.querySelector('.zynko-session-dialog .zynko-dialog-confirm').click();true");
        await waitFor("location.search.includes('page=login') && !!document.querySelector('[name=password]')",'real sign-in required');
        await evaluate(`(()=>{const f=document.querySelector('[name=password]').form;f.elements.email.value='inbox@example.invalid';f.elements.password.value=${JSON.stringify(password)};f.requestSubmit();return true})()`);
        await waitFor("location.search.includes('conversation=1') && document.querySelector('#messageInput')?.value==='Borrador local QA'",'same account route and decrypted draft');
        await request(fixture('change'));
        await waitFor("window.qaCode===204",'QA tenant context switch');
        await request("fetch('?page=inbox&conversation=1&inbox_snapshot=1').then(async r=>[r.status,(await r.json()).code])");
        await waitFor("JSON.stringify(window.qaCode)==='[409,\"SESSION_CHANGED\"]' && !!document.querySelector('.zynko-session-dialog')",'old context rejected before reading data');
        console.log('OK Edge real expiry, simultaneous HTTP, multiple tabs, WebSocket, encrypted draft, CSRF and tenant change');
    } else for (const [width, height, dark] of [[1440, 900, false], [820, 1024, false], [390, 844, true],[1440,900,true],[390,844,false],[820,1024,true]]) {
        await command('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width === 390 });
        await command('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: dark ? 'dark' : 'light' }] });
        await navigate('?page=chatbot#attention-policy');
        await waitFor("document.readyState==='complete' && document.querySelector('#attentionForm')?.getClientRects().length>0",'visible NIVO policy');
        await evaluate("document.querySelector('#attention-policy').scrollIntoView({block:'start'});true");
        await new Promise(resolve=>setTimeout(resolve,420));
        if(evidence){
            await mkdir(evidence,{recursive:true});
            await writeFile(join(evidence,'politica-'+width+(dark?'-oscuro':'')+'.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
        }
        if(!await evaluate("document.querySelector('#attentionForm').scrollWidth<=document.querySelector('#attentionForm').clientWidth+2"))throw Error('Policy overflow '+width+await evaluate("JSON.stringify(Array.from(document.querySelectorAll('#attentionForm *')).filter(n=>n.getBoundingClientRect().right>document.querySelector('#attentionForm').getBoundingClientRect().right+2).map(n=>[n.tagName,n.className,n.clientWidth]).slice(0,6))"));
        if(width===1440&&!dark){
            await evaluate("document.querySelector('#attentionForm [value=simulate]').click();true");
            await waitFor("document.querySelector('#attentionForm output')?.textContent.includes('NIVO')",'policy preview');
        }
        await navigate('?page=inbox&conversation=1');
        await waitFor(`Boolean(document.querySelector('#messages [data-message-id]') &&
            document.querySelector('#messageInput') && document.querySelector('#contactProfileForm') &&
            document.querySelector('.inbox-browser-notification-toggle') &&
            document.querySelector('.inbox-browser-notification-sound') &&
            document.querySelector('#messages [data-message-action="menu"]') &&
            document.querySelector('#messages').textContent.includes('QA entrada firmada') &&
            document.querySelector('#messages').textContent.includes('QA salida WhatsApp Business'))`, 'complete Inbox at ' + width);
        await waitFor("document.querySelectorAll('.conversation-scroll .conversation').length===10",'backend 10 rows');
        if (width === 1440 && !dark) {
            await evaluate("document.querySelector('[data-inbox-page=\"2\"]').click();true");
            await waitFor("document.querySelector('.conversation-scroll').dataset.page==='2'",'second page');
            await evaluate("document.querySelector('.conv-list .list-search').value='Paginación QA 23';document.querySelector('.conv-list .list-search').dispatchEvent(new Event('input'));true");
            await waitFor("document.querySelector('.conversation-scroll').dataset.total==='1' && document.querySelector('.conversation-scroll').textContent.includes('QA 23')",'server search');
            await evaluate("document.querySelector('.conv-list .clear-search').click();true");
            await waitFor("document.querySelectorAll('.conversation-scroll .conversation').length===10",'clear filter');
            await evaluate("document.querySelector('[data-attention-op=manual]').click();true");
            await waitFor("!!document.querySelector('[data-attention-op=resume]')",'pause');
            await evaluate("document.querySelector('[data-attention-op=resume]').click();true");
            await waitFor("!!document.querySelector('[data-attention-op=manual]')",'resume');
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
    if(!sessionKey&&!listOnly&&!mediaOnly){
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
    await navigate('?page=inbox&channel=messenger');
    await waitFor("document.querySelector('[data-attention-op=profile]') && document.querySelector('.chat-identity b').textContent==='Nombre de agente'",'Messenger identity');
    if(evidence)await writeFile(join(evidence,'messenger-1440.png'),Buffer.from((await command('Page.captureScreenshot',{format:'png'})).data,'base64'));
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
    }
    if(errors.length)throw Error(errors.join('\n'));
} catch (error) {
    if(!['QA_MEDIA_COMPLETE','QA_EVENTS_COMPLETE','QA_NAVIGATION_COMPLETE','QA_THREADS_CATALOG_COMPLETE','QA_MAIL_CENTER_COMPLETE','QA_EMAIL_API_VISUAL_COMPLETE','QA_NIVO_PRESENCE_COMPLETE','QA_NIVO_UNIVERSAL_COMPLETE','QA_WEBCHAT_UNIVERSAL_COMPLETE','QA_CLIENTS_COMMERCIAL_COMPLETE','QA_WHATSAPP_FACTOR_COMPLETE','QA_INLINE_COMPOSER_COMPLETE','QA_PREMIUM_LAYOUT_COMPLETE'].includes(error.message)){console.error(error);process.exitCode=1;}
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
    await rm(profile, { recursive: true, force: true, maxRetries: 10, retryDelay: 300 });
}
// Some Edge builds leave the DevTools socket referenced after closing the browser.
if(nivoPresence||nivoUniversal||webchatUniversal||clientsCommercial||whatsAppFactor||inlineComposer||inboxViewsVisual||premiumLayout)process.exit(process.exitCode??0);
