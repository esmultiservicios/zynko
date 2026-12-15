(() => {
 const session=window.ZYNKO_SESSION;
 if(!session?.context||!window.Swal)return;
 const t=(es,en)=>document.documentElement.lang==='en'?en:es;
 const nativeFetch=window.fetch.bind(window);
 const personalPages=new Set(['dashboard','inbox','channels','webchat','users','companies','chatbot','automations','integrations','billing','email','settings','onboarding','surveys','documentation','logs','security','incidents']);
 const filters=['conversation','channel','assignment','priority','category','state','attention','installation','tab','section'];
 const errors=new Set(['SESSION_EXPIRED','SESSION_CHANGED']);
 const storageKey='zynko.session.return';
 const broadcastKey='zynko.session.ended';
 const rememberFor=15*60*1000;
 let problem='',warned=false,deadline=Date.now()+Number(session.remaining)*1000,timer=0;
 window.ZynkoSession={get ended(){return !!problem;}};

 function currentRoute(){
   const current=new URL(location.href);
   const page=current.searchParams.get('page');
   const path=new URL(location.pathname,location.origin);
   path.searchParams.set('page',personalPages.has(page)?page:'dashboard');
   for(const key of filters){
     const value=current.searchParams.get(key);
     if(value&&/^[a-z0-9_.-]{1,64}$/i.test(value))path.searchParams.set(key,value);
   }
   const selected=document.querySelector('.chat[data-current-conversation]')?.dataset.currentConversation;
   if(page==='inbox'&&selected&&/^\d+$/.test(selected))path.searchParams.set('conversation',selected);
   if(/^#[a-z0-9_-]{1,90}$/i.test(current.hash))path.hash=current.hash;
   return path.pathname+path.search+path.hash;
 }
 const readResume=()=>{
   try{return JSON.parse(sessionStorage.getItem(storageKey)||'null');}catch{return null;}
 };
 function discard(){try{sessionStorage.removeItem(storageKey);}catch{}}
 function asBytes(hex){return Uint8Array.from(hex.match(/../g)||[],x=>parseInt(x,16));}
 function asHex(bytes){return Array.from(bytes,v=>v.toString(16).padStart(2,'0')).join('');}
 const draftKey=()=>crypto.subtle.importKey('raw',asBytes(session.draftKey),'AES-GCM',false,['encrypt','decrypt']);
 const bindDraft=record=>new TextEncoder().encode(JSON.stringify([record.scope,record.route,record.until]));
 async function saveResume(){
   if(!session.scope)return;
   const record={scope:session.scope,route:currentRoute(),until:Date.now()+rememberFor};
   const plain=document.querySelector('#messageInput')?.value;
   const cid=String(document.querySelector('.chat[data-current-conversation]')?.dataset.currentConversation||'');
   if(plain&&plain.length<=40000&&cid&&session.draftKey&&window.crypto?.subtle){
     try{
       const iv=crypto.getRandomValues(new Uint8Array(12));
       const data=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:bindDraft(record)},await draftKey(),new TextEncoder().encode(JSON.stringify({cid,plain})));
       record.iv=asHex(iv);
       record.encrypted=asHex(new Uint8Array(data));
     }catch{}
   }
   try{sessionStorage.setItem(storageKey,JSON.stringify(record));}catch{}
 }
 async function restoreResume(){
   const record=readResume();
   if(!record)return;
   const target=new URL(record.route||'?',location.href);
   if(!session.scope||record.scope!==session.scope||record.until<Date.now()
      ||target.origin!==location.origin||target.pathname!==location.pathname
      ||!personalPages.has(target.searchParams.get('page'))){discard();return;}
   if(currentRoute()!==target.pathname+target.search+target.hash){
     if(record.redirected){discard();return;}
     try{sessionStorage.setItem(storageKey,JSON.stringify({...record,redirected:true}));}catch{discard();return;}
     location.replace(target);
     return;
   }
   discard();
   if(!record.encrypted||!session.draftKey||!window.crypto?.subtle)return;
   try{
     const clear=await crypto.subtle.decrypt({name:'AES-GCM',iv:asBytes(record.iv),additionalData:bindDraft(record)},await draftKey(),asBytes(record.encrypted));
     const draft=JSON.parse(new TextDecoder().decode(clear));
     const chat=document.querySelector('.chat[data-current-conversation]');
     const form=chat?.querySelector('#messageForm');
     if(!form||String(chat.dataset.currentConversation)!==draft.cid)return;
     const field=form.querySelector('#messageInput');
     const editor=form.querySelector('.zynko-rte-editor');
     if(!field||field.value)return;
     field.value=draft.plain;
     if(field.zynkoRender)field.zynkoRender();else if(editor){editor.textContent=draft.plain;editor.dispatchEvent(new Event('input',{bubbles:true}));}
     else field.dispatchEvent(new Event('input',{bubbles:true}));
   }catch{}
 }

 function sessionProblem(code,announce=true){
   if(problem)return;
   problem=code;
   clearTimeout(timer);
   document.body.dataset.zynkoSessionEnded=code;
   const application=document.querySelector('.app');
   if(application){application.inert=true;application.setAttribute('aria-hidden','true');}
   if(announce){
     try{localStorage.setItem(broadcastKey,JSON.stringify({context:session.context,code,at:Date.now()}));}catch{}
   }
   document.dispatchEvent(new CustomEvent('zynko:session-ended',{detail:{code}}));
   const expired=code==='SESSION_EXPIRED';
   const copy=document.createElement('div');
   copy.className='zynko-session-copy';
   const line=text=>{const p=document.createElement('p');p.textContent=text;copy.appendChild(p);return p;};
   if(expired){
     line(t('Por su seguridad, vuelva a iniciar sesión para continuar trabajando.','For your security, sign in again to continue working.'));
     const notice=document.createElement('div');
     notice.className='zynko-expiry-notice';
     notice.innerHTML='<i class="fa-solid fa-circle-info" aria-hidden="true"></i><div><strong></strong><p></p></div>';
     notice.querySelector('strong').textContent=t('Sus conversaciones están seguras','Your conversations are safe');
     notice.querySelector('p').textContent=t('Podrá regresar después de verificar su identidad.','You can return after verifying your identity.');
     copy.append(notice);
   }else{
     line(t('La cuenta o empresa activa cambió en otra pestaña.','The active account or company changed in another tab.'));
     line(t('Abra la sesión actual para continuar.','Open the current session to continue.')).classList.add('zynko-session-instruction');
     line(t('Sus mensajes guardados y conversaciones no se han perdido.','Your saved messages and conversations have been kept.'));
   }
   Swal.close?.();
   void Swal.fire({
     title:expired?t('Su sesión ha finalizado','Your session has ended'):t('La sesión cambió','Session changed'),
     width:expired?360:768,
     workspace:expired?undefined:{icon:'fa-solid fa-shield-halved',subtitle:t('Seguridad de ZYNKO','ZYNKO security'),closeButton:false},
     html:copy,customClass:{popup:expired?'zynko-session-dialog zynko-expiry-dialog':'zynko-session-dialog'},
     allowOutsideClick:false,allowEscapeKey:false,showCloseButton:false,
     didOpen:expired?popup=>{
       const header=document.createElement('div');
       header.className='zynko-expiry-brand';
       header.innerHTML='<span><img src="assets/img/favicon.svg" alt="" width="22" height="22">ZYNKO</span><i class="fa-solid fa-lock" aria-hidden="true"></i>';
       const shield=document.createElement('div');
       shield.className='zynko-expiry-shield';
       shield.innerHTML='<i class="fa-solid fa-shield-halved" aria-hidden="true"></i>';
       popup.prepend(header,shield);
       const footer=document.createElement('div');
       footer.className='zynko-expiry-footer';
       const company=document.createElement('strong');
       company.textContent='ES MULTISERVICIOS';
       footer.append(t('Protegido por ','Protected by '),company);
       popup.append(footer);
     }:undefined,
     confirmButtonIcon:'fa-solid fa-right-to-bracket',
     confirmButtonText:expired?t('Iniciar sesión nuevamente','Sign in again'):t('Abrir sesión actual','Open current session'),
     preConfirm:expired?saveResume:undefined
   }).then(result=>{
     if(result.isConfirmed)location.assign(expired?'?page=login&fresh=1&session_expired=1':'?page=dashboard');
   });
 }
 window.addEventListener('storage',event=>{
   if(event.key!==broadcastKey||!event.newValue)return;
   try{
     const entry=JSON.parse(event.newValue);
     if(entry.context===session.context&&errors.has(entry.code))sessionProblem(entry.code,false);
   }catch{}
 });

 function plan(remaining){
   if(problem||!Number.isFinite(remaining)||remaining<0)return;
   const next=Date.now()+remaining*1000;
   if(next>deadline+15000)warned=false;
   deadline=next;
   clearTimeout(timer);
   timer=setTimeout(check,Math.max(1000,deadline-Date.now()-(warned?0:120000)));
 }
 let checking=false;
 async function check(){
   if(problem||checking||document.hidden)return;
   checking=true;
   try{
     const response=await fetch('?page=dashboard&session_status=1',{cache:'no-store',credentials:'same-origin'});
     if(!response.ok){
       if(!problem){
         const retry=Number(response.headers.get('Retry-After'));
         timer=setTimeout(check,Math.max(15000,Number.isFinite(retry)?retry*1000:0));
       }
       return;
     }
     const data=await response.json();
     if(!warned&&data.remaining<=120&&!Swal.getPopup?.()){
       warned=true;
       void Swal.fire({
         title:t('Su sesión está por vencer','Your session is about to expire'),
         text:t('Puede continuar si su sesión sigue dentro del tiempo permitido.','You can continue while your session is still within the allowed time.'),
         workspace:{icon:'fa-solid fa-shield-halved',subtitle:t('Seguridad de ZYNKO','ZYNKO security')},
         confirmButtonText:t('Continuar trabajando','Keep working'),confirmButtonIcon:'fa-solid fa-arrow-rotate-right',
         cancelButtonText:t('Cerrar aviso','Close warning'),showCancelButton:true
       }).then(async result=>{
         if(!result.isConfirmed||problem)return;
         const body=new FormData();
         body.set('csrf',document.querySelector('meta[name="zynko-identity-csrf"]')?.content||'');
         try{await fetch('?page=dashboard&session_status=1',{method:'POST',body,credentials:'same-origin'});}catch{}
       });
     }
     plan(data.remaining);
   }catch{
     if(!problem)timer=setTimeout(check,15000);
   }finally{checking=false;}
 }
 window.ZynkoSession.check=check;
 window.addEventListener('online',check);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&deadline-Date.now()<=120000)void check();});

 const activeRequests=new Set();
 let rotatingSession=null;
 const sessionRequest=async (input,options,transport=nativeFetch)=>{
   const request=input instanceof Request?input:null;
   const url=new URL(request?.url||input,location.href);
   const isAdmin=url.origin===location.origin&&(url.pathname===location.pathname
     ||['index.php','channel-media.php'].some(path=>url.pathname===location.pathname.replace(/[^/]*$/,path)));
   if(!isAdmin)return transport(input,options);
   const reauthenticate=url.searchParams.get('page')==='security'
     &&options?.body instanceof FormData&&options.body.get('action')==='security_reauthenticate';
   // Finish old-cookie requests before PHP rotates and removes the old session.
   while(rotatingSession)await rotatingSession;
   let finishRotation;
   if(reauthenticate&&!problem){
     rotatingSession=new Promise(resolve=>{finishRotation=resolve;});
     await Promise.allSettled(activeRequests);
   }
   try{
     return await sendSessionRequest(input,options,transport,request,reauthenticate);
   }finally{
     if(finishRotation){rotatingSession=null;finishRotation();}
   }
 };
 const sendSessionRequest=async (input,options,transport,request,reauthenticate)=>{
   if(problem)return new Response(JSON.stringify({ok:false,code:problem,message:t('Vuelve a iniciar sesión.','Sign in again.')}),{
     status:problem==='SESSION_CHANGED'?409:401,headers:{'Content-Type':'application/json','X-ZYNKO-Error':problem}
   });
   const headers=new Headers(options?.headers||request?.headers);
   const requestedContext=session.context;
   headers.set('X-ZYNKO-Session-Context',requestedContext);
   const pending=transport(input,{...options,headers});
   activeRequests.add(pending);
   let response;
   try{response=await pending;}finally{activeRequests.delete(pending);}
   const code=response.headers.get('X-ZYNKO-Error');
   if(errors.has(code)){
     if(requestedContext===session.context)sessionProblem(code);
   }else if(response.ok&&reauthenticate){
     const payload=await response.clone().json().catch(()=>null);
     const rotation=payload?.session_rotation;
     if(payload?.ok&&rotation?.previous===requestedContext&&session.context===requestedContext
       &&/^[a-f0-9]{64}$/.test(rotation.context))session.context=rotation.context;
   }
   if(!errors.has(code)){
     const remaining=response.headers.get('X-ZYNKO-Session-Remaining');
     if(remaining!==null)plan(Number(remaining));
   }
   return response;
 };
 window.ZynkoSession.request=sessionRequest;
 window.fetch=(input,options)=>sessionRequest(input,options);
 plan(Number(session.remaining));
 document.addEventListener('DOMContentLoaded',restoreResume,{once:true});
})();
