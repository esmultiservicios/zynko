function zynkoInboxAttachments(message) {
 const raw=message?.media_json;
 if(Array.isArray(raw))return raw;
 try{const assets=JSON.parse(raw||'[]');return Array.isArray(assets)?assets:[]}catch(_){return []}
}
function zynkoInboxDocument(message) {
 for(const asset of zynkoInboxAttachments(message)){
   if(!asset||typeof asset!=='object')continue;
   const pdf=String(asset.mime||'').toLowerCase()==='application/pdf';
   if(pdf||asset.provider_type==='document'||message.type==='document')return {pdf};
 }
 return null;
}
const app=document.querySelector('.app');
// Keep section history on the same document so unsaved form fields survive.
const zynkoSectionHistory=(resolve,show)=>{
  const sync=()=>show(resolve(location.hash.slice(1)));
  window.addEventListener('hashchange',sync);
  window.addEventListener('popstate',sync);
  window.addEventListener('pageshow',event=>{if(event.persisted)sync();});
  sync();
  return key=>{
    if(location.hash!=='#'+key)history.pushState(history.state,'','#'+key);
    sync();
    window.dispatchEvent(new Event('zynko:sectionchange'));
  };
};
const zynkoUiLang=(es,en)=>document.documentElement.lang==='en'?en:es;
function renderAttention(button,state){
   if(!button||!state)return;
   const {paused,allowed}=state;
   button.dataset.attentionOp=paused?'resume':'manual';
   button.querySelector('span').textContent=paused?zynkoUiLang('Reactivar','Resume'):zynkoUiLang('Pausar','Pause');
   button.querySelector('i').className='fa-solid '+(paused?'fa-play':'fa-pause');
   button.parentElement.querySelector('[data-attention-status]').textContent=paused?zynkoUiLang('En pausa','Paused'):allowed?zynkoUiLang('Activo','Active'):zynkoUiLang('Inactivo','Inactive');
}


let zynkoPauseUntil=0;
const zynkoRetryDelay=()=>Math.max(0,zynkoPauseUntil-Date.now());
function zynkoObserveRetry(response){
  const header=response.headers.get('Retry-After');
  if(response.status!==503||!header)return;
  const seconds=/^\d+$/.test(header)?Number(header):(Date.parse(header)-Date.now())/1000;
  if(Number.isFinite(seconds))zynkoPauseUntil=Math.max(zynkoPauseUntil,Date.now()+Math.max(1000,seconds*1000));
}

// Retry only operations the server explicitly stopped at its identity gate.
let zynkoIdentityDialog=null;
async function zynkoAuthenticatedFetch(url,options,transport){
  const request=(target,init)=>transport
    ? (window.ZynkoSession?.request?.(target,init,transport)??transport(target,init))
    : fetch(target,init);
  const local=new URL(url,location.href).origin===location.origin;
  const token=document.querySelector('meta[name="zynko-identity-csrf"]')?.content;
  if(!local||!token||!(options.body instanceof FormData))return request(url,options);
  const headers=new Headers(options.headers);
  headers.set('X-ZYNKO-Identity-CSRF',token);
  const requestOptions={...options,headers};
  const response=await request(url,requestOptions);
  if(response.headers.get('X-ZYNKO-Identity-Required')!=='1'||!window.Swal)return response;
  const data=(await response.clone().json()).data;
  if(!data?.reauth_required)return response;
  if(!zynkoIdentityDialog){
    zynkoIdentityDialog=zynkoConfirmOperationIdentity(data,token).finally(()=>{zynkoIdentityDialog=null;});
  }
  if(!await zynkoIdentityDialog){
    return new Response(JSON.stringify({ok:false,message:zynkoUiLang('Operación cancelada.','Action canceled.')}),{
      headers:{'Content-Type':'application/json'}
    });
  }
  return request(url,requestOptions);
}

async function zynkoConfirmOperationIdentity(data,csrf){
  const fields=document.createElement('div');
  fields.className='settings-grid';
  const input=(label,name,attributes)=>{
    const group=document.createElement('label');
    group.className='field full';
    group.textContent=label;
    const field=document.createElement('input');
    field.name=name;
    field.required=true;
    for(const [key,value] of Object.entries(attributes))field.setAttribute(key,value);
    group.append(field);
    fields.append(group);
    return field;
  };
  const password=input(zynkoUiLang('Contraseña actual','Current password'),'current_password',{type:'password',autocomplete:'current-password'});
  const factor=data.requires_factor?input(zynkoUiLang('Código de autenticación o recuperación','Authentication or recovery code'),'verification_code',{type:'text',autocomplete:'one-time-code',maxlength:'35'}):null;
  const result=await Swal.fire({
    title:zynkoUiLang('Confirmar identidad','Confirm identity'),
    workspace:{icon:'fa-solid fa-user-shield',subtitle:zynkoUiLang('Autoriza la operación en curso.','Authorize the current operation.')},
    html:fields,showCancelButton:true,allowOutsideClick:false,showLoaderOnConfirm:true,
    didOpen:()=>password.focus({preventScroll:true}),
    confirmButtonText:zynkoUiLang('Confirmar y continuar','Confirm and continue'),
    cancelButtonText:zynkoUiLang('Cancelar','Cancel'),
    preConfirm:async()=>{
      for(const field of [password,factor].filter(Boolean)){
        if(!field.value){field.focus();Swal.showValidationMessage(zynkoUiLang('Completa los campos obligatorios.','Complete the required fields.'));return false;}
      }
      const body=new FormData();
      body.set('action','security_reauthenticate');
      body.set('csrf',csrf);
      body.set('current_password',password.value);
      if(factor)body.set('verification_code',factor.value);
      const response=await fetch('?page=security',{method:'POST',body,headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'});
      const result=await response.json();
      if(!result.ok){Swal.showValidationMessage(result.message||zynkoUiLang('No se pudo confirmar la identidad.','Identity confirmation failed.'));password.focus({preventScroll:true});password.select();return false;}
      return true;
    },
    willClose:()=>{password.value='';if(factor)factor.value='';}
  });
  return result.isConfirmed===true;
}

const zynkoInboxRanges=new WeakMap();
document.addEventListener('selectionchange',()=>{
  const editor=document.querySelector('#messageForm .zynko-rte-editor'),selection=getSelection();
  if(editor&&selection?.rangeCount&&editor.contains(selection.getRangeAt(0).commonAncestorContainer))
    zynkoInboxRanges.set(editor,selection.getRangeAt(0).cloneRange());
});
window.ZynkoFocusInboxEditor=({automatic=false,end=false,bookmark,form=document.getElementById('messageForm')}={})=>{
  if(!form?.isConnected||form.hidden||window.ZynkoSession?.ended||
     document.querySelector('.modal-shell.open,.zynko-dialog-overlay')||
     (automatic&&(!matchMedia('(min-width:761px) and (any-pointer:fine)').matches||
       document.activeElement.closest('input,select,textarea,[contenteditable],.select2-container,[role=dialog],.info'))))return;
  const editor=form.querySelector('.zynko-rte-editor[contenteditable=true]');
  if(!editor?.getClientRects().length||editor.closest('[inert]'))return;
  const selection=getSelection();
  const live=selection?.rangeCount?selection.getRangeAt(0):null;
  const range=end?null:(live&&editor.contains(live.commonAncestorContainer)?live.cloneRange():zynkoInboxRanges.get(editor));
  editor.focus({preventScroll:true});
  if(!selection)return;
  const caret=range&&editor.contains(range.commonAncestorContainer)?range:document.createRange();
  if(bookmark){
    const point=offset=>{
      const walker=document.createTreeWalker(editor,NodeFilter.SHOW_TEXT);
      let node;
      while((node=walker.nextNode())){
        if(offset<=node.length)return [node,offset];
        offset-=node.length;
      }
      return [editor,editor.childNodes.length];
    };
    caret.setStart(...point(bookmark[0]));caret.setEnd(...point(bookmark[1]));
  }else if(caret!==range){caret.selectNodeContents(editor);caret.collapse(false);}
  selection.removeAllRanges();selection.addRange(caret);
};
document.addEventListener('DOMContentLoaded',()=>{
  if(document.body.classList.contains('page-inbox'))requestAnimationFrame(()=>window.ZynkoFocusInboxEditor({automatic:true}));
}, {once:true});

// Limpia solo el texto del envío confirmado.
function zynkoClearSentMessage(input,sentBody){
  if(!input||input.value.trim()!==sentBody)return;
  const shell=input.closest('.zynko-rte-shell');
  const editor=shell?.querySelector('.zynko-rte-editor');
  input.value = '';
  if (editor) editor.replaceChildren();
  const count = shell?.querySelector('.zynko-rte-count');
  if (count) count.textContent = zynkoUiLang('0 caracteres','0 characters');
  input.dispatchEvent(new Event('input', {bubbles: true}));

}

// Preferencias de interfaz por usuario: la BD es la fuente principal; localStorage queda como cache/fallback para carga inmediata.
const zynkoUiPrefs=(()=>{
  const server=(window.ZYNKO_UI_PREFS&&typeof window.ZYNKO_UI_PREFS==='object')?window.ZYNKO_UI_PREFS:{};
  const legacy={
    'sidebar.hidden':'zynko.sidebar.hidden',
    'sidebar.collapsed':'zynko.sidebar.collapsed',
    'directory.users':'zynko.directory.view.users',
    'directory.companies':'zynko.directory.view.companies',
    'directory.billing':'zynko.directory.view.billing'
  };
  const saveRemote=(key,value)=>{try{const fd=new FormData();fd.append('action','ui_preference');fd.append('csrf',document.querySelector('meta[name=zynko-identity-csrf]')?.content||'');fd.append('key',key);fd.append('value',String(value));zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd}).catch(()=>{});}catch(_){}};
  const get=(key,fallback='')=>{
    if(Object.prototype.hasOwnProperty.call(server,key)){const v=String(server[key]);try{if(legacy[key])localStorage.setItem(legacy[key],v)}catch(_){}return v;}
    try{const lk=legacy[key];const cached=lk?localStorage.getItem(lk):null;if(cached!==null){server[key]=cached;setTimeout(()=>saveRemote(key,cached),0);return cached;}}catch(_){}
    return fallback;
  };
  const set=(key,value)=>{const v=String(value);server[key]=v;try{if(legacy[key])localStorage.setItem(legacy[key],v)}catch(_){}saveRemote(key,v);return v;};
  return {get,set};
})();
window.ZynkoUiPrefs=zynkoUiPrefs;
document.querySelector('#menu')?.addEventListener('click',()=>app.classList.toggle('menu-open'));
const applyZynkoTheme=(theme)=>{const t=theme||'system';const dark=t==='dark'||(t==='system'&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.classList.toggle('theme-dark',dark);document.body.classList.toggle('dark',dark);localStorage.setItem('zynko.theme',t);localStorage.setItem('theme',dark?'dark':'light');};
applyZynkoTheme(window.ZYNKO_THEME||localStorage.getItem('zynko.theme')||'system');
document.querySelector('#theme')?.addEventListener('click',async()=>{const current=localStorage.getItem('zynko.theme')||window.ZYNKO_THEME||'system';const next=current==='dark'?'light':'dark';applyZynkoTheme(next);try{const fd=new FormData();fd.append('action','theme_preference');fd.append('theme',next);await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});}catch(_){}});
if(window.matchMedia){matchMedia('(prefers-color-scheme: dark)').addEventListener?.('change',()=>{if((localStorage.getItem('zynko.theme')||'system')==='system')applyZynkoTheme('system')});}
const sm=document.querySelector('#searchModal'); const openSearch=()=>{
  if(!sm)return;
  sm.classList.add('open');
  sm.querySelector('#commandSearch')?.focus();
}; const closeSearch=()=>sm?.classList.remove('open');
document.querySelector('#globalSearch')?.addEventListener('click',openSearch); document.querySelector('#closeSearch')?.addEventListener('click',closeSearch);
document.addEventListener('keydown',e=>{if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){e.preventDefault();openSearch()} if(e.key==='Escape')closeSearch()});
document.querySelector('#language')?.addEventListener('change',e=>{location.href='?action=lang&lang='+encodeURIComponent(e.target.value)});
const zynkoSelectIcon=item=>{
  const {icon,tone}={...item.element?.parentElement?.dataset,...item.element?.dataset};
  if(!icon||!/^fa-[a-z0-9-]+$/.test(icon))return item.text;
  const row=document.createElement('span'),glyph=document.createElement('i'),label=document.createElement('span');
  row.className='zynko-select-icon-option';
  glyph.className='fa-solid '+icon+' zynko-semantic-icon';
  glyph.dataset.tone=tone||'slate';
  glyph.setAttribute('aria-hidden','true');
  label.textContent=item.text;
  row.append(glyph,label);
  return jQuery(row);
};
window.ZynkoSearchSelects=(root=document)=>{if(!window.jQuery||!jQuery.fn.select2)return;jQuery(root).find('select:not(.no-select2):not(.zynko-rte-format)').each(function(){const $el=jQuery(this);if(this.id==='client360CategorySelect'||this.closest('.zynko-rte-toolbar,.legal-editor-toolbar,.quick-rte-toolbar')||$el.hasClass('select2-hidden-accessible'))return;const parent=this.closest('.modal-shell,.zynko-dialog-overlay,dialog');const flagTemplate=item=>{if(!item.element?.dataset.flag)return item.text;const code=item.element.dataset.flag;if(!/^[A-Z]{2}$/.test(code))return item.text;const row=document.createElement('span');row.className='zynko-country-option';const flag=document.createElement('span');flag.className='zynko-country-flag flag-'+code;flag.setAttribute('aria-hidden','true');const label=document.createElement('span');label.textContent=item.text;row.append(flag,label);return jQuery(row)};$el.select2({...(this.classList.contains('inbox-country-select')?{templateResult:flagTemplate,templateSelection:item=>{const row=flagTemplate(item);if(this.id==='inboxNewCountry'&&item.element?.dataset.dial&&typeof row!=='string'){row.find('span').last().text(item.element.value+' +'+item.element.dataset.dial);}return row;}}:{}),...(this.hasAttribute('data-select2-icons')?{templateResult:zynkoSelectIcon,templateSelection:zynkoSelectIcon}:{}),width:'100%',minimumResultsForSearch:0,dropdownAutoWidth:false,...(parent?{dropdownParent:jQuery(parent)}:{})});$el.on('select2:select.zynkoNative select2:unselect.zynkoNative',()=>this.dispatchEvent(new Event('change',{bubbles:true})));});};window.ZynkoSearchSelects();document.documentElement.classList.remove('select2-preload');if(window.jQuery&&jQuery.fn.select2){new MutationObserver(records=>{for(const rec of records){for(const node of rec.addedNodes){if(!(node instanceof Element))continue;if(node.matches('select:not(.no-select2):not(.zynko-rte-format):not(.select2-hidden-accessible)'))window.ZynkoSearchSelects(node.parentElement);else if(node.querySelector('select:not(.no-select2):not(.zynko-rte-format):not(.select2-hidden-accessible)'))window.ZynkoSearchSelects(node);}}}).observe(document.body,{childList:true,subtree:true});}
document.querySelectorAll('.upload-zone').forEach(zone=>{const input=zone.querySelector('input[type=file]'); if(!input)return; zone.addEventListener('click',e=>{if(e.target!==input)input.click()}); zone.addEventListener('dragover',e=>{e.preventDefault();zone.classList.add('drag')}); zone.addEventListener('dragleave',()=>zone.classList.remove('drag')); zone.addEventListener('drop',e=>{e.preventDefault();zone.classList.remove('drag');if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;zone.querySelector('small').textContent=e.dataTransfer.files[0].name}}); zone.addEventListener('paste',e=>{const f=[...e.clipboardData.files];if(f.length){const dt=new DataTransfer();f.forEach(x=>dt.items.add(x));input.files=dt.files;zone.querySelector('small').textContent=f[0].name}}); input.addEventListener('change',()=>{if(input.files[0])zone.querySelector('small').textContent=input.files[0].name});});
// ZYNKO navigation preference: double click the menu button to hide/show the sidebar completely.
(()=>{const b=document.getElementById('menu');if(!b)return;const prefKey='sidebar.hidden';const apply=()=>document.body.classList.toggle('sidebar-hidden',zynkoUiPrefs.get(prefKey,'0')==='1');apply();b.addEventListener('dblclick',e=>{e.preventDefault();const next=document.body.classList.contains('sidebar-hidden')?'0':'1';zynkoUiPrefs.set(prefKey,next);apply();});})();

// ZYNKO Realtime: authenticated WebSocket with automatic reconnection.
(()=>{
  const cfg=window.ZYNKO_REALTIME;if(!cfg?.url||!cfg?.token)return;
  let ws=null,retry=1000,timer=0,stopped=false,connecting=false,initialToken=cfg.token;
  const emit=(name,detail)=>document.dispatchEvent(new CustomEvent(name,{detail}));
  const schedule=()=>{
    if(stopped||timer||window.ZynkoSession?.ended)return;
    timer=setTimeout(()=>{timer=0;connect();},Math.max(retry,zynkoRetryDelay()));
    retry=Math.min(retry*2,15000);
  };
  const connect=async()=>{
    if(stopped||ws||connecting||window.ZynkoSession?.ended)return;
    if(zynkoRetryDelay()){schedule();return;}
    clearTimeout(timer);timer=0;
    connecting=true;
    try{
      let token=initialToken;
      initialToken=null;
      if(!token){
        const response=await fetch('?realtime_ticket=1',{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{'X-ZYNKO-AJAX':'1'}});
        zynkoObserveRetry(response);
        if(response.status===401||response.status===403){stopped=true;return;}
        if(!response.ok)throw new Error('Realtime unavailable');
        ({token}=await response.json());
      }
      if(stopped||!token)return;
      const target=new URL(cfg.url,location.href);
      ws=new WebSocket(target.href,['zynko.v2','ticket.'+token]);
    }catch(_){schedule();return;}finally{connecting=false;}
    const socket=ws;
    socket.addEventListener('open',()=>{retry=1000;emit('zynko:realtime-status',{connected:true});emit('zynko:realtime-resync',{reason:'socket-open'});});
    socket.addEventListener('message',e=>{
      try{const m=JSON.parse(e.data);if(m.type==='event')emit('zynko:realtime',m);else emit('zynko:realtime-message',m);}catch(_){}
    });
    socket.addEventListener('close',async e=>{
      ws=null;emit('zynko:realtime-status',{connected:false});
      if(e.code===1008)await window.ZynkoSession?.check();
      schedule();
    });
    socket.addEventListener('error',()=>socket.close());
  };
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)connect();});
  document.addEventListener('zynko:session-ended',()=>{
    stopped=true;clearTimeout(timer);timer=0;ws?.close(1000);
  });
  window.addEventListener('online',connect);
  window.addEventListener('pagehide',()=>{stopped=true;clearTimeout(timer);timer=0;ws?.close();});
  window.addEventListener('pageshow',()=>{stopped=false;connect();});
  connect();
})();

// ZYNKO premium shell + functional controls
(()=>{
 const $=(s,c=document)=>c.querySelector(s), $$=(s,c=document)=>[...c.querySelectorAll(s)];
 const post=async(form)=>{const fd=form instanceof FormData?form:new FormData(form);const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json();};
 const bindAjax=(sel,after,before)=>$$(sel).forEach(f=>f.addEventListener('submit',async e=>{e.preventDefault();const btn=e.submitter||$('button[type=submit],button:not([type])',f);if(btn?.disabled)return;if(btn){btn.disabled=true;btn.dataset.old=btn.innerHTML;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…'}try{if(before&&!(await before(f)))return;const j=await post(f);showNotify(j.ok?'success':'error',j.ok?'Listo':'No se pudo completar',j.message);if(j.ok&&after)after(j,f);}catch(x){showNotify('error','Error','No fue posible procesar la solicitud.');}finally{if(btn){btn.disabled=false;btn.innerHTML=btn.dataset.old||'Guardar'}}}));
 // The document bootstraps the saved rail state before painting. Keep the control in sync.
 const collapse=$('#sideCollapse');
 const syncRail=()=>{
   const collapsed=document.body.classList.contains('sidebar-collapsed');
   const compact=collapsed&&matchMedia('(min-width:761px)').matches&&!document.body.classList.contains('zynko-phone');
   const label=collapsed?zynkoUiLang('Expandir menú','Expand menu'):zynkoUiLang('Contraer menú','Collapse menu');
   collapse?.setAttribute('aria-expanded',String(!collapsed));
   collapse?.setAttribute('aria-label',label);
   if(collapse)collapse.title=label;
   document.querySelectorAll('[data-sidebar-tooltip]').forEach(item=>{
     if(compact){
       item.tabIndex=0;
       item.setAttribute('role','img');
       item.setAttribute('aria-label',item.title);
     }else{
       item.removeAttribute('tabindex');
       item.removeAttribute('role');
       item.removeAttribute('aria-label');
     }
   });
 };
 syncRail();
 window.addEventListener('resize',syncRail);
 collapse?.addEventListener('click',()=>{
   const collapsed=document.body.classList.toggle('sidebar-collapsed');
   zynkoUiPrefs.set('sidebar.collapsed',collapsed?'1':'0');
   syncRail();
 });

 // A single disclosure controller for mouse, touch and keyboard.
 const fly=$('#flyout'),nav=$('#sidebar nav');
 let anchor=null,closeTimer=0;
 const linksFor=link=>window.ZYNKO_MENUS?.[link?.dataset.menu]||[];
 const menuLink=target=>target instanceof Element?target.closest('#sidebar nav a[data-menu]'):null;
 const syncFlyoutLocation=()=>fly?.querySelectorAll('a').forEach(item=>{
       const target=new URL(item.href),current=new URL(location.href);
       const queryMatches=[...target.searchParams].every(([name,value])=>current.searchParams.get(name)===value);
       const defaultAnchor={settings:'#identity',chatbot:'#behavior',webchat:'#design'};
       const defaultHash=defaultAnchor[current.searchParams.get('page')]||'';
       const generalInbox=target.searchParams.get('page')==='inbox'&&!target.searchParams.has('assignment');
       const unassigned=current.searchParams.get('assignment')==='unassigned'&&!current.searchParams.has('board');
       const unassignedEntry=target.searchParams.get('page')==='inbox'&&target.searchParams.get('assignment')==='unassigned';
       const active=queryMatches&&(!generalInbox||!unassigned)&&(!unassignedEntry||unassigned)&&(target.hash||defaultHash)===(current.hash||defaultHash);
       if(active)item.setAttribute('aria-current','location');
       else item.removeAttribute('aria-current');
 });
 const syncSidebarLocation=()=>{
   const [fallback,matches]=window.ZYNKO_NAVIGATION||[];
   const current=new URL(location.href);
   let section=fallback, best=0;
   for(const [group,href] of matches||[]){
     const target=new URL(href,location.href);
     if(![...target.searchParams].every(([key,value])=>current.searchParams.get(key)===value))continue;
     if(target.hash&&target.hash!==current.hash)continue;
     const weight=(target.hash?2:0)+target.searchParams.size-1;
     if(weight>best){section=group;best=weight;}
   }
   nav?.querySelectorAll('[data-menu]').forEach(link=>{
     const active=link.dataset.menu===section;
     link.classList.toggle('active',active);
     if(active)link.setAttribute('aria-current','location');else link.removeAttribute('aria-current');
   });
 };
 for(const event of ['hashchange','popstate','zynko:sectionchange','pageshow'])window.addEventListener(event,()=>{
   syncSidebarLocation();syncFlyoutLocation();
 });
 syncSidebarLocation();
 const openNavigationTarget=()=>{
   if(location.hash==='#client-activities'){
     document.querySelector('.client360-more-launch')?.click();
     requestAnimationFrame(()=>document.querySelector('#client360DetailsModal.open #noteForm textarea')?.focus());
   }
   if(location.hash==='#contact-directory')document.getElementById('contact-directory')?.focus({preventScroll:true});

 };
 window.addEventListener('load',openNavigationTarget,{once:true});
 window.addEventListener('hashchange',openNavigationTarget);
 const clearFlyoutClose=()=>clearTimeout(closeTimer);
 const closeFlyout=(restore=false)=>{
   clearFlyoutClose();
   if(!anchor)return;
   const previous=anchor;
   anchor=null;
   fly.classList.remove('open');
   previous.setAttribute('aria-expanded','false');
   if(restore)previous.focus({preventScroll:true});
 };
 document.addEventListener('zynko:modalopen',()=>closeFlyout());
 const positionDesktopFlyout=()=>{
   if(!anchor||document.body.classList.contains('zynko-phone'))return;
   const rect=anchor.getBoundingClientRect(),side=$('#sidebar').getBoundingClientRect(),nav=anchor.closest('nav')?.getBoundingClientRect();
   if(rect.bottom<=(nav?.top??0)||rect.top>=(nav?.bottom??innerHeight)){closeFlyout();return;}
   const edge=8, width=Math.min(244,innerWidth-edge*2),left=Math.max(edge,Math.min(side.right+6,innerWidth-width-edge));
   fly.style.left=Math.round(left)+'px';fly.style.maxWidth=width+'px';fly.style.maxHeight=Math.max(1,innerHeight-edge*2)+'px';
   const height=fly.getBoundingClientRect().height;
   fly.style.top=Math.round(Math.max(edge,Math.min(rect.top,innerHeight-height-edge)))+'px';
 };
 const positionPhoneFlyout=()=>{
   if(!anchor||!document.body.classList.contains('zynko-phone'))return;
   const r=anchor.getBoundingClientRect(), sidebar=$('#sidebar'), bounds=sidebar.getBoundingClientRect(), nav=anchor.closest('nav')?.getBoundingClientRect();
   const vv=window.visualViewport, edge=10, gap=6, top=vv?.offsetTop||0, bottom=top+(vv?.height||innerHeight), right=(vv?.offsetLeft||0)+(vv?.width||innerWidth);
   if(r.bottom<=Math.max(top,nav?.top??top)||r.top>=Math.min(bottom,nav?.bottom??bottom)||!app.classList.contains('menu-open')){closeFlyout();return;}
   const left=Math.max(edge,r.left), width=Math.min(r.width,right-left-edge,bounds.right-left-edge);
   fly.style.setProperty('--phone-fly-left',left+'px');fly.style.setProperty('--phone-fly-width',Math.max(1,width)+'px');
   const below=Math.max(0,bottom-edge-r.bottom-gap), above=Math.max(0,r.top-top-edge-gap);
   const desired=fly.scrollHeight+2, useBelow=desired<=below||below>=above;
   const available=useBelow?below:above;
   fly.style.setProperty('--phone-fly-height',Math.max(1,available)+'px');
   const height=fly.getBoundingClientRect().height;
   fly.style.setProperty('--phone-fly-top',Math.max(top+edge,useBelow?r.bottom+gap:r.top-gap-height)+'px');
 };
 const positionFlyout=()=>document.body.classList.contains('zynko-phone')?positionPhoneFlyout():positionDesktopFlyout();
 const openFlyout=link=>{
   clearFlyoutClose();
   if(link===anchor)return;
   closeFlyout();
   const children=linksFor(link);
   if(!children.length)return;
   const label=document.createElement('small'),title=document.createElement('b');
   label.textContent=fly.dataset.sectionLabel;
   title.textContent=link.querySelector('b').textContent;
   fly.replaceChildren(label,title,...children.map(([href,text,icon,tone])=>{
     const item=document.createElement('a'),glyph=document.createElement('i'),caption=document.createElement('span');
     item.href=href;
     glyph.className='fa-solid '+icon+' zynko-semantic-icon';
     glyph.dataset.tone=tone;
     glyph.setAttribute('aria-hidden','true');
     caption.textContent=text;
     item.append(glyph,caption);
     return item;
   }));
   syncFlyoutLocation();
   anchor=link;
   link.setAttribute('aria-expanded','true');
   fly.style.cssText='';
   fly.classList.add('open');
   fly.scrollTop=0;
   positionFlyout();
 };
 if(nav&&fly){
   nav.querySelectorAll('a[data-menu]').forEach(link=>{
     if(!linksFor(link).length)return;
     link.setAttribute('aria-controls',fly.id);
     link.setAttribute('aria-expanded','false');
   });
   const within=current=>current instanceof Node&&Boolean(anchor?.contains(current)||fly.contains(current));
   // The short delay lets the pointer cross the gap to the floating menu.
   const closeAfterCrossing=event=>{
     if(event.pointerType==='touch'||within(event.relatedTarget))return;
     clearFlyoutClose();
     closeTimer=setTimeout(()=>closeFlyout(),160);
   };
   nav.addEventListener('pointerover',event=>{
     if(event.pointerType==='touch')return;
     const link=menuLink(event.target);
     if(link&&!link.contains(event.relatedTarget))openFlyout(link);
   });
   nav.addEventListener('pointerout',event=>{
     if(anchor&&anchor.contains(event.target))closeAfterCrossing(event);
   });
   fly.addEventListener('pointerenter',clearFlyoutClose);
   fly.addEventListener('pointerleave',closeAfterCrossing);
   nav.addEventListener('click',event=>{
     const link=menuLink(event.target);
     if(event.pointerType!=='touch'||!linksFor(link).length)return;
     event.preventDefault();
     if(link===anchor)closeFlyout();
     else openFlyout(link);
   });
   nav.addEventListener('keydown',event=>{
     const link=menuLink(event.target);
     if(!linksFor(link).length||!['Enter',' ','ArrowDown','ArrowRight'].includes(event.key)||event.ctrlKey||event.metaKey||event.altKey)return;
     event.preventDefault();
     openFlyout(link);
     fly.querySelector('a')?.focus({preventScroll:true});
   });
   fly.addEventListener('keydown',event=>{
     const items=[...fly.querySelectorAll('a')];
     const index=items.indexOf(document.activeElement);
     if(!['ArrowDown','ArrowUp','Home','End'].includes(event.key)||index<0)return;
     event.preventDefault();
     const next=event.key==='Home'?0:event.key==='End'?items.length-1:(index+(event.key==='ArrowDown'?1:-1)+items.length)%items.length;
     items[next].focus();
   });
   fly.addEventListener('click',event=>{if(event.target.closest('a'))closeFlyout()});
   document.addEventListener('keydown',event=>{
     if(event.key!=='Escape'||!anchor)return;
     event.preventDefault();
     closeFlyout(within(document.activeElement));
   });
   document.addEventListener('focusin',event=>{if(anchor&&!within(event.target))closeFlyout()});
   document.addEventListener('click',event=>{if(anchor&&!within(event.target)&&!menuLink(event.target))closeFlyout()});
   nav.addEventListener('scroll',positionFlyout,{passive:true});
   window.addEventListener('resize',positionFlyout,{passive:true});
   collapse?.addEventListener('click',()=>closeFlyout());
   window.visualViewport?.addEventListener('resize',positionFlyout,{passive:true});
   window.visualViewport?.addEventListener('scroll',positionFlyout,{passive:true});
 }
 // deep links del menú lateral: Experiencia y otras secciones deben abrir y enfocarse realmente
 const focusHashSection=()=>{if(!location.hash)return;const target=document.getElementById(location.hash.slice(1));if(!target)return;requestAnimationFrame(()=>{target.scrollIntoView({behavior:'smooth',block:'start'});target.classList.add('hash-focus');setTimeout(()=>target.classList.remove('hash-focus'),1400)});};
 window.addEventListener('hashchange',focusHashSection);setTimeout(focusHashSection,120);
 bindAjax('#apiProbeForm,#webchatProbeForm',()=>location.reload());
 bindAjax('#testProbe-api,#testProbe-webchat',()=>location.reload());
 bindAjax('#revokeProbe-api,#revokeProbe-webchat',()=>location.reload(),async()=>{
   const confirm=await Swal.fire({icon:'warning',title:zynkoUiLang('¿Revocar credencial de monitoreo?','Revoke monitoring credential?'),
     showCancelButton:true,confirmButtonText:zynkoUiLang('Revocar','Revoke'),allowOutsideClick:false});
   return confirm.isConfirmed;
 });
 bindAjax('#domainMaintenanceForm',()=>location.reload());
 // user dropdown/logout with confirmation
 const accountTrigger=$('#userMenuBtn'),accountMenu=$('#userDropdown');
 if(accountTrigger&&accountMenu){
   const header=accountTrigger.closest('header');
   const hoverPointer=matchMedia('(any-hover: hover) and (any-pointer: fine)');
   const accountContains=node=>node instanceof Node&&(accountTrigger.contains(node)||accountMenu.contains(node));
   let closeTimer=0,openedByHover=false;
   const cancelClose=()=>clearTimeout(closeTimer);
   const isOpen=()=>accountMenu.classList.contains('open');
   const closeAccount=(restore=false)=>{
     cancelClose();
     if(!isOpen())return;
     accountMenu.classList.remove('open');accountTrigger.setAttribute('aria-expanded','false');openedByHover=false;
     if(restore)accountTrigger.focus();
   };
   document.addEventListener('zynko:modalopen',()=>{
     closeAccount();
     header?.querySelectorAll('.phone-header-menu[open],.header-language[open]').forEach(menu=>menu.open=false);
   });
   const openAccount=(hover=false)=>{
     cancelClose();
     header?.querySelectorAll('.phone-header-menu[open],.header-language[open]').forEach(menu=>menu.open=false);
     if(!isOpen())openedByHover=hover;
     accountMenu.classList.add('open');accountTrigger.setAttribute('aria-expanded','true');
   };
   const deferClose=()=>{
     cancelClose();
     closeTimer=setTimeout(()=>{
       if(accountMenu.contains(document.activeElement)&&document.activeElement.matches(':focus-visible'))return;
       closeAccount();
     },180);
   };
   for(const area of [accountTrigger,accountMenu]){
     area.addEventListener('pointerenter',event=>{
       if(event.pointerType!=='mouse'||!hoverPointer.matches)return;
       if(area===accountTrigger)openAccount(true);else cancelClose();
     });
     area.addEventListener('pointerleave',event=>{
       if(event.pointerType==='mouse'&&hoverPointer.matches&&!accountContains(event.relatedTarget))deferClose();
     });
     area.addEventListener('focusout',event=>{
       if(!accountContains(event.relatedTarget)&&!accountTrigger.matches(':hover')&&!accountMenu.matches(':hover'))closeAccount();
     });
   }
   accountTrigger.addEventListener('click',event=>{
     if(!isOpen()){openAccount();return;}
     if(openedByHover&&event.detail>0&&event.pointerType!=='touch'){openedByHover=false;return;}
     closeAccount();
   });
   accountTrigger.addEventListener('keydown',event=>{
     if(event.key==='ArrowDown'){event.preventDefault();openAccount();accountMenu.querySelector('a[href],button:not(:disabled)')?.focus();}
   });
   document.addEventListener('click',event=>{if(!accountContains(event.target))closeAccount();});
   header?.addEventListener('toggle',event=>{
     if(event.target.matches?.('.phone-header-menu[open],.header-language[open]'))closeAccount();
   },true);
   document.addEventListener('keydown',event=>{
     if(event.key==='Escape'&&isOpen()){
       if(accountContains(document.activeElement)){event.preventDefault();closeAccount(true);}else closeAccount();
     }
   });
 }
 $('#logoutBtn')?.addEventListener('click',async()=>{const ok=await Swal.fire({title:zynkoUiLang("Cerrar sesión","Sign out"),text:zynkoUiLang("¿Deseas salir de ZYNKO?","Do you want to sign out of ZYNKO?"),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, cerrar sesión","Yes, sign out"),confirmButtonIcon:'fa-solid fa-right-from-bracket',cancelButtonText:zynkoUiLang("Cancelar","Cancel"),cancelButtonIcon:'fa-solid fa-xmark',allowOutsideClick:false});if(ok.isConfirmed){
   const form=document.createElement('form');
   form.method='post';form.action='?page=logout';
   const csrf=document.createElement('input');
   csrf.type='hidden';csrf.name='csrf';csrf.value=document.querySelector('meta[name="zynko-identity-csrf"]')?.content||'';
   form.append(csrf);document.body.append(form);form.submit();
 }});
 // modals
 const openModal=id=>window.ZynkoModal.open(document.getElementById(id)); const closeModal=m=>window.ZynkoModal.close(m.closest('.modal-shell'));
 $$('[data-open]').forEach(b=>b.addEventListener('click',()=>openModal(b.dataset.open)));
 const channelNames={whatsapp:'WhatsApp Business',messenger:'Messenger',instagram:'Instagram Messaging',telegram:'Telegram',threads:'Threads',x:'X / Twitter'};
 const channelForm=$('#channelForm');
 const channelCSRF=()=>channelForm?.elements.namedItem('channel_csrf')?.value||'';
 const resetChannelSecrets=()=>{
   channelForm?.querySelectorAll('[data-channel-secret]').forEach(btn=>{
     const input=document.getElementById(btn.dataset.channelSecret);if(input)input.type='password';
     const label=zynkoUiLang('Mostrar credencial','Show credential');
     btn.setAttribute('aria-pressed','false');btn.setAttribute('aria-label',label);btn.title=label;
     btn.innerHTML='<i class="fa-solid fa-eye" aria-hidden="true"></i>';
   });
 };
 const channelWizard=$('#waWizard'),wizardMode=$('#waWizardMode'),channelPanel=$('#channelConfigFields');
 const channelSubmit=$('#channelConfigSubmit'),channelTest=$('#channelValidateCurrent'),wizardBack=$('#waWizardBack');
 let wizardStage=-1,wizardGeneration=0,wizardTimer=null,channelDirty=false;
 const stopWizard=()=>{wizardGeneration++;clearTimeout(wizardTimer);wizardTimer=null;};
 const wizardFeedback=(message,error=false)=>{
   const el=$('#waWizardFeedback');
   if(el){el.textContent=message;el.dataset.kind=error?'error':'info';}
 };
 const channelButton=(button,icon,label)=>{
   if(!button)return;
   button.replaceChildren(Object.assign(document.createElement('i'),{className:'fa-solid fa-'+icon}),document.createTextNode(' '+label));
 };
 const wizardRender=(stage,focus=true)=>{
   if(!channelWizard)return;
   const t=zynkoUiLang,mode=wizardMode.value;
   wizardStage=stage;channelForm.classList.toggle('wa-wizard-active',stage>=0);channelWizard.hidden=stage<0;channelPanel.hidden=stage>=0&&stage!==3;
   channelPanel.inert=channelPanel.hidden;
   channelWizard.querySelectorAll('[data-wa-step]').forEach(el=>el.hidden=Number(el.dataset.waStep)!==stage);
   [...channelWizard.querySelectorAll('.wa-wizard-progress li')].forEach((el,i)=>{
     if(i===stage)el.setAttribute('aria-current','step');else el.removeAttribute('aria-current');
   });
   wizardBack.hidden=stage<1||stage>=5;
   channelTest.hidden=stage===5||(stage>=0&&stage!==4)||(stage<0&&!Number(channelForm.elements.id.value));
   channelTest.disabled=stage<0&&channelDirty;
   channelSubmit.hidden=stage===4;
   channelSubmit.type=stage>=0&&stage!==3?'button':'submit';
   const submitLabel=stage===5?t('Cerrar y actualizar','Close and refresh'):stage>=0&&stage<3?t('Continuar','Continue'):stage===3?t('Guardar y validar','Save and verify'):t('Guardar configuración','Save settings');
   channelButton(channelSubmit,stage===5?'check':stage>=0&&stage<3?'arrow-right':'floppy-disk',submitLabel);
   if(stage===2){
     $('#waWizardInstruction').textContent=mode==='qr_bridge'?
       t('Abre WhatsApp en tu teléfono y entra en Dispositivos vinculados. El código QR aparecerá después de guardar el canal.','Open WhatsApp on your phone and go to Linked devices. The QR code appears after you save the channel.'):
       t('Usa la autorización de Meta si tu empresa la tiene habilitada o continúa con los identificadores y las credenciales de tu cuenta.','Use Meta authorization if enabled for your company, or continue with your account identifiers and credentials.');
     const meta=$('#metaSignupPilot [data-production="1"][data-meta-pilot="'+(mode==='meta_coexistence'?'coexistence':'cloud')+'"]');
     $('#waWizardMeta').hidden=mode==='qr_bridge'||!meta||meta.disabled;
   }
   if(stage===4){
     $('#waWizardValidation').textContent=mode==='qr_bridge'?
       t('Solicita el código y escanéalo desde Dispositivos vinculados de WhatsApp.','Request the code and scan it from Linked devices in WhatsApp.'):
       t('Prueba las credenciales guardadas. El canal quedará pendiente hasta que Meta confirme la conexión.','Test the saved credentials. The channel remains pending until Meta confirms the connection.');
     channelButton(channelTest,mode==='qr_bridge'?'qrcode':'plug-circle-check',mode==='qr_bridge'?t('Generar QR','Generate QR'):t('Probar conexión','Test connection'));
   }
   if(focus)window.ZynkoModal.focus('#channelModal');
 };
 const renderChannelStatus=(status,detail='')=>{
   const badge=$('#channelConnectionState'),message=$('#channelConnectionDetail');
   if(!badge||!message)return;
   const t=zynkoUiLang,labels={
     connected:t('Conexión verificada','Connection verified'),
     warning:t('Requiere atención','Needs attention'),
     disconnected:t('Desconectado','Disconnected'),
     pending:t('Pendiente de validar','Awaiting validation'),
     validating:t('Validando conexión','Checking connection')
   };
   badge.textContent=labels[status]||labels.pending;
   badge.className='ui-badge '+(status==='connected'?'success':status==='warning'?'warning':'info');
   message.textContent=detail;
 };
 const renderMetaDiagnostic=(id,response)=>{
   const diagnostic=response.data?.coexistence_diagnostic;
   const card=Array.from(document.querySelectorAll('[data-meta-validation]')).find(item=>item.dataset.metaValidation===String(id));
   if(!card||!diagnostic)return;
   const t=zynkoUiLang;
   const error=diagnostic.meta_error||{};
   const stage={
     local_configuration:t('Configuración guardada','Saved settings'),
     waba_phone_numbers:'GET /{WABA ID}/phone_numbers',
     token_permissions:'GET /debug_token',
     phone_capabilities:'GET /{Phone Number ID}',
     webhook_subscription:'GET /{WABA ID}/subscribed_apps'
   };
   const states={connected:t('Conectado','Connected'),pending:t('Pendiente','Pending'),
     warning:t('Requiere atención','Needs attention'),disconnected:t('Desconectado','Disconnected')};
   const verification=value=>typeof value==='boolean'
     ? (value?t('Verificada','Verified'):t('Sin confirmar en esta consulta','Unconfirmed by this check'))
     : undefined;
   const records=[
     [t('Estado local','Local status'),states[response.data.status]],
     [t('Versión Graph API','Graph API version'),diagnostic.graph_version],
     [t('Consulta','Request'),stage[diagnostic.stage]],
     [t('Autorización','Authorization'),verification(diagnostic.authorization_verified)],
     [t('Identidad del número','Phone identity'),verification(diagnostic.identity_verified)],
     [t('Suscripción del webhook','Webhook subscription'),verification(diagnostic.webhook_subscription_verified)],
     [t('Vínculo con la app del teléfono','Phone app link'),diagnostic.business_app_link===false
       ?t('Meta informa que el número no está activo en la app WhatsApp Business','Meta reports that the number is not active in the WhatsApp Business app')
       :verification(diagnostic.business_app_link)],
     [t('Último evento firmado de Meta','Latest signed Meta event'),diagnostic.lifecycle_event],
     ['HTTP',error.http],['code',error.code],['error_subcode',error.error_subcode],
     ['message',error.message],['error_user_msg',error.error_user_msg],['fbtrace_id',error.fbtrace_id],
     [t('Resultado','Result'),response.message],
     [t('Mensajería','Messaging'),t('Esta consulta no envía mensajes. Contrasta los eventos y el historial de actividad.','This check sends no messages. Compare recorded events and message activity.')]
   ];
   const fields=card.querySelector('[data-meta-validation-fields]');
   fields.replaceChildren();
   for(const [label,value] of records){
     if(value===undefined||value===null||value==='')continue;
     const field=document.createElement('div'),term=document.createElement('dt'),detail=document.createElement('dd');
     term.textContent=label;
     detail.textContent=String(value);
     field.append(term,detail);
     fields.append(field);
   }
   card.hidden=false;
   card.open=true;
   const reconnect=card.parentElement.querySelector('button[data-meta-reconnect]');
   if(reconnect){
     const canRecover=diagnostic.business_app_link===false||diagnostic.subscription_missing===true
       ||diagnostic.token_expired===true||Number(error.code)===190||['warning','disconnected'].includes(response.data.status);
     reconnect.hidden=!canRecover;
   }
 };
 const validateSavedChannel=async(id,generation,extra={})=>{
   const t=zynkoUiLang;
   renderChannelStatus('validating');
   $('#channelInstallWebhook').hidden=true;
   const notice=showNotify('loading',t('Validando conexión','Checking connection'),t('Comprobando la autorización y el activo con el proveedor.','Checking authorization and asset identity with the provider.'));
   try{
     const result=await channelAction('channel_validate',id,extra);
     renderMetaDiagnostic(id,result);
     const detail=result.message||t('El proveedor no confirmó la conexión.','The provider did not confirm the connection.');
     notice?.update(result.ok?'success':'warning',t('Canal','Channel'),detail);
     if(generation!==wizardGeneration)return null;
     renderChannelStatus(result.data?.status||(result.ok?'connected':'warning'),detail);
     $('#channelInstallWebhook').hidden=result.data?.next_action!=='telegram_webhook';
     return result;
   }catch(_){
     const detail=t('No se pudo consultar el proveedor. La configuración sigue guardada.','Could not check the provider. The settings remain saved.');
     notice?.update('error',t('Validación pendiente','Validation pending'),detail);
     if(generation===wizardGeneration)renderChannelStatus('warning',detail);
     return {ok:false,message:detail};
   }
 };
 const openWhatsAppWizard=mode=>openChannelConfig('whatsapp',{provider_mode:mode},true);
 const openChannelConfig=(type,config=null,guided=false)=>{
   if(!channelNames[type]||!channelForm)return;
   stopWizard();channelDirty=false;wizardFeedback('');channelForm.reset();resetChannelSecrets();
   const modal=$('#channelModal');
   modal.dataset.provider=type;
   const subtitle=$('#channelConfigSubtitle');
   if(subtitle)subtitle.textContent=type==='threads'?zynkoUiLang('Conexión segura · Actividad pública','Secure connection · Public activity'):zynkoUiLang('Conexión segura · Mensajería omnicanal','Secure connection · Omnichannel messaging');
   const icon=$('#channelConfigIcon i');
   if(icon)icon.className='fa-'+(type==='x'?'brands fa-x-twitter':type==='threads'?'brands fa-threads':type==='telegram'?'brands fa-telegram':type==='instagram'?'brands fa-instagram':type==='messenger'?'brands fa-facebook-messenger':'brands fa-whatsapp');
   modal.querySelector('.channel-config-advanced').open=false;
   $('#channelInstallWebhook').hidden=true;
   renderChannelStatus(config?.status||'pending');const qrPreview=$('#waWizardQr');if(qrPreview){qrPreview.hidden=true;qrPreview.removeAttribute('src');}
   channelForm.elements.create_id.value=crypto.randomUUID();
   $('#channelType').value=type;$('#channelModalTitle').textContent=zynkoUiLang('Configurar ','Configure ')+channelNames[type];
   const pm=$('#channelProviderMode');if(pm)pm.value=type==='whatsapp'?'meta_cloud':type;
   if(config)Object.entries(config).forEach(([k,v])=>{const el=channelForm.elements.namedItem(k);if(el&&k!=='token'&&k!=='action'&&k!=='type')el.value=v??'';});
   const access=$('#channelAccessToken'),help=$('#channelAccessTokenHelp'),stored=!!config?.has_access_token;
   if(access){access.value='';access.placeholder=stored?'••••••••••••••••••••':zynkoUiLang('Se guardará cifrado','Stored encrypted');}
   if(help)help.textContent=stored?zynkoUiLang('Token guardado y cifrado. Déjalo vacío para conservarlo o ingresa uno nuevo para reemplazarlo.','Token saved and encrypted. Leave blank to keep it or enter a new one to replace it.'):zynkoUiLang('Ingresa el token de acceso del proveedor. Se guardará cifrado.','Enter the provider access token. It will be stored encrypted.');
   const wh=$('#providerWebhookPreview'),copy=$('#copyProviderWebhook');
   if(wh)wh.value=type==='threads'?location.origin+location.pathname.replace(/\/[^/]*$/,'/')+'threads-webhook.php':config?.uuid?location.origin+location.pathname.replace(/\/[^/]*$/,'/')+'provider-webhook.php'+(config.app_webhook?'':'?channel='+encodeURIComponent(config.uuid)):zynkoUiLang('Se generará al guardar el canal','Generated when the channel is saved');
   if(copy)copy.disabled=type!=='threads'&&!config?.uuid;
   for(const option of pm.options){
     const allowed=type==='whatsapp'?['meta_cloud','meta_coexistence','qr_bridge'].includes(option.value):option.value===type;
     option.hidden=option.disabled=!allowed;
   }
   if(window.jQuery&&jQuery.fn.select2)jQuery(channelForm).find('select').trigger('change.select2');pm?.dispatchEvent(new Event('change',{bubbles:true}));
   if(wizardMode){wizardMode.value=pm.value;if(window.jQuery)jQuery(wizardMode).trigger('change.select2');}
   wizardRender(guided?0:-1,false);
   document.getElementById('channelCatalogModal')?.classList.remove('open');openModal('channelModal');
 };
 const readChannelConfig=btn=>{try{return btn?.dataset.config?JSON.parse(btn.dataset.config):null}catch(e){return null}};
 $('#openChannelCatalog')?.addEventListener('click',()=>openModal('channelCatalogModal'));
 $$('.channel-new-qr').forEach(b=>b.addEventListener('click',()=>openWhatsAppWizard('qr_bridge')));
 $$('.channel-config,.channel-add').forEach(b=>b.addEventListener('click',()=>b.dataset.channel==='x'?connectX():b.dataset.channel==='whatsapp'&&b.classList.contains('channel-add')?openWhatsAppWizard('meta_cloud'):openChannelConfig(b.dataset.channel,readChannelConfig(b))));
 $$('.channel-catalog-item[data-channel]').forEach(b=>b.addEventListener('click',()=>{
   if(b.dataset.channel==='email'){location.href='?page=email';return;}if(b.dataset.channel==='whatsapp_qr'||b.dataset.channel==='whatsapp'){openWhatsAppWizard(b.dataset.channel==='whatsapp_qr'?'qr_bridge':'meta_cloud');return;}if(b.dataset.channel==='x')connectX();else openChannelConfig(b.dataset.channel,null);
 }));
 channelForm?.querySelectorAll('[data-channel-secret]').forEach(btn=>btn.addEventListener('click',()=>{
   const input=document.getElementById(btn.dataset.channelSecret);if(!input)return;
   const show=input.type==='password';input.type=show?'text':'password';
   const label=show?zynkoUiLang('Ocultar credencial','Hide credential'):zynkoUiLang('Mostrar credencial','Show credential');btn.setAttribute('aria-pressed',String(show));btn.setAttribute('aria-label',label);btn.title=label;
   btn.innerHTML='<i class="fa-solid '+(show?'fa-eye-slash':'fa-eye')+'" aria-hidden="true"></i>';
 }));
 $('#copyProviderWebhook')?.addEventListener('click',async()=>{
   const btn=$('#copyProviderWebhook'),wh=$('#providerWebhookPreview');if(!btn||btn.disabled||!wh?.value)return;
   await window.ZynkoCopyNotify(wh.value,'Webhook copiado al portapapeles.');
 });
 const channelModal=$('#channelModal');
 window.addEventListener('zynko:meta-signup-verified',event=>{
   if(wizardStage!==2||!channelModal?.classList.contains('open')||!event.detail?.channelId)return;
   channelForm.elements.id.value=event.detail.channelId;
   wizardFeedback(zynkoUiLang('Meta autorizó el canal. Continúa con la prueba de conexión.','Meta authorized the channel. Continue with the connection test.'));
   wizardRender(4);
 });
 if(channelModal)new MutationObserver(()=>{
   if(!channelModal.classList.contains('open')){
     stopWizard();resetChannelSecrets();
     if((wizardStage>=4||channelModal.dataset.refreshOnClose==='1')&&Number(channelForm.elements.id.value))location.reload();
   }
 }).observe(channelModal,{attributes:true,attributeFilter:['class']});
 const providerMode=$('#channelProviderMode');
 const syncProviderFields=()=>{
   if(!providerMode||!channelForm)return;
   const mode=providerMode.value,type=$('#channelType').value;
   const qr=mode==='qr_bridge',whatsapp=type==='whatsapp',threads=type==='threads',meta=['instagram','messenger','whatsapp'].includes(type);
   const field=(name,show,label)=>{
     const input=channelForm.elements.namedItem(name);
     const group=input?.closest('.field');
     group?.classList.toggle('provider-field-hidden',!show);
     if(label&&group)group.querySelector('label').textContent=label;
   };
   const t=zynkoUiLang;
   channelForm.classList.toggle('qr-simple',qr);
   const intro=channelForm.querySelector('.qr-onboarding');if(intro)intro.hidden=!qr;
   field('external_account_id',!qr&&!threads&&type!=='telegram'&&(whatsapp||!channelForm.elements.external_phone_id.value),
     whatsapp?t('WhatsApp Business Account ID','WhatsApp Business Account ID'):type==='instagram'?'Instagram Account ID':type==='messenger'?'Facebook Page ID':t('Identificador externo','External ID'));
   field('external_phone_id',!qr&&(whatsapp||(meta&&Boolean(channelForm.elements.external_phone_id.value))),
     whatsapp?'Phone Number ID':type==='instagram'?'Instagram Account ID':'Facebook Page ID');
   field('meta_app_id',meta&&!qr);
   field('business_id',whatsapp&&!qr,t('ID empresarial de Meta (si corresponde)','Meta business ID (if applicable)'));
   field('meta_app_secret',meta&&!qr);
   field('token',!qr,type==='telegram'?t('Token del bot','Bot token'):t('Token de acceso','Access token'));
   field('verify_token',meta&&!qr);
   field('bridge_url',qr&&Boolean(channelForm.elements.bridge_url.value));
   field('session_id',qr&&Boolean(channelForm.elements.session_id.value));
   field('attention_mode',!threads);
   $('#threadsOAuthStart').hidden=!threads;
   $('#threadsPublicPolicy').hidden=!threads;
   field('display_address',!threads,type==='instagram'?t('Usuario de Instagram','Instagram username'):t('Nombre o número visible','Display name or number'));
   $('#channelConfigFields .channel-config-authorization').hidden=qr;
   $('#channelConfigFields .channel-config-advanced').hidden=!meta||qr&&!channelForm.elements.session_id.value;

 };
 providerMode?.addEventListener('change',syncProviderFields);
 if(providerMode&&window.jQuery)jQuery(providerMode).on('select2:select',syncProviderFields);
 syncProviderFields();
 const markChannelChange=event=>{
   if(!channelPanel.contains(event.target))return;
   channelDirty=true;
   if(wizardStage<0&&channelTest)channelTest.disabled=true;
 };
 channelForm?.addEventListener('input',markChannelChange);
 if(channelForm&&window.jQuery)jQuery(channelForm).on('select2:select','select',markChannelChange);
 channelSubmit?.addEventListener('click',()=>{
   if(wizardStage===5){location.reload();return;}
   if(wizardStage<0||wizardStage>=3)return;
   if(wizardStage===1){
     providerMode.value=wizardMode.value;
     if(window.jQuery)jQuery(providerMode).trigger('change.select2');
     syncProviderFields();
   }
   if(wizardStage===2){
     if(wizardMode.value==='qr_bridge'&&!channelForm.elements.name.value)channelForm.elements.name.value='WhatsApp QR';
   }
   wizardFeedback('');wizardRender(wizardStage+1);
 });
 wizardBack?.addEventListener('click',()=>{if(wizardStage>0&&wizardStage<=4){wizardFeedback('');wizardRender(wizardStage-1);}});
 $('#waWizardMeta')?.addEventListener('click',()=>{
   const mode=wizardMode.value==='meta_coexistence'?'coexistence':'cloud';
   $('#metaSignupPilot [data-production="1"][data-meta-pilot="'+mode+'"]')?.click();
 });
 channelForm?.addEventListener('submit',async event=>{
   event.preventDefault();
   if(channelSubmit.disabled||(wizardStage>=0&&wizardStage!==3))return;
   channelSubmit.disabled=true;
   const generation=wizardGeneration;
   const t=zynkoUiLang;
   const threads=$('#channelType').value==='threads';
   const saving=threads?showNotify('loading',t('Validando Threads','Validating Threads'),t('Verificando el token y la cuenta en Meta.','Checking the token and account with Meta.')):null;
   try{
     const result=await post(new FormData(channelForm));
     if(generation!==wizardGeneration)return;
     if(!result.ok)throw new Error(result.message);
     channelForm.elements.id.value=result.data.channel_id;
     resetChannelSecrets();
     channelForm.querySelectorAll('input[type=password]').forEach(field=>field.value='');
     channelDirty=false;
     const guided=wizardStage===3;
     if(guided)wizardRender(4,false);
     channelTest.hidden=false;
     if(result.data.validation_required||guided){
       channelTest.disabled=true;
       const checked=await validateSavedChannel(result.data.channel_id,generation,{automatic:'1'});
       if(generation!==wizardGeneration)return;
       if(guided&&checked){
         wizardFeedback(checked.message,!checked.ok);
         if(checked.ok)wizardRender(5);
       }else if(checked?.ok){
         channelModal.dataset.refreshOnClose='1';
       }
       channelTest.disabled=false;
     }else if(threads&&result.data.validated){
       renderChannelStatus('connected',result.message);
       if(saving)saving.update('success',t('Conexión verificada','Connection verified'),result.message);
       else showNotify('success',t('Conexión verificada','Connection verified'),result.message);
     }else showNotify('success',t('Canal','Channel'),result.message);
     channelModal.dataset.refreshOnClose='1';
   }catch(error){
     if(generation!==wizardGeneration)return;
     if(wizardStage===3)wizardFeedback(error.message,true);
     else if(saving)saving.update('error',t('No se pudo validar','Validation failed'),error.message);
     else showNotify('error',t('Canal','Channel'),error.message);
     window.ZynkoFocusFirst?.(channelForm,{invalid:true,onlyIfIdle:false});
   }finally{channelSubmit.disabled=false;if(generation!==wizardGeneration)saving?.close?.();}
 });
 channelTest?.addEventListener('click',async()=>{
   const id=Number(channelForm.elements.id.value);
   if(channelTest.disabled||!id)return;
   const guided=wizardStage===4,qr=guided&&wizardMode.value==='qr_bridge';
   const generation=wizardGeneration,t=zynkoUiLang;
   channelTest.disabled=true;
   if(!qr){
     const checked=await validateSavedChannel(id,generation);
     if(generation===wizardGeneration){
       if(guided&&checked){wizardFeedback(checked.message,!checked.ok);if(checked.ok)wizardRender(5);}
       channelTest.disabled=false;
       channelModal.dataset.refreshOnClose='1';
     }
     return;
   }
   const verify=async()=>{
     try{
       const result=await channelAction(qr?'channel_qr_start':'channel_validate',id);
       if(generation!==wizardGeneration)return;
       if(!result.ok)throw new Error(result.message);
       if(qr&&!result.data?.connected){
         const image=$('#waWizardQr');
         if(/^data:image\/png;base64,[A-Za-z0-9+/=]+$/.test(result.data?.qr||'')){image.src=result.data.qr;image.hidden=false;}
         wizardFeedback(t('Esperando confirmación del teléfono…','Waiting for confirmation from the phone…'));
         wizardTimer=setTimeout(verify,3500);return;
       }
       if(guided){wizardFeedback(result.message);wizardRender(5);}
       else showNotify('success',t('Canal','Channel'),result.message);
     }catch(error){
       if(generation!==wizardGeneration)return;
       if(guided)wizardFeedback(error.message,true);
       else showNotify('error',t('Canal','Channel'),error.message);
     }
     if(generation===wizardGeneration)channelTest.disabled=false;
   };
   await verify();
 });
 $('#channelInstallWebhook')?.addEventListener('click',async event=>{
   const button=event.currentTarget,id=Number(channelForm.elements.id.value);
   if(!id||button.disabled||channelDirty)return;
   const accepted=await Swal.fire({title:zynkoUiLang('Configurar webhook de Telegram','Set up Telegram webhook'),
     text:zynkoUiLang('Telegram recibirá la URL de ZYNKO para los mensajes entrantes.','Telegram will receive the ZYNKO URL for incoming messages.'),
     showCancelButton:true,allowOutsideClick:false});
   if(!accepted.isConfirmed)return;
   button.disabled=true;
   try{await validateSavedChannel(id,wizardGeneration,{install_webhook:'1'});}
   finally{button.disabled=false;}
 });
 $$('[data-coexistence-progress]').forEach(b=>{
   let notice;
   b.addEventListener('click',()=>{
     const progress=Number(b.dataset.coexistenceProgress),t=zynkoUiLang;
     const title=t('Sincronización del historial','History sync');
     const message=t('Último avance informado por Meta','Latest progress reported by Meta')+' · '+progress+'%';
     if(notice?.classList.contains('show'))notice.update('progress',title,message,{progress});
     else notice=showNotify('progress',title,message,{progress});
   });
 });
 $$('.channel-validate').forEach(b=>b.addEventListener('click',async()=>{
   if(b.disabled)return;
   b.disabled=true;
   const t=zynkoUiLang;
   const notice=showNotify('loading',t('Validando conexión','Checking connection'));
   try{
     const j=await channelAction('channel_validate',b.dataset.id);
     renderMetaDiagnostic(b.dataset.id,j);
     notice.update(j.ok?'success':'error',t('Canal','Channel'),j.message);
     if(j.ok&&(!j.data?.coexistence_diagnostic||j.data.status_changed))notice.reload();
   }catch(_){
     notice.update('error',t('No se pudo validar el canal','Could not validate the channel'));
   }finally{b.disabled=false;}
 }));
 const channelAction=async(action,id,extra={})=>{const fd=new FormData();fd.append('action',action);fd.append('channel_csrf',channelCSRF());fd.append('id',id);Object.entries(extra).forEach(([k,v])=>fd.append(k,v));return post(fd);};
 $$('.channel-disconnect').forEach(b=>b.addEventListener('click',async()=>{const a=await Swal.fire({title:zynkoUiLang("Desconectar canal","Disconnect channel"),text:b.dataset.provider==='threads'?zynkoUiLang("Se eliminará el token local y se conservará el historial público.","The local token will be removed and public history will be retained."):zynkoUiLang("Se conservarán credenciales e historial. Se detendrá la atención desde ZYNKO.","Credentials and history will be kept. ZYNKO will stop handling this channel."),icon:'warning',showCancelButton:true});if(!a.isConfirmed)return;const j=await channelAction('channel_disconnect',b.dataset.id);showNotify(j.ok?'success':'error','Canal',j.message);if(j.ok)location.reload();}));
 $$('.channel-register').forEach(b=>b.addEventListener('click',async()=>{const a=await Swal.fire({title:zynkoUiLang("Registrar número nuevo en Cloud API","Register a new Cloud API number"),text:zynkoUiLang("No utilizar para números que ya estén en WhatsApp Business ni para Coexistence. Ingrese un PIN de 6 dígitos.","Use only for a new number. For an existing WhatsApp Business number, use the appropriate onboarding process. Enter a 6-digit PIN."),input:'password',inputAttributes:{maxlength:6,inputmode:'numeric'},inputValidator:v=>/^\d{6}$/.test(v)?undefined:'PIN inválido',showCancelButton:true});if(!a.isConfirmed)return;const j=await channelAction('channel_cloud_register',b.dataset.id,{pin:a.value});showNotify(j.ok?'success':'error','Registro Cloud API',j.message);if(j.ok)location.reload();}));
 const connectX=async()=>{try{const j=await channelAction('channel_x_start',0);if(!j.ok)throw new Error(j.message);const u=new URL(j.data?.url||'');if(u.protocol!=='https:'||!['x.com','twitter.com'].includes(u.hostname)||u.pathname!=='/i/oauth2/authorize')throw new Error('Autorización inválida.');location.assign(u.href);}catch(e){showNotify('error','X',e.message);}};
 $('#threadsOAuthStart')?.addEventListener('click',async event=>{
   const button=event.currentTarget;
   button.disabled=true;
   try{
     const data=await channelAction('threads_oauth_start',Number(channelForm.elements.id.value));
     if(!data.ok)throw new Error(data.message);
     const url=new URL(data.data.url);
     if(url.origin!=='https://threads.com'||url.pathname!=='/oauth/authorize')throw new Error(zynkoUiLang('Autorización no disponible.','Authorization unavailable.'));
     location.assign(url);
   }catch(error){showNotify('error','Threads',error.message);}
   finally{button.disabled=false;}
 });
 const threadsActivity=$('#threads-activity[data-channel-id]');
 const threadsAction=async(button,action,details={})=>{
   button.disabled=true;
   const t=zynkoUiLang;
   const progress=showNotify('loading','Threads',t('Consultando a Meta…','Contacting Meta…'));
   try{
     const result=await channelAction(action,threadsActivity.dataset.channelId,details);
     if(!result.ok)throw new Error(result.message);
     if(progress)progress.update('success','Threads',result.message);else showNotify('success','Threads',result.message);
     if(action==='threads_insights'){
       const list=$('#threadsMetrics');list.replaceChildren();
       const names={views:t('Vistas','Views'),likes:t('Me gusta','Likes'),replies:t('Respuestas','Replies'),reposts:t('Republicaciones','Reposts'),quotes:t('Citas','Quotes'),shares:t('Compartidos','Shares'),followers_count:t('Seguidores','Followers')};
       for(const metric of result.data.metrics||[]){
         if(!names[metric.name])continue;
         const value=metric.total_value?.value??metric.values?.at(-1)?.value;
         if(typeof value!=='number')continue;
         const label=document.createElement('dt'),count=document.createElement('dd');
         label.textContent=names[metric.name];count.textContent=Intl.NumberFormat().format(value);list.append(label,count);
       }
       if(!list.children.length){const item=document.createElement('dt');item.textContent=t('Meta no devolvió métricas para esta selección.','Meta returned no metrics for this selection.');list.append(item);}
       list.hidden=false;list.scrollIntoView({block:'nearest'});
     }else location.reload();
   }catch(error){
     if(progress)progress.update('error','Threads',error.message);else showNotify('error','Threads',error.message);
   }finally{button.disabled=false;}
 };
 threadsActivity?.querySelectorAll('[data-threads-action]').forEach(button=>button.addEventListener('click',()=>{
   void threadsAction(button,button.dataset.threadsAction,{provider_id:button.dataset.providerId||''});
 }));
 let threadsDraftAttempt;
 threadsActivity?.querySelector('[data-threads-publish]')?.addEventListener('submit',async event=>{
   event.preventDefault();
   const form=event.currentTarget,button=form.querySelector('button[type=submit]'),body=form.elements.body.value.trim(),t=zynkoUiLang;
   if(button.disabled||!body)return;
   button.disabled=true;
   try{
     const answer=await Swal.fire({title:t('Publicar en Threads','Publish on Threads'),
       text:t('El contenido será público en Threads.','This content will be public on Threads.'),icon:'warning',
       allowOutsideClick:false,showCancelButton:true,confirmButtonText:t('Publicar','Publish'),cancelButtonText:t('Cancelar','Cancel')});
     if(!answer.isConfirmed)return;
     if(threadsDraftAttempt?.body!==body)threadsDraftAttempt={body,id:crypto.randomUUID().replaceAll('-','')};
     await threadsAction(button,'threads_publish',{body,request_id:threadsDraftAttempt.id,public_confirm:'1'});
   }finally{button.disabled=false;}
 });
 $$('.channel-x-connect').forEach(b=>b.addEventListener('click',connectX));
 const channelEscape=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const metricSpec={
   inbound:['Recibidos','Inbound','arrow-down','blue'],outbound:['Salientes','Outbound','arrow-up','blue'],
   delivered:['Entregados','Delivered','check','green'],read_count:['Leídos','Read','check-double','green'],
   failed:['Fallidos','Failed','circle-exclamation','red'],queued:['En cola','Queued','clock','amber'],
   uncertain:['Inciertos','Uncertain','circle-question','amber']
 };
 $('#channelMetrics')?.addEventListener('click',()=>{
   const t=zynkoUiLang,esc=channelEscape;
   const platform=$('#channelMetrics').dataset.platform==='1';
   const labels=Object.fromEntries(Object.entries(metricSpec).map(([key,spec])=>[key,t(...spec.slice(0,2))]));
   const states={connected:[t('Conectado','Connected'),'green'],warning:[t('Requiere atención','Needs attention'),'amber'],pending:[t('Pendiente','Pending'),'amber'],disconnected:[t('Desconectado','Disconnected'),'red']};
   const field=(s,id,content)=>`<label>${s}<select id="${id}" class="select2">${content}</select></label>`;
   const option=(value,label)=>`<option value="${esc(value)}">${esc(label)}</option>`;
   let serial=0;
   Swal.fire({
     title:t('Actividad de canales','Channel activity'),
     workspace:{icon:'fa-solid fa-chart-line',subtitle:t('Entregas, tráfico y colas de sus canales.','Deliveries, traffic and queues for your channels.')},
     width:'min(1160px,96vw)',customClass:{popup:'zynko-insight-modal channel-metrics-dialog'},closeOnly:true,
     confirmButtonText:t('Cerrar','Close'),confirmButtonIcon:'fa-solid fa-xmark',
     html:`<div class="zynko-insight"><div class="insight-filters">
       ${field(t('Período','Period'),'metricDays',[7,30,90].map(n=>option(n,t('Últimos '+n+' días','Last '+n+' days'))).join(''))}
       ${platform?field(t('Empresa','Company'),'metricTenant',option('',t('Mi empresa','My company'))):''}
       <label>${t('Canal','Channel')}<input id="metricSearch" type="search" placeholder="${t('Nombre o tipo','Name or type')}"></label>
       ${field(t('Estado','Status'),'metricState',option('',t('Todos','All'))+Object.entries(states).map(([key,item])=>option(key,item[0])).join('')+option('issues',t('Con fallos o pendientes','Failed or pending')))}
       </div><p class="insight-caption">${t('En cola e Inciertos muestran los envíos pendientes de resolución actualmente.','Queued and Uncertain show deliveries awaiting resolution now.')}</p>
       <div id="metricFeedback" role="status"></div><div id="metricResults"></div></div>`,
     didOpen:popup=>{
       const find=s=>popup.querySelector(s);
       const days=find('#metricDays'),tenant=find('#metricTenant'),search=find('#metricSearch'),state=find('#metricState');
       const results=find('#metricResults'),feedback=find('#metricFeedback');
       const pages={channels:0,daily:0,platform:0};
       const number=n=>Number(n)||0;
       const formatted=value=>number(value).toLocaleString(document.documentElement.lang);
       let data;
       const table=(id,headers,rows)=>{
         const count=Math.max(1,Math.ceil(rows.length/8));
         const page=pages[id]=Math.min(pages[id],count-1);
         const start=page*8;
         return `<div class="channel-metric-table" style="--metric-width:${headers.length>5?680:320}px">
           <div class="insight-data-grid" role="table" style="--insight-cols:${headers.length}">
           <div class="insight-data-row insight-data-head" role="row">${headers.map(h=>`<span role="columnheader">${esc(h)}</span>`).join('')}</div>
           ${rows.slice(start,start+8).map(row=>`<div class="insight-data-row" role="row">${row.map(c=>`<span role="cell">${c}</span>`).join('')}</div>`).join('')||
             `<div class="insight-data-empty"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> ${t('Sin resultados con estos filtros.','No results match these filters.')}</div>`}
           </div></div>${count>1?`<nav class="metric-pagination" aria-label="${t('Paginación','Pagination')}">
           <button type="button" class="secondary-action" data-metric-page="${id}" data-step="-1" ${page===0?'disabled':''} aria-label="${t('Anterior','Previous')}"><i class="fa-solid fa-chevron-left" aria-hidden="true"></i></button>
           <span>${start+1}–${Math.min(start+8,rows.length)} / ${rows.length}</span>
           <button type="button" class="secondary-action" data-metric-page="${id}" data-step="1" ${page+1===count?'disabled':''} aria-label="${t('Siguiente','Next')}"><i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button></nav>`:''}`;
       };
       const render=()=>{
         if(!data)return;
         const filter=search.value.trim().toLowerCase();
         const rows=(data.channels||[]).filter(c=>`${c.name} ${c.type}`.toLowerCase().includes(filter)&&
           (!state.value||(state.value==='issues'?number(c.failed)+number(c.queued)+number(c.uncertain)>0:c.status===state.value)));
         const totals=Object.entries(metricSpec).map(([k,spec])=>`<div class="insight-kpi metric-${spec[3]}">
           <span class="metric-icon"><i class="fa-solid fa-${spec[2]}" aria-hidden="true"></i></span>
           <small>${labels[k]}</small><b>${formatted(rows.reduce((n,c)=>n+number(c[k]),0))}</b></div>`).join('');
         const badge=status=>{
           const [label,tone]=states[status]||[status,'blue'];
           return `<span class="metric-badge metric-${tone}"><i class="fa-solid fa-circle" aria-hidden="true"></i>${esc(label)}</span>`;
         };
         const channelRows=rows.map(c=>[esc(c.name),badge(c.status),...Object.keys(metricSpec).map(k=>formatted(c[k]))]);
         const daily=(data.daily||[]).map(c=>[esc(c.day),formatted(c.inbound),formatted(c.outbound)]);
         const companies=(data.platform||[]).map(c=>[esc(c.name),formatted(c.connected)+' / '+formatted(c.channels),formatted(c.inbound),formatted(c.outbound),formatted(c.failed),formatted(c.queued)]);
         results.innerHTML=`<div class="insight-kpis">${totals}</div>
           <h3>${t('Desempeño por canal','Channel performance')}</h3>${table('channels',[t('Canal','Channel'),t('Estado','Status'),...Object.values(labels)],channelRows)}
           <h3>${t('Actividad diaria de toda la empresa','Daily activity across the company')}</h3>${table('daily',[t('Día','Day'),labels.inbound,labels.outbound],daily)}
           ${platform&&data.platform?`<h3>${t('Resumen de plataforma','Platform summary')}</h3>${table('platform',[t('Empresa','Company'),t('Conectados','Connected'),labels.inbound,labels.outbound,labels.failed,labels.queued],companies)}`:''}`;
       };
       const load=async()=>{
         const seq=++serial;
         feedback.textContent=t('Consultando actividad…','Loading activity…');
         results.setAttribute('aria-busy','true');
         try{
           const result=await channelAction('channel_metrics',0,{days:days.value,platform:platform?'1':'0',...(tenant?.value?{tenant_id:tenant.value}:{})});
           if(seq!==serial||!popup.isConnected)return;
           if(!result.ok)throw new Error(result.message);
           data=result.data;
           if(tenant&&data.platform){
             const selected=tenant.value;
             tenant.replaceChildren(new Option(t('Mi empresa','My company'),''),...data.platform.map(c=>new Option(c.name,c.id)));
             tenant.value=selected;
             if(window.jQuery)jQuery(tenant).trigger('change.select2');
           }
           for (const id of Object.keys(pages)) pages[id]=0;
           feedback.textContent='';render();
         }catch(error){if(seq===serial)feedback.textContent=error.message||t('No se pudo consultar.','Activity could not be loaded.');}
         finally{if(seq===serial)results.removeAttribute('aria-busy');}
       };
       results.addEventListener('click',event=>{
         const button=event.target.closest('[data-metric-page]');
         if(!button)return;
         const {metricPage,step}=button.dataset;
         pages[metricPage]+=Number(step);render();
         const controls=[...results.querySelectorAll(`[data-metric-page="${metricPage}"]:not(:disabled)`)];
         (controls.find(el=>el.dataset.step===step)||controls[0])?.focus({preventScroll:true});
       });
       days.addEventListener('change',load);tenant?.addEventListener('change',load);
       const filter=()=>{pages.channels=0;render();};
       search.addEventListener('input',filter);state.addEventListener('change',filter);
       if(window.jQuery){
         jQuery(days).on('select2:select',load);
         if(tenant)jQuery(tenant).on('select2:select',load);
         jQuery(state).on('select2:select',filter);
       }
       load();
     },
     willClose:()=>{serial++;}
   });
 });
 $$('.channel-pair').forEach(b=>b.addEventListener('click',async()=>{try{const a=await Swal.fire({title:zynkoUiLang("Vincular WhatsApp por número","Link WhatsApp by phone number"),text:zynkoUiLang("Introduzca el número internacional completo, incluyendo código de país.","Enter the full international number, including the country code."),input:'tel',showCancelButton:true,inputValidator:v=>/^\+?[1-9][0-9]{6,14}$/.test((v||'').replace(/[\s-]/g,''))?undefined:'Número internacional inválido'});if(!a.isConfirmed)return;const j=await channelAction('channel_qr_pair',b.dataset.id,{phone:a.value});if(!j.ok||!j.data?.code)throw new Error(j.message||'Sin código del proveedor.');await Swal.fire({title:j.data.code,text:zynkoUiLang("En su teléfono: WhatsApp → Dispositivos vinculados → Vincular dispositivo → Vincular con número de teléfono. Introduzca este código. Luego valide el canal en ZYNKO.","On your phone, open WhatsApp → Linked devices → Link a device → Link with phone number. Enter this code, then verify the channel in ZYNKO."),icon:'info'});}catch(e){showNotify('error','WhatsApp',e.message);}}));
 $$('.channel-unlink').forEach(b=>b.addEventListener('click',async()=>{const a=await Swal.fire({title:zynkoUiLang("Desvincular dispositivo","Unlink device"),text:zynkoUiLang("Se cerrará la sesión de este canal QR. El historial de ZYNKO se conserva.","This QR channel will be signed out. ZYNKO will keep its history."),icon:'warning',showCancelButton:true});if(!a.isConfirmed)return;try{const j=await channelAction('channel_qr_unlink',b.dataset.id,{confirm:'1'});if(!j.ok)throw new Error(j.message);showNotify('success','WhatsApp',j.message);setTimeout(()=>location.reload(),650);}catch(e){showNotify('error','WhatsApp',e.message);}}));
 const editChannelTemplate=async(id,t=null)=>{const parts=Object.fromEntries((t?.components||[]).map(c=>[c.type,c]));if(t&&(!['UTILITY','MARKETING'].includes(t.category)||(parts.HEADER&&(parts.HEADER.format!=='TEXT'||/\{\{/.test(parts.HEADER.text||'')))||Object.keys(parts).some(k=>!['HEADER','BODY','FOOTER','BUTTONS'].includes(k))||(parts.BUTTONS?.buttons||[]).some(x=>!['URL','PHONE_NUMBER','QUICK_REPLY'].includes(x.type)||/\{\{/.test(x.url||'')) ))throw new Error('Esta plantilla usa componentes que deben editarse en Meta Business Manager.');const a=await Swal.fire({stack:true,title:t?'Editar plantilla':'Nueva plantilla',workspace:{icon:'fa-brands fa-whatsapp',subtitle:zynkoUiLang("Configure el contenido y envíelo a revisión de Meta.","Set up the content and send it to Meta for review.")},width:'min(760px,96vw)',customClass:{popup:'zynko-insight-modal template-editor-modal'},html:'<p class="insight-caption">Paso 3 · Complete los datos de la plantilla. Meta revisará el contenido antes de aprobar su uso.</p><label class="field">Nombre interno (minúsculas y guiones bajos)<input id="ztName" class="swal2-input"></label><label class="field">Idioma<input id="ztLang" class="swal2-input"></label><label class="field">Categoría<select id="ztCategory" class="swal2-select"><option>UTILITY</option><option>MARKETING</option></select></label><label class="field">Encabezado fijo<input id="ztHead" class="swal2-input" maxlength="60"></label><label class="field">Mensaje<textarea id="ztBody" data-message-format class="swal2-textarea" maxlength="1024"></textarea></label><label class="field">Ejemplos de variables (uno por línea)<textarea id="ztExamples" class="swal2-textarea"></textarea></label><label class="field">Pie<input id="ztFoot" class="swal2-input" maxlength="60"></label><label class="field">Botones (JSON, hasta tres)<textarea id="ztButtons" class="swal2-textarea" placeholder="Ejemplo: QUICK_REPLY"></textarea></label>',showCancelButton:true,confirmButtonText:zynkoUiLang("Enviar a Meta","Send to Meta"),didOpen:()=>{const put=(k,v)=>{document.getElementById(k).value=v;};put('ztName',t?.name||'');put('ztLang',t?.language||'es');put('ztCategory',t?.category||'UTILITY');put('ztHead',parts.HEADER?.text||'');put('ztBody',parts.BODY?.text||'');document.getElementById('ztBody').zynkoRender?.();put('ztExamples',(parts.BODY?.example?.body_text?.[0]||[]).join('\n'));put('ztFoot',parts.FOOTER?.text||'');put('ztButtons',JSON.stringify(parts.BUTTONS?.buttons||[],null,2));if(t){document.getElementById('ztName').disabled=true;document.getElementById('ztLang').disabled=true;}},preConfirm:()=>{const v=k=>document.getElementById(k).value;try{if(!/^[a-z0-9_]+$/.test(v('ztName'))||!v('ztBody').trim())throw new Error('Nombre o mensaje inválido.');const buttons=JSON.parse(v('ztButtons')||'[]');if(!Array.isArray(buttons))throw new Error('Botones inválidos.');return {template_id:t?.id||'',template_name:v('ztName'),language:v('ztLang'),category:v('ztCategory'),header:v('ztHead'),body:v('ztBody'),examples:v('ztExamples'),footer:v('ztFoot'),buttons_json:JSON.stringify(buttons)};}catch(e){Swal.showValidationMessage(e.message);return false;}}});if(!a.isConfirmed)return;const j=await channelAction(t?'channel_template_update':'channel_template_create',id,a.value);if(!j.ok)throw new Error(j.message);showNotify('success','Plantillas',j.message);};
 $$('.channel-templates').forEach(b=>b.addEventListener('click',async()=>{try{let cursor='',stack=[];for(let page=0;page<200;page++){const j=await channelAction('channel_templates_list',b.dataset.id,{after:cursor});if(!j.ok)throw new Error(j.message);const rows=j.data?.templates||[];const openDetail=async(t)=>{const action=await Swal.fire({stack:true,title:t.name,workspace:{icon:'fa-brands fa-whatsapp',subtitle:zynkoUiLang("Vista previa y administración de plantilla","Preview and manage template")},width:'min(660px,96vw)',customClass:{popup:'zynko-insight-modal'},html:`<div class="zynko-insight"><p class="insight-caption">Paso 2 · ${channelEscape(t.language)} · ${channelEscape(t.status)} · ${channelEscape(t.category)}</p><div class="template-message-preview">${(t.components||[]).map(c=>`<div><small>${channelEscape(c.type)}</small><p>${channelEscape(c.text||(c.buttons||[]).map(x=>x.text).join(' · ')||c.format||'Componente especial')}</p></div>`).join('')}</div></div>`,showCancelButton:true,showDenyButton:true,confirmButtonText:zynkoUiLang("Editar","Edit"),denyButtonText:zynkoUiLang("Eliminar","Delete"),cancelButtonText:zynkoUiLang("Volver","Back")});if(action.isConfirmed){await editChannelTemplate(b.dataset.id,t);}else if(action.isDenied){const c=await Swal.fire({stack:true,title:zynkoUiLang("Eliminar plantilla","Delete template"),text:zynkoUiLang("Esta acción se enviará a Meta. Confirme la eliminación.","Confirm that you want to send the deletion request to Meta."),showCancelButton:true,icon:'warning'});if(c.isConfirmed){const r=await channelAction('channel_template_delete',b.dataset.id,{template_id:t.id,confirm:'1'});if(!r.ok)throw new Error(r.message);showNotify('success','Plantillas',r.message);}}};const a=await Swal.fire({title:zynkoUiLang('Centro de plantillas de WhatsApp','WhatsApp template center'),workspace:{icon:'fa-brands fa-whatsapp',subtitle:zynkoUiLang('Busque, cree y administre las plantillas registradas en Meta.','Find, create, and manage templates registered with Meta.')},width:'min(1100px,96vw)',customClass:{popup:'zynko-paged-workspace'},html:`<div class="zynko-insight zynko-paged-body"><p class="insight-caption">${zynkoUiLang('Paso 1 · Elija una plantilla registrada en Meta o cree una nueva. Solo las aprobadas pueden enviarse.','Choose a template registered with Meta or create a new one. You can send approved templates.')}</p><div class="insight-filters"><label>${zynkoUiLang('Buscar','Search')}<input id="templateSearch" placeholder="${zynkoUiLang('Nombre, idioma o categoría','Name, language, or category')}"></label><label>${zynkoUiLang('Estado','Status')}<select id="templateStatus"><option value="">${zynkoUiLang('Todos','All')}</option>${[...new Set(rows.map(t=>t.status))].filter(Boolean).map(v=>`<option value="${channelEscape(v)}">${channelEscape(v)}</option>`).join('')}</select></label></div><div id="templateCards" class="template-cards"></div><nav class="zynko-modal-pagination" aria-label="${zynkoUiLang('Paginación de plantillas','Template pagination')}">
          <span>${zynkoUiLang('Página','Page')} ${stack.length+1}</span>
          <div class="zynko-modal-pagination-actions">
            <button type="button" class="soft zynko-modal-page-link" data-template-nav="prev" ${stack.length?'':'disabled'}><i class="fa-solid fa-chevron-left" aria-hidden="true"></i> ${zynkoUiLang('Anterior','Previous')}</button>
            <button type="button" class="soft zynko-modal-page-link" data-template-nav="next" ${j.data?.after?'':'disabled'}>${zynkoUiLang('Siguiente','Next')} <i class="fa-solid fa-chevron-right" aria-hidden="true"></i></button>
          </div>
        </nav></div>`,confirmButtonText:zynkoUiLang('Crear plantilla','Create template'),showCancelButton:true,cancelButtonText:zynkoUiLang('Cerrar','Close'),didOpen:()=>{const root=Swal.getPopup().querySelector('.zynko-dialog-content'),search=root.querySelector('#templateSearch'),status=root.querySelector('#templateStatus'),cards=root.querySelector('#templateCards');const draw=()=>{const filtered=rows.filter(t=>[t.name,t.language,t.category,t.status].join(' ').toLowerCase().includes(search.value.toLowerCase())&&(!status.value||t.status===status.value));cards.innerHTML=filtered.map(t=>`<button type="button" class="template-choice" data-template-id="${channelEscape(t.id)}"><span class="template-choice-head"><i class="fa-brands fa-whatsapp"></i><b>${channelEscape(t.name)}</b><span class="template-state ${t.status==='APPROVED'?'approved':t.status==='REJECTED'?'rejected':''}">${channelEscape(t.status)}</span></span><small>${channelEscape(t.language)} · ${channelEscape(t.category)}</small><span class="template-preview">${channelEscape((t.components||[]).find(c=>c.type==='BODY')?.text||zynkoUiLang('Plantilla con componentes especiales','Template with special components'))}</span><span class="template-open">${zynkoUiLang('Ver detalles y administrar','View and manage')} <i class="fa-solid fa-chevron-right"></i></span></button>`).join('')||'<p>'+zynkoUiLang('Sin plantillas para estos filtros.','No templates match these filters.')+'</p>';};search.addEventListener('input',draw);status.addEventListener('change',draw);root.addEventListener('click',e=>{const btn=e.target.closest('[data-template-id],[data-template-nav]');if(!btn)return;if(btn.dataset.templateId){const t=rows.find(x=>String(x.id)===btn.dataset.templateId);if(t){(async()=>{try{await openDetail(t);const fresh=await channelAction('channel_templates_list',b.dataset.id,{after:cursor});if(fresh.ok){rows.splice(0,rows.length,...(fresh.data?.templates||[]));draw();}}catch(err){showNotify('error','Plantillas',err.message);}})();}return;}Swal.getPopup().querySelector('.zynko-dialog-confirm').dataset.choice='__'+btn.dataset.templateNav;Swal.getPopup().querySelector('.zynko-dialog-confirm').click();});draw();},preConfirm:async()=>{const choice=Swal.getPopup().querySelector('.zynko-dialog-confirm').dataset.choice;if(choice)return choice;try{await editChannelTemplate(b.dataset.id);const fresh=await channelAction('channel_templates_list',b.dataset.id,{after:cursor});if(fresh.ok){rows.splice(0,rows.length,...(fresh.data?.templates||[]));const root=Swal.getPopup().querySelector('.zynko-dialog-content');root.querySelector('#templateSearch').dispatchEvent(new Event('input'));}}catch(err){showNotify('error','Plantillas',err.message);}return false;}});if(!a.isConfirmed)return;if(a.value==='__next'){stack.push(cursor);cursor=j.data.after;continue;}if(a.value==='__prev'){cursor=stack.pop()||'';continue;}if(a.value==='__new'){await editChannelTemplate(b.dataset.id);continue;}}}catch(e){showNotify('error','Plantillas',e.message);}}));
 const openQr=async(id,b=null)=>{
   if(b?.disabled)return;if(b)b.disabled=true;let timer=null,closed=false,busy=false;
   const poll=async()=>{if(closed||busy)return;busy=true;try{const fd=new FormData();fd.append('action','channel_qr_start');fd.append('channel_csrf',channelCSRF());fd.append('id',id);const j=await post(fd);if(closed)return;if(!j.ok){closed=true;Swal.close();showNotify('error','WhatsApp QR',j.message);return;}if(j.data?.connected){closed=true;Swal.close();showNotify('success','WhatsApp QR',zynkoUiLang('Sesión conectada.','Session connected.'));location.reload();return;}const img=document.getElementById('zynkoQrImage');const msg=document.getElementById('zynkoQrMessage');if(img&&typeof j.data?.qr==='string'&&/^data:image\/png;base64,[A-Za-z0-9+/=]+$/.test(j.data.qr)){img.src=j.data.qr;img.hidden=false;if(msg)msg.textContent=zynkoUiLang('Escanee desde Dispositivos vinculados.','Scan from Linked devices.');}else if(img){img.hidden=true;img.removeAttribute('src');}}catch(e){if(!closed){closed=true;Swal.close();showNotify('error','WhatsApp QR',zynkoUiLang('No se pudo consultar la sesión.','Could not query the session.'));}}finally{busy=false;}};
   try{await Swal.fire({title:zynkoUiLang('Vincular WhatsApp por QR','Link WhatsApp via QR'),html:'<p id="zynkoQrMessage"></p><img id="zynkoQrImage" hidden alt="QR WhatsApp" style="max-width:290px;width:100%;border-radius:16px">',icon:'info',confirmButtonText:zynkoUiLang('Cerrar','Close'),allowOutsideClick:false,timer:180000,didOpen:()=>{const msg=document.getElementById('zynkoQrMessage');if(msg)msg.textContent=zynkoUiLang('Generando QR…','Generating QR…');poll();timer=setInterval(poll,2500);},willClose:()=>{closed=true;clearInterval(timer);}});}finally{closed=true;clearInterval(timer);if(b)b.disabled=false;}
 };$$('.channel-qr').forEach(b=>b.addEventListener('click',()=>openQr(b.dataset.id,b)));
 bindAjax('#userForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#userEditForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#avatarForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#settingsForm',(j,f)=>{const t=f.querySelector('[name=theme]')?.value||'system';applyZynkoTheme(t);setTimeout(()=>location.reload(),700)}); bindAjax('#seoForm',()=>setTimeout(()=>location.reload(),550)); $('#publicFaqForm')?.addEventListener('invalid',e=>{const card=e.target.closest('.faq-admin-card');if(card)card.open=true;},true); bindAjax('#publicFaqForm',(j,f)=>{f.querySelectorAll('.faq-admin-card').forEach(card=>{const title=card.querySelector('summary b'),field=card.querySelector('input[name$="[q_es]"]');if(title&&field)title.textContent=title.textContent.split(' · ')[0]+' · '+field.value.trim();});}); bindAjax('#publicSiteForm',()=>setTimeout(()=>location.reload(),550)); bindAjax('#metaPlatformForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#envAdminForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#envFullForm',(j,f)=>{const d=j.data||{},key=$('#envFullKey'),list=$('.env-full-list');if(!key||!list||!d.key)return;let row=[...list.querySelectorAll('[data-env-key]')].find(x=>x.dataset.envKey===d.key);if(!row){row=document.createElement('div');row.className='field';row.dataset.envKey=d.key;row.append(document.createElement('label'),document.createElement('small'));row.lastElementChild.className='field-help';list.append(row);}row.firstElementChild.textContent=d.key;row.lastElementChild.textContent=d.display??'';[...list.children].sort((a,b)=>(a.dataset.envKey||'').localeCompare(b.dataset.envKey||'')).forEach(x=>list.append(x));if(![...key.options].some(o=>o.value===d.key))key.add(new Option(d.key,d.key));[...key.options].slice(2).sort((a,b)=>a.value.localeCompare(b.value)).forEach(o=>key.append(o));key.value=d.key;key.dispatchEvent(new Event('change',{bubbles:true}));if(window.jQuery)window.jQuery(key).trigger('change.select2');const count=$('#envFullCount');if(count)count.textContent=`Solo Owner principal · ${d.count} variables existentes · respaldo automático`;if(!d.protected){document.querySelectorAll('#envAdminForm [name],#metaPlatformForm [name]').forEach(el=>{if(el.name==='env_'+d.key&&el.type!=='password'){el.value=d.display;if(window.jQuery&&el.tagName==='SELECT')window.jQuery(el).trigger('change.select2');}});}f.querySelector('[name=owner_password]').value='';f.querySelector('[name=allow_empty]').checked=false;$('#envNewKey').value='';$('#envNewValue').value='';$('#envNewValue').type='password';$('#envRevealValue').checked=false;}); bindAjax('#serviceMonitorForm',()=>setTimeout(()=>location.reload(),550)); bindAjax('#apiPolicyForm',()=>setTimeout(()=>location.reload(),550)); bindAjax('#botForm',()=>setTimeout(()=>location.reload(),700)); bindAjax('#openAiProviderForm',()=>setTimeout(()=>location.reload(),550)); bindAjax('#tenantAiForm',()=>setTimeout(()=>location.reload(),550)); bindAjax('#assignForm',()=>ZynkoModal.close('#assignModal'));
 // search + records-per-page behavior
 const refreshRecordList=(panel)=>{
   const q=(panel.querySelector('.list-search')?.value||'').trim().toLowerCase();
   const select=panel.querySelector('.records-per-page');
   const limit=select?.value==='all'?Infinity:Math.max(1,parseInt(select?.value||'10',10));
   const isUsers=panel.id==='usersDirectoryPanel';
   const role=isUsers?(document.querySelector('#usersRoleFilter')?.value||''):'';
   const status=isUsers?(document.querySelector('#usersStatusFilter')?.value||''):'';
   let shown=0,matchesTotal=0;
   $$('.searchable',panel).forEach(item=>{
     const haystack=((item.dataset.search||'')+' '+item.textContent).toLowerCase();
     const matches=(!q||haystack.includes(q))&&(!role||item.dataset.role===role)&&(!status||item.dataset.status===status);
     if(matches)matchesTotal++;
     const visible=matches&&shown<limit;
     item.hidden=!visible;
     if(visible)shown++;
   });
   const empty=panel.querySelector('.directory-empty-state');
   if(empty)empty.hidden=matchesTotal!==0;
 };
 $$('.list-search').filter(inp=>!inp.closest('.conv-list')).forEach(inp=>{const panel=inp.closest('.panel')||document,wrap=inp.closest('.search-wrap')||inp.parentElement,clear=wrap?.querySelector('.clear-search');const run=()=>{const q=inp.value.trim();if(clear)clear.hidden=!q;refreshRecordList(panel);};inp.addEventListener('input',run);clear?.addEventListener('click',()=>{inp.value='';run();inp.focus()});run();});
 $$('.records-per-page').forEach(sel=>{const panel=sel.closest('.panel')||document;const all=sel.querySelector('option[value="all"]');if(all){const total=$$('.searchable',panel).length;all.textContent=zynkoUiLang(`Todos (${total})`,`All (${total})`);}sel.addEventListener('change',()=>refreshRecordList(panel));refreshRecordList(panel);});
 ['#usersRoleFilter','#usersStatusFilter'].forEach(sel=>document.querySelector(sel)?.addEventListener('change',()=>refreshRecordList(document.querySelector('#usersDirectoryPanel'))));document.querySelector('#usersFilterClear')?.addEventListener('click',()=>{const r=document.querySelector('#usersRoleFilter'),s=document.querySelector('#usersStatusFilter');if(r)r.value='';if(s)s.value='';if(window.jQuery){jQuery('#usersRoleFilter,#usersStatusFilter').trigger('change.select2')}refreshRecordList(document.querySelector('#usersDirectoryPanel'));});document.querySelectorAll('.team-role-filter').forEach(btn=>btn.addEventListener('click',()=>{const r=document.querySelector('#usersRoleFilter'),panel=document.querySelector('#usersDirectoryPanel');if(r){r.value=btn.dataset.role||'';if(window.jQuery)jQuery(r).trigger('change.select2');}if(panel){refreshRecordList(panel);panel.scrollIntoView({behavior:'smooth',block:'start'});panel.classList.add('hash-focus');setTimeout(()=>panel.classList.remove('hash-focus'),1400);}}));
 // Paginación exclusiva de Conversaciones: respeta filtros, búsqueda y actualizaciones en tiempo real.
 (()=>{
  const panel=document.querySelector('.conv-list'),search=panel?.querySelector('.list-search'),list=panel?.querySelector('.conversation-scroll');
  const footer=panel?.querySelector('#inboxConversationPagination'),nav=panel?.querySelector('#inboxConversationPageNav');
  const summary=panel?.querySelector('#inboxConversationPageSummary');
  if(!panel||!search||!list||!footer||!nav||!summary)return;
  const clear=panel.querySelector('.inbox-search .clear-search');
  const size=panel.querySelector('#inboxPageSize');
  let page=1,timer;
  const request=(target)=>{
   list.dataset.request=String(target);
   document.dispatchEvent(new Event('zynko:page-request'));
  };
  const numbers=(total,current)=>{
   const set=new Set([1,total]);for(let i=Math.max(2,current-2);i<=Math.min(total-1,current+2);i++)set.add(i);
   return [...set].sort((a,b)=>a-b);
  };
  const button=(label,target,disabled=false,active=false)=>{
   const el=document.createElement('button');el.type='button';el.className='company-page-btn'+(active?' active':'');
   el.textContent=label;el.disabled=disabled;el.dataset.inboxPage=String(target);
   if(active)el.setAttribute('aria-current','page');return el;
  };
  const render=()=>{
   const total=Number(list.dataset.total),limit=Number(list.dataset.size),pages=Math.max(1,Math.ceil(total/limit));
   page=Number(list.dataset.page);
   const start=total?(page-1)*limit+1:0,end=Math.min(total,page*limit);
   summary.textContent=start+'–'+end+zynkoUiLang(' de '+total+' conversaciones',' of '+total+' conversations');
   const nodes=[button(zynkoUiLang('‹ Anterior','‹ Previous'),page-1,page===1)];
   let previous=0;
   for(const n of numbers(pages,page)){
    if(previous&&n-previous>1){const dots=document.createElement('span');dots.className='company-page-dots';dots.textContent='…';nodes.push(dots)}
    nodes.push(button(String(n),n,false,n===page));previous=n;
   }
   nodes.push(button(zynkoUiLang('Siguiente ›','Next ›'),page+1,page===pages));
   nav.replaceChildren(...nodes);
   footer.hidden=false;
  };
  const run=()=>{if(clear)clear.hidden=!search.value;clearTimeout(timer);timer=setTimeout(()=>request(1),220);};
  search.maxLength=120;
  search.addEventListener('input',run);
  clear?.addEventListener('click',e=>{e.preventDefault();search.value='';run();search.focus();});
  if(window.jQuery)jQuery(size).on('change',()=>request(1));else size?.addEventListener('change',()=>request(1));
  nav.addEventListener('click',e=>{const btn=e.target.closest('button[data-inbox-page]');if(!btn||btn.disabled)return;
   request(Number(btn.dataset.inboxPage));list.scrollTop=0;});
  document.addEventListener('zynko:conversation-list-updated',render);
  render(true);
 })();
 // Directory views: detail / mini, persisted per module.
 $$('.directory-view-toggle').forEach(group=>{
   const directory=group.dataset.directory||'directory';
   const panel=group.closest('.panel')||document;
   const list=directory==='companies'?document.querySelector('#companyGrid'):(directory==='billing'?document.querySelector('#billingPlanDirectory'):panel.querySelector('.users-directory-list,.card-list'));
   if(!list)return;
   const key='zynko.directory.view.'+directory;
   const apply=(view,persist=true)=>{
     const safe=view==='mini'?'mini':'detail';
     list.classList.toggle('view-mini',safe==='mini');
     list.classList.toggle('view-detail',safe==='detail');
     group.querySelectorAll('.directory-view-btn').forEach(btn=>{const active=btn.dataset.view===safe;btn.classList.toggle('active',active);btn.setAttribute('aria-pressed',active?'true':'false')});
     document.querySelectorAll(`[data-directory="${directory}"]`).forEach(g=>g.querySelectorAll('.directory-view-btn').forEach(btn=>{const active=btn.dataset.view===safe;btn.classList.toggle('active',active);btn.setAttribute('aria-pressed',active?'true':'false')}));
     const exportScope=panel.closest('.panel')||panel;exportScope.querySelectorAll('[data-export-base]').forEach(a=>{a.href=(a.dataset.exportBase||a.getAttribute('href').split('&view=')[0])+'&view='+safe});
     if(persist)zynkoUiPrefs.set(key,safe)
   };
   const saved=zynkoUiPrefs.get(key,'detail')||'detail'
   apply(saved,false);
   group.addEventListener('click',e=>{const btn=e.target.closest('.directory-view-btn');if(btn)apply(btn.dataset.view)});
 });
 // inbox rich composer
 const messageInput=$('#messageInput');


})();


// ZYNKO final functional controls
(()=>{const $=(s,c=document)=>c.querySelector(s),$$=(s,c=document)=>[...c.querySelectorAll(s)];const post=async f=>{const fd=f instanceof FormData?f:new FormData(f);const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};const bind=(id,reload=true)=>$(id)?.addEventListener('submit',async e=>{e.preventDefault();const j=await post(e.currentTarget);showNotify(j.ok?'success':'error',j.message,j.ok?'Listo':'Error');if(j.ok&&reload)setTimeout(()=>location.reload(),500)});
$$('.subscriptionAssignForm').forEach(f=>f.addEventListener('submit',async e=>{e.preventDefault();const j=await post(e.currentTarget);showNotify(j.ok?'success':'error',j.message,j.ok?'Plan asignado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)}));
 $('#openAiTestBtn')?.addEventListener('click',async()=>{const fd=new FormData();fd.append('action','ai_provider_test');const j=await ajax(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'OpenAI conectado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)});
 $('#openAiUsageBtn')?.addEventListener('click',async()=>{const b=$('#openAiUsageBtn');if(b)b.disabled=true;const fd=new FormData();fd.append('action','ai_provider_refresh_usage');const j=await ajax(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Consumo actualizado':'Error');if(j.ok)setTimeout(()=>location.reload(),450);else if(b)b.disabled=false;});
$('#apiKeyForm')?.addEventListener('submit',async e=>{e.preventDefault();const form=e.currentTarget,btn=form.querySelector('.modal-actions button.primary');if(btn?.disabled)return;const before=btn?.innerHTML;if(btn){btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Generando…';}try{const j=await post(form);if(!j.ok||!j.data?.api_key)throw new Error(j.message||'No se pudo generar la clave.');const result=$('#apiKeyResultModal'),secret=$('#apiKeyResultValue');if(!result||!secret)throw new Error('No se encontró el modal de la credencial.');showNotify('success','Clave API creada','Copie y guarde la clave de forma segura.');const source=$('#apiKeyModal');
  // Preserve the creation form under the one-time-secret dialog. Do not reload
  // until the user finishes creating credentials and closes the original form.
  secret.value=j.data.api_key;
  result.classList.add('open');result.setAttribute('aria-hidden','false');
  document.body.classList.add('modal-open');
  source?.setAttribute('aria-hidden','true');
  if(source)source.inert=true;
  const watcher=new MutationObserver(()=>{
    if(result.classList.contains('open'))return;
    watcher.disconnect();secret.value='';
    if(source?.classList.contains('open')){
      source.inert=false;source.setAttribute('aria-hidden','false');
      // Keep the original form ready for another key, without exposing the secret.
      form.reset();window.jQuery?.(form).find('select.select2-hidden-accessible').trigger('change.select2');
      const closeWatcher=new MutationObserver(()=>{
        if(source.classList.contains('open'))return;
        closeWatcher.disconnect();location.reload();
      });
      closeWatcher.observe(source,{attributes:true,attributeFilter:['class']});
      source.querySelector('[name=system_name]')?.focus({preventScroll:true});
    }else location.reload();
  });
  watcher.observe(result,{attributes:true,attributeFilter:['class']});secret.select();}catch(err){showNotify('error','Clave API',err.message||'No se pudo procesar la solicitud.');}finally{if(btn){btn.disabled=false;btn.innerHTML=before;}}});$('#copyApiKeyResult')?.addEventListener('click',()=>{const value=$('#apiKeyResultValue')?.value;if(value)window.ZynkoCopyNotify?.(value,'Clave API copiada. Guárdela en un lugar seguro.');});
$$('.api-key-rotate').forEach(b=>b.addEventListener('click',async()=>{
 const confirm=await Swal.fire({title:zynkoUiLang("Generar nueva clave API","Generate a new API key"),html:zynkoUiLang('Se creará una nueva credencial con la misma configuración y <b>se revocará inmediatamente la anterior</b>. IZZY u otro sistema dejará de funcionar hasta actualizar su clave cifrada. ¿Desea continuar?','ZYNKO will create a credential with the same configuration and <b>revoke the previous key immediately</b>. Update the encrypted key in IZZY or any connected system to restore access. Continue?'),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, generar nueva clave","Yes, generate a new key"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});
 if(!confirm.isConfirmed)return;
 const fd=new FormData();fd.append('action','api_key_rotate');fd.append('api_key_id',b.dataset.id);
 b.disabled=true;
 try{const j=await post(fd);if(!j.ok||!j.data?.api_key)throw new Error(j.message||zynkoUiLang('No se pudo generar la nueva clave.','The new key could not be generated.'));
 const dialog=$('#apiKeyResultModal'),input=$('#apiKeyResultValue');if(!dialog||!input)throw new Error(zynkoUiLang('Se generó la clave pero no se encontró el modal seguro.','The key was generated, but the secure dialog was unavailable.'));
 input.value=j.data.api_key;dialog.classList.add('open');dialog.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');
 const observer=new MutationObserver(()=>{if(dialog.classList.contains('open'))return;observer.disconnect();input.value='';location.reload()});observer.observe(dialog,{attributes:true,attributeFilter:['class']});
 showNotify('success',zynkoUiLang('Clave API renovada','API key rotated'),zynkoUiLang('Copie la nueva credencial. La anterior ya no funciona.','Copy the new credential. The previous key has been revoked.'));
 }catch(err){showNotify('error','Clave API',err.message||zynkoUiLang('No se pudo renovar.','The key could not be rotated.'))}finally{b.disabled=false}
}));
$$('.api-key-revoke').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Revocar clave API","Revoke API key"),text:zynkoUiLang("El sistema externo dejará de poder autenticarse inmediatamente.","The external system will lose access immediately."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, revocar","Yes, revoke"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','api_key_revoke');fd.append('api_key_id',b.dataset.id);const j=await post(fd);showNotify(j.ok?'success':'error',j.message,j.ok?zynkoUiLang('Clave revocada','Key revoked'):'Error');if(j.ok)setTimeout(()=>location.reload(),450)}));
document.addEventListener('click',event=>{
  const help=event.target.closest('.subscription-status-help');
  if(!help)return;
  const guide=help.nextElementSibling;
  help.focus({preventScroll:true});
  Swal.fire({
    title:zynkoUiLang("Estados de suscripción","Subscription statuses"),
    workspace:{icon:'fa-solid fa-circle-question',subtitle:zynkoUiLang("Cómo influye cada estado en el acceso al plan.","How each status affects plan access.")},
    customClass:{popup:'subscription-status-guide-dialog'},
    html:guide.content.cloneNode(true),
    closeOnly:true,
    confirmButtonText:zynkoUiLang("Cerrar","Close"),
    confirmButtonIcon:'fa-solid fa-xmark'
  });
});
$('#helpBtn')?.addEventListener('click',()=>{
  const page=new URLSearchParams(location.search).get('page')||'dashboard';
  const help={
    dashboard:[zynkoUiLang("Dashboard","Dashboard"),zynkoUiLang("Revise las visitas, los canales conectados y la actividad reciente. Use los filtros de período para comparar resultados.","Review visits, connected channels, and recent activity. Use the date filters to compare results.")],
    inbox:[zynkoUiLang("Bandeja de entrada","Inbox"),zynkoUiLang("Use los controles superiores para mostrar u ocultar los paneles. Expandir concentra la vista en el chat y Restaurar recupera la distribución anterior. Use Clasificaciones para cambiar la lista sin perder el borrador.","Use the top controls to show or hide panels. Expand focuses the chat and Restore brings back the previous layout. Use Classifications to change the list without losing the draft.")],
    clients:[zynkoUiLang("Clientes","Clients"),zynkoUiLang("Busque en Directorio y abra Cliente 360° desde Acciones. Use Seguimientos para revisar la agenda y Productos y servicios para consultar el catálogo de interés.","Search Directory and open Client 360 from Actions. Use Follow-ups to review the agenda and Products and services to check the interest catalog.")],
    channels:[zynkoUiLang("Canales","Channels"),zynkoUiLang("En Coexistencia, use Validar conexión para comprobar la autorización y el activo. Si Meta rechaza la consulta, revise el resultado y contraste el estado local con la actividad de recepción y envío.","In Coexistence, use Verify connection to check authorization and asset identity. If Meta rejects the check, inspect the result and compare the local state with inbound and outbound activity.")],
    integrations:[zynkoUiLang("API e integraciones","API and integrations"),zynkoUiLang("<ul><li><b>Requisitos:</b> plan vigente con API, canal conectado y permisos para la operación.</li><li><b>Claves:</b> cree una por sistema y autorice la IP pública de salida. Consulte la ficha para revisar el canal, el modo de envío, los permisos y la política de acceso.</li><li><b>Prueba:</b> consulte primero los canales. Si WhatsApp devuelve un envío en cola, consulte después su estado por UUID.</li><li><b>Webhook:</b> use Nuevo webhook para enviar eventos de ZYNKO a un sistema externo.</li></ul>","<ul><li><b>Requirements:</b> an active plan with API access, a connected channel, and permission for the operation.</li><li><b>Keys:</b> create one for each system and authorize its public outbound IP address. Open key details to review the channel, sending mode, permissions, and access policy.</li><li><b>Test:</b> list your channels first. If WhatsApp queues a message, check its status by UUID.</li><li><b>Webhook:</b> use New webhook to send ZYNKO events to an external system.</li></ul>")],
    billing:[zynkoUiLang("Planes y suscripción","Plans and subscription"),zynkoUiLang("<ul><li><b>Catálogo:</b> compare canales, módulos y límites. Los cargos de proveedores externos se gestionan por separado.</li><li><b>Solicitudes:</b> los propietarios y administradores de una empresa pueden solicitar un cambio disponible. El administrador de la plataforma revisa las solicitudes.</li><li><b>Asignación:</b> el administrador de la plataforma aplica el plan a la empresa y elige su estado. Activo habilita el plan, Gracia mantiene el acceso temporal y Suspendido o Cancelado detienen el acceso que concede el plan.</li><li><b>Acceso API:</b> la clave debe pertenecer a una empresa con plan vigente que incluya API y debe tener permisos para la operación.</li></ul>","<ul><li><b>Catalog:</b> compare channels, features, and limits. External provider charges are managed separately.</li><li><b>Requests:</b> company owners and administrators can request an available change. The platform administrator reviews requests.</li><li><b>Assignment:</b> the platform administrator assigns a plan and status. Active enables the plan, Grace keeps access temporarily, and Suspended or Canceled ends access granted by the plan.</li><li><b>API access:</b> the key must belong to a company with an active plan that includes API access and must have permission for the operation.</li></ul>")],
    settings:[zynkoUiLang("Configuración","Settings"),zynkoUiLang("Administre las preferencias de su empresa; los secretos del servidor están reservados al administrador autorizado.","Manage your company preferences. Only authorized administrators can access server secrets.")],
    webchat:[zynkoUiLang("NIVO Web Chat","NIVO Web Chat"),zynkoUiLang("Autorice un sitio, copie el código de instalación y pruebe el chat desde su página.","Authorize a site, copy the installation code, and test the chat from your page.")],
    chatbot:[zynkoUiLang("NIVO IA","NIVO AI"),zynkoUiLang("Configure el conocimiento y reglas de su empresa. La IA externa depende del plan y del presupuesto.","Configure your company knowledge and rules. External AI depends on your plan and budget.")],
    automations:[zynkoUiLang("Automatizaciones","Automations"),zynkoUiLang("Configure reglas, audiencias y campañas. Use únicamente destinatarios con consentimiento.","Configure rules, audiences, and campaigns. Use only recipients who have given consent.")],
    email:[zynkoUiLang("Correo","Email"),zynkoUiLang("Configure y valide el envío y la recepción antes de activar el canal.","Configure and validate sending and receiving before enabling the channel.")],
    users:[zynkoUiLang("Usuarios","Users"),zynkoUiLang("Gestione usuarios, roles y accesos de su empresa.","Manage your company's users, roles, and access.")],
    companies:[zynkoUiLang("Empresas","Companies"),zynkoUiLang("<ul><li><b>Directorio:</b> filtre por nombre, propietario, estado o plan. La tarjeta muestra al usuario principal y el plan de cada empresa.</li><li><b>Crear empresa:</b> registre el usuario principal que administrará esa empresa. Cada miembro inicia sesión con sus propios datos.</li><li><b>Asignar plan:</b> en Acciones, elija un plan y su estado. La asignación aplica los canales, módulos y límites a toda la empresa.</li><li><b>Estado de la empresa:</b> administra el acceso operativo de la empresa. El estado de suscripción controla la vigencia del plan.</li></ul>","<ul><li><b>Directory:</b> filter by name, owner, status, or plan. The card shows the primary user and plan for each company.</li><li><b>Create company:</b> register the primary user who will manage the company. Each member signs in with their own credentials.</li><li><b>Assign plan:</b> under Actions, choose a plan and status. The assignment applies channels, features, and limits to the entire company.</li><li><b>Company status:</b> controls the company's operational access. Subscription status controls plan access.</li></ul>")],
    documentation:[zynkoUiLang("Documentación","Documentation"),zynkoUiLang("Consulte autenticación, endpoints, ejemplos y versiones de la API.","Review authentication, endpoints, examples, and API versions.")],
    onboarding:[zynkoUiLang("Primeros pasos","Getting started"),zynkoUiLang("Complete la identidad, apariencia, canales y usuarios de su empresa.","Complete your company identity, appearance, channels, and users.")],
  };
  const item=Object.hasOwn(help,page)?help[page]:[
    zynkoUiLang("Ayuda","Help"),
    zynkoUiLang("Consulte la documentación de ZYNKO para conocer las opciones de este módulo.","See the ZYNKO documentation for options available in this module.")
  ];
  const flowGuide=page==='chatbot'?document.getElementById('nivo-flow-help'):null;
  Swal.fire({
    title:item[0],
    workspace:{icon:'fa-solid fa-circle-question',subtitle:zynkoUiLang('Ayuda contextual de ZYNKO','ZYNKO help for this page')},
    html:`<div class="context-help-content">${item[1]}${flowGuide?.innerHTML??''}</div><div class="context-help-actions"><a class="secondary-action" href="?page=documentation" style="text-decoration:none;display:inline-flex;align-items:center;gap:8px"><i class="fa-solid fa-book-open"></i> ${zynkoUiLang('Abrir documentación y guías','Open documentation and guides')}</a></div>`,
    closeOnly:true,
    confirmButtonText:zynkoUiLang('Cerrar','Close'),
    confirmButtonIcon:'fa-solid fa-xmark'
  });
});
document.querySelectorAll('[data-webhook-control]').forEach(button=>button.addEventListener('click',async()=>{
 const form=new FormData();
 form.set('action','integration_webhook_control');
 form.set('operation',button.dataset.webhookControl);
 form.set('webhook_id',button.dataset.id);
 button.disabled=true;
 try{
  const result=await post(form);
  if(result.ok)location.reload();
  else showNotify('error','Error',result.message);
 }catch(error){showNotify('error','Error',error.message);}
 finally{button.disabled=false;}
}));
$('#integrationForm')?.addEventListener('submit',async e=>{e.preventDefault();const j=await post(e.currentTarget);if(j.ok){await Swal.fire({title:zynkoUiLang("Integración creada","Integration created"),html:'Guarda este secreto para validar firmas de ZYNKO:<br><code style="display:block;margin-top:12px;word-break:break-all">'+String(j.data?.webhook_secret||'')+'</code>',icon:'success',confirmButtonText:zynkoUiLang("Entendido","Got it"),allowOutsideClick:false});location.reload();}else showNotify('error','Error',j.message)});bind('#knowledgeForm');
$$('.user-actions').forEach(b=>b.addEventListener('click',()=>{const u=JSON.parse(b.dataset.user);const m=$('#userEditModal');m.querySelectorAll('[name=user_id]').forEach(x=>x.value=u.id);m.querySelector('[name=name]').value=u.name;m.querySelector('[name=role]').value=u.role_code;m.querySelector('[name=status]').value=u.status;if(window.jQuery)jQuery(m).find('.select2').trigger('change');m.classList.add('open')}));
})();

// ZYNKO final interaction pass: fullscreen, plans and new conversations.
(()=>{const $=(s,c=document)=>c.querySelector(s),$$=(s,c=document)=>[...c.querySelectorAll(s)];
 const ajax=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};
 // V2.31.14 · Fullscreen persistente mediante shell con iframe del mismo origen.
 // El documento principal permanece en Fullscreen y los cambios de módulo navegan dentro del iframe,
 // evitando que el navegador cierre Fullscreen al cambiar de página.
 const isFullscreenFrame=window.self!==window.top;
 const fullscreenElement=()=>document.fullscreenElement||document.webkitFullscreenElement||null;
 const syncFsIcon=active=>{
   const btn=$('#fullscreenBtn'),i=btn?.querySelector('i');
   if(!btn||!i)return;
   const on=active??!!fullscreenElement();
   i.className=on?'fa-solid fa-compress':'fa-solid fa-expand';
   btn.setAttribute('aria-pressed',on?'true':'false');
   btn.title=on?'Salir de pantalla completa':'Pantalla completa · oculta la barra de tareas';
 };
 if(isFullscreenFrame){
   syncFsIcon(true);
   $('#fullscreenBtn')?.addEventListener('click',()=>{try{window.parent.postMessage({type:'zynko:fullscreen-exit'},location.origin)}catch(_){}});
 }else{
   let fsFrame=null,fsExitRequested=false;
   const fsPreference=on=>{try{sessionStorage.setItem('zynko.fullscreen.requested',on?'1':'0')}catch(_){}};
   const frameRelativeUrl=url=>{try{const u=new URL(url,location.href);return u.pathname+u.search+u.hash}catch(_){return location.pathname+location.search+location.hash}};
   const mountFullscreenFrame=()=>{
     if(fsFrame?.isConnected)return fsFrame;
     fsFrame=document.createElement('iframe');
     fsFrame.id='zynkoFullscreenFrame';
     fsFrame.name='zynkoFullscreenFrame';
     fsFrame.title='ZYNKO pantalla completa';
     fsFrame.src=location.href;
     fsFrame.setAttribute('allow','clipboard-read; clipboard-write');
     document.body.appendChild(fsFrame);
     document.documentElement.classList.add('zynko-fullscreen-shell-root');
     document.body.classList.add('zynko-fullscreen-shell');
     fsFrame.addEventListener('load',()=>{try{history.replaceState(history.state,'',frameRelativeUrl(fsFrame.contentWindow.location.href))}catch(_){}});
     return fsFrame;
   };
   const unmountFullscreenFrame=(navigate=true)=>{
     let target='';try{target=fsFrame?.contentWindow?.location?.href||''}catch(_){}
     fsFrame?.remove();fsFrame=null;document.body.classList.remove('zynko-fullscreen-shell');document.documentElement.classList.remove('zynko-fullscreen-shell-root');
     if(navigate&&target){const next=frameRelativeUrl(target),current=location.pathname+location.search+location.hash;if(next!==current)location.replace(next)}
   };
   const enterFullscreen=async()=>{
     try{
       const el=document.documentElement;
       if(el.requestFullscreen)await el.requestFullscreen({navigationUI:'hide'});
       else if(el.webkitRequestFullscreen)el.webkitRequestFullscreen();
       else throw new Error('Fullscreen API no disponible');
       mountFullscreenFrame();syncFsIcon(true);fsPreference(true);
       showNotify('success','Pantalla completa','Puedes navegar por todos los módulos sin salir de pantalla completa. ESC permite salir.');
       return true;
     }catch(e){showNotify('error','No se pudo activar pantalla completa','El navegador no permitió activar la pantalla completa.');return false}
   };
   const exitFullscreen=async()=>{
     fsExitRequested=true;fsPreference(false);
     try{
       if(document.exitFullscreen)await document.exitFullscreen();
       else if(document.webkitExitFullscreen)document.webkitExitFullscreen();
     }catch(_){}
     if(!fullscreenElement()){unmountFullscreenFrame(true);syncFsIcon(false)}
     fsExitRequested=false;
   };
   $('#fullscreenBtn')?.addEventListener('click',async()=>{if(fullscreenElement())await exitFullscreen();else await enterFullscreen()});
   const handleFsChange=()=>{const active=!!fullscreenElement();syncFsIcon(active);if(active){mountFullscreenFrame();return;}if(fsFrame&&!fsExitRequested){fsPreference(false);unmountFullscreenFrame(true)}};
   document.addEventListener('fullscreenchange',handleFsChange);
   document.addEventListener('webkitfullscreenchange',handleFsChange);
   window.addEventListener('message',e=>{if(e.origin!==location.origin||e.source!==fsFrame?.contentWindow||e.data?.type!=='zynko:fullscreen-exit')return;exitFullscreen()});
   syncFsIcon(false);try{if(sessionStorage.getItem('zynko.fullscreen.requested')==='1'&&!fullscreenElement()){const b=$('#fullscreenBtn');if(b){b.setAttribute('title','Restaurar pantalla completa');b.setAttribute('aria-label','Restaurar pantalla completa');b.classList.add('fullscreen-restore-ready');}}}catch(_){}
 }
 function syncPlanChannelRequirements(form){
   if(!form)return;
   const free=!!form.is_default_free?.checked,quota=form.elements.namedItem('max_channels'),distinct=form.elements.namedItem('distinct_external_types');
   const choices=[...form.querySelectorAll('input[name="allowed_channels[]"][type=checkbox]')];
   choices.forEach(input=>{input.disabled=free;if(free)input.checked=false;input.closest('.billing-option')?.classList.remove('is-fixed')});
   const selected=choices.filter(input=>input.checked),count=selected.length,ready=selected.filter(input=>input.dataset.channelReady==='1').length;
   if(distinct){distinct.disabled=free;if(free)distinct.checked=true;}
   if(quota){quota.readOnly=free;if(free)quota.value='1';const limited=!!distinct?.checked;
     if(limited)quota.max=String(count+1);else quota.max='999999';
     const raw=quota.value.trim(),n=raw===''?(limited?count:null):Math.max(0,Number(raw)-1);
     quota.setCustomValidity(limited&&n!==null&&n>count?'El máximo no puede superar los tipos seleccionados.':'');
     const heading=form.querySelector('[data-plan-capacity-preview]'),availability=form.querySelector('[data-plan-availability-preview]');
     if(heading)heading.textContent=free||!count||n===0?'Sin canales externos':limited?`Hasta ${Math.min(n,count)} de ${count} canales externos`:n===null?`Conexiones ilimitadas · ${count} tipos elegibles`:`Hasta ${n} conexiones externas · ${count} tipos elegibles`;
     if(availability)availability.textContent=`${ready+1} de ${count+1} canales disponibles actualmente · ${ready} de ${count} externos`;
   }
 }
 const planChannelForm=$('#planForm');
 if(planChannelForm){
   planChannelForm.addEventListener('change',e=>{if(e.target.name==='is_default_free'&&e.target.checked){const x=planChannelForm.elements.namedItem('is_free_plan');if(x)x.checked=true;}if(e.target.name==='is_free_plan'&&!e.target.checked){const x=planChannelForm.elements.namedItem('is_default_free');if(x)x.checked=false;}if(e.target.name==='is_free_plan'&&e.target.checked){const x=planChannelForm.elements.namedItem('monthly_price');if(x)x.value='0';}});
   planChannelForm.addEventListener('change',e=>{if(['monthly_price','is_default_free','is_free_plan','max_external_channels','distinct_external_types','allowed_channels[]'].includes(e.target.name))syncPlanChannelRequirements(planChannelForm)});
   planChannelForm.addEventListener('input',e=>{if(['monthly_price','max_external_channels'].includes(e.target.name))syncPlanChannelRequirements(planChannelForm)});
   planChannelForm.addEventListener('reset',()=>setTimeout(()=>syncPlanChannelRequirements(planChannelForm),0));
   syncPlanChannelRequirements(planChannelForm);
 }
 $$('.plan-edit').forEach(b=>b.addEventListener('click',()=>{const p=JSON.parse(b.dataset.plan),m=$('#planModal'),f=$('#planForm');f.reset();f.plan_id.value=p.id;f.name.value=p.name;f.monthly_price.value=Number(p.monthly_price)>0?p.monthly_price:'';f.currency.value=p.currency;f.max_users.value=Number(p.max_users)>0?p.max_users:'';if(f.elements.namedItem('max_channels'))f.elements.namedItem('max_channels').value=Number(p.max_channels)>0?p.max_channels:'';const distinctInput=f.elements.namedItem('distinct_external_types');if(distinctInput)distinctInput.checked=String(p.distinct_external_types??(p.code==='pro'?1:0))==='1';f.max_webchat_sites.value=Number(p.max_webchat_sites)>0?p.max_webchat_sites:'';f.max_daily_chats.value=Number(p.max_daily_chats)>0?p.max_daily_chats:'';if(f.max_monthly_chats)f.max_monthly_chats.value=Number(p.max_monthly_chats)>0?p.max_monthly_chats:'';if(f.is_featured)f.is_featured.checked=String(p.is_featured)==='1';if(f.featured_label)f.featured_label.value=p.featured_label||'';if(f.is_available)f.is_available.checked=String(p.is_available)==='1';if(f.availability_label)f.availability_label.value=p.availability_label||'Próximamente';if(f.availability_message)f.availability_message.value=p.availability_message||'Estamos trabajando para habilitar todos los canales y capacidades de este plan. Estará disponible muy pronto.';if(f.external_ai_included)f.external_ai_included.checked=String(p.external_ai_included)==='1';if(f.external_ai_monthly_tokens)f.external_ai_monthly_tokens.value=Number(p.external_ai_monthly_tokens)>0?p.external_ai_monthly_tokens:'';let aiChannels=[];try{aiChannels=JSON.parse(p.external_ai_channels_json||'[]')||[]}catch(_){aiChannels=[]}f.querySelectorAll('input[name="external_ai_channels[]"]')?.forEach(x=>x.checked=aiChannels.includes(x.value));f.features.value=(JSON.parse(p.features_json||'[]')||[]).join('\n');f.active.checked=String(p.active)==='1';f.is_default_free.checked=String(p.is_default_free)==='1';if(f.is_free_plan)f.is_free_plan.checked=String(p.is_free_plan??p.is_default_free)==='1';let allowed=[];try{allowed=JSON.parse(p.allowed_channels_json||'[]')||[]}catch(_){allowed=[]}f.querySelectorAll('input[name="allowed_channels[]"][type=checkbox]').forEach(x=>x.checked=allowed.length?allowed.includes(x.value):true);syncPlanChannelRequirements(f);let mods={};try{mods=JSON.parse(p.module_access_json||'{}')||{}}catch(_){mods={}};['users','chatbot','automations','integrations','api','email','settings'].forEach(k=>{const el=f.querySelector(`[name=module_${k}]`);if(el)el.checked=!!mods[k]});$('#planTitle').textContent='Editar plan';m.classList.add('open');if(window.jQuery)jQuery(f).find('.select2').trigger('change')}));
 $('#planForm')?.addEventListener('submit',async e=>{e.preventDefault();const j=await ajax(new FormData(e.currentTarget));showNotify(j.ok?'success':'error',j.message,j.ok?'Plan guardado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)});
 $$('.plan-delete').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar plan","Delete plan"),text:`¿Eliminar “${b.dataset.name}”? Esta acción no se puede deshacer.`,icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','plan_delete');fd.append('plan_id',b.dataset.id);const j=await ajax(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Plan eliminado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)}));
 $$('.plan-request:not([data-plan-revision])').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Solicitar ","Request ")+b.dataset.name,text:`Tu empresa solicitará ${b.dataset.name} por ${b.dataset.price}/mes.`,input:'textarea',inputLabel:zynkoUiLang("Comentario opcional","Optional comment"),inputPlaceholder:zynkoUiLang("Ej. Necesitamos habilitar WhatsApp y más usuarios","E.g. We need WhatsApp and more users"),inputAttributes:{maxlength:'500'},icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Enviar solicitud","Send request"),confirmButtonIcon:"fa-solid fa-paper-plane",cancelButtonText:zynkoUiLang("Cancelar","Cancel"),cancelButtonIcon:"fa-solid fa-xmark",allowOutsideClick:false,focusConfirm:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','plan_request');fd.append('plan_id',b.dataset.id);fd.append('note',r.value||'');const j=await ajax(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Solicitud enviada':'Error');if(j.ok)setTimeout(()=>location.reload(),550)}));
 $$('.plan-request-resolve').forEach(b=>b.addEventListener('click',async()=>{const approved=b.dataset.resolution==='approved';const requiresPayment=approved&&b.dataset.paymentRequired==='1';const r=await Swal.fire({html:requiresPayment?'<label class="plan-payment-confirmation"><input id="planPaymentVerified" type="checkbox"> He verificado el pago fuera de ZYNKO.</label>':undefined,preConfirm:()=>{if(requiresPayment&&!document.getElementById('planPaymentVerified')?.checked){Swal.showValidationMessage('Confirma el pago antes de aprobar.');return false;}},title:approved?'Aprobar solicitud':'Rechazar solicitud',text:`${approved?'Se asignará':'Se rechazará'} el plan ${b.dataset.plan} para ${b.dataset.company}.${approved&&b.dataset.offerPrice?' Precio aceptado para el primer mes: '+b.dataset.offerPrice+'.':''}`,input:'textarea',inputLabel:zynkoUiLang("Comentario opcional","Optional comment"),inputPlaceholder:approved?'Ej. Plan activado según solicitud':'Ej. Contactaremos para ofrecer otra opción',inputAttributes:{maxlength:'500'},icon:approved?'question':'warning',showCancelButton:true,confirmButtonText:approved?'<i class="fa-solid fa-circle-check"></i> Aprobar y asignar':'<i class="fa-solid fa-xmark"></i> Rechazar solicitud',cancelButtonText:zynkoUiLang("Cancelar","Cancel"),cancelButtonIcon:"fa-solid fa-ban",allowOutsideClick:false,focusConfirm:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','plan_request_resolve');fd.append('request_id',b.dataset.id);fd.append('resolution',b.dataset.resolution);if(requiresPayment)fd.append('payment_verified','1');fd.append('note',r.value||'');const j=await ajax(fd);showNotify(j.ok?'success':'error',j.message,approved?'Solicitud aprobada':'Solicitud actualizada');if(j.ok)setTimeout(()=>location.reload(),550)}));
 $('#conversationCreateForm')?.addEventListener('submit',async e=>{e.preventDefault();const form=e.currentTarget;if(form.dataset.sending==='1')return;const fd=new FormData(form),type=form.elements.channel_id.selectedOptions[0]?.dataset.type;const number=type==='whatsapp'?document.getElementById('inboxLocalNumber')?.value.trim():document.getElementById('inboxRecipientSelect')?.value; if(!number){showNotify('error','Destinatario','Selecciona o escribe un destinatario.');return}fd.set('address',number);if(type!=='whatsapp')fd.delete('country');const button=document.querySelector('[form="conversationCreateForm"]');form.dataset.sending='1';if(button)button.disabled=true;try{const j=await ajax(fd);showNotify(j.ok?'success':'error',j.ok?'Conversación':'Error',j.message);if(j.ok)location.href='?page=inbox&conversation='+encodeURIComponent(j.data.conversation_id)}catch(err){showNotify('error','Conversación','No se pudo consultar el servidor.')}finally{delete form.dataset.sending;if(button)button.disabled=false}});
 // Ensure conversation id is always posted by the rich composer.
 const mf=$('#messageForm');if(mf&&!mf.dataset.cidFix){mf.dataset.cidFix='1';mf.addEventListener('submit',()=>{},true)}
})();
(()=>{const $$=(s,c=document)=>[...c.querySelectorAll(s)];const send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};
 $$('.email-activate').forEach(b=>b.onclick=async()=>{const fd=new FormData();fd.append('action','email_activate');fd.append('csrf',document.querySelector('#mailProviderForm [name=csrf]')?.value||'');fd.append('correo_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Proveedor activado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)});
 $$('.email-delete').forEach(b=>b.onclick=async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar proveedor","Delete provider"),text:zynkoUiLang("¿Deseas eliminar esta configuración de correo?","Delete this email configuration?"),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','email_delete');fd.append('csrf',document.querySelector('#mailProviderForm [name=csrf]')?.value||'');fd.append('correo_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Proveedor eliminado':'Error');if(j.ok)setTimeout(()=>location.reload(),450)});
})();
(()=>{const $$=(s,c=document)=>[...c.querySelectorAll(s)];const send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};$$('.knowledge-delete').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar conocimiento","Delete knowledge source"),text:zynkoUiLang("NIVO dejará de utilizar esta fuente inmediatamente.","NIVO will stop using this source immediately."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_delete');fd.append('knowledge_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.message,j.ok?'Fuente eliminada':'Error');if(j.ok)setTimeout(()=>location.reload(),400)}));})();

// NIVO local intelligence controls
(()=>{
 const q=(s,c=document)=>c.querySelector(s), qa=(s,c=document)=>[...c.querySelectorAll(s)];
 const send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};
 const nivoActionNames={ruleForm:'Regla de NIVO',solutionForm:'Solución de NIVO',moduleForm:'Módulo de NIVO'};
 const ajaxForm=(id,done)=>q(id)?.addEventListener('submit',async e=>{e.preventDefault();const f=e.currentTarget,b=f.querySelector('button[type=submit],button:not([type])'),name=nivoActionNames[f.id]||'NIVO';if(b)b.disabled=true;try{const j=await send(new FormData(f));showNotify(j.ok?'success':'error',j.ok?name+' actualizado':'No se pudo completar',j.message|| (j.ok?'La acción se procesó correctamente.':'Ocurrió un error al procesar la acción.'));if(j.ok)done?.();}catch(_){showNotify('error','Error de '+name,'No se pudo procesar la solicitud.');}finally{if(b)b.disabled=false}});
 ajaxForm('#ruleForm',()=>setTimeout(()=>location.reload(),350));
 const ruleForm=q('#ruleForm'),ruleModal=q('#ruleModal'),ruleTitle=q('#ruleModalTitle'),ruleSubtitle=q('#ruleModalSubtitle'),ruleSubmit=q('#ruleSubmitBtn');
 const resetRuleForm=()=>{if(!ruleForm)return;ruleForm.reset();ruleForm.action.value='nivo_rule_add';ruleForm.rule_id.value='0';ruleForm.priority.value='100';ruleForm.active.checked=true;if(ruleTitle)ruleTitle.textContent='Nueva regla de NIVO';if(ruleSubtitle)ruleSubtitle.textContent='Usa palabras o frases separadas por coma. Si coinciden, NIVO responde exactamente lo configurado.';if(ruleSubmit)ruleSubmit.innerHTML='<i class="fa-solid fa-floppy-disk"></i> Guardar regla'};
 qa('[data-open="ruleModal"]').forEach(b=>b.addEventListener('click',()=>setTimeout(resetRuleForm,0)));
 qa('.rule-edit').forEach(b=>b.addEventListener('click',()=>{if(!ruleForm)return;let r={};try{r=JSON.parse(b.dataset.rule||'{}')}catch(_){}ruleForm.action.value='nivo_rule_update';ruleForm.rule_id.value=String(r.id||0);ruleForm.name.value=r.name||'';ruleForm.priority.value=String(r.priority||100);ruleForm.keywords.value=r.keywords||'';ruleForm.response.value=r.response||'';ruleForm.active.checked=Number(r.active)===1;if(ruleTitle)ruleTitle.textContent='Editar regla de NIVO';if(ruleSubtitle)ruleSubtitle.textContent='Actualiza la regla existente. Los cambios se aplican inmediatamente al motor de NIVO.';if(ruleSubmit)ruleSubmit.innerHTML='<i class="fa-solid fa-floppy-disk"></i> Guardar cambios';if(window.ZynkoModal?.open)window.ZynkoModal.open('#ruleModal');else ruleModal?.classList.add('open');setTimeout(()=>ruleForm.name?.focus(),80)}));
 ajaxForm('#solutionForm',()=>setTimeout(()=>location.reload(),350));
 ajaxForm('#moduleForm',()=>setTimeout(()=>location.reload(),350));
 qa('.rule-delete').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar regla","Delete rule"),text:zynkoUiLang("NIVO dejará de utilizar esta regla inmediatamente.","NIVO will stop using this rule immediately."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','nivo_rule_delete');fd.append('rule_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Regla eliminada':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)}));
 q('#knowledgeFile')?.addEventListener('change',async e=>{
   const input=e.currentTarget,file=input.files?.[0];
   if(!file||input.disabled)return;
   input.disabled=true;
   const fd=new FormData(),t=zynkoUiLang;
   fd.append('action','knowledge_file_add');
   fd.append('file',file);
   fd.append('solution_id',q('#knowledgeFileSolution')?.value||'0');
   fd.append('module_id',q('#knowledgeFileModule')?.value||'0');
   const notice=showNotify('loading',t('Importando conocimiento','Importing knowledge'),file.name);
   try{
     const j=await send(fd);
     notice.update(j.ok?'success':'error',j.ok?t('Conocimiento agregado','Knowledge added'):t('No se pudo importar','Import failed'),j.message);
     if(j.ok)notice.reload();
   }catch(_){
     notice.update('error',t('No se pudo importar','Import failed'));
   }finally{input.value='';input.disabled=false;}
 });
 qa('.add-module').forEach(b=>b.addEventListener('click',()=>{const modal=q('#moduleModal');q('#moduleSolutionId').value=b.dataset.solution||'';q('#moduleSolutionName').textContent='Organiza funcionalidades dentro de '+(b.dataset.name||'esta solución')+'.';modal?.classList.add('open');setTimeout(()=>q('#moduleForm [name=name]')?.focus(),80)}));
 qa('.knowledge-approve').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Publicar conocimiento","Publish knowledge"),text:zynkoUiLang("Después de aprobarlo NIVO podrá utilizar esta fuente para responder.","NIVO can use this source in replies after approval."),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Aprobar y publicar","Approve and publish"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_approve');fd.append('knowledge_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Conocimiento publicado':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)}));
qa('.learning-answer').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Responder y enseñar a NIVO","Answer and teach NIVO"),html:'<div style="text-align:left;margin-bottom:8px"><b>Pregunta:</b><br>'+String(b.dataset.question||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))+'</div>',input:'textarea',inputValue:b.dataset.answer||'',inputPlaceholder:zynkoUiLang("Escribe la respuesta correcta que NIVO debe aprender…","Enter the answer NIVO should learn…"),inputAttributes:{maxlength:'5000'},showCancelButton:true,confirmButtonText:zynkoUiLang("Guardar y enseñar","Save and teach"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false,preConfirm:value=>{const v=String(value||'').trim();if(v.length<3){Swal.showValidationMessage('Escribe una respuesta válida.');return false;}return v;}});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_learning_answer');fd.append('learning_id',b.dataset.id);fd.append('answer',r.value);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'NIVO aprendió esta respuesta':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)}));
qa('.learning-approve').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Aprobar aprendizaje","Approve learning suggestion"),text:zynkoUiLang("La respuesta humana candidata se publicará como conocimiento exclusivo de esta empresa.","The proposed answer will be published in this company's private knowledge base."),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Aprobar y enseñar","Approve and teach"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_learning_approve');fd.append('learning_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'NIVO aprendió esta respuesta':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)}));
qa('.learning-reject').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Descartar sugerencia","Dismiss suggestion"),text:zynkoUiLang("La pregunta saldrá de la cola de aprendizaje y no se publicará.","This question will be removed from the learning queue."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Descartar","Dismiss"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_learning_reject');fd.append('learning_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Sugerencia descartada':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)}));
 const filterModules=(sol,mod)=>{const sid=String(sol?.value||'0');[...mod?.options||[]].forEach(o=>{if(o.value==='0')return;o.hidden=sid!=='0'&&o.dataset.solution!==sid});if(mod?.selectedOptions?.[0]?.hidden)mod.value='0'};
 q('.knowledge-solution')?.addEventListener('change',e=>filterModules(e.currentTarget,q('.knowledge-module')));q('#knowledgeFileSolution')?.addEventListener('change',e=>filterModules(e.currentTarget,q('#knowledgeFileModule')));
 q('#nivoTestBtn')?.addEventListener('click',async()=>{
   const t=zynkoUiLang,input=q('#nivoTestQuery'),box=q('#nivoTestResult'),query=input?.value.trim();
   if(!query){showNotify('warning',t('Falta el mensaje','Message required'),t('Escribe una pregunta para probar NIVO.','Enter a question to test NIVO.'));input?.focus();return;}
   if(box.classList.contains('loading'))return;
   const fd=new FormData();fd.append('action','nivo_suggest');fd.append('query',query);fd.append('solution_id',q('#nivoTestSolution')?.value||'0');
   const render=(icon,title,detail='',body='')=>{
     const glyph=document.createElement('i');glyph.className='fa-solid '+icon;glyph.setAttribute('aria-hidden','true');
     const content=document.createElement('div');
     const heading=document.createElement('b');heading.textContent=title;content.append(heading);
     if(body){const p=document.createElement('p');p.textContent=body;content.append(p);}
     if(detail){const small=document.createElement('small');small.textContent=detail;content.append(small);}
     box.replaceChildren(glyph,content);
   };
   box.classList.add('loading');
   render('fa-spinner fa-spin',t('Analizando…','Analyzing…'),t('NIVO está buscando reglas y conocimiento autorizado.','NIVO is searching rules and approved knowledge.'));
   try{
     const result=await send(fd);
     if(!result.ok)throw new Error(result.message);
     const detail=t('Confianza: ','Confidence: ')+({high:t('Alta','High'),medium:t('Media','Medium'),low:t('Baja','Low')}[result.data.confidence]||'—');
     const source=result.data.source?t('Fuente: ','Source: ')+result.data.source:t('Transferencia humana','Human handoff');
     render('fa-robot',t('Respuesta de NIVO','NIVO reply'),detail+' · '+source,result.data.suggestion||'');
     showNotify('success',t('Prueba de NIVO completada','NIVO test completed'),detail);
   }catch(error){
     render('fa-triangle-exclamation',t('No se pudo responder','Could not answer'),error.message);
   }finally{box.classList.remove('loading');}
 });

})();

// NIVO handoff and demo-agent controls
(()=>{const $=(s,c=document)=>c.querySelector(s),$$=(s,c=document)=>[...c.querySelectorAll(s)];const send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};
$('#autoAssignBtn')?.addEventListener('click',async e=>{const fd=new FormData();fd.append('action','conversation_auto_assign');fd.append('conversation_id',e.currentTarget.dataset.conversation);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Transferencia':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),450)});
$('#aliasForm')?.addEventListener('submit',async e=>{e.preventDefault();const j=await send(new FormData(e.currentTarget));showNotify(j.ok?'success':'error',j.ok?'Agente agregado':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)});
$$('.alias-delete').forEach(b=>b.onclick=async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar agente de demostración","Remove demo agent"),text:zynkoUiLang("Ya no será usado en asignaciones de prueba.","This agent will be removed from test assignments."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel")});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','nivo_alias_delete');fd.append('alias_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Eliminado':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),350)});
})();


// ZYNKO Inbox CRM + realtime event stream. WebSocket is the primary transport.
(()=>{
 const $=(s,c=document)=>c.querySelector(s),send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json()};
 const bind=(id,reload=false)=>$(id)?.addEventListener('submit',async e=>{e.preventDefault();const j=await send(new FormData(e.currentTarget));showNotify(j.ok?'success':'error',j.ok?'Listo':'Error',j.message);if(j.ok&&reload)setTimeout(()=>location.reload(),300)});
 if(!document.querySelector('.inbox-layout'))return;
 bind('#contactProfileForm',true);bind('#followupForm',true);bind('#noteForm',true);
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 let revision=0,last='',lastBox=null,lastList='',lastListUrl='',timer=0,fetching=false,queued=false,connected=false,expired=false;
 const current=()=>{const form=$('#messageForm'),box=$('#messages'),cid=form?.querySelector('[name=conversation_id]')?.value||document.querySelector('.chat[data-current-conversation]')?.dataset.currentConversation||'';return{form,box,cid}};
 const cleanAgentBody=m=>{let body=String(m?.body||'');if(m?.direction==='out'&&m?.sender_type!=='bot'){body=body.replace(/\\n/g,'\n').replace(/^\*\*(?:Agente|Agent)\s*[-·:]\s*[^\n]+\*\*\s*\n?/iu,'').trim()}return body.trim()==='[document]'&&zynkoInboxDocument(m)?'':body};
 const messageState={queued:['Pendiente','Pending','fa-clock'],retrying:['Reintentando','Retrying','fa-rotate'],sending:['Enviando','Sending','fa-clock'],sent:['Enviado','Sent','fa-check'],delivered:['Entregado','Delivered','fa-check-double'],read:['Leído','Read','fa-check-double'],failed:['Fallido','Failed','fa-circle-exclamation'],uncertain:['Revisar envío','Check delivery','fa-circle-question'],partial:['Envío parcial','Partial delivery','fa-triangle-exclamation']};
 const stateLabel=state=>messageState[state]?zynkoUiLang(...messageState[state].slice(0,2)):zynkoUiLang('Sin confirmación','Not confirmed');
 const messageHtml=m=>{
   const out=m.direction==='out',bot=m.sender_type==='bot',body=m.display_body??cleanAgentBody(m),at=String(m.sent_at||''),state=out&&!['webchat','email'].includes(current().box?.dataset.channelType||'webchat')?String(m.status||''):'';
   const incoming=current().box?.dataset;
   const source=m.source||{},channelType=incoming?.channelType;
   const sender=out
     ? (source.title||zynkoUiLang('Origen sin verificar','Unverified origin'))
     : m.inbound_name||incoming?.incomingSenderName||(channelType==='webchat'?zynkoUiLang('Visitante web','Web visitor'):zynkoUiLang('Contacto','Contact'));
   const who=`<b class="message-sender ${out&&bot?'sender-nivo':'sender-agent'}"><i class="fa-solid ${esc(out?source.icon||'fa-user':'fa-user')}" aria-hidden="true"></i> ${esc(sender)}</b>`;
   const quote=m.quote&&!m.revoked?`<button type="button" class="inbox-quoted-message" data-quote-jump="${Number(m.quote_id)}"><b>${esc(m.quote.name||zynkoUiLang('Mensaje citado','Quoted message'))}</b><span>${esc(m.quote.revoked?zynkoUiLang('Mensaje eliminado','Message deleted'):m.quote.body||zynkoUiLang('Adjunto','Attachment'))}</span></button>`:'';
   const content=m.revoked?`<p class="inbox-message-muted"><i class="fa-solid fa-ban" aria-hidden="true"></i> ${zynkoUiLang('Este mensaje fue eliminado.','This message was deleted.')}</p>`
     :m.reaction_html||m.location_html||(body.trim()?`<p class="message-text ${out?'me':'them'}">${['whatsapp','webchat'].includes(channelType)?m.whatsapp_html||esc(body):esc(m.plain_body??body)}</p>`:'');
   let media='';if(!m.revoked)try{media=window.ZynkoInboxMedia.html(m)}catch(_){}
   const origin=source.detail?`<small class="inbox-message-source"><i class="fa-solid ${esc(source.icon)}" aria-hidden="true"></i> ${esc(source.detail)}</small>`:'';
   const edited=m.edited_at&&!m.revoked?`<small class="inbox-message-muted">${zynkoUiLang('Editado','Edited')} · ${esc(m.edited_at.slice(11,16))}</small>`:'';
   const star=m.starred?`<i class="fa-solid fa-star inbox-message-star" aria-label="${zynkoUiLang('Destacado','Starred')}"></i>`:'';
   const receipt=messageState[state]?`<span class="message-receipt" data-delivery="${esc(state)}" title="${esc(stateLabel(state))}" aria-label="${esc(stateLabel(state))}"><i class="fa-solid ${messageState[state][2]}" aria-hidden="true"></i></span>`:'';
   const failure=state==='failed'?`<div class="message-failure"><span title="${esc(m.delivery_error||'')}"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> ${zynkoUiLang('No entregado','Not delivered')}</span>${m.delivery_error?`<button type="button" class="message-retry" data-message-action="info" title="${esc(zynkoUiLang('Ver motivo del error','View failure reason'))}"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> ${zynkoUiLang('Motivo','Reason')}</button>`:''}${m.outbox_state!=='superseded'?`<button type="button" class="message-retry" data-message-action="retry"><i class="fa-solid fa-rotate-right"></i> ${zynkoUiLang('Reintentar','Retry')}</button>`:''}</div>`:'';
   const {channelIcon,channelLabel}=current().box?.dataset||{};
   const channel=channelIcon?`<span class="inbox-message-channel" role="img" title="${esc(channelLabel)}" aria-label="${esc(channelLabel)}"><i class="${esc(channelIcon)}" aria-hidden="true"></i></span>`:'';
   const options=zynkoUiLang('Opciones del mensaje','Message options');
   return `<div class="message-wrap ${out?'out':'in'} ${bot?'is-bot':''}" data-message-id="${Number(m.id||0)}" data-starred="${Number(!!m.starred)}" data-revoked="${Number(!!m.revoked)}" data-replyable="${Number(Boolean(Number(m.provider_replyable)))}" data-message-at="${esc(at)}" data-message-status="${esc(m.status||'')}" data-message-outbox="${esc(m.outbox_state||'')}" data-message-error="${esc(m.delivery_error||'')}" data-sender-type="${esc(m.sender_type||'')}"><div class="message-bubble" data-bubble-state="${esc(state)}">${who}${quote}${content}${media}${edited}${failure}<div class="inbox-message-meta">${channel}${origin}${star}<time datetime="${esc(m.sent_utc?m.sent_utc.replace(' ','T')+'Z':at.replace(' ','T'))}" title="${esc(at)}">${esc(at.slice(11,16))}</time>${receipt}<button type="button" class="message-options-trigger" data-message-action="menu" title="${options}" aria-label="${options}"><i class="fa-solid fa-ellipsis"></i></button></div>${m.reaction_badges||""}</div></div>`;
 };
 const dateLabel=(box,day)=>{if(day===box.dataset.today)return zynkoUiLang('Hoy','Today');if(day===box.dataset.yesterday)return zynkoUiLang('Ayer','Yesterday');const d=new Date(day+'T12:00:00');return isNaN(d)?day:new Intl.DateTimeFormat(document.documentElement.lang==='en'?'en-US':'es-HN',{year:'numeric',month:document.documentElement.lang==='en'?'short':'2-digit',day:'numeric'}).format(d)};
 const groupDates=box=>{if(!box)return;const existing=[...box.querySelectorAll('.inbox-date-separator')];let lastDay='',i=0;for(const el of [...box.querySelectorAll('.message-wrap')]){const day=(el.dataset.messageAt||'').slice(0,10);if(el.classList.contains('inbox-search-hidden')||!/^\d{4}-\d{2}-\d{2}$/.test(day)||day===lastDay)continue;lastDay=day;let sep=existing[i++];if(!sep){sep=document.createElement('div');sep.className='inbox-date-separator';sep.append(document.createElement('span'))}sep.dataset.messageDay=day;sep.firstElementChild.textContent=dateLabel(box,day);if(sep.nextElementSibling!==el)box.insertBefore(sep,el)}existing.slice(i).forEach(n=>n.remove())};
 const applySearch=box=>{const search=document.querySelector('.inbox-chat-search:not([hidden]) input');if(search){const term=search.value.trim().toLowerCase();let count=0;box.querySelectorAll('.message-wrap').forEach(m=>{const hit=!term||m.textContent.toLowerCase().includes(term);m.classList.toggle('inbox-search-hidden',!hit);if(hit)count++});search.closest('.inbox-chat-search').querySelector('small').textContent=term?`${count} ${zynkoUiLang('coincidencias','matches')}`:''}groupDates(box)};
 window.ZynkoInboxGroupDates=groupDates;
 const renderSignatures=new WeakMap();
 const unseen=new WeakMap();
 const jumping=new WeakSet();
 const latest=(box,reset=false)=>{
   const button=box.parentElement.querySelector('[data-inbox-latest]');
   if(!button)return;
   if(reset)unseen.delete(box);
   const total=unseen.get(box)||0;
   button.hidden=total===0;
   const label=button.querySelector('span');
   if(total){
     button.style.bottom=(box.parentElement.getBoundingClientRect().bottom-box.getBoundingClientRect().bottom+10)+'px';
     label.textContent=total===1?zynkoUiLang('1 mensaje nuevo','1 new message'):total+' '+zynkoUiLang('mensajes nuevos','new messages');
   }
 };
 document.addEventListener('scroll',e=>{
   const box=e.target;
   if(box.id==='messages'&&box.scrollHeight-box.clientHeight-box.scrollTop<64)latest(box,true);
 },true);
 document.addEventListener('click',e=>{
   if(!e.target.closest('[data-inbox-latest]'))return;
   const {box}=current();if(box){box.scrollTop=box.scrollHeight;latest(box,true);}
 });
 window.addEventListener('resize',()=>{const {box}=current();if(box)latest(box);},{passive:true});
 const windowClocks=new WeakMap();
 const tickWindow=()=>{
   const el=document.querySelector('[data-inbox-window]');if(!el)return;
   if(!windowClocks.has(el))windowClocks.set(el,[Number(el.dataset.serverEpoch)||Date.now()/1000,performance.now()]);
   const [server,started]=windowClocks.get(el);
   const elapsed=(performance.now()-started)/1000;
   const expires=Number(el.dataset.expires),minutes=Math.max(0,Math.ceil((expires-server-elapsed)/60));
   const span=el.querySelector('span');
   let label=zynkoUiLang('Ventana de atención sin confirmar','Customer service window unconfirmed');
   if(expires&&minutes===0)label=zynkoUiLang('Ventana cerrada · Usa una plantilla aprobada','Window closed · Use an approved template');
   if(expires&&minutes>0)label=zynkoUiLang('Ventana de atención activa','Customer service window open')+' · '+Math.floor(minutes/60)+' h '+minutes%60+' min';
   el.dataset.status=expires?(minutes===0?'closed':minutes<=60?'warning':'open'):'unknown';
   if(span.textContent!==label)span.textContent=label;
   const template=el.querySelector('[data-inbox-approved]');if(template)template.hidden=el.dataset.status!=='closed';
 };
 tickWindow();
 setInterval(tickWindow,30000);
 document.addEventListener('zynko:inbox-conversation-changed',tickWindow);
 const render=(box,rows)=>{
   const nearBottom=jumping.delete(box)||!box.dataset.historyReady||box.scrollHeight-box.clientHeight-box.scrollTop<64;
   const top=box.getBoundingClientRect().top;
   const anchor=[...box.querySelectorAll('.message-wrap')].find(node=>node.getBoundingClientRect().bottom>top);
   const offset=anchor?.getBoundingClientRect().top;
   const existing=new Map([...box.querySelectorAll('.message-wrap')].map(node=>[Number(node.dataset.messageId),node]));
   let previous=null;
   const added=rows.filter(m=>!existing.has(Number(m.id))).length;
   if(!nearBottom&&added)unseen.set(box,(unseen.get(box)||0)+added);
   for(const message of rows){
     const id=Number(message.id),html=messageHtml(message),old=existing.get(id);
     let node=old;
     if(!old||renderSignatures.get(old)!==html){
       const template=document.createElement('template');template.innerHTML=html;
       node=template.content.firstElementChild;renderSignatures.set(node,html);
       old?.replaceWith(node);
     }
     if(!node.isConnected||(previous&&previous.compareDocumentPosition(node)&Node.DOCUMENT_POSITION_PRECEDING)){
       box.insertBefore(node,previous?previous.nextSibling:box.firstChild);
     }
     existing.delete(id);previous=node;
   }
   for(const node of existing.values())node.remove();
   applySearch(box);
   if(nearBottom)box.scrollTop=box.scrollHeight;
   else if(anchor){
     const same=box.querySelector('[data-message-id="'+anchor.dataset.messageId+'"]');
     if(same)box.scrollTop+=same.getBoundingClientRect().top-offset;
   }
   latest(box,nearBottom);
   box.dataset.historyReady='1';
 };
 const headers={'X-ZYNKO-AJAX':'1'};
 const read=async(url,options=headers)=>{
   const response=await fetch(url,{headers:options,cache:'no-store',credentials:'same-origin'});
   zynkoObserveRetry(response);
   if(window.ZynkoSession?.ended)expired=true;
   return response;
 };
 const refresh=async()=>{
   const {box,cid}=current();
   if(!cid||!box)return;
   const started=revision,url=new URL(location.href);
   url.search=new URLSearchParams({page:'inbox',inbox_snapshot:'1',conversation:cid});
   const result=await read(url);
   if(result.status===404&&current().box===box){
     const chat=box.closest('.chat');
     if(chat)chat.dataset.currentStatus='closed';
     const composer=current().form;
     if(composer&&!composer.hidden){composer.hidden=true;showNotify('warning',zynkoUiLang('Conversación no disponible','Conversation unavailable'),zynkoUiLang('El historial visible y tu borrador siguen en esta pestaña.','The visible history and your draft remain in this tab.'));}
     return;
   }
   if(!result.ok)return;
   const {data}=await result.json();
   if(!data||current().box!==box||current().cid!==cid||started!==revision)return;
   const chat=box.closest('.chat');
   renderAttention(document.querySelector('[data-attention-op="manual"],[data-attention-op="resume"]'),data.conversation.attention);
   const name=chat.querySelector('.chat-identity b');
   if(name&&data.conversation.contact_name&&chat.dataset.contactName!==data.conversation.contact_name){
      name.title=name.textContent=chat.dataset.contactName=data.conversation.contact_name;
      const profile=document.querySelector('.info .profile h3');
      if(profile)profile.textContent=data.conversation.contact_name;
   }
   chat.dataset.currentStatus=data.conversation.status;
   chat.dataset.currentArchived=String(Number(data.conversation.archived_at!==null));
   const status={open:zynkoUiLang('Abierta','Open'),pending:zynkoUiLang('Pendiente','Pending'),resolved:zynkoUiLang('Resuelta','Resolved'),closed:zynkoUiLang('Cerrada','Closed')};
   const priority={low:zynkoUiLang('Baja','Low'),normal:zynkoUiLang('Normal','Normal'),high:zynkoUiLang('Alta','High'),urgent:zynkoUiLang('Urgente','Urgent')};
   const details={
     '[data-inbox-live-state]':data.conversation.archived_at?zynkoUiLang('Archivada','Archived'):status[data.conversation.status],
     '[data-inbox-live-agent]':data.conversation.agent_name||zynkoUiLang('Sin asignar','Unassigned'),
     '[data-inbox-live-priority]':priority[data.conversation.priority]
   };
   for(const [selector,value] of Object.entries(details)){
     const fact=document.querySelector(selector);
     if(fact&&value&&fact.textContent!==value)fact.textContent=value;
   }
   const windowBar=box.parentElement.querySelector('[data-inbox-window]');
   if(windowBar&&data.window){
     windowBar.dataset.expires=data.window.expires_at||0;
     if(data.window.server_epoch)windowClocks.set(windowBar,[data.window.server_epoch,performance.now()]);
     tickWindow();
   }
   box.dataset.today=data.today;box.dataset.yesterday=data.yesterday;
   box.dataset.incomingSenderName=data.conversation.incoming_sender_name||'';
   const signature=JSON.stringify([data.today,box.dataset.incomingSenderName,data.messages]);
   if(box!==lastBox||signature!==last){lastBox=box;last=signature;render(box,data.messages);}
 };
 let listGeneration=0;
 const refreshList=async()=>{
   const generation=++listGeneration,container=document.querySelector('.conv-list .conversation-scroll');
   if(!container)return;
   const url=location.href,result=await read(url,{...headers,'X-ZYNKO-INBOX-LIST':'1',
    'X-ZYNKO-Page':container.dataset.request||container.dataset.page,'X-ZYNKO-Size':document.querySelector('#inboxPageSize').value,
    'X-ZYNKO-Search':encodeURIComponent(document.querySelector('.conv-list .list-search').value)});
   if(!result.ok)return;
   const html=await result.text();
   if(generation!==listGeneration||location.href!==url||(url===lastListUrl&&html===lastList))return;
   const doc=new DOMParser().parseFromString(html,'text/html');
   const fresh=doc.querySelector('.conversation-scroll'),list=document.querySelector('.conv-list .conversation-scroll');
   if(!fresh||!list)return;
   lastListUrl=url;lastList=html;
   const top=list.scrollTop,active=current().cid;
   const checked=new Set([...list.querySelectorAll('.bulk-check input:checked')].map(input=>input.closest('[data-conversation-id]')?.dataset.conversationId));
   const focused=list.contains(document.activeElement)?document.activeElement.closest('[data-conversation-id]')?.dataset.conversationId:null;
   for(const row of fresh.querySelectorAll('[data-conversation-id]')){
     const selected=row.dataset.conversationId===String(active);
     row.classList.toggle('active',selected);
     if(selected)row.setAttribute('aria-current','true');
     const input=row.querySelector('.bulk-check input');
     if(input&&checked.has(row.dataset.conversationId))input.checked=true;
   }
   delete list.dataset.request;
   Object.assign(list.dataset,fresh.dataset);
   list.replaceChildren(...fresh.childNodes);
   document.dispatchEvent(new Event('zynko:conversation-list-updated'));
   list.scrollTop=top;
   if(focused)list.querySelector('[data-conversation-id="'+focused+'"]')?.focus({preventScroll:true});
   const count=doc.querySelector('.view-count');
   if(count)document.querySelector('.inbox-view-title .view-count').textContent=count.textContent;
 };
 document.addEventListener('zynko:page-request',()=>refreshList().catch(()=>showNotify('error',zynkoUiLang('No se pudo cargar la página','Cannot load page'))));
 document.addEventListener('zynko:inbox-message-sent',e=>{
   const {box,cid}=current();if(box&&String(e.detail?.conversation_id)===cid){jumping.add(box);box.scrollTop=box.scrollHeight;latest(box,true);}
 });
 let listDirty=true,lastListRefresh=0;
 const refreshSoon=(delay=60)=>{
   if(expired||window.ZynkoSession?.ended)return;
   clearTimeout(timer);
   if(fetching){queued=true;return;}
   timer=setTimeout(async()=>{
     fetching=true;
     try{
       const total=Number(document.querySelector('.conversation-scroll')?.dataset.total||0);
       const searching=!!document.querySelector('.conv-list .list-search')?.value.trim();
       // Full-list reconciliation remains available, with immediate refresh on realtime changes.
       const interval=total>=10000||searching?30000:0;
       const updateList=listDirty||Date.now()-lastListRefresh>=interval;
       if(updateList){listDirty=false;lastListRefresh=Date.now();}
       await Promise.allSettled(updateList?[refresh(),refreshList()]:[refresh()]);
     }
     finally{
       fetching=false;
       const next=queued?60:document.hidden?8000:connected?4500:2200;
       queued=false;refreshSoon(next);
     }
   },Math.max(delay,zynkoRetryDelay()));
 };
 document.addEventListener('zynko:realtime',event=>{
   const detail=event.detail;
   if(!/^(message|conversation)\./.test(detail?.event||'')||detail.data?.inbox_visible===false)return;
   const cid=detail.data?.conversation_id||detail.data?.message?.conversation_id||(detail.entity_type==='conversation'?detail.entity_id:'');
   if(String(cid)===String(current().cid))revision++;
   listDirty=true;
   refreshSoon();
 });
 for(const name of ['zynko:inbox-conversation-changed','zynko:realtime-resync','zynko:inbox-notice-changed','zynko:inbox-list-refresh']){
   document.addEventListener(name,()=>{revision++;lastListUrl='';listDirty=true;refreshSoon();});
 }
 document.addEventListener('zynko:realtime-status',event=>{connected=!!event.detail?.connected;refreshSoon();});
 document.addEventListener('visibilitychange',()=>refreshSoon());
 window.addEventListener('online',()=>refreshSoon());
 window.addEventListener('focus',()=>refreshSoon());
 window.addEventListener('pagehide',()=>clearTimeout(timer));
 window.addEventListener('pageshow',()=>refreshSoon());
 refreshSoon(0);
})();

// ZYNKO Premium Experience v1: realtime indicator, command center and navigation feedback.
(()=>{
 const pill=document.getElementById('realtimePill');
 const setRealtime=connected=>{if(!pill)return;const total=Number(pill.dataset.total||0),linked=Number(pill.dataset.connected||0),warning=Number(pill.dataset.warning||0);pill.classList.toggle('connected',!!connected&&total>0&&linked===total);pill.classList.toggle('offline',!connected||linked<total);const health=total?`${zynkoUiLang('Canales','Channels')} ${linked}/${total}`:zynkoUiLang('Sin canales','No channels');pill.querySelector('span').textContent=health+(connected?zynkoUiLang(' · Tiempo real',' · Real time'):' · Auto');pill.title=`Estado omnicanal: ${linked} de ${total} canales conectados${warning?`, ${warning} con advertencia`:''}. `+(connected?'WebSocket conectado: eventos instantáneos activos.':'WebSocket desconectado: ZYNKO intentará reconectar y resincronizar automáticamente.');};
 document.addEventListener('zynko:realtime-status',e=>setRealtime(!!e.detail?.connected));
 const modal=document.getElementById('searchModal'), input=document.getElementById('commandSearch'), results=document.getElementById('commandResults');
 const aliases={
   '?page=dashboard':'Dashboard métricas metrics',
   '?page=inbox#contact-directory':'contactos contacts CRM',
   '?page=email#mailProviderForm':'SMTP Microsoft Graph email',
   '?page=integrations#api-credentials':'API Key scope permisos credentials',
   '?page=billing':'planes planes de pago plans payments',
   '?page=automations#builder':'flows automatizaciones',
 };
 const items=Object.entries(window.ZYNKO_MENUS||{}).flatMap(([section,links])=>
   links.map(([url,label,icon])=>[label,aliases[url]||'',url,icon,window.ZYNKO_MENU_LABELS?.[section]||'']));
 let active=0, filtered=[];
 const draw=()=>{if(!results)return;const q=(input?.value||'').trim().toLowerCase();filtered=items.filter(x=>(x[0]+' '+x[1]+' '+x[4]).toLowerCase().includes(q));active=Math.min(active,Math.max(0,filtered.length-1));results.innerHTML=filtered.length?filtered.map((x,i)=>`<button type="button" class="command-item ${i===active?'active':''}" data-url="${x[2]}"><i class="fa-solid ${x[3]}"></i><div><b>${x[0]}</b><small>${x[1]}</small></div><span>${x[4]}</span></button>`).join(''):'<div class="command-empty"><i class="fa-solid fa-magnifying-glass"></i><p>No encontramos una acción con ese nombre.</p></div>';results.querySelectorAll('.command-item').forEach(b=>b.onclick=()=>location.href=b.dataset.url);};
 input?.addEventListener('input',()=>{active=0;draw()});
 input?.addEventListener('keydown',e=>{if(e.key==='ArrowDown'){e.preventDefault();active=Math.min(active+1,filtered.length-1);draw()}else if(e.key==='ArrowUp'){e.preventDefault();active=Math.max(0,active-1);draw()}else if(e.key==='Enter'&&filtered[active]){e.preventDefault();location.href=filtered[active][2]}}); draw();
 const bar=document.createElement('div');bar.id='zynkoProgress';document.body.appendChild(bar);const start=()=>{bar.classList.add('run');bar.style.width='68%'};window.addEventListener('beforeunload',start);document.addEventListener('click',e=>{const a=e.target.closest('a[href]');if(a&&!a.closest('.conversation[href]')&&!e.defaultPrevented&&!a.target&&!a.hasAttribute('download')&&!a.href.startsWith('javascript:'))start()});window.addEventListener('pageshow',()=>{bar.style.width='100%';setTimeout(()=>{bar.classList.remove('run');bar.style.width='0'},180)});
})();

const askDeleteAuthorization=async()=>Swal.fire({title:zynkoUiLang("Eliminar conversación","Delete conversation"),text:zynkoUiLang("Escribe tu contraseña actual para autorizar esta eliminación. El evento quedará auditado.","Enter your current password to authorize deletion. The action will be audited."),input:'password',inputPlaceholder:zynkoUiLang("Contraseña actual","Current password"),inputAttributes:{autocomplete:'current-password',autocapitalize:'off',spellcheck:'false'},icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Autorizar y eliminar","Authorize and delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),confirmButtonColor:'#b42318',allowOutsideClick:false,allowEscapeKey:true,focusConfirm:false,didOpen:()=>Swal.getInput()?.focus(),inputValidator:value=>!String(value||'').trim()?'Escribe tu contraseña actual.':undefined});

// Premium omnichannel inbox: persistent views, categories, lifecycle and secure actions.
(()=>{
 const form=document.getElementById('inboxFilters'); if(!form)return;
 const post=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});let j={};try{j=await r.json()}catch(_){j={ok:false,message:'El servidor devolvió una respuesta no válida.'}}return j};
 const savePrefs=async()=>{const fd=new FormData();fd.append('action','inbox_preferences_save');fd.append('channel_type',form.channel?.value||'all');fd.append('assignment_filter',form.assignment?.value||'all');fd.append('priority_filter',form.priority?.value||'all');fd.append('category_id',form.category?.value||'0');fd.append('state_filter',form.state?.value||'active');fd.append('attention_filter',form.attention?.value||'all');try{await post(fd)}catch(_){}};
 form.querySelectorAll('.inbox-filter').forEach(el=>el.addEventListener('change',()=>{
   document.dispatchEvent(new CustomEvent('zynko:inbox-apply-filters',{detail:Object.fromEntries(new FormData(form))}));
   void savePrefs();
 }));
 document.querySelector('.clear-inbox-filters')?.addEventListener('click',()=>{
   document.dispatchEvent(new CustomEvent('zynko:inbox-apply-filters',{detail:{channel:'all',state:'active'}}));
   void savePrefs();
 });
 const toggle=document.getElementById('bulkToggle'),bar=document.getElementById('bulkBar'),count=document.getElementById('bulkCount'),list=document.querySelector('.conv-list');
 const selected=()=>[...document.querySelectorAll('.conversation .bulk-check input:checked')].map(x=>x.closest('.conversation')?.dataset.conversationId).filter(Boolean);
 const update=()=>{if(count)count.textContent=selected().length};
 toggle?.addEventListener('click',()=>{const on=!list.classList.contains('bulk-mode');list.classList.toggle('bulk-mode',on);if(bar)bar.hidden=!on;if(!on)document.querySelectorAll('.bulk-check input').forEach(x=>x.checked=false);update()});
 list?.addEventListener('click',event=>{if(event.target.closest('.bulk-check'))event.stopPropagation();});
 list?.addEventListener('change',event=>{if(event.target.matches('.bulk-check input'))update();});
 document.addEventListener('zynko:conversation-list-updated',update);
 const bulk=async action=>{const ids=selected();if(!ids.length){showNotify('warning','Sin selección','Selecciona al menos una conversación.');return}const title=action==='resolve'?'Resolver conversaciones':action==='archive'?'Archivar conversaciones':'Asignarme conversaciones';const ask=await Swal.fire({title,text:`Se aplicará a ${ids.length} conversación(es).`,icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Continuar","Continue"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','conversation_bulk_action');fd.append('bulk_action',action);ids.forEach(id=>fd.append('conversation_ids[]',id));const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Actualizado':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),300)};
 document.getElementById('bulkAssign')?.addEventListener('click',()=>bulk('assign_me'));
 document.getElementById('bulkResolve')?.addEventListener('click',()=>bulk('resolve'));
 document.getElementById('bulkArchive')?.addEventListener('click',()=>bulk('archive'));
 document.querySelectorAll('.conversation-state-action').forEach(btn=>btn.addEventListener('click',async()=>{
   const action=btn.dataset.action,cid=btn.dataset.conversation;
   const labels={unread:['Marcar como no leída','La conversación volverá a destacarse en la bandeja.'],resolve:['Finalizar chat','La atención se cerrará, el historial se conservará y Web Chat podrá solicitar una calificación.'],reopen:['Reabrir conversación','La conversación volverá a la vista activa.'],archive:['Archivar conversación','Se ocultará de la vista activa y podrás restaurarla desde Archivadas.'],restore:['Restaurar conversación','Volverá a estar disponible en la bandeja.']};
   const meta=labels[action]||['Actualizar conversación','¿Deseas continuar?'];
   const ask=await Swal.fire({title:meta[0],text:meta[1],icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, continuar","Yes, continue"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});
   if(!ask.isConfirmed)return;
   const fd=new FormData();fd.append('action','conversation_mark_state');fd.append('conversation_id',cid);fd.append('conversation_action',action);
   const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?zynkoUiLang('Conversación actualizada','Conversation updated'):'Error',j.message);if(j.ok)setTimeout(()=>location.href='?page=inbox',350);
 }));
 document.querySelector('.conversation-delete-action')?.addEventListener('click',async e=>{
   const cid=e.currentTarget.dataset.conversation;
   const ask=await askDeleteAuthorization();
   if(!ask.isConfirmed)return;
   const fd=new FormData();fd.append('action','conversation_secure_delete');fd.append('conversation_id',cid);fd.append('password',ask.value);
   const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?zynkoUiLang('Conversación eliminada','Conversation deleted'):zynkoUiLang('No se pudo eliminar','Could not delete the conversation'),j.message);if(j.ok)setTimeout(()=>location.href='?page=inbox',450);
 });
 document.getElementById('nivoSummaryBtn')?.addEventListener('click',()=>{const box=document.getElementById('nivoSummary'),msgs=[...document.querySelectorAll('#messages .message-wrap')].slice(-6).map(x=>x.innerText.trim()).filter(Boolean);if(!box)return;box.hidden=false;box.innerHTML=msgs.length?`<i class="fa-solid fa-wand-magic-sparkles"></i><div><b>${zynkoUiLang('Resumen rápido para transferencia','Quick handoff summary')}</b><p>${window.ZynkoInboxMedia.escape(msgs.map(x=>x.replace(/\s+/g,' ')).join(' · ').slice(0,700))}</p><small>${zynkoUiLang('Resumen local de los últimos mensajes de la conversación.','Local summary of the latest messages in this conversation.')}</small></div>`:`<div>${zynkoUiLang('No hay mensajes para resumir.','There are no messages to summarize.')}</div>`});

})();

// ZYNKO Premium: inbox filters always expose Select2 search; larger selects remain searchable automatically.
(()=>{
 const modal=document.getElementById('inboxViewsModal');
 if(!modal)return;
 const t=zynkoUiLang, mount=modal.querySelector('[data-inbox-view-groups]');
 const editor=modal.querySelector('[data-inbox-view-form]'), stages=modal.querySelector('[data-inbox-stage-form]');
 const footer=modal.querySelector('[data-inbox-view-footer]');
 const editorFooter=modal.querySelector('[data-inbox-editor-footer]');
 const key='zynko.inbox.views.'+modal.dataset.pref;
 const fields=['channel','assignment','priority','category','state','attention','accounts','team','agent','stage','opportunity','follow','board'];
 const defaults={channel:'all',assignment:'all',priority:'all',category:'0',state:'active',attention:'all'};
 const labels={main:['Conversaciones','Conversations'],channels:['Canales y cuentas','Channels and accounts'],stages:['Ciclo comercial','Commercial cycle'],
   teams:['Equipos','Teams'],agents:['Responsables','Assignees'],follow:['Seguimientos','Follow-ups'],priority:['Prioridades','Priorities'],custom:['Bandejas personalizadas','Custom views']};
 let groups={}, loaded=0, pending;
 function preferences(){
   try{return JSON.parse(localStorage.getItem(key)||'{}')||{};}catch{return {};}
 }
 function remember(values){try{localStorage.setItem(key,JSON.stringify({...preferences(),...values}));}catch{}}
 function queryFilters(){
   const params=new URL(location.href).searchParams;
   return Object.fromEntries(fields.filter(key=>params.has(key)).map(key=>[key,params.get(key)]));
 }
 function renderShortcuts(filters=queryFilters()){
   const active=Object.entries(filters).filter(([name,value])=>value!==String(defaults[name]??'')&&value!==''&&value!=='0');
   for(const shortcut of document.querySelectorAll('[data-inbox-quick-view]')){
     const key=shortcut.dataset.inboxQuickView;
     const matched=key==='all'?active.length===0:active.length===1&&filters.assignment==='unassigned';
     shortcut.setAttribute('aria-pressed',String(matched));
     const count=shortcut.querySelector('small');
     const saved=(groups.main||[]).find(row=>row.key===key)?.count;
     count.hidden=saved===undefined;
     if(saved!==undefined)count.textContent=String(saved);
   }
 }
 document.addEventListener('click',event=>{
   const shortcut=event.target.closest('[data-inbox-quick-view]');
   if(shortcut)apply(shortcut.dataset.inboxQuickView==='unassigned'?{assignment:'unassigned'}:{});
 });
 renderShortcuts();
 function apply(filters,display=filters){
   const url=new URL(location.href);
   for(const field of fields){
     url.searchParams.delete(field);
     const value=filters[field]??defaults[field];
     if(value&&(!Array.isArray(value)||value.length))url.searchParams.set(field,value);
   }
   const active=document.querySelector('.chat')?.dataset.currentConversation;
   if(active)url.searchParams.set('conversation',active);
   history.replaceState(history.state,'',url);
   remember({filters});
   renderShortcuts(queryFilters());
   const toolbar=document.getElementById('inboxFilters');
   for(const [name,fallback] of Object.entries(defaults)){
     toolbar.elements[name].value=display[name]??fallback;
     if(window.jQuery)jQuery(toolbar.elements[name]).trigger('change.select2');
   }
   const scroll=document.querySelector('.conversation-scroll');
   if(scroll){scroll.dataset.request='1';scroll.scrollTop=0;}
   document.dispatchEvent(new Event('zynko:page-request'));
 }
 document.addEventListener('zynko:inbox-apply-filters',event=>apply(event.detail));
 const stored=preferences().filters;
 if(stored&&Object.keys(stored).length&&!Object.keys(queryFilters()).length)queueMicrotask(()=>apply(stored));
 async function post(action,form=new FormData(),operation=''){
   form.set('action',action);
   form.set('csrf',document.querySelector('meta[name="zynko-identity-csrf"]')?.content||'');
   if(operation)form.set('operation',operation);
   const response=await zynkoAuthenticatedFetch('?page=inbox',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:form});
   const result=await response.json();
   if(!result.ok)throw Error(result.message||t('Operación no disponible','Operation unavailable'));
   return result.data;
 }
 function button(text,icon,click,iconOnly=false){
   const node=document.createElement('button');node.type='button';node.title=text;
   node.setAttribute('aria-label',text);
   const glyph=document.createElement('i');glyph.className=icon;glyph.setAttribute('aria-hidden','true');node.append(glyph);
   if(!iconOnly){const caption=document.createElement('span');caption.textContent=text;node.append(caption);}
   node.addEventListener('click',click);return node;
 }
 function show(target){
   for(const node of [mount,editor,stages].filter(Boolean))node.hidden=node!==target;
   footer.hidden=target!==mount;
   if(editorFooter){
     editorFooter.hidden=target===mount;
     for(const button of editorFooter.querySelectorAll('button[form]'))button.hidden=button.form!==target;
   }
   modal.querySelector('.inbox-views-scroll').scrollTop=0;
 }
 async function change(operation,form){
   try{
     await post('inbox_view_change',form,operation);
     if(operation==='delete'&&String(form.get('view_id'))===queryFilters().board)apply({state:'active'});
     if(operation==='stages')syncStages();
     show(mount);await load(true);
   }catch(error){showNotify('error',t('Clasificaciones','Classifications'),error.message);}
 }
 function render(){
   mount.replaceChildren();
   renderShortcuts();
   for(const [group,label] of Object.entries(labels)){
     const section=document.createElement('details');
     section.open=preferences().open?.[group]??group==='main';
     const title=document.createElement('summary');title.textContent=t(...label);section.append(title);
     const rows=groups[group]||[];
     if(!rows.length){
       const empty=document.createElement('small');empty.textContent=t('Sin elementos','No items');section.append(empty);
     }
     for(const row of rows){
       const line=document.createElement('div');line.className='inbox-view-row';
       const choice=button(row.name,row.icon,()=>{
         apply(row.view?{board:row.view.id}:row.filters,row.filters);
         ZynkoModal.close(modal);
       });
       choice.className='inbox-view-choice';choice.dataset.viewKey=row.key;
       if(queryFilters().board&&String(row.view?.id)===queryFilters().board)choice.setAttribute('aria-current','true');
       const count=document.createElement('small');count.textContent=String(row.count);choice.append(count);line.append(choice);
       if(editor&&row.view?.editable){
         const actions=document.createElement('details');actions.className='inbox-view-menu';
         const summary=document.createElement('summary');summary.title=t('Acciones','Actions');
         summary.setAttribute('aria-label',summary.title);summary.innerHTML='<i class="fa-solid fa-ellipsis" aria-hidden="true"></i>';
         actions.append(summary);
         actions.append(button(t('Editar','Edit'),'fa-solid fa-pen',()=>edit(row.view)));
         for(const [direction,text,icon] of [['up',t('Subir','Move up'),'fa-arrow-up'],['down',t('Bajar','Move down'),'fa-arrow-down']]){
           actions.append(button(text,'fa-solid '+icon,()=>mutateRow('move',row.view.id,direction)));
         }
         actions.append(button(t('Eliminar','Delete'),'fa-solid fa-trash',async()=>{
           const result=await Swal.fire({title:t('Eliminar bandeja','Delete view'),text:row.name,icon:'warning',
             showCancelButton:true,confirmButtonText:t('Eliminar','Delete'),cancelButtonText:t('Cancelar','Cancel'),allowOutsideClick:false});
           if(result.isConfirmed)await mutateRow('delete',row.view.id);
         }));
         line.append(actions);
       }
       section.append(line);
     }
     section.addEventListener('toggle',()=>remember({open:{...preferences().open,[group]:section.open}}));
     mount.append(section);
   }
 }
 async function load(force=false){
   if(pending)return pending;
   if(!force&&Date.now()-loaded<10000){render();return;}
   if(!loaded)mount.textContent=t('Cargando clasificaciones…','Loading classifications…');
   pending=post('inbox_view_catalog').then(result=>{groups=result.groups;loaded=Date.now();render();})
     .catch(error=>{mount.textContent=error.message;}).finally(()=>{pending=null;});
   return pending;
 }
 async function mutateRow(operation,id,direction=''){
   const form=new FormData();form.set('view_id',id);form.set('direction',direction);
   await change(operation,form);
 }
 function edit(view){
   const filters=view?.filters||(groups.custom||[]).find(row=>String(row.view.id)===queryFilters().board)?.filters||queryFilters();
   editor.reset();
   editor.elements.view_id.value=view?.id||'';
   const byName=name=>editor.elements.namedItem(name);
   for(const [name,value] of Object.entries(filters)){
     if(name==='accounts'){
       const ids=(Array.isArray(value)?value:String(value).split(',')).map(String);
       for(const option of byName('accounts[]').options)option.selected=ids.includes(option.value);
     }else if(byName(name))byName(name).value=value;
   }
   const visibility=editor.querySelector('[name=visibility][value="'+(view?.visibility||'personal')+'"]');
   if(visibility)visibility.checked=true;
   byName('name').value=view?.name||'';
   editor.querySelector('[data-inbox-view-editor-title]').textContent=view?t('Editar bandeja','Edit view'):t('Nueva bandeja personalizada','New custom view');
   if(window.jQuery)jQuery(editor).find('select').trigger('change.select2');
   show(editor);byName('name').focus({preventScroll:true});
 }
 function syncStages(){
   const select=editor.elements.stage;
   for(const option of select.querySelectorAll('[data-stage-option]'))option.remove();
   for(const checked of stages.querySelectorAll('input:checked')){
     const option=new Option(checked.parentElement.textContent.trim(),checked.value);
     option.dataset.stageOption='';select.add(option);
   }
   if(window.jQuery)jQuery(select).trigger('change.select2');
 }
 for(const trigger of document.querySelectorAll('[data-open=inboxViewsModal]'))trigger.addEventListener('click',()=>{show(mount);void load();});
 modal.querySelector('[data-inbox-view-new]')?.addEventListener('click',()=>edit(null));
 modal.querySelector('[data-inbox-stage-edit]')?.addEventListener('click',()=>{
   show(stages);stages.querySelector('input,button')?.focus({preventScroll:true});
 });
 for(const button of modal.querySelectorAll('[data-inbox-view-back]'))button.addEventListener('click',()=>show(mount));
 for(const [form,operation] of [[editor,'save'],[stages,'stages']])form?.addEventListener('submit',async event=>{
   event.preventDefault();if(form.dataset.saving)return;form.dataset.saving='1';event.submitter.disabled=true;
   try{await change(operation,new FormData(form));}finally{delete form.dataset.saving;event.submitter.disabled=false;}
 });
 if(window.jQuery?.fn.select2)jQuery(modal).find('select').each(function(){
   const control=jQuery(this);
   if(control.hasClass('select2-hidden-accessible'))control.select2('destroy');
   control.select2({dropdownParent:jQuery(modal),width:'100%',minimumResultsForSearch:0});
 });
})();

if(window.jQuery&&jQuery.fn.select2){
  jQuery('.inbox-filter').each(function(){
    const $el=jQuery(this);
    if($el.hasClass('select2-hidden-accessible')) $el.select2('destroy');
    $el.select2({width:'100%',minimumResultsForSearch:0,dropdownAutoWidth:false});
  });
}

// V2.7 — Channel catalog: functional admin modal + clear feedback for connectors in development.
(()=>{
 const open=id=>{const m=document.getElementById(id);if(!m)return;m.classList.add('open');m.setAttribute('aria-hidden','false');setTimeout(()=>m.querySelector('input:not([type=hidden]):not([disabled]),select:not([disabled]),textarea,button')?.focus(),80)};
 const post=async form=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:new FormData(form)});let j={};try{j=await r.json()}catch(_){throw new Error('El servidor devolvió una respuesta no válida.')}if(!r.ok&&!j.message)throw new Error('No se pudo procesar la solicitud.');return j};
 document.getElementById('openChannelAdmin')?.addEventListener('click',()=>open('channelAdminModal'));
 document.querySelectorAll('.channel-unavailable').forEach(btn=>btn.addEventListener('click',()=>{
   const name=btn.dataset.channelName||'Este canal';
   const ready=btn.dataset.connectorReady==='1';
   const message=ready
     ? `${name} existe en el catálogo, pero actualmente está deshabilitado para vinculación. El administrador principal puede revisar su disponibilidad en “Administrar catálogo”.`
     : `${name} ya está contemplado en ZYNKO, pero su conector real todavía está en desarrollo. No se simulará una conexión. Cuando el conector esté implementado podrás habilitarlo desde “Administrar catálogo”.`;
   if(window.Swal) Swal.fire({title:ready?'Canal no habilitado':'Conector en desarrollo',text:message,icon:'info',confirmButtonText:zynkoUiLang("Entendido","Got it")});
   else if(window.showNotify) showNotify('info',ready?'Canal no habilitado':'Conector en desarrollo',message);
 }));
 document.querySelectorAll('.channelCatalogForm').forEach(form=>form.addEventListener('submit',async e=>{
   e.preventDefault();const btn=form.querySelector('button[type=submit],button:not([type])');const old=btn?.innerHTML;if(btn){btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…'}
   try{const j=await post(form);showNotify(j.ok?'success':'error',j.ok?'Catálogo actualizado':'No se pudo actualizar',j.message||'');if(j.ok)setTimeout(()=>location.reload(),550)}catch(err){showNotify('error','No se pudo actualizar',err.message||'Ocurrió un error inesperado.')}finally{if(btn){btn.disabled=false;btn.innerHTML=old||'<i class="fa-solid fa-floppy-disk"></i> Guardar'}}
 }));
})();
// NIVO Web Chat uses its dedicated configurator instead of the generic provider modal.
document.querySelectorAll('.channel-add[data-channel="webchat"],.channel-config[data-channel="webchat"],.channel-catalog-item[data-channel="webchat"]').forEach(el=>el.addEventListener('click',e=>{e.preventDefault();e.stopImmediatePropagation();location.href='?page=webchat'} ,true));

// ZYNKO V2.19 — acciones premium de usuarios
(()=>{const postAction=async(data,ok)=>{const fd=new FormData();Object.entries(data).forEach(([k,v])=>fd.append(k,v));try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});const j=await r.json();if(!j.ok)throw new Error(j.message||'No se pudo completar la acción.');window.showNotify?showNotify('success','Listo',j.message||ok):void 0;setTimeout(()=>location.reload(),650)}catch(e){window.showNotify?showNotify('error','Error',e.message):void 0}};
 const closeSmartMenus=()=>document.querySelectorAll('.user-action-wrap.open').forEach(w=>{w.classList.remove('open');const t=w.querySelector('.user-action-toggle'),m=w.querySelector('.user-action-menu');t?.setAttribute('aria-expanded','false');if(m){m.classList.remove('user-menu-smart');m.style.removeProperty('--zynko-menu-left');m.style.removeProperty('--zynko-menu-top');m.style.removeProperty('display');m.style.removeProperty('visibility');m.removeAttribute('data-placement')}});
 const placeMenu=wrap=>{const toggle=wrap.querySelector('.user-action-toggle'),menu=wrap.querySelector('.user-action-menu');if(!toggle||!menu)return;menu.classList.add('user-menu-smart');menu.style.visibility='hidden';menu.style.display='grid';const tr=toggle.getBoundingClientRect(),mw=Math.min(300,window.innerWidth-24),mh=Math.min(menu.scrollHeight||280,420,window.innerHeight-24);const gap=8,spaceBelow=window.innerHeight-tr.bottom,spaceAbove=tr.top;let top,placement;if(spaceBelow>=mh+gap||spaceBelow>=spaceAbove){top=Math.min(window.innerHeight-mh-12,tr.bottom+gap);placement='bottom'}else{top=Math.max(12,tr.top-mh-gap);placement='top'}let left=tr.right-mw;if(left<12)left=12;if(left+mw>window.innerWidth-12)left=window.innerWidth-mw-12;menu.style.setProperty('--zynko-menu-left',left+'px');menu.style.setProperty('--zynko-menu-top',top+'px');menu.dataset.placement=placement;menu.style.visibility=''};
 document.addEventListener('click',e=>{const toggle=e.target.closest('.user-action-toggle');if(toggle){const wrap=toggle.closest('.user-action-wrap'),open=!wrap.classList.contains('open');closeSmartMenus();if(open){wrap.classList.add('open');toggle.setAttribute('aria-expanded','true');placeMenu(wrap)}return}if(!e.target.closest('.user-action-menu'))closeSmartMenus();const reset=e.target.closest('.user-reset-password');if(reset){const go=()=>postAction({action:'user_reset_password',user_id:reset.dataset.id},'Enlace enviado.');if(window.Swal)Swal.fire({title:zynkoUiLang("Restablecer contraseña","Reset password"),text:zynkoUiLang("Se enviará un enlace seguro al correo del usuario.","A secure link will be sent to the user by email."),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Enviar enlace","Send link"),cancelButtonText:zynkoUiLang("Cancelar","Cancel")}).then(r=>r.isConfirmed&&go());else go()}const revoke=e.target.closest('.user-revoke-sessions');if(revoke){const go=()=>postAction({action:'user_revoke_sessions',user_id:revoke.dataset.id},'Sesiones cerradas.');if(window.Swal)Swal.fire({title:zynkoUiLang("Cerrar sesiones","Sign out sessions"),text:zynkoUiLang("El usuario tendrá que iniciar sesión nuevamente.","The user will need to sign in again."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Cerrar sesiones","Sign out sessions"),cancelButtonText:zynkoUiLang("Cancelar","Cancel")}).then(r=>r.isConfirmed&&go());else go()}});
 window.addEventListener('resize',closeSmartMenus,{passive:true});window.addEventListener('scroll',closeSmartMenus,true);
})();
// V2.21 · close action dropdowns, active sessions and account dashboard preferences
(()=>{const closeUserMenus=()=>document.querySelectorAll('.user-action-wrap.open').forEach(w=>{w.classList.remove('open');w.querySelector('.user-action-toggle')?.setAttribute('aria-expanded','false');const m=w.querySelector('.user-action-menu');if(m){m.classList.remove('user-menu-smart');m.style.removeProperty('--zynko-menu-left');m.style.removeProperty('--zynko-menu-top');m.style.removeProperty('display');m.style.removeProperty('visibility');m.removeAttribute('data-placement')}});document.addEventListener('click',e=>{if(e.target.closest('.user-action-menu button'))closeUserMenus()},true);
const sessionEscape=(v='')=>String(v??'').replace(/[&<>'\"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','\"':'&quot;'}[c]));
const sessionDevice=(ua='')=>{const u=String(ua).toLowerCase();let browser=u.includes('edg/')?'Microsoft Edge':u.includes('chrome/')?'Google Chrome':u.includes('firefox/')?'Mozilla Firefox':u.includes('safari/')?'Safari':'Navegador';let os=u.includes('windows')?'Windows':u.includes('android')?'Android':u.includes('iphone')||u.includes('ipad')?'iOS/iPadOS':u.includes('mac os')?'macOS':u.includes('linux')?'Linux':'Sistema desconocido';let device=u.includes('mobile')||u.includes('android')||u.includes('iphone')?'Móvil':'Computadora';return {browser,os,device}};
const sessionsEmpty=(message='Este usuario no tiene sesiones activas en este momento.')=>`<div class="sessions-empty"><span class="sessions-empty-icon"><i class="fa-solid fa-laptop-file"></i></span><b>Sin sesiones activas</b><span>${sessionEscape(message)}</span></div>`;
const renderSessions=(rows,uid)=>{const list=document.querySelector('#sessionsList'),modal=document.querySelector('#sessionsModal'),allBtn=modal?.querySelector('.session-revoke-all-modal');if(allBtn){allBtn.hidden=!rows.length;allBtn.dataset.user=uid}if(!list)return;list.innerHTML=rows.length?'<div class="session-list">'+rows.map(s=>{const d=sessionDevice(s.user_agent||'');return `<article class="session-item"><span class="session-icon"><i class="fa-solid ${d.device==='Móvil'?'fa-mobile-screen-button':'fa-laptop'}"></i></span><div class="session-main"><div class="session-title-row"><b>${sessionEscape(d.device+' · '+d.browser)}</b><span class="ui-badge ${Number(s.remember_me)?'success':'muted'}">${Number(s.remember_me)?'Persistente':'Temporal'}</span></div><div class="session-meta-grid"><span><i class="fa-solid fa-location-dot"></i><b> IP</b> ${sessionEscape(s.ip_address||'No disponible')}</span><span><i class="fa-solid fa-desktop"></i><b> Sistema</b> ${sessionEscape(d.os)}</span><span><i class="fa-regular fa-clock"></i><b> Inicio</b> ${sessionEscape(s.created_at||'No disponible')}</span><span><i class="fa-solid fa-hourglass-end"></i><b> Expira</b> ${sessionEscape(s.expires_at||'No disponible')}</span></div><details><summary><i class="fa-solid fa-circle-info"></i> Detalles técnicos</summary><small>${sessionEscape(s.user_agent||'User-Agent no disponible')}</small></details></div><button type="button" class="soft session-revoke-one" data-session="${Number(s.id)}" data-user="${Number(uid)}"><i class="fa-solid fa-right-from-bracket"></i> Cerrar sesión</button></article>`}).join('')+'</div>':sessionsEmpty()};
document.querySelectorAll('.user-view-sessions').forEach(btn=>btn.addEventListener('click',async()=>{closeUserMenus();const uid=btn.dataset.id,list=document.querySelector('#sessionsList'),modal=document.querySelector('#sessionsModal'),allBtn=modal?.querySelector('.session-revoke-all-modal');if(allBtn){allBtn.hidden=true;allBtn.dataset.user=uid}if(list)list.innerHTML='<div class="sessions-loading"><i class="fa-solid fa-spinner fa-spin"></i><b>Cargando sesiones activas...</b><span>Consultando los accesos vigentes de este usuario.</span></div>';modal?.classList.add('open');document.body.classList.add('modal-open');const fd=new FormData();fd.append('action','user_sessions_list');fd.append('user_id',uid);try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd}),j=await r.json();if(!j.ok)throw new Error(j.message||'No se pudieron consultar las sesiones.');renderSessions(Array.isArray(j.data?.sessions)?j.data.sessions:[],uid)}catch(err){if(list)list.innerHTML=`<div class="sessions-empty error"><span class="sessions-empty-icon"><i class="fa-solid fa-triangle-exclamation"></i></span><b>No se pudieron cargar las sesiones</b><span>${sessionEscape(err.message)}</span></div>`}}));
document.addEventListener('click',async e=>{const b=e.target.closest('.session-revoke-one');if(!b)return;const go=async()=>{const fd=new FormData();fd.append('action','user_session_revoke');fd.append('session_id',b.dataset.session);fd.append('user_id',b.dataset.user);try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd}),j=await r.json();showNotify(j.ok?'success':'error',j.ok?'Sesión cerrada':'Error',j.message);if(j.ok){b.closest('.session-item')?.remove();const remain=document.querySelectorAll('#sessionsList .session-item').length;if(!remain){document.querySelector('#sessionsList').innerHTML=sessionsEmpty('La última sesión activa fue revocada.');const all=document.querySelector('#sessionsModal .session-revoke-all-modal');if(all)all.hidden=true}}}catch(err){showNotify('error','Error',err.message)}};if(window.Swal)Swal.fire({title:zynkoUiLang("Cerrar esta sesión","Sign out this session"),text:zynkoUiLang("Solo este acceso será revocado.","This action revokes access for the selected session."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Cerrar sesión","Sign out"),cancelButtonText:zynkoUiLang("Cancelar","Cancel")}).then(r=>r.isConfirmed&&go());else go()});
document.addEventListener('click',e=>{const b=e.target.closest('.session-revoke-all-modal');if(!b)return;const uid=b.dataset.user;if(!uid)return;const go=async()=>{const fd=new FormData();fd.append('action','user_revoke_sessions');fd.append('user_id',uid);try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd}),j=await r.json();if(!j.ok)throw new Error(j.message||'No se pudieron cerrar las sesiones.');showNotify('success','Sesiones cerradas',j.message);document.querySelector('#sessionsList').innerHTML=sessionsEmpty('Todos los accesos de este usuario fueron revocados.');b.hidden=true;}catch(err){showNotify('error','Error',err.message)}};if(window.Swal)Swal.fire({title:zynkoUiLang("Cerrar todas las sesiones","Sign out all sessions"),text:zynkoUiLang("Se revocarán todos los accesos activos de este usuario.","All active sessions for this user will be revoked."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Cerrar todas","Sign out all sessions"),cancelButtonText:zynkoUiLang("Cancelar","Cancel")}).then(r=>r.isConfirmed&&go());else go()});
document.querySelector('.dashboard-customize')?.addEventListener('click',()=>document.querySelector('#dashboardModal')?.classList.add('open'));document.querySelector('#dashboardPrefs')?.addEventListener('submit',async e=>{e.preventDefault();const fd=new FormData(e.currentTarget);fd.append('action','dashboard_preferences_save');try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd}),j=await r.json();if(!j.ok)throw new Error(j.message);showNotify('success','Dashboard actualizado',j.message);setTimeout(()=>location.reload(),400)}catch(err){showNotify('error','Error',err.message)}});
function initLegalRichEditor(){const form=document.querySelector('#legalTermsForm'),editor=document.querySelector('#legalRichEditor'),source=document.querySelector('#legalHtmlSource'),hidden=document.querySelector('#legalTermsContentInput'),shell=document.querySelector('.legal-rich-editor-shell'),counter=document.querySelector('#legalEditorCounter');if(!form||!editor||!source||!hidden||!shell)return;const updateCounter=()=>{const text=(shell.classList.contains('source-mode')?source.value:editor.innerText||'').trim();if(counter)counter.textContent=new Intl.NumberFormat('es-HN').format(text.length)+' caracteres'};const syncToSource=()=>{source.value=editor.innerHTML.trim();updateCounter()};const syncToEditor=()=>{editor.innerHTML=source.value.trim();updateCounter()};document.querySelectorAll('[data-editor-cmd]').forEach(btn=>btn.addEventListener('click',()=>{editor.focus();document.execCommand(btn.dataset.editorCmd,false,null);syncToSource()}));document.querySelector('[data-editor-block]')?.addEventListener('change',e=>{editor.focus();document.execCommand('formatBlock',false,e.target.value);syncToSource()});document.querySelectorAll('[data-editor-align]').forEach(btn=>btn.addEventListener('click',()=>{editor.focus();const map={left:'justifyLeft',center:'justifyCenter',right:'justifyRight',justify:'justifyFull'};document.execCommand(map[btn.dataset.editorAlign]||'justifyLeft',false,null);syncToSource()}));document.querySelector('[data-editor-link]')?.addEventListener('click',()=>{editor.focus();const url=prompt('Pega el enlace completo (https://...)');if(url&&/^(https?:\/\/|mailto:|tel:|\/)/i.test(url)){document.execCommand('createLink',false,url);syncToSource()}else if(url){showNotify('warning','Enlace no válido','Usa una dirección https://, mailto:, tel: o una ruta interna.')}});document.querySelector('[data-editor-source]')?.addEventListener('click',e=>{const entering=!shell.classList.contains('source-mode');if(entering){syncToSource();shell.classList.add('source-mode');source.focus()}else{syncToEditor();shell.classList.remove('source-mode');editor.focus()}e.currentTarget.classList.toggle('active',entering)});editor.addEventListener('input',syncToSource);source.addEventListener('input',updateCounter);form.addEventListener('submit',()=>{if(shell.classList.contains('source-mode'))syncToEditor();hidden.value=editor.innerHTML.trim()},{capture:true});
    const dataNode=document.getElementById('legalDocumentsData');
    let documents={};
    try{documents=JSON.parse(dataNode?.textContent||'{}')}catch(error){console.error('ZYNKO: documentos legales',error)}
    const applyDocument=key=>{
        const doc=documents[key];
        if(!doc)return false;
        form.elements.document_key.value=key;
        form.elements.document_version.value=String(doc.version);
        form.elements.title.value=doc.title;
        form.elements.title_en.value=doc.title_en||'';
        form.elements.content_en.value=doc.content_en||'';
        document.getElementById('legalAdminTitle').textContent='Administrar '+doc.label;
        document.getElementById('legalEditorVersion').textContent=doc.version||'Sin publicar';
        document.getElementById('legalEditorPublished').textContent=doc.published;
        shell.classList.remove('source-mode');
        form.querySelector('[data-editor-source]')?.classList.remove('active');
        // El servidor entrega HTML ya saneado con el mismo editor existente.
        editor.innerHTML=doc.html;
        source.value=doc.html;
        hidden.value=doc.html;
        updateCounter();
        return true;
    };
    // Captura antes del data-open que ya existe para que el modal reciba el documento correcto.
    document.querySelectorAll('[data-legal-key]').forEach(button=>button.addEventListener('click',event=>{
        if(!applyDocument(button.dataset.legalKey)){
            event.preventDefault();event.stopImmediatePropagation();
            showNotify('error','Documentos legales','No se pudo cargar el documento. Actualiza el dashboard.');
        }
    },true));
    document.querySelectorAll('[data-legal-copy]').forEach(button=>{
        button.dataset.copyText=new URL(button.dataset.legalCopy,location.href).href;
        button.dataset.copyMessage='URL pública copiada al portapapeles.';
    });
    document.querySelectorAll('[data-legal-public-path]').forEach(link=>{
        link.textContent=link.href;
    });
    syncToSource();
}
initLegalRichEditor();
document.querySelector('#legalTermsForm')?.addEventListener('submit',async e=>{e.preventDefault();const form=e.currentTarget,btn=form.querySelector('button[type=submit]'),old=btn?.innerHTML;if(btn){btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Publicando…'}try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:new FormData(form)}),j=await r.json();if(!j.ok)throw new Error(j.message||'No se pudo publicar el documento.');showNotify('success','Documento publicado',j.message);setTimeout(()=>location.reload(),500)}catch(err){showNotify('error','No se pudo publicar',err.message)}finally{if(btn){btn.disabled=false;btn.innerHTML=old||'<i class="fa-solid fa-cloud-arrow-up"></i> Publicar nueva versión'}}});})();

// V2.22.0 · modal icons + platform version
document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('.modal-head>div:first-child').forEach(h=>{if(h.querySelector('.modal-title-icon'))return;h.classList.add('modal-title-with-icon');const icon=document.createElement('span');icon.className='modal-title-icon';icon.innerHTML='<i class="fa-solid fa-layer-group"></i>';h.prepend(icon)});document.getElementById('systemVersionForm')?.addEventListener('submit',async e=>{e.preventDefault();const f=e.currentTarget,b=f.querySelector('button[type=submit]'),old=b.innerHTML;b.disabled=true;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…';try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:new FormData(f)}),j=await r.json();showNotify(j.ok?'success':'error',j.ok?'Versión actualizada':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),450)}catch(x){showNotify('error','Error',x.message)}finally{b.disabled=false;b.innerHTML=old}})});


// ZYNKO V2.30.1 · Editor visual de características del plan
(()=>{
 const form=document.getElementById('planForm'),input=document.getElementById('planFeaturesInput'),list=document.getElementById('planFeaturesList'),empty=document.getElementById('planFeaturesEmpty'),counter=document.getElementById('planFeaturesCount'),addBtn=document.getElementById('planFeatureAdd');
 if(!form||!input||!list)return;
 const clean=s=>String(s||'').replace(/\s+/g,' ').trim();
 const rows=()=>[...list.querySelectorAll('.plan-feature-row')];
 const sync=()=>{
   const values=rows().map(r=>clean(r.querySelector('input')?.value)).filter(Boolean);
   input.value=values.join('\n');
   if(counter)counter.textContent=values.length+' '+(values.length===1?'característica':'características');
   if(empty)empty.hidden=rows().length>0;
   rows().forEach((r,i)=>{const n=r.querySelector('.plan-feature-number');if(n)n.textContent=String(i+1).padStart(2,'0');const up=r.querySelector('[data-feature-up]'),down=r.querySelector('[data-feature-down]');if(up)up.disabled=i===0;if(down)down.disabled=i===rows().length-1;});
 };
 const makeRow=(value='')=>{
   const row=document.createElement('div');row.className='plan-feature-row';
   row.innerHTML='<span class="plan-feature-number">01</span><input type="text" maxlength="180" placeholder="Ej. Soporte prioritario" aria-label="Característica del plan"><div class="plan-feature-actions"><button type="button" class="icon-btn" data-feature-up title="Subir"><i class="fa-solid fa-arrow-up"></i></button><button type="button" class="icon-btn" data-feature-down title="Bajar"><i class="fa-solid fa-arrow-down"></i></button><button type="button" class="icon-btn danger" data-feature-remove title="Eliminar"><i class="fa-solid fa-trash"></i></button></div>';
   const field=row.querySelector('input');field.value=value;
   field.addEventListener('input',sync);
   row.querySelector('[data-feature-remove]').addEventListener('click',()=>{row.remove();sync();});
   row.querySelector('[data-feature-up]').addEventListener('click',()=>{const prev=row.previousElementSibling;if(prev)list.insertBefore(row,prev);sync();});
   row.querySelector('[data-feature-down]').addEventListener('click',()=>{const next=row.nextElementSibling;if(next)list.insertBefore(next,row);sync();});
   list.appendChild(row);sync();return row;
 };
 const load=()=>{list.innerHTML='';const vals=String(input.value||'').split(/\r?\n/).map(clean).filter(Boolean);vals.forEach(makeRow);sync();};
 const reset=()=>{input.value='';list.innerHTML='';sync();};
 addBtn?.addEventListener('click',()=>{const row=makeRow('');row.querySelector('input')?.focus();});
 form.addEventListener('submit',sync,true);
 document.querySelectorAll('.plan-edit').forEach(btn=>btn.addEventListener('click',()=>setTimeout(load,0)));
 document.querySelectorAll('[data-open="planModal"]').forEach(btn=>btn.addEventListener('click',()=>setTimeout(()=>{form.reset();if(form.plan_id)form.plan_id.value='';reset();document.getElementById('planTitle').textContent='Crear plan';if(window.jQuery)jQuery(form).find('.select2').trigger('change');},0)));
 window.ZynkoPlanFeatures={load,reset,sync,add:makeRow};
 sync();
})();

// ZYNKO V2.31.6 — Menú contextual propio de conversaciones (clic derecho / pulsación secundaria).
(()=>{
 const menu=document.getElementById('conversationContextMenu'); if(!menu)return;
 let ctx={id:'',status:'open',archived:false,href:''};
 const close=()=>{menu.classList.remove('open');menu.setAttribute('aria-hidden','true')};
 const place=(x,y)=>{menu.classList.add('open');menu.setAttribute('aria-hidden','false');const r=menu.getBoundingClientRect(),pad=10;menu.style.left=Math.max(pad,Math.min(x,innerWidth-r.width-pad))+'px';menu.style.top=Math.max(pad,Math.min(y,innerHeight-r.height-pad))+'px'};
 const refreshLabels=()=>{const resolve=menu.querySelector('[data-context-action="resolve"]'),archive=menu.querySelector('[data-context-action="archive"]');if(resolve){resolve.querySelector('b').textContent=['resolved','closed'].includes(ctx.status)?'Reabrir':'Finalizar chat';resolve.querySelector('small').textContent=['resolved','closed'].includes(ctx.status)?'Devolver a atención activa':'Cerrar la atención y conservar el historial'}if(archive){archive.querySelector('b').textContent=ctx.archived?'Restaurar':'Archivar';archive.querySelector('small').textContent=ctx.archived?'Regresar a la bandeja':'Ocultar de la vista activa'}};
 const targetInfo=el=>{const c=el.closest('.conversation');if(c)return{id:c.dataset.conversationId||'',status:c.dataset.conversationStatus||'open',archived:c.dataset.conversationArchived==='1',href:c.getAttribute('href')||'',contact:c.dataset.contactId,name:c.dataset.contactName};const chat=el.closest('.chat[data-current-conversation]');if(chat)return{id:chat.dataset.currentConversation||'',status:chat.dataset.currentStatus||'open',archived:chat.dataset.currentArchived==='1',href:'?page=inbox&conversation='+encodeURIComponent(chat.dataset.currentConversation||''),contact:chat.dataset.contactId,name:chat.dataset.contactName};return null};
 document.addEventListener('contextmenu',e=>{const data=targetInfo(e.target);if(!data)return;e.preventDefault();ctx=data;refreshLabels();place(e.clientX,e.clientY)});
 document.addEventListener('click',e=>{if(!menu.contains(e.target))close()});window.addEventListener('blur',close);window.addEventListener('resize',close);document.addEventListener('scroll',close,true);document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
 const post=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});let j={};try{j=await r.json()}catch(_){j={ok:false,message:'El servidor devolvió una respuesta no válida.'}}return j};
 menu.addEventListener('click',async e=>{const btn=e.target.closest('[data-context-action]');if(!btn)return;e.stopPropagation();const action=btn.dataset.contextAction;close();if(action==='open'){location.href=ctx.href||('?page=inbox&conversation='+encodeURIComponent(ctx.id));return}if(!ctx.id)return;
   if(action==='rename'||action==='save'){window.ZynkoInboxContactName?.(ctx,action);return}
   if(action==='delete'){const ask=await askDeleteAuthorization();if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','conversation_secure_delete');fd.append('conversation_id',ctx.id);fd.append('password',ask.value);const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Conversación eliminada':'No se pudo eliminar',j.message);if(j.ok)setTimeout(()=>location.href='?page=inbox',350);return}
   let real=action;if(action==='resolve'&&['resolved','closed'].includes(ctx.status))real='reopen';if(action==='archive'&&ctx.archived)real='restore';const names={unread:'Marcar como no leída',resolve:'Resolver conversación',reopen:'Reabrir conversación',archive:'Archivar conversación',restore:'Restaurar conversación'};const ask=await Swal.fire({title:names[real]||'Actualizar conversación',text:zynkoUiLang("¿Deseas continuar?","Do you want to continue?"),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, continuar","Yes, continue"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','conversation_mark_state');fd.append('conversation_id',ctx.id);fd.append('conversation_action',real);const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Conversación actualizada':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),300)
 });
})();

/* ZYNKO V2.31.9 · Administración de empresas */
(()=>{
 const q=(s,c=document)=>c.querySelector(s),qa=(s,c=document)=>[...c.querySelectorAll(s)],esc=v=>String(v??'').replace(/[&<>'"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[m]));
 const post=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});let j;try{j=await r.json()}catch(_){throw new Error('El servidor devolvió una respuesta no válida.')}if(!j.ok)throw new Error(j.message||'No se pudo completar la acción.');return j};
 const openModal=id=>{if(window.ZynkoModal?.open)window.ZynkoModal.open('#'+id);else{q('#'+id)?.classList.add('open');document.body.classList.add('modal-open')}};
 const bindForm=(id,success)=>q('#'+id)?.addEventListener('submit',async e=>{e.preventDefault();const f=e.currentTarget,b=f.querySelector('button[type=submit],button:not([type])'),old=b?.innerHTML;if(b){b.disabled=true;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…'}try{const j=await post(new FormData(f));showNotify('success','Listo',j.message||success);setTimeout(()=>location.reload(),450)}catch(err){showNotify('error','No se pudo guardar',err.message)}finally{if(b){b.disabled=false;b.innerHTML=old}}});
 if(!q('#companyGrid'))return;
 bindForm('companyCreateForm','Empresa creada.');bindForm('companyEditForm','Empresa actualizada.');bindForm('companyPlanForm','Plan asignado.');
 qa('.company-edit-btn').forEach(b=>b.addEventListener('click',()=>{const f=q('#companyEditForm');f.tenant_id.value=b.dataset.tenant||'';f.company_name.value=b.dataset.name||'';f.business_id.value=b.dataset.business||'';f.contact_phone.value=b.dataset.phone||'';f.status.value=b.dataset.status||'active';if(window.jQuery)window.jQuery(f.status).trigger('change.select2');openModal('companyEditModal');setTimeout(()=>f.company_name.focus(),80)}));
 qa('.company-plan-btn').forEach(button=>button.addEventListener('click',()=>{
  const form=q('#companyPlanForm');
  form.elements.tenant_id.value=button.dataset.tenant||'';
  form.elements.plan_id.value=button.dataset.plan||'';
  const statuses=Array.from(form.elements.status);
  const selectedStatus=statuses.find(option=>option.value===button.dataset.substatus)??statuses[0];
  selectedStatus.checked=true;
  const company=button.dataset.name||zynkoUiLang('esta empresa','this company');
  q('#companyPlanSubtitle').textContent=zynkoUiLang(
    `Plan para ${company}. Todos sus usuarios heredan estas capacidades.`,
    `Plan for ${company}. All its users inherit these capabilities.`);
  if(window.jQuery)window.jQuery(form.elements.plan_id).trigger('change.select2');
  openModal('companyPlanModal');
 }));
 const renderUsers=(tid,name)=>{const list=q('#companyUsersList'),rows=window.ZYNKO_COMPANY_USERS?.[tid]||window.ZYNKO_COMPANY_USERS?.[String(tid)]||[];q('#companyUsersTitle').textContent=zynkoUiLang('Usuarios','Users')+' · '+name;if(!rows.length){list.innerHTML=`<div class="company-user-empty"><i class="fa-solid fa-user-slash"></i><b>${zynkoUiLang('Sin usuarios vinculados','No linked users')}</b></div>`;return}list.innerHTML=rows.map(u=>`<article class="company-user-card" data-user="${Number(u.id)}" data-tenant="${Number(tid)}"><div class="company-user-avatar">${esc((u.name||'U').split(/\s+/).slice(0,2).map(x=>x[0]||'').join('').toUpperCase())}</div><div class="company-user-copy"><div><b>${esc(u.name)}</b>${Number(u.is_owner)===1?'<span class="ui-badge info">'+zynkoUiLang('Principal','Primary')+'</span>':''}</div><small>${esc(u.email)}</small><em>${u.last_login_at?zynkoUiLang('Último acceso','Last sign-in')+' '+esc(u.last_login_at):zynkoUiLang('Sin accesos registrados','No sign-ins on record')} · ${Number(u.active_sessions||0)} ${zynkoUiLang("sesiones activas","active sessions")}</em></div><div class="company-user-controls"><select class="company-user-role" ${Number(u.is_owner)===1?'disabled':''}><option value="owner" ${u.role_code==='owner'?'selected':''}>Owner</option><option value="admin" ${u.role_code==='admin'?'selected':''}>Admin</option><option value="supervisor" ${u.role_code==='supervisor'?'selected':''}>Supervisor</option><option value="agent" ${u.role_code==='agent'?'selected':''}>${zynkoUiLang('Agente','Agent')}</option></select><select class="company-user-status" ${Number(u.is_owner)===1?'disabled':''}><option value="active" ${u.status==='active'?'selected':''}>${zynkoUiLang('Activo','Active')}</option><option value="disabled" ${u.status==='disabled'?'selected':''}>${zynkoUiLang('Deshabilitado','Disabled')}</option></select></div><div class="company-user-actions company-user-action-wrap"><button type="button" class="soft company-user-action-toggle" aria-expanded="false"><i class="fa-solid fa-gear"></i><span>${zynkoUiLang('Acciones','Actions')}</span><i class="fa-solid fa-chevron-down action-chevron"></i></button><div class="company-user-action-menu"><button type="button" class="company-user-save" data-user="${Number(u.id)}" data-tenant="${Number(tid)}"><i class="fa-solid fa-floppy-disk"></i><span><b>${zynkoUiLang('Guardar cambios','Save changes')}</b><small>${zynkoUiLang('Rol y estado del usuario','User role and status')}</small></span></button><button type="button" class="company-user-password" data-user="${Number(u.id)}" data-tenant="${Number(tid)}"><i class="fa-solid fa-key"></i><span><b>${zynkoUiLang('Enviar enlace de acceso','Send sign-in link')}</b><small>${zynkoUiLang('Enviar un enlace de un solo uso al correo registrado','Send a one-time link to the registered email address')}</small></span></button><button type="button" class="company-user-assist" data-user="${Number(u.id)}" data-tenant="${Number(tid)}" ${u.status!=='active'?'disabled':''}><i class="fa-solid fa-right-to-bracket"></i><span><b>${zynkoUiLang('Entrar como usuario','Enter as user')}</b><small>${zynkoUiLang('Abrir ZYNKO en modo asistencia','Open ZYNKO in support mode')}</small></span></button></div></div></article>`).join('')};
 qa('.company-users-btn').forEach(b=>b.addEventListener('click',()=>{renderUsers(b.dataset.tenant,b.dataset.name||zynkoUiLang('Empresa','Company'));openModal('companyUsersModal')}));
 document.addEventListener('click',async e=>{const actionBtn=e.target.closest('.company-user-save,.company-user-password,.company-user-assist');if(!actionBtn)return;const tid=actionBtn.dataset.tenant||'',uid=actionBtn.dataset.user||'';const card=q(`.company-user-card[data-user="${CSS.escape(String(uid))}"][data-tenant="${CSS.escape(String(tid))}"]`);if(!card)return;
  if(actionBtn.classList.contains('company-user-save')){const fd=new FormData();fd.append('action','company_user_manage');fd.append('tenant_id',tid);fd.append('user_id',uid);fd.append('role',q('.company-user-role',card).value);fd.append('status',q('.company-user-status',card).value);try{const j=await post(fd);showNotify('success',zynkoUiLang('Usuario actualizado','User updated'),j.message);setTimeout(()=>location.reload(),400)}catch(err){showNotify('error',zynkoUiLang('No se pudo actualizar','Could not update the user'),err.message)}return}
  if(actionBtn.classList.contains('company-user-password')){
    const label=zynkoUiLang('Enviar enlace de restablecimiento','Send password reset link');
    const answer=await Swal.fire({title:label,text:zynkoUiLang('El enlace vence en 30 minutos y solo se puede usar una vez.','The link expires in 30 minutes and can be used once.'),icon:'question',
      showCancelButton:true,confirmButtonText:zynkoUiLang('Enviar enlace','Send link'),cancelButtonText:zynkoUiLang('Cancelar','Cancel')});
    if(!answer.isConfirmed)return;
    const fd=new FormData();
    for(const [name,value] of Object.entries({action:'company_user_temp_password',tenant_id:tid,user_id:uid}))fd.set(name,value);
    try{const result=await post(fd);showNotify(result.ok?'success':'error',label,result.message);}
    catch(error){showNotify('error',label,error.message);}
    return;
  }
  if(actionBtn.classList.contains('company-user-assist')){if(actionBtn.disabled)return;const ask=await Swal.fire({title:zynkoUiLang("Entrar en modo asistencia","Enter support mode"),html:zynkoUiLang('Verás ZYNKO exactamente dentro de esta empresa y usuario.<br><b>Podrás volver a tu administración desde la barra superior.</b>','You will see ZYNKO as this user within their company.<br><b>Use the top bar to return to your administration.</b>'),icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Entrar como usuario","Enter as user"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','company_impersonate');fd.append('tenant_id',tid);fd.append('user_id',uid);try{const j=await post(fd);location.href=j.data?.redirect||'?page=dashboard'}catch(err){showNotify('error',zynkoUiLang('No se pudo iniciar asistencia','Could not start support mode'),err.message)} }
 });
 const cards=qa('.company-card'),empty=q('#companyEmpty'),searchMain=q('#companySearch'),searchQuick=q('#companyQuickSearch'),clearMain=q('#companySearchClear'),clearQuick=q('#companyQuickSearchClear'),statusFilter=q('#companyStatusFilter'),planFilter=q('#companyPlanFilter'),perPageSelect=q('#companyPerPage'),summary=q('#companyDirectorySummary'),pageInfo=q('#companyPaginationInfo'),pagination=q('#companyPagination');
 const companyState={page:1,perPage:9};
 const syncSearchButtons=()=>{const val=(searchQuick?.value||searchMain?.value||'').trim();[clearMain,clearQuick].forEach(btn=>{if(btn)btn.hidden=!val})};
 const syncSearchInputs=(value,source)=>{[searchMain,searchQuick].forEach(inp=>{if(inp&&inp!==source)inp.value=value});syncSearchButtons()};
 const renderPagination=(totalPages,totalItems,startIndex,endIndex)=>{if(summary)summary.textContent=zynkoUiLang(totalItems===1?'1 empresa en directorio':`${totalItems} empresas en directorio`,totalItems===1?'1 company in the directory':`${totalItems} companies in the directory`);if(pageInfo)pageInfo.textContent=zynkoUiLang(totalItems?`Mostrando ${startIndex}-${endIndex} de ${totalItems} empresas`:'Mostrando 0 de 0 empresas',totalItems?`Showing ${startIndex}–${endIndex} of ${totalItems} companies`:'Showing 0 of 0 companies');if(!pagination)return;pagination.innerHTML='';const makeBtn=(label,page,disabled=false,active=false,icon='')=>{const b=document.createElement('button');b.type='button';b.className='company-page-btn'+(active?' active':'');b.disabled=disabled;b.innerHTML=icon?`<i class="fa-solid ${icon}"></i><span>${label}</span>`:`<span>${label}</span>`;if(!disabled)b.addEventListener('click',()=>{companyState.page=page;applyFilters()});pagination.appendChild(b)};makeBtn(zynkoUiLang('Anterior','Previous'),Math.max(1,companyState.page-1),companyState.page<=1,false,'fa-chevron-left');const span=2;let from=Math.max(1,companyState.page-span),to=Math.min(totalPages,companyState.page+span);if(from>1)makeBtn('1',1,false,companyState.page===1);if(from>2){const dots=document.createElement('span');dots.className='company-page-dots';dots.textContent='…';pagination.appendChild(dots)}for(let i=from;i<=to;i++)makeBtn(String(i),i,false,companyState.page===i);if(to<totalPages-1){const dots=document.createElement('span');dots.className='company-page-dots';dots.textContent='…';pagination.appendChild(dots)}if(to<totalPages)makeBtn(String(totalPages),totalPages,false,companyState.page===totalPages);makeBtn(zynkoUiLang('Siguiente','Next'),Math.min(totalPages,companyState.page+1),companyState.page>=totalPages,false,'fa-chevron-right')};
 const applyFilters=(resetPage=false)=>{if(resetPage)companyState.page=1;const perValue=perPageSelect?.value||'9';companyState.perPage=perValue==='all'?Infinity:(parseInt(perValue,10)||9);const term=(searchQuick?.value||searchMain?.value||'').trim().toLowerCase(),status=statusFilter?.value||'',plan=planFilter?.value||'';const matches=cards.filter(card=>(!term||(card.dataset.search||'').includes(term))&&(!status||card.dataset.status===status)&&(!plan||card.dataset.plan===plan));const total=matches.length,totalPages=companyState.perPage===Infinity?1:Math.max(1,Math.ceil(total/companyState.perPage));if(companyState.page>totalPages)companyState.page=totalPages;const sliceStart=companyState.perPage===Infinity?0:(companyState.page-1)*companyState.perPage,sliceEnd=companyState.perPage===Infinity?total:sliceStart+companyState.perPage;cards.forEach(card=>card.hidden=true);matches.slice(sliceStart,sliceEnd).forEach(card=>card.hidden=false);if(empty)empty.hidden=total!==0;renderPagination(totalPages,total,total?sliceStart+1:0,Math.min(sliceEnd,total));syncSearchButtons()};
 [searchMain,searchQuick].forEach(inp=>inp?.addEventListener('input',e=>{syncSearchInputs(e.currentTarget.value,e.currentTarget);applyFilters(true)}));
 [clearMain,clearQuick].forEach(btn=>btn?.addEventListener('click',()=>{syncSearchInputs('',null);applyFilters(true);(searchQuick||searchMain)?.focus()}));
 statusFilter?.addEventListener('change',()=>applyFilters(true));planFilter?.addEventListener('change',()=>applyFilters(true));perPageSelect?.addEventListener('change',()=>applyFilters(true));q('#companyFilterClear')?.addEventListener('click',()=>{syncSearchInputs('',null);if(statusFilter)statusFilter.value='';if(planFilter)planFilter.value='';if(window.jQuery){window.jQuery('#companyStatusFilter,#companyPlanFilter').trigger('change.select2')}applyFilters(true)});applyFilters(true);
 document.addEventListener('click',e=>{const toggle=e.target.closest('.company-mini-action-toggle');if(toggle){e.stopPropagation();const wrap=toggle.closest('.company-card-actions');const open=!wrap.classList.contains('open');document.querySelectorAll('.company-card-actions.open').forEach(x=>x.classList.remove('open'));wrap.classList.toggle('open',open);toggle.setAttribute('aria-expanded',open?'true':'false');return}if(!e.target.closest('.company-card-actions'))document.querySelectorAll('.company-card-actions.open').forEach(x=>x.classList.remove('open'));});
})();


/* ZYNKO V2.31.25 · Menús de acciones inteligentes portales (Usuarios + Empresas + Suscripciones) */
(()=>{
 const selector='.user-action-wrap,.company-action-wrap,.plan-action-wrap,.company-user-action-wrap,.api-key-action-wrap';
 const triggers='.user-action-toggle,.company-action-toggle,.plan-action-toggle,.company-user-action-toggle,.api-key-actions-toggle';
 const items=menu=>[...menu.querySelectorAll('button:not(:disabled),a[href]')].filter(item=>item.getClientRects().length);
 let active=null;
 const restore=(focus=false)=>{
   if(!active)return false;
   const {wrap,toggle,menu,next}=active;
   wrap.classList.remove('open');toggle.setAttribute('aria-expanded','false');
   menu.classList.remove('zynko-action-portal');menu.style.cssText='';menu.removeAttribute('data-placement');
   if(next&&next.parentNode===wrap)wrap.insertBefore(menu,next);else wrap.appendChild(menu);
   active=null;
   if(focus&&toggle.isConnected)toggle.focus({preventScroll:true});
   return true;
 };
 window.ZynkoActionMenu={
   triggerFor(item){return active?.menu.contains(item)?active.toggle:null},
   close(scope,focus=false){return active&&(!scope||scope.contains(active.toggle))?restore(focus):false}
 };
 const place=(toggle,menu)=>{
   const gap=10,pad=12,tr=toggle.getBoundingClientRect();
   const shell=toggle.closest('.modal-shell');
   const card=shell?.querySelector('.modal-card')?.getBoundingClientRect();
   const left=card?card.left+pad:pad,right=card?card.right-pad:innerWidth-pad;
   const top=card?card.top+pad:pad,bottom=card?card.bottom-pad:innerHeight-pad;
   menu.classList.add('zynko-action-portal');(shell||document.body).appendChild(menu);
   menu.style.display='grid';menu.style.visibility='hidden';menu.style.position='fixed';menu.style.zIndex='2147483000';
   const mw=Math.min(310,right-left);menu.style.width=mw+'px';
   const natural=Math.min(440,menu.scrollHeight||320);
   const below=bottom-tr.bottom,above=tr.top-top;
   const placement=below>=natural+gap||below>=above?'bottom':'top';
   const max=Math.max(0,Math.min(natural,(placement==='bottom'?below:above)-gap));
   const x=Math.min(Math.max(left,tr.right-mw),right-mw),y=placement==='bottom'?tr.bottom+gap:tr.top-max-gap;
   menu.style.left=x+'px';menu.style.top=y+'px';menu.style.maxHeight=max+'px';menu.style.overflow='auto';menu.dataset.placement=placement;menu.style.visibility='visible';
   if(shell)items(menu)[0]?.focus({preventScroll:true});
 };
 document.addEventListener('click',e=>{
   const toggle=e.target.closest(triggers);
   if(toggle){
     e.preventDefault();e.stopImmediatePropagation();
     const wrap=toggle.closest(selector);if(!wrap)return;
     if(active?.wrap===wrap){restore();return;}
     restore();
     const menu=wrap.querySelector('.user-action-menu,.company-action-menu,.plan-action-menu,.company-user-action-menu,.api-key-action-menu');if(!menu)return;
     const next=menu.nextSibling;active={wrap,toggle,menu,next};wrap.classList.add('open');toggle.setAttribute('aria-expanded','true');place(toggle,menu);return;
   }
   if(active && !e.target.closest('.user-action-menu,.company-action-menu,.plan-action-menu,.company-user-action-menu,.api-key-action-menu'))restore();
 },true);
 document.addEventListener('click',e=>{const menu=active?.menu;if(menu?.contains(e.target.closest('button,a[href]')))setTimeout(()=>{if(active?.menu===menu)restore();},0)},false);
 window.addEventListener('resize',()=>restore(),{passive:true});
 window.addEventListener('scroll',e=>{if(active&&!active.menu.contains(e.target))restore();},true);
 window.addEventListener('blur',()=>restore());
 document.addEventListener('keydown',e=>{
   if(e.key==='Escape'&&active){e.preventDefault();e.stopImmediatePropagation();restore(true);return;}
   const toggle=e.target.closest(triggers);
   if(toggle&&['ArrowDown','ArrowUp'].includes(e.key)){
     e.preventDefault();if(active?.toggle!==toggle)toggle.click();
     if(active?.toggle===toggle)items(active.menu).at(e.key==='ArrowUp'?-1:0)?.focus({preventScroll:true});
     return;
   }
   if(!active?.menu.contains(e.target))return;
   if(e.key==='Tab'){restore(true);return;}
   if(!['ArrowUp','ArrowDown','Home','End'].includes(e.key))return;
   const options=items(active.menu);if(!options.length)return;
   const index=options.indexOf(document.activeElement);
   const next=e.key==='Home'?0:e.key==='End'?options.length-1:(index+(e.key==='ArrowUp'?-1:1)+options.length)%options.length;
   e.preventDefault();options[next].focus();
 },true);
})();

/* ZYNKO V2.31.17 · Copiar global con confirmación visual */
(()=>{
 const fallbackCopy=text=>{const ta=document.createElement('textarea');ta.value=text;ta.setAttribute('readonly','');ta.style.position='fixed';ta.style.opacity='0';ta.style.pointerEvents='none';document.body.appendChild(ta);ta.select();ta.setSelectionRange(0,ta.value.length);let ok=false;try{ok=document.execCommand('copy')}catch(_){ok=false}ta.remove();return ok};
 const copyText=async text=>{if(!text)return false;try{if(navigator.clipboard?.writeText){await navigator.clipboard.writeText(text);return true}}catch(_){}return fallbackCopy(text)};
 window.ZynkoCopyText=copyText;
 window.ZynkoCopyNotify=async(text,message)=>{const ok=await copyText(text);showNotify(ok?'success':'error',ok?zynkoUiLang('Copiado','Copied'):zynkoUiLang('No se pudo copiar','Could not copy'),ok?(message||zynkoUiLang('El contenido fue copiado al portapapeles.','The content was copied to your clipboard.')):zynkoUiLang('Tu navegador bloqueó el acceso al portapapeles.','Your browser blocked clipboard access.'));return ok};
 document.addEventListener('click',async e=>{const btn=e.target.closest('[data-copy-target],[data-copy-text]');if(!btn)return;const targetId=btn.dataset.copyTarget||'',target=targetId?document.getElementById(targetId):null,text=(btn.dataset.copyText||target?.textContent||'').trim();if(!text)return;const ok=await window.ZynkoCopyNotify(text,btn.dataset.copyMessage);if(ok){btn.classList.add('copied');setTimeout(()=>btn.classList.remove('copied'),900)}});
})();;


/* ZYNKO V2.31.21 · Suscripciones con regla KPI → filtros → directorio */
(()=>{
 const list=document.getElementById('billingPlanDirectory');if(!list)return;
 const cards=[...list.querySelectorAll('.plan-card')],search=document.getElementById('billingSearch'),clear=document.getElementById('billingSearchClear'),status=document.getElementById('billingStatusFilter'),type=document.getElementById('billingTypeFilter'),per=document.getElementById('billingPerPage'),empty=document.getElementById('billingEmptyState'),summary=document.getElementById('billingDirectorySummary'),pager=document.getElementById('billingPagination');let page=1;
 const renderPager=(pages,total,start,end)=>{if(summary)summary.textContent=`${total} plan${total===1?'':'es'} en directorio`;if(!pager)return;pager.innerHTML='';const add=(label,p,disabled=false,active=false,icon='')=>{const b=document.createElement('button');b.type='button';b.className='company-page-btn'+(active?' active':'');b.disabled=disabled;b.innerHTML=(icon?`<i class="fa-solid ${icon}"></i>`:'')+`<span>${label}</span>`;if(!disabled)b.onclick=()=>{page=p;run()};pager.appendChild(b)};add('Anterior',Math.max(1,page-1),page<=1,false,'fa-chevron-left');for(let i=1;i<=pages;i++){if(pages<=7||i===1||i===pages||Math.abs(i-page)<=1)add(String(i),i,false,i===page);else if((i===2&&page>3)||(i===pages-1&&page<pages-2)){const s=document.createElement('span');s.className='company-page-dots';s.textContent='…';pager.appendChild(s)}}add('Siguiente',Math.min(pages,page+1),page>=pages,false,'fa-chevron-right')};
 const run=(reset=false)=>{if(reset)page=1;const q=(search?.value||'').trim().toLowerCase(),sv=status?.value||'',tv=type?.value||'',pv=per?.value||'6',limit=pv==='all'?Infinity:(parseInt(pv,10)||6);const match=cards.filter(c=>(!q||(c.dataset.search||c.textContent.toLowerCase()).includes(q))&&(!sv||c.dataset.status===sv)&&(!tv||c.dataset.type===tv));const pages=limit===Infinity?1:Math.max(1,Math.ceil(match.length/limit));if(page>pages)page=pages;const start=limit===Infinity?0:(page-1)*limit,end=limit===Infinity?match.length:start+limit;cards.forEach(c=>c.hidden=true);match.slice(start,end).forEach(c=>c.hidden=false);if(empty)empty.hidden=match.length!==0;if(clear)clear.hidden=!q;renderPager(pages,match.length,match.length?start+1:0,Math.min(end,match.length))};
 search?.addEventListener('input',()=>run(true));clear?.addEventListener('click',()=>{search.value='';run(true);search.focus()});status?.addEventListener('change',()=>run(true));type?.addEventListener('change',()=>run(true));per?.addEventListener('change',()=>run(true));document.getElementById('billingFilterClear')?.addEventListener('click',()=>{if(search)search.value='';if(status)status.value='';if(type)type.value='';if(window.jQuery)jQuery('#billingStatusFilter,#billingTypeFilter').trigger('change.select2');run(true)});run(true);
})();

/* ZYNKO V2.31.47 · Fuentes web configurables para NIVO */
(()=>{
 const q=(s,c=document)=>c.querySelector(s),qa=(s,c=document)=>[...c.querySelectorAll(s)];
 const send=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});let j={ok:false,message:'Respuesta inválida.'};try{j=await r.json()}catch{}return j};
 const form=q('#knowledgeSiteForm'),modal=q('#knowledgeSiteModal');
 if(form){
   const resetKnowledgeSiteForm=()=>{form.reset();q('[name="action"]',form).value='knowledge_site_add';q('[name="website_id"]',form).value='0';q('[name="max_pages"]',form).value='10';q('[name="refresh_hours"]',form).value='24';q('[name="active"]',form).checked=true;const auto=q('[name="auto_sync"]',form);if(auto)auto.checked=false;const sn=q('[name="sync_now"]',form);if(sn)sn.checked=true;const syncField=q('#knowledgeSiteSyncNowField');if(syncField)syncField.hidden=false;const title=q('#knowledgeSiteModalTitle');if(title)title.textContent='Agregar fuente web';if(window.jQuery)jQuery(form).find('.select2').trigger('change')};
   form.addEventListener('submit',async e=>{e.preventDefault();const btn=form.querySelector('button[type="submit"]')||form.querySelector('.primary');if(btn){btn.disabled=true;btn.dataset.old=btn.innerHTML;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…'}showNotify('info','Fuente web','Validando y guardando la fuente autorizada…');const j=await send(new FormData(form));if(btn){btn.disabled=false;btn.innerHTML=btn.dataset.old||'<i class="fa-solid fa-globe"></i> Guardar fuente'}showNotify(j.ok?'success':'error',j.ok?'Fuente web lista':'No se pudo guardar',j.message);if(j.ok){window.ZynkoModal?.close(modal);resetKnowledgeSiteForm();setTimeout(()=>location.reload(),650)}});
   qa('.knowledge-site-edit').forEach(b=>b.addEventListener('click',()=>{let s={};try{s=JSON.parse(b.dataset.site||'{}')}catch{};form.reset();q('[name="action"]',form).value='knowledge_site_update';q('[name="website_id"]',form).value=s.id||0;q('[name="name"]',form).value=s.name||'';q('[name="base_url"]',form).value=s.base_url||'';q('[name="crawl_scope"]',form).value=s.crawl_scope||'domain';q('[name="max_pages"]',form).value=s.max_pages||10;q('[name="refresh_hours"]',form).value=s.refresh_hours||24;q('[name="exclude_paths"]',form).value=s.exclude_paths||'';q('[name="auto_sync"]',form).checked=String(s.auto_sync)==='1';q('[name="active"]',form).checked=String(s.active)!=='0';const syncField=q('#knowledgeSiteSyncNowField');if(syncField)syncField.hidden=true;const title=q('#knowledgeSiteModalTitle');if(title)title.textContent='Editar fuente web';if(window.jQuery)jQuery(form).find('.select2').trigger('change');window.ZynkoModal?.open('#knowledgeSiteModal')}));
   document.querySelector('[data-open="knowledgeSiteModal"]')?.addEventListener('click',resetKnowledgeSiteForm);
 }
 qa('.knowledge-site-sync').forEach(b=>b.addEventListener('click',async()=>{const fd=new FormData();fd.append('action','knowledge_site_sync');fd.append('website_id',b.dataset.id);b.disabled=true;const old=b.innerHTML;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i>';showNotify('info','Sincronizando','NIVO está leyendo el contenido público autorizado.');const j=await send(fd);b.disabled=false;b.innerHTML=old;showNotify(j.ok?'success':'error',j.ok?'Sincronización completada':'No se pudo sincronizar',j.message);if(j.ok)setTimeout(()=>location.reload(),600)}));
 qa('.knowledge-site-delete').forEach(b=>b.addEventListener('click',async()=>{const r=await Swal.fire({title:zynkoUiLang("Eliminar fuente web","Delete web source"),text:zynkoUiLang("NIVO dejará de utilizar todas las páginas aprendidas desde este sitio.","NIVO will stop using all pages learned from this website."),icon:'warning',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, eliminar","Yes, delete"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!r.isConfirmed)return;const fd=new FormData();fd.append('action','knowledge_site_delete');fd.append('website_id',b.dataset.id);const j=await send(fd);showNotify(j.ok?'success':'error',j.ok?'Fuente eliminada':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),450)}));
})();


/* ZYNKO V2.31.58 · Navegación AJAX premium de la Bandeja: cambia de conversación sin recargar la página. */
(()=>{
 const isInbox=()=>!!document.getElementById('inboxFilters');
 if(!isInbox())return;
 const q=(s,c=document)=>c.querySelector(s),qa=(s,c=document)=>[...c.querySelectorAll(s)];
 let navigating=false,navController=null,navSeq=0;
 const drafts=new Map();
 const rememberChat=()=>{
   const cid=q('.chat')?.dataset.currentConversation;
   const input=q('#messageInput'),box=q('#messages');
   if(!cid||!input||!box)return;
   const scrollTop=box.scrollHeight-box.clientHeight-box.scrollTop>64?box.scrollTop:null;
   const entry={text:input.value,quick:q('#quickReplyId')?.value||'',quote:q('#messageForm [name=quote_message_id]')?.value||'',quoteLabel:q('.inbox-compose-quote small')?.textContent||'',files:[...(q('#chatFile')?.files||[])],recordedFiles:q('#messageForm')?.dataset.recordedFiles||'',scrollTop};
   const editor=q('#messageForm .zynko-rte-editor');
   const caret=editor&&zynkoInboxRanges.get(editor);
   if(caret&&editor.contains(caret.commonAncestorContainer)){
     const preceding=document.createRange();
     preceding.selectNodeContents(editor);
     preceding.setEnd(caret.startContainer,caret.startOffset);
     const start=preceding.toString().length;
     entry.bookmark=[start,start+caret.toString().length];
   }
   drafts.delete(cid);
   if(entry.text||entry.quick||entry.quote||entry.files.length||scrollTop!==null)drafts.set(cid,entry);
 };
 const restoreChat=cid=>{
   const draft=drafts.get(String(cid));
   const input=q('#messageInput'),files=q('#chatFile'),quick=q('#quickReplyId');
   if(!draft||!input)return null;
   input.value=draft.text;input.zynkoRender?.();
   if(quick)quick.value=draft.quick;
   window.ZynkoInboxQuote?.(draft.quote,draft.quoteLabel);
   if(files&&draft.files.length){
     const transfer=new DataTransfer();
     draft.files.forEach(file=>transfer.items.add(file));
     files.files=transfer.files;
     if(draft.recordedFiles)files.form.dataset.recordedFiles=draft.recordedFiles;
   }
   input.dispatchEvent(new Event('input',{bubbles:true}));
   return draft.scrollTop;
 };
 const post=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});let j={};try{j=await r.json()}catch(_){j={ok:false,message:'El servidor devolvió una respuesta no válida.'}}return j};
 const setLoading=on=>{const layout=q('.inbox-layout');if(!layout)return;layout.classList.toggle('inbox-ajax-loading',on);layout.setAttribute('aria-busy',on?'true':'false')};
 const syncActive=id=>qa('.conversation').forEach(a=>{const active=String(a.dataset.conversationId||'')===String(id||'');a.classList.toggle('active',active);if(active){a.querySelector('.unread-badge')?.remove();a.setAttribute('aria-current','true')}else a.removeAttribute('aria-current')});
 const replaceNode=(selector,doc)=>{const old=q(selector),fresh=doc.querySelector(selector);if(old&&fresh)old.replaceWith(fresh)};
 const removeNode=selector=>{const node=q(selector);if(node?.matches('.modal-shell.open'))ZynkoModal.close(node);node?.remove()};
 const hydrateSelect2=()=>window.ZynkoSearchSelects?.(document.querySelector('.inbox-layout')||document);
 const scrollMessages=(savedTop=null)=>{const box=q('#messages');if(!box)return;let cancelled=false;const stop=()=>{cancelled=true};box.addEventListener('wheel',stop,{once:true,passive:true});box.addEventListener('touchstart',stop,{once:true,passive:true});box.addEventListener('pointerdown',stop,{once:true,passive:true});const bottom=()=>{if(cancelled||!box.isConnected)return;box.scrollTop=savedTop??box.scrollHeight;box.dataset.historyReady='1'};bottom();requestAnimationFrame(()=>{bottom();requestAnimationFrame(bottom)});document.fonts?.ready.then(bottom);if(document.readyState!=='complete')window.addEventListener('load',bottom,{once:true});box.querySelectorAll('img').forEach(img=>{if(!img.complete){img.addEventListener('load',bottom,{once:true});img.addEventListener('error',bottom,{once:true})}});setTimeout(()=>{bottom();box.removeEventListener('wheel',stop);box.removeEventListener('touchstart',stop);box.removeEventListener('pointerdown',stop);},250);};
 // La Bandeja abre por defecto en el mensaje más reciente; luego respeta la posición manual del agente.
 scrollMessages();
 const navigate=async(url,push=true)=>{
   if(navigating&&!push)return;
   navController?.abort();const controller=new AbortController(),seq=++navSeq;navController=controller;
   let focusRequested=push;
   const cancelFocus=()=>{focusRequested=false;};
   for(const type of ['pointerdown','keydown'])document.addEventListener(type,cancelFocus,{capture:true,signal:controller.signal});
   navigating=true;setLoading(true);
   try{
     const r=await fetch(url,{headers:{'X-ZYNKO-AJAX':'1','X-ZYNKO-INBOX-NAV':'1'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
     if(window.ZynkoSession?.ended)return;
     if(!r.ok){
       const detail={403:zynkoUiLang('No tiene permiso para abrir la conversación.','You do not have permission to open this conversation.'),
         404:zynkoUiLang('Esta conversación ya no está disponible.','This conversation is no longer available.'),
         503:zynkoUiLang('El servicio no está disponible temporalmente.','The service is temporarily unavailable.')};
       const code=r.headers.get('X-ZYNKO-Error');
       if(code==='MAINTENANCE')throw new Error(zynkoUiLang('ZYNKO está en mantenimiento.','ZYNKO is undergoing maintenance.'));
       throw new Error(detail[r.status]||zynkoUiLang('La Bandeja devolvió un error.','Inbox returned an error.'));
     }
     const html=await r.text();if(seq!==navSeq)return;const doc=new DOMParser().parseFromString(html,'text/html');
     if(!doc.querySelector('.inbox-layout'))throw new Error(zynkoUiLang('La respuesta de la bandeja no es válida.','The inbox returned an invalid response.'));
     rememberChat();replaceNode('.chat',doc);replaceNode('.info',doc);
     ['#assignModal','#conversationActionsModal','#client360DetailsModal'].forEach(sel=>{removeNode(sel);const fresh=doc.querySelector(sel);if(fresh)document.body.insertAdjacentHTML('beforeend',fresh.outerHTML)});
     const cid=q('.chat')?.dataset.currentConversation||new URL(url,location.href).searchParams.get('conversation')||'';
     syncActive(cid);document.body.dataset.inboxAjaxReady='1';
     const savedTop=restoreChat(cid);
     hydrateSelect2();scrollMessages(savedTop);
     if(push){
       history.pushState({zynkoInbox:true,url},'',url);
       if(focusRequested){
         const settleFocus=(attempt=0)=>{
           if(seq!==navSeq||!focusRequested)return;
           const field=document.activeElement;
           if(field!==document.body&&!field.closest('.conversation[href]'))return;
           window.ZynkoFocusInboxEditor({automatic:true,bookmark:drafts.get(String(cid))?.bookmark});
           if(!document.activeElement.matches('#messageForm .zynko-rte-editor')&&attempt<4)
             setTimeout(()=>settleFocus(attempt+1),50);
         };
         setTimeout(settleFocus,0);
       }
     }
     document.dispatchEvent(new CustomEvent('zynko:inbox-conversation-changed',{detail:{conversation_id:cid,url}}));
   }catch(err){if(err.name!=='AbortError'&&!window.ZynkoSession?.ended){
       const offline=err instanceof TypeError;
       showNotify(offline?'offline':'error',offline?zynkoUiLang('Conexión interrumpida','Connection interrupted'):zynkoUiLang('No se pudo abrir el chat','Could not open the chat'),offline?'':err.message);
     }}
   finally{
     for(const type of ['pointerdown','keydown'])document.removeEventListener(type,cancelFocus,true);
     if(seq===navSeq){setLoading(false);navigating=false;navController=null;}
   }
 };
 window.ZynkoInboxNavigate=navigate;

 document.addEventListener('click',e=>{
   const jump=e.target.closest('[data-chat-scroll]');
   if(jump&&isInbox()){
     const box=q('#messages');
     if(box){
       const top=jump.dataset.chatScroll==='start'?0:box.scrollHeight;
       box.scrollTo({top,behavior:'smooth'});
       box.dataset.historyReady='1';
     }
     return;
   }
   const link=e.target.closest('.conversation[href],[data-compose-conversation][href]');
   if(link&&isInbox()&&!e.ctrlKey&&!e.metaKey&&!e.shiftKey&&!e.altKey&&e.button===0&&!e.target.closest('.bulk-check')){
     e.preventDefault();navigate(link.href,true);return;
   }
   if(document.body.dataset.inboxAjaxReady!=='1')return;

   const openBtn=e.target.closest('[data-open]');
   if(openBtn?.dataset.open){
     e.preventDefault();const m=q('#'+openBtn.dataset.open);if(m){m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open')}return;
   }
   const close=e.target.closest('.modal-shell .modal-close');
   if(close){const m=close.closest('.modal-shell');m?.classList.remove('open');m?.setAttribute('aria-hidden','true');if(!q('.modal-shell.open'))document.body.classList.remove('modal-open');return;}

   const summary=e.target.closest('#nivoSummaryBtn');if(summary){const box=q('#nivoSummary'),msgs=qa('#messages .message-wrap').slice(-6).map(x=>x.innerText.trim()).filter(Boolean);if(box){box.hidden=false;box.innerHTML=msgs.length?`<i class="fa-solid fa-wand-magic-sparkles"></i><div><b>Resumen rápido para transferencia</b><p>${window.ZynkoInboxMedia.escape(msgs.map(x=>x.replace(/\s+/g,' ')).join(' · ').slice(0,700))}</p><small>Resumen local de los últimos mensajes; no inventa información fuera de la conversación.</small></div><button type="button" class="nivo-summary-close" aria-label="Cerrar resumen" title="Cerrar"><i class="fa-solid fa-xmark"></i></button>`:'<div>No hay mensajes para resumir.</div><button type="button" class="nivo-summary-close" aria-label="Cerrar resumen" title="Cerrar"><i class="fa-solid fa-xmark"></i></button>'}return;}
   if(e.target.closest('.nivo-summary-close')){const box=q('#nivoSummary');if(box){box.hidden=true;box.innerHTML=''}return;}
   const auto=e.target.closest('#autoAssignBtn');if(auto){(async()=>{const fd=new FormData();fd.append('action','conversation_auto_assign');fd.append('conversation_id',auto.dataset.conversation);const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Transferencia':'Error',j.message);if(j.ok)navigate(location.href,false)})();return;}
   const state=e.target.closest('.conversation-state-action');if(state){(async()=>{const action=state.dataset.action,cid=state.dataset.conversation,labels={unread:['Marcar como no leída','La conversación volverá a destacarse en la bandeja.'],resolve:['Finalizar chat','La atención se cerrará, el historial se conservará y Web Chat podrá solicitar una calificación.'],reopen:['Reabrir conversación','La conversación volverá a la vista activa.'],archive:['Archivar conversación','Se ocultará de la vista activa y podrás restaurarla desde Archivadas.'],restore:['Restaurar conversación','Volverá a estar disponible en la bandeja.']},meta=labels[action]||['Actualizar conversación','¿Deseas continuar?'];const ask=await Swal.fire({title:meta[0],text:meta[1],icon:'question',showCancelButton:true,confirmButtonText:zynkoUiLang("Sí, continuar","Yes, continue"),cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false});if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','conversation_mark_state');fd.append('conversation_id',cid);fd.append('conversation_action',action);const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Conversación actualizada':'Error',j.message);if(j.ok)navigate('?page=inbox',true)})();return;}
   const del=e.target.closest('.conversation-delete-action');if(del){(async()=>{const ask=await askDeleteAuthorization();if(!ask.isConfirmed)return;const fd=new FormData();fd.append('action','conversation_secure_delete');fd.append('conversation_id',del.dataset.conversation);fd.append('password',ask.value);const j=await post(fd);showNotify(j.ok?'success':'error',j.ok?'Conversación eliminada':'No se pudo eliminar',j.message);if(j.ok)navigate('?page=inbox',true)})();return;}
   const nivo=e.target.closest('#nivoAssist');if(nivo){(async()=>{if(nivo.dataset.nivoEnabled!=='1'){showNotify('warning','NIVO IA está inactivo','Actívalo en NIVO · IA y guarda la configuración antes de pedir sugerencias.');return}const input=q('#messageInput');if(!input)return;const last=qa('#messages .message-text.them').pop()?.textContent?.trim()||input.value.trim();if(!last){showNotify('warning','NIVO necesita contexto','Selecciona una conversación con un mensaje del cliente.');return}const oldHtml=nivo.innerHTML;nivo.disabled=true;nivo.classList.add('is-thinking');nivo.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Pensando…';try{const fd=new FormData();fd.append('action','nivo_suggest');fd.append('query',last);const j=await post(fd);if(j.ok){input.value=j.data?.suggestion||'';input.zynkoRender?.();showNotify('info','Sugerencia de NIVO',(j.data?.source?'Fuente: '+j.data.source+'. ':'')+'Confianza: '+(j.data?.confidence||'n/a')+'. Revisa antes de enviar.');if(document.activeElement===document.body||document.activeElement.closest('#messageForm'))window.ZynkoFocusInboxEditor({end:true})}else showNotify('error','NIVO',j.message)}finally{nivo.disabled=false;nivo.classList.remove('is-thinking');nivo.innerHTML=oldHtml}})();return;}
 });



 const attempts=new Map();
 const requestId=()=>{
   const bytes=crypto.getRandomValues(new Uint8Array(16));
   bytes[6]=(bytes[6]&15)|64;bytes[8]=(bytes[8]&63)|128;
   const hex=Array.from(bytes,byte=>byte.toString(16).padStart(2,'0')).join('');
   return [hex.slice(0,8),hex.slice(8,12),hex.slice(12,16),hex.slice(16,20),hex.slice(20)].join('-');
 };
 window.ZynkoSendInboxContent=(form,content)=>sendComposer(form,content);
 const sendComposer=async (form,content=null)=>{
   if(form.dataset.sending==='1'||(form.hasAttribute('data-threads-public')&&form.querySelector('.composer-send-btn')?.disabled))return;
   if(!content&&form.dataset.recoveringAttachments){
     showNotify('info',zynkoUiLang('Recuperando borrador','Recovering draft'),
       zynkoUiLang('Espera a que aparezcan los archivos preparados.','Wait for the prepared files to appear.'));
     return;
   }
   if(content)content.rejected=false;
   const input=q('#messageInput',form),body=(content?content.comment:input.value).trim(),file=q('#chatFile',form),quick=q('#quickReplyId',form);
   const cid=form.elements.conversation_id.value;
   if(content)content.quote??=content.structured?'':form.elements.quote_message_id?.value||'';
   const attachments=content?.files??[...(file?.files||[])],quote=content?.quote??form.elements.quote_message_id?.value??'';
   if(!body&&!attachments.length&&!quick?.value&&!content?.structured){
     showNotify('warning',zynkoUiLang('Mensaje vacío','Empty message'),zynkoUiLang('Escribe un mensaje o adjunta un archivo antes de enviar.','Write a message or attach a file before sending.'));
     return;
   }
   const fingerprint=()=>JSON.stringify([input.value.trim(),quick?.value,form.elements.quote_message_id?.value,[...(file?.files||[])].map(f=>[f.name,f.type,f.size,f.lastModified])]);
   const signature=fingerprint();
   let attempt=content||attempts.get(cid);
   if(content)content.id??=requestId();
   else if(attempt?.signature!==signature){attempt={signature,id:requestId()};attempts.set(cid,attempt);}
   const button=form.querySelector('.composer-send-btn');
   form.dataset.sending='1';
   if(button)button.disabled=true;
   try{
     const fd=new FormData(form);
     if(form.hasAttribute('data-threads-public')){
       const t=zynkoUiLang;
       const answer=await Swal.fire({title:t('Enviar respuesta pública','Send public reply'),
         text:t('Esta respuesta será visible en Threads.','This reply will be visible on Threads.'),icon:'warning',
         showCancelButton:true,allowOutsideClick:false,confirmButtonText:t('Publicar respuesta','Publish reply'),
         cancelButtonText:t('Cancelar','Cancel')});
       if(!answer.isConfirmed||!form.isConnected)return;
       fd.set('threads_public_confirm','1');
     }
     fd.set('body',body);fd.set('send_request',attempt.id);
     let draftRevision='';
     if(!content&&(attachments.length||window.ZynkoComposeFiles?.hasDraft(form))&&form.hasAttribute('data-private-drafts')){
       try{draftRevision=await window.ZynkoComposeFiles.saveDraft(form);}
       catch(error){
         showNotify('warning',zynkoUiLang('Borrador sin guardar','Draft not saved'),error.message);
         return;
       }
       if(draftRevision)fd.set('draft_revision',draftRevision);
     }
     if(content){
       fd.delete('quick_reply_id');
       fd.set('quote_message_id',quote);
       if(content.action==='record')fd.set('recorded_audio','1');
       if(content.structured){
         fd.delete('quote_message_id');
         fd.set('structured_json',JSON.stringify(content.structured));
         fd.set('structured_csrf',form.querySelector('.structuredMessageBtn').dataset.csrf);
       }
     }
     for(const [index,attachment] of (draftRevision?[]:attachments).entries()){
       fd.append('attachments[]',attachment);
       if(!content&&window.ZynkoComposeFiles?.recorded(form,attachment))fd.append('recorded_indexes[]',String(index));
     }
     const transport=content?.transport||(!content&&attachments.length&&!draftRevision?window.ZynkoComposeFiles?.uploadTransport(form):undefined);
     const response=await zynkoAuthenticatedFetch('?page=inbox',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd},transport);
     const result=await response.json();
     const message=result.data?.message;
     if(!result.ok||['failed','uncertain','partial'].includes(message?.status)){
       showNotify('error',message?zynkoUiLang('Mensaje registrado','Message recorded'):zynkoUiLang('No se pudo enviar','Could not send'),
         result.message||zynkoUiLang('Consulta el estado de entrega en la conversación.','Check the delivery status in the conversation.'));
     }
     if(!message){
       if(content)content.rejected=!result.ok&&response.status<500
         &&!String(result.message||'').includes('envío anterior sigue en curso');
       return;
     }
     if(!result.data?.already_registered&&!['failed','uncertain','partial'].includes(message.status))
       window.ZynkoInboxNotices?.sent(message.id);
     if(attempts.get(cid)===attempt)attempts.delete(cid);
     if(draftRevision)window.ZynkoComposeFiles?.clearDraft(form);
     const draft=drafts.get(cid);
     if(!form.isConnected&&draft?.text.trim()===body&&draft.quick===(quick?.value||'')&&draft.quote===quote&&
         draft.files.length===attachments.length&&draft.files.every((entry,index)=>entry===attachments[index]))drafts.delete(cid);
     if(!content&&fingerprint()===signature){
       const active=document.activeElement;
       zynkoClearSentMessage(input,body);
       if(result.ok&&!['failed','uncertain','partial'].includes(message.status)&&
          (active===document.body||active===button||active.matches('.zynko-rte-editor')&&form.contains(active)))
         window.ZynkoFocusInboxEditor({form,end:true});
       if(quick)quick.value='';
       if(file)file.value='';
       delete form.dataset.recordedFiles;
       q('#attachmentPreview',form)?.replaceChildren();
       if(form.elements.quote_message_id)form.elements.quote_message_id.value='';
       const citation=q('.inbox-compose-quote',form);if(citation)citation.hidden=true;
     }
     document.dispatchEvent(new CustomEvent('zynko:inbox-message-sent',{detail:{conversation_id:message.conversation_id}}));
     document.dispatchEvent(new CustomEvent('zynko:realtime',{detail:{event:'message.created',data:{conversation_id:message.conversation_id,message}}}));
     return message;
   }catch(_){
     showNotify('warning',zynkoUiLang('Estado del envío por confirmar','Send status needs confirmation'),
       zynkoUiLang('Puedes volver a enviar el mismo borrador. Si ya quedó registrado, ZYNKO recuperará su estado.','You can resend the same draft. If it was already recorded, ZYNKO will recover its status.'));
   }finally{
     delete form.dataset.sending;
     if(button)button.disabled=false;
     window.ZynkoInboxMedia?.fileState();
   }
 };
 document.addEventListener('submit',e=>{
   const form=e.target;
   if(form.id==='messageForm'){e.preventDefault();sendComposer(form);return;}
   if(document.body.dataset.inboxAjaxReady!=='1'||!['assignForm','contactProfileForm','followupForm','noteForm'].includes(form.id))return;
   e.preventDefault();
   (async()=>{
     const j=await post(new FormData(form));showNotify(j.ok?'success':'error',j.ok?'Listo':'Error',j.message);if(!j.ok)return;
     if(form.id==='assignForm')ZynkoModal.close('#assignModal');
     await navigate(location.href,false);
   })();
 });
 window.addEventListener('popstate',e=>{if(isInbox())navigate(location.href,false)});
})();


// ZYNKO V2.31.62 · Normalización global de modales: header/footer fijos y body con scroll.
(()=>{
  const normalizeHeading=(card)=>{
    const head=card.querySelector(':scope > .modal-head');
    if(!head)return;
    const box=head.querySelector(':scope > div:first-child');
    if(!box)return;
    box.classList.add('modal-title-with-icon');
    let icon=box.querySelector(':scope > .modal-title-icon');
    if(!icon){
      icon=document.createElement('span');
      icon.className='modal-title-icon';
      icon.innerHTML='<i class="fa-solid fa-layer-group"></i>';
      box.prepend(icon);
    }
    let copy=box.querySelector(':scope > .modal-title-copy');
    if(!copy){
      copy=document.createElement('span');
      copy.className='modal-title-copy';
      [...box.childNodes].filter(node=>node!==icon).forEach(node=>copy.appendChild(node));
      box.appendChild(copy);
    }
  };

  const normalizeCard=(card)=>{
    if(!card||card.dataset.zynkoModalNormalized==='1')return;
    normalizeHeading(card);
    // Planes y legales ya tienen una estructura especializada con header/body/footer fijos.
    if(card.closest('#planModal')||card.classList.contains('legal-modal-card')||card.classList.contains('legal-admin-modal-card')){
      card.dataset.zynkoModalNormalized='1';
      return;
    }
    card.classList.add('zynko-modal-fixed');

    // Modales compuestos (ej. Usuarios) ya traen un body común y footer independiente.
    if(card.querySelector(':scope > .modal-composite-body, :scope > .zynko-modal-scroll-body')){
      card.dataset.zynkoModalNormalized='1';
      return;
    }

    const directForms=[...card.children].filter(el=>el.tagName==='FORM');
    if(directForms.length===1){
      const form=directForms[0];
      const actions=[...form.children].find(el=>el.classList?.contains('modal-actions'));
      if(actions){
        form.classList.add('zynko-modal-form');
        if(form.querySelector(':scope > .zynko-modal-scroll-body')){
          card.dataset.zynkoModalNormalized='1';
          return;
        }
        const body=document.createElement('div');
        body.className='zynko-modal-scroll-body';
        [...form.children].filter(el=>el!==actions).forEach(el=>body.appendChild(el));
        form.insertBefore(body,actions);
        card.dataset.zynkoModalNormalized='1';
        return;
      }
    }

    const directActions=[...card.children].find(el=>el.classList?.contains('modal-actions'));
    if(directActions){
      const head=card.querySelector(':scope > .modal-head');
      const body=document.createElement('div');
      body.className='zynko-modal-scroll-body';
      [...card.children].filter(el=>el!==head&&el!==directActions).forEach(el=>body.appendChild(el));
      card.insertBefore(body,directActions);
    }
    card.dataset.zynkoModalNormalized='1';
  };

  const normalizeAll=(scope=document)=>scope.querySelectorAll?.('.modal-shell .modal-card').forEach(normalizeCard);
  const run=()=>normalizeAll(document);
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',run,{once:true});else run();

  // La Bandeja reemplaza algunos modales por AJAX; normalizarlos también al insertarse.
  const observer=new MutationObserver(records=>{
    for(const record of records){
      for(const node of record.addedNodes){
        if(!(node instanceof Element))continue;
        if(node.matches?.('.modal-card'))normalizeCard(node);
        normalizeAll(node);
      }
    }
  });
  observer.observe(document.documentElement,{childList:true,subtree:true});
})();

// ZYNKO V2.31.77 · Cliente 360° usa modal dedicado; no expande la columna lateral.

// ZYNKO V2.31.72 · Respuestas rápidas premium en Bandeja.
(()=>{
  const q=(s,c=document)=>c.querySelector(s), qa=(s,c=document)=>[...c.querySelectorAll(s)];
  const shell=()=>q('#quickReplyModal');
  const open=()=>{const m=shell();if(!m)return;showLibrary();ZynkoModal.open(m,q('#quickReplyBtn'));q('#quickReplySearch')?.focus();};
  const close=()=>{const m=shell();if(m?.classList.contains('open'))ZynkoModal.close(m);};
  const showLibrary=()=>{const m=shell();if(!m)return;q('.quick-reply-preview',m).hidden=true;q('.quick-reply-pagination',m).hidden=false;renderLibrary();q('.quick-reply-library',m)?.removeAttribute('hidden');const editor=q('.quick-reply-editor',m);if(editor){editor.hidden=true;editor.reset();const id=editor.querySelector('[name=quick_reply_id]');if(id)id.value='0';const media=q('#quickReplyMedia',m),preview=q('#quickReplyUploadPreview',m);if(media)media.value='';if(preview){preview.hidden=true;preview.innerHTML='';}};const n=q('#quickReplyNew',m),b=q('#quickReplyBack',m),save=q('#quickReplySave',m);if(n)n.hidden=false;if(b)b.hidden=true;if(save)save.hidden=true;};
  const showEditor=()=>{const m=shell();if(!m)return;q('.quick-reply-preview',m).hidden=true;q('.quick-reply-pagination',m).hidden=true;const library=q('.quick-reply-library',m),editor=q('.quick-reply-editor',m);if(library)library.hidden=true;if(editor){editor.hidden=false;editor.querySelector('[name=title]')?.focus();}const n=q('#quickReplyNew',m),b=q('#quickReplyBack',m),save=q('#quickReplySave',m);if(n)n.hidden=true;if(b)b.hidden=false;if(save)save.hidden=false;};
  const post=async fd=>{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});return r.json();};
  const notify=(type,title,msg)=>window.showNotify?.(type,title,msg);
  const wrapSelection=(textarea,before,after=before)=>{
    if(!textarea)return;
    if(textarea.zynkoRender){
      const ed=textarea.closest('.zynko-rte-shell').querySelector('.zynko-rte-editor');
      ed.focus();
      if(before==='```')document.execCommand('insertText',false,before+getSelection().toString()+after);
      else document.execCommand({'*':'bold','_':'italic','~':'strikeThrough'}[before]);
      return;
    }
    const a=textarea.selectionStart??0,b=textarea.selectionEnd??a,sel=textarea.value.slice(a,b);textarea.setRangeText(before+sel+after,a,b,'select');textarea.selectionStart=a+before.length;textarea.selectionEnd=a+before.length+sel.length;textarea.focus();
  };
  const normalize=text=>text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase();
  const asReply=item=>({shortcut:item.dataset.shortcut,title:item.querySelector('b').textContent,
    body:item.dataset.quickReplyBody,item});
  const fits=(reply,query)=>normalize([reply.shortcut,reply.title,reply.body].join(' ')).includes(normalize(query));
  const matches=(item,query)=>fits(asReply(item),query);
  const items=()=>qa('#quickReplyList .quick-reply-item');
  let page=0,previewItem=null;
  function renderLibrary(){
    const search=q('#quickReplySearch');
    if(!search)return;
    const all=items(),rows=all.filter(item=>matches(item,search.value.trim().replace(/^\//,'')));
    page=Math.max(0,Math.min(page,Math.ceil(rows.length/5)-1));
    all.forEach(item=>item.closest('.inbox-reply-row').hidden=!rows.slice(page*5,page*5+5).includes(item));
    q('#quickReplyCount').textContent=rows.length?(page*5+1)+'–'+Math.min(page*5+5,rows.length)+' / '+rows.length:'0';
    q('#quickReplyNoMatches').hidden=rows.length>0||all.length===0;
    q('[data-reply-page="-1"]').disabled=page===0;
    q('[data-reply-page="1"]').disabled=(page+1)*5>=rows.length;
  }
  function insertReply(item,input=q('#messageInput'),range){
    if(!input?.zynkoInsertReply)return;
    close();
    input.zynkoInsertReply(item.dataset.quickReplyBody||'',range);
    if(input.id!=='messageInput')return;
    q('#quickReplyId').value=item.dataset.quickReplyId||'';
    let media=[];
    try{media=JSON.parse(item.dataset.quickReplyMedia||'[]')}catch(_){}
    window.ZynkoInboxMedia?.quickFiles(media);
  }
  const slash=document.createElement('div');
  slash.className='composer-popover quick-reply-suggestions';
  slash.hidden=true;
  slash.setAttribute('aria-label',zynkoUiLang('Sugerencias de respuestas rápidas','Quick reply suggestions'));
  document.body.append(slash);
  let context=null,selectionIndex=0;
  const closeSlash=()=>{context=null;slash.hidden=true;};
  const chooseSlash=reply=>{
    if(!context)return;
    const {input,range}=context;
    closeSlash();
    if(reply.item)insertReply(reply.item,input,range);
    else input.zynkoInsertReply?.(reply.body,range);
  };
  document.addEventListener('input',e=>{
    if(e.target.id==='quickReplySearch'){page=0;renderLibrary();return;}
    const editor=e.target.closest?.('#messageForm .zynko-rte-editor,.inbox-notice-compose .zynko-rte-editor');
    if(!editor||e.isComposing){closeSlash();return;}
    const selection=getSelection(),node=selection.anchorNode;
    if(!selection.isCollapsed||node?.nodeType!==3||!editor.contains(node)||node.parentElement.closest('a,pre,code')){closeSlash();return;}
    const before=node.data.slice(0,selection.anchorOffset);
    const command=before.match(/(?:^|\s)\/([\p{L}\p{N}_-]*)$/u);
    if(!command||/^[\p{L}\p{N}/]/u.test(node.data.slice(selection.anchorOffset))){closeSlash();return;}
    if(command.index===0&&!/^\s/u.test(command[0])){
      const prefix=document.createRange();
      prefix.selectNodeContents(node.parentElement.closest('div,p,li')||editor);
      prefix.setEnd(node,0);
      if(/\S$/u.test(prefix.toString())){closeSlash();return;}
    }
    const range=document.createRange();
    range.setStart(node,selection.anchorOffset-command[1].length-1);
    range.setEnd(node,selection.anchorOffset);
    const notice=editor.closest('.inbox-notice-compose');
    const input=notice?q('#inbox-notice-reply',notice):q('#messageInput');
    const library=notice?input.zynkoQuickReplies:items().map(asReply);
    const query=normalize(command[1]);
    const rank=reply=>{
      const shortcut=normalize(reply.shortcut.replace(/^\//,''));
      return shortcut===query?0:shortcut.startsWith(query)?1:2;
    };
    const rows=(library||[]).filter(reply=>fits(reply,query)).sort((a,b)=>rank(a)-rank(b));
    context={editor,input,range,rows};selectionIndex=0;
    slash.replaceChildren();
    const header=document.createElement('div');
    header.className='quick-reply-suggestion-head';
    const head=document.createElement('strong');
    head.setAttribute('role','status');
    head.textContent=zynkoUiLang('Respuestas rápidas','Quick replies')+' · '+rows.length;
    const dismiss=document.createElement('button');
    dismiss.type='button';
    dismiss.className='soft';
    dismiss.setAttribute('aria-label',zynkoUiLang('Cerrar','Close'));
    dismiss.innerHTML='<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
    dismiss.addEventListener('mousedown',event=>event.preventDefault());
    dismiss.addEventListener('click',closeSlash);
    header.append(head,dismiss);slash.append(header);
    if(!rows.length){
      const empty=document.createElement('p');
      empty.textContent=zynkoUiLang('Sin coincidencias','No matches');slash.append(empty);
    }
    for(const reply of rows){
      const option=document.createElement('button');
      option.type='button';option.className='quick-reply-suggestion';option.tabIndex=-1;
      if(reply.item)option.append(reply.item.querySelector('.quick-reply-item-icon').cloneNode(true));
      else option.innerHTML='<i class="fa-solid fa-bolt" aria-hidden="true"></i>';
      option.append('/'+reply.shortcut.replace(/^\//,'')+' · '+reply.title);
      option.addEventListener('mousedown',event=>event.preventDefault());
      option.addEventListener('click',()=>chooseSlash(reply));
      slash.append(option);
    }
    slash.querySelector('.quick-reply-suggestion')?.classList.add('is-current');
    const hint=document.createElement('small');
    hint.textContent=zynkoUiLang('↑ ↓ Navegar · Enter Insertar · Esc Cerrar','↑ ↓ Navigate · Enter Insert · Esc Close');
    slash.append(hint);
    (editor.closest('.swal2-popup')||document.body).append(slash);
    slash.hidden=false;
    window.ZynkoPositionComposerPopover(slash,editor);
  });
  document.addEventListener('keydown',e=>{
    if(!context||e.target!==context.editor||e.isComposing||e.ctrlKey||e.metaKey||e.altKey||e.shiftKey)return;
    const rows=context.rows;
    if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();closeSlash();return;}
    if(e.key==='Enter'&&rows.length){e.preventDefault();e.stopImmediatePropagation();chooseSlash(rows[selectionIndex]);return;}
    if(!['ArrowDown','ArrowUp'].includes(e.key)||!rows.length)return;
    e.preventDefault();e.stopImmediatePropagation();
    selectionIndex=(selectionIndex+rows.length+(e.key==='ArrowDown'?1:-1))%rows.length;
    qa('.quick-reply-suggestion',slash).forEach((node,index)=>node.classList.toggle('is-current',index===selectionIndex));
    qa('.quick-reply-suggestion',slash)[selectionIndex].scrollIntoView({block:'nearest'});
  },true);
  document.addEventListener('pointerdown',e=>{if(!slash.contains(e.target))closeSlash();});
  document.addEventListener('focusin',e=>{if(context&&e.target!==context.editor&&!slash.contains(e.target))closeSlash();});
  window.addEventListener('resize',closeSlash);
  document.addEventListener('zynko:session-ended',closeSlash);
  document.addEventListener('click',e=>{
    const trigger=e.target.closest('#quickReplyBtn');if(trigger){e.preventDefault();open();return;}
    if(e.target.closest('#quickReplyClear')){
      const search=q('#quickReplySearch');search.value='';page=0;renderLibrary();search.focus();return;
    }
    const step=e.target.closest('[data-reply-page]');
    if(step){page+=Number(step.dataset.replyPage);renderLibrary();return;}
    const row=e.target.closest('.inbox-reply-row');
    if(e.target.closest('[data-preview-reply]')&&row){
      previewItem=q('.quick-reply-item',row);
      const modal=shell(),view=q('.quick-reply-preview',modal);
      q('.quick-reply-library',modal).hidden=true;q('.quick-reply-pagination',modal).hidden=true;q('#quickReplyNew').hidden=true;q('#quickReplyBack').hidden=false;
      q('h3',view).textContent=previewItem.querySelector('b').textContent;
      const text=q('.quick-reply-preview-text',view);
      const channel=q('#messages')?.dataset.channelType;
      if(['whatsapp','webchat','telegram'].includes(channel))text.innerHTML=previewItem.dataset.richPreview;
      else{
        const plain=document.createElement('template');plain.innerHTML=previewItem.dataset.richPreview;
        text.textContent=plain.content.textContent;
      }
      view.hidden=false;q('[data-preview-insert]',view).focus();return;
    }
    if(e.target.closest('[data-preview-insert]')&&previewItem){insertReply(previewItem);return;}
    if(e.target.closest('[data-delete-reply]')&&row){
      const item=q('.quick-reply-item',row);
      void (async()=>{
        const result=await Swal.fire({title:zynkoUiLang('Eliminar respuesta rápida','Delete quick reply'),icon:'warning',showCancelButton:true,allowOutsideClick:false});
        if(!result.isConfirmed)return;
        const data=new FormData(q('#quickReplyForm'));
        data.set('action','quick_reply_delete');data.set('quick_reply_id',item.dataset.quickReplyId);
        try{
          const result=await post(data);
          if(result.ok){row.remove();renderLibrary();q('#quickReplySearch')?.focus();}
          notify(result.ok?'success':'error',result.message);
        }catch(_){notify('error',zynkoUiLang('No se pudo eliminar la respuesta','Could not delete reply'));}
      })();
      return;
    }
    const edit=e.target.closest('[data-edit-reply],[data-duplicate-reply],[data-preview-edit]');
    if(edit||e.target.closest('#quickReplyNew')){
      const item=edit?.hasAttribute('data-preview-edit')?previewItem:row?.querySelector('.quick-reply-item'),form=q('#quickReplyForm');
      const duplicate=edit?.hasAttribute('data-duplicate-reply');
      q('.quick-reply-editor-head b',form).textContent=item?zynkoUiLang('Editar respuesta rápida','Edit quick reply'):zynkoUiLang('Nueva respuesta rápida','New quick reply');
      form.elements.quick_reply_id.value=duplicate?'0':item?.dataset.quickReplyId||'0';
      form.elements.source_reply_id.value=duplicate?item.dataset.quickReplyId:'0';
      form.elements.title.value=item?.querySelector('b').textContent||'';
      form.elements.shortcut.value=duplicate?'':item?.dataset.shortcut||'';
      form.elements.body.value=item?.dataset.quickReplyBody||'';
      form.elements.body.zynkoRender?.();
      showEditor();return;
    }
    if(e.target.closest('#quickReplyBack,#quickReplyCancel')){showLibrary();return;}
    const format=e.target.closest('[data-qr-format]');if(format){const ta=q('#quickReplyBody'),type=format.dataset.qrFormat;if(type==='bold')wrapSelection(ta,'*');if(type==='italic')wrapSelection(ta,'_');if(type==='strike')wrapSelection(ta,'~');if(type==='code')wrapSelection(ta,'```');return;}
    const item=e.target.closest('.quick-reply-item');if(item)insertReply(item);
  });
  const uploadInput=q('#quickReplyMedia');
  const uploadZone=q('#quickReplyUploadZone');
  const uploadPreview=q('#quickReplyUploadPreview');
  const setUploadPreview=file=>{
    if(!uploadPreview)return;
    if(!file){uploadPreview.hidden=true;uploadPreview.innerHTML='';return;}
    const size=file.size>=1048576?(file.size/1048576).toFixed(1)+' MB':Math.max(1,Math.round(file.size/1024))+' KB';
    const isImage=(file.type||'').startsWith('image/');
    const icon=isImage?'fa-image':((file.type||'').startsWith('video/')?'fa-video':((file.type||'').startsWith('audio/')?'fa-file-audio':'fa-file'));
    uploadPreview.innerHTML=`<span class="quick-reply-upload-file"><i class="fa-solid ${icon}"></i><span><b>${String(file.name||'Archivo').replace(/[&<>"']/g,'')}</b><small>${size}</small></span><button type="button" class="icon-mini" id="quickReplyUploadClear" title="Quitar archivo"><i class="fa-solid fa-xmark"></i></button></span>`;
    uploadPreview.hidden=false;
  };
  const assignUpload=file=>{
    if(!uploadInput||!file)return;
    if(file.size>10*1024*1024){notify('warning','Archivo demasiado grande','El adjunto debe pesar como máximo 10 MB.');return;}
    const dt=new DataTransfer();dt.items.add(file);uploadInput.files=dt.files;setUploadPreview(file);
  };
  uploadInput?.addEventListener('change',()=>setUploadPreview(uploadInput.files?.[0]||null));
  uploadZone?.addEventListener('dragover',e=>{e.preventDefault();uploadZone.classList.add('drag')});
  uploadZone?.addEventListener('dragleave',()=>uploadZone.classList.remove('drag'));
  uploadZone?.addEventListener('drop',e=>{e.preventDefault();uploadZone.classList.remove('drag');const file=e.dataTransfer?.files?.[0];if(file)assignUpload(file)});
  uploadZone?.addEventListener('keydown',e=>{if((e.key==='Enter'||e.key===' ')&&uploadInput){e.preventDefault();uploadInput.click()}});
  document.addEventListener('paste',e=>{
    const editor=q('.quick-reply-editor');if(!editor||editor.hidden||!shell()?.classList.contains('open'))return;
    const file=[...(e.clipboardData?.files||[])][0]||[...(e.clipboardData?.items||[])].find(i=>i.kind==='file')?.getAsFile();
    if(file){e.preventDefault();assignUpload(file);notify('success','Archivo pegado','El adjunto quedó listo para guardar con la respuesta rápida.');}
  });
  document.addEventListener('click',e=>{if(e.target.closest('#quickReplyUploadClear')){e.preventDefault();if(uploadInput)uploadInput.value='';setUploadPreview(null)}});

  document.addEventListener('submit',e=>{
    const form=e.target;if(form?.id!=='quickReplyForm')return;e.preventDefault();
    (async()=>{const btn=q('#quickReplySave',shell());const old=btn?.innerHTML;if(btn){btn.disabled=true;btn.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Guardando…'}try{const j=await post(new FormData(form));notify(j.ok?'success':'error',j.ok?'Respuesta rápida guardada':'No se pudo guardar',j.message);if(j.ok){close();setTimeout(()=>location.reload(),450)}}catch(err){notify('error','Error','No fue posible guardar la respuesta rápida.')}finally{if(btn){btn.disabled=false;btn.innerHTML=old||'Guardar respuesta'}}})();
  });
})();

// ZYNKO V2.31.73 · Estado visual confiable para todos los switches.
function syncSwitchVisualState(root=document){
  root.querySelectorAll('label.switch-line').forEach(label=>{
    const input=label.querySelector('input[type="checkbox"]');
    if(!input)return;
    label.classList.toggle('is-checked',!!input.checked);
    label.classList.toggle('is-disabled',!!input.disabled);
    label.setAttribute('data-switch-state',input.checked?'on':'off');
    input.setAttribute('aria-checked',input.checked?'true':'false');
    if(label.classList.contains('nivo-master-switch')){
      const text=label.querySelector('.switch-label-text');
      if(text)text.textContent=input.checked?'NIVO activo':'Activar NIVO';
    }
  });
}
document.addEventListener('change',e=>{
  if(e.target instanceof HTMLInputElement&&e.target.type==='checkbox'&&e.target.closest('.switch-line')){
    syncSwitchVisualState(e.target.closest('.switch-line').parentElement||document);
  }
});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>syncSwitchVisualState());
else syncSwitchVisualState();

// ZYNKO V2.31.114 · Centro de servicios WebSocket sincronizado con Dashboard, Salud y estado global.
(()=>{
  const buttons=[...document.querySelectorAll('.websocket-control,.service-control')];if(!buttons.length)return;
  const labels={
    start:{title:zynkoUiLang("Iniciar WebSocket","Start WebSocket"),confirm:'Iniciar',busy:'Iniciando…',text:zynkoUiLang("Inicia el servicio que mantiene la mensajería en tiempo real entre Widget, Bandeja y NIVO.","Start real-time messaging for the widget, Inbox and NIVO."),impact:'No modifica la base de datos ni el .env. Si el hosting finaliza procesos iniciados desde PHP, ZYNKO lo detectará y no mostrará un falso éxito.'},
    stop:{title:zynkoUiLang("Detener WebSocket","Stop WebSocket"),confirm:'Detener',busy:'Deteniendo…',text:zynkoUiLang("Detendrá temporalmente el tiempo real.","Real-time messaging will stop temporarily."),impact:'Mientras esté detenido, ZYNKO conserva la base de datos y puede usar reconciliación HTTP como respaldo.'},
    restart:{title:zynkoUiLang("Reiniciar WebSocket","Restart WebSocket"),confirm:'Reiniciar',busy:zynkoUiLang('Reiniciando…','Restarting…'),text:zynkoUiLang("Detiene y vuelve a iniciar únicamente el servicio WebSocket.","Restart the WebSocket service."),impact:zynkoUiLang('El panel espera hasta confirmar el nuevo proceso.','The panel waits until the new process is verified.')}
  };
  const initial=document.querySelector('[data-ws-initial-state]')?.dataset||{};
  let currentState=initial.wsInitialState||'stopped';
  let operationPending=false;
  const syncControls=state=>{
    currentState=state;
    buttons.forEach(b=>{
      const op=b.dataset.operation;
      const limited=b.dataset.hostingLimited==='1';
      if(state==='working'){b.disabled=true;return;}
      if(limited){b.disabled=false;return;}
      if(state==='running')b.disabled=op==='start';
      else if(state==='stopped')b.disabled=op!=='start';
      else if(state==='broken')b.disabled=op==='stop';
      else b.disabled=false;
    });
  };
  const setState=(state,progress='')=>{
    const label=state==='running'?'Ejecutándose':state==='stopped'?'Detenido':state==='broken'?'Requiere atención':progress||zynkoUiLang('Sin confirmar','Unconfirmed');
    document.querySelectorAll('[data-service-state]').forEach(el=>{el.textContent=label;el.classList.remove('running','stopped','working','broken');el.classList.add(state==='running'?'running':state==='stopped'?'stopped':state==='broken'?'broken':'working')});
    document.querySelectorAll('[data-health-ws-summary]').forEach(el=>el.textContent=label);
    document.querySelectorAll('.service-state-icon').forEach(el=>{el.classList.toggle('is-running',state==='running');el.classList.toggle('is-stopped',state==='stopped'||state==='broken')});
    syncControls(state);
    if(state==='stopped'){
      document.dispatchEvent(new CustomEvent('zynko:realtime-status',{detail:{connected:false,source:'service-control'}}));
    }
  };
  const call=async(operation)=>{
    const fd=new FormData();fd.append('action','websocket_control');fd.append('operation',operation);
    fd.append('csrf',document.querySelector('[data-ws-csrf]')?.dataset.wsCsrf||'');
    const cancel=new AbortController();
    const timer=setTimeout(()=>cancel.abort(),operation==='status'?6500:25000);
    try{
      const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd,cache:'no-store',signal:cancel.signal});
      const j=await r.json();
      if(!j.ok)throw new Error(j.message||'No se pudo ejecutar la acción.');
      return j;
    }finally{clearTimeout(timer);}
  };
  const verify=async(expected,previousPid)=>{
    const deadline=performance.now()+65000;
    let last=null;
    while(performance.now()<deadline){
      await new Promise(resolve=>setTimeout(resolve,1500));
      try{last=await call('status');}catch(_){continue;}
      if(last.state===expected&&(!previousPid||(last.pid&&last.pid!==previousPid)))return {confirmed:true,last};
    }
    return {confirmed:false,last};
  };
  const run=async(operation,button)=>{
    const meta=labels[operation];if(!meta||operationPending)return;
    if(button?.dataset?.hostingLimited==='1'){await Swal.fire({title:zynkoUiLang("Control limitado por el hosting","Hosting limits service controls"),html:'<p>Este servidor no permite administrar procesos persistentes desde PHP.</p><p>Usa Terminal de cPanel y ejecuta <code>bin/manage-websocket.sh status</code> desde la versión activa. Salud del sistema muestra el diagnóstico.</p>',icon:'info',confirmButtonText:zynkoUiLang("Entendido","Got it"),allowOutsideClick:false});return;}
    operationPending=true;
    const ask=await Swal.fire({title:meta.title,html:`<p>${meta.text}</p><small>${meta.impact}</small>`,icon:operation==='stop'?'warning':'question',showCancelButton:true,confirmButtonText:meta.confirm,cancelButtonText:zynkoUiLang("Cancelar","Cancel"),allowOutsideClick:false,allowEscapeKey:true});
    if(!ask.isConfirmed){operationPending=false;return;}
    const originals=new Map(buttons.map(b=>[b,b.innerHTML]));button.innerHTML=`<i class="fa-solid fa-spinner fa-spin"></i> ${meta.busy}`;setState('working',meta.busy);
    const started=performance.now();
    try{
      const previous=operation==='restart'?await call('status'):null;
      if(operation==='restart'&&previous?.state==='running'&&!previous.pid)throw new Error(zynkoUiLang('No se pudo identificar el proceso activo.','The active process could not be identified.'));
      let requestError='';
      if(previous?.state!=='pending'){
        try{await call(operation);}catch(error){requestError=error.message;}
      }
      const expected=operation==='stop'?'stopped':'running';
      const {confirmed,last}=await verify(expected,previous?.pid);
      if(!confirmed){
        setState(last?.state==='pending'?'unknown':last?.state||'unknown');
        showNotify('warning','WebSocket',zynkoUiLang('Resultado sin confirmar. Revisa Salud del sistema antes de repetir la operación.','Result unconfirmed. Review System Health before retrying.')+(requestError?' '+requestError:''));
        return;
      }
      setState(last.state);
      const duration=((performance.now()-started)/1000).toFixed(1);
      const result=last.state==='stopped'?zynkoUiLang('Servicio detenido.','Service stopped.'):
        last.source==='monitor'?zynkoUiLang('Servicio recuperado por el monitor.','Service recovered by the monitor.'):
        zynkoUiLang('Servicio operativo y verificado.','Service is running and verified.');
      showNotify('success','WebSocket',`${result} ${duration} s`);
      setTimeout(()=>location.reload(),900);
    }catch(e){
      setState('unknown');
      showNotify('error','WebSocket',e.message||'No fue posible completar y verificar la acción.');
    }finally{operationPending=false;buttons.forEach(b=>{b.innerHTML=originals.get(b)||b.innerHTML});syncControls(currentState)}
  };
  syncControls(currentState);
  if(initial.wsOperation){
    operationPending=true;
    setState('working',labels[initial.wsOperation]?.busy||zynkoUiLang('Operación en curso','Operation in progress'));
    (async()=>{
      const deadline=performance.now()+65000;
      while(performance.now()<deadline){
        await new Promise(resolve=>setTimeout(resolve,1500));
        try{
          const state=await call('status');
          if(state.state!=='pending'){location.reload();return;}
        }catch(_){}
      }
      operationPending=false;setState('unknown');
    })();
  }
  buttons.forEach(b=>b.addEventListener('click',()=>{if(!b.disabled)run(b.dataset.operation,b)}));
})();

// The composer is replaced during thread navigation. Bind the trigger only once.
document.addEventListener('click',async e=>{
  const button=e.target.closest('#emojiBtn');
  if(!button)return;
  const input=button.closest('form')?.querySelector('#messageInput');
  if(!input || input.disabled || button.dataset.loading)return;
  button.dataset.loading='1';
  try{
    const {openEmojiPicker}=await import('./emoji-picker.js?v=190');
    if(button.isConnected)await openEmojiPicker(button,input,button.dataset.emojiOwner);
  }catch(error){
    console.error('ZYNKO emoji picker',error.name);
    button.title=zynkoUiLang('No se pudo cargar. Reintenta.','Unable to load. Retry.');
  }finally{delete button.dataset.loading}
});

// ZYNKO V2.31.113 · Vista previa NIVO expandible igual que el widget publicado.
document.addEventListener('click',e=>{
  const btn=e.target.closest('.preview-head-actions button[aria-label="Expandir"],.preview-head-actions button[aria-label="Restaurar"]');
  if(!btn)return;
  const stage=btn.closest('.preview-stage');if(!stage)return;
  const expanded=stage.classList.toggle('is-expanded');
  btn.setAttribute('aria-label',expanded?'Restaurar':'Expandir');
  btn.title=expanded?'Restaurar vista previa':'Expandir vista previa';
  const icon=btn.querySelector('i');if(icon){icon.classList.toggle('fa-expand',!expanded);icon.classList.toggle('fa-compress',expanded)}
});
document.addEventListener('keydown',e=>{
  if(e.key!=='Escape')return;
  const stage=document.querySelector('.preview-stage.is-expanded');if(!stage)return;
  stage.classList.remove('is-expanded');
  const btn=stage.querySelector('.preview-head-actions button[aria-label="Restaurar"]');
  if(btn){btn.setAttribute('aria-label','Expandir');btn.title='Expandir vista previa';const icon=btn.querySelector('i');if(icon){icon.classList.add('fa-expand');icon.classList.remove('fa-compress')}}
});

document.addEventListener('DOMContentLoaded',()=>{document.getElementById('runServiceMonitor')?.addEventListener('click',async e=>{const b=e.currentTarget,old=b.innerHTML;b.disabled=true;b.innerHTML='<i class="fa-solid fa-spinner fa-spin"></i> Revisando…';try{const fd=new FormData();fd.append('action','service_monitor_run');const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});const j=await r.json();showNotify(j.ok?'success':'error',j.ok?'Monitoreo completado':'Error',j.message);if(j.ok)setTimeout(()=>location.reload(),550)}catch(x){showNotify('error','Error',x.message)}finally{b.disabled=false;b.innerHTML=old}})});

// Embedded Signup v4: existing diagnostics and authorized channel activation.
(()=>{
 let flow=null, sdkReady=false, loading=false, loadTimer;
 const tr=zynkoUiLang;
 const status=(msg,kind='info')=>{const el=document.getElementById('metaPilotStatus');if(!el)return;el.dataset.kind=kind;el.title=msg;const icon=el.querySelector('i'),label=el.querySelector('span');if(icon)icon.className='fa-solid '+({info:'fa-circle-info',success:'fa-circle-check',warning:'fa-triangle-exclamation',error:'fa-circle-exclamation'}[kind]||'fa-circle-info');if(label&&label.textContent!==msg)label.textContent=msg;};
 const notify=(kind,msg)=>{status(msg,kind);showNotify(kind,'WhatsApp · Embedded Signup',msg);};
 // Preserve a safe diagnostic even when the SDK throws a string instead of Error.
 const diagnostic=(err)=>{let m=typeof err==='string'?err:String(err?.message||err?.error?.message||err?.errorMessage||err?.error_description||'');m=m.replace(/https?:\/\/[^\s]+/gi,'[URL]').replace(/(?:access_token|client_secret|code|token|signed_request)\s*[=:]\s*[^\s,;]+/gi,'[redacted]').replace(/[A-Za-z0-9_+/-]{28,}={0,2}/g,'[redacted]').replace(/[\r\n\t]/g,' ').slice(0,220);const code=err?.code||err?.error?.code;const detail=m||tr('El SDK no entregó un mensaje de excepción.','SDK returned no exception message.');console.warn('[ZYNKO Meta SDK]',detail,typeof code==='number'?code:'');return detail;};
 const failLoad=(msg)=>{clearTimeout(loadTimer);loading=false;sdkReady=false;notify('error',msg);};
 const initialize=()=>{if(sdkReady)return;try{if(typeof window.FB?.init!=='function'||typeof window.FB?.login!=='function')throw new Error('SDK initialization incomplete');window.FB.init({appId:document.getElementById('metaSignupPilot')?.dataset.appId||'1466181682143463',version:'v27.0',autoLogAppEvents:true,xfbml:true});sdkReady=true;loading=false;clearTimeout(loadTimer);status(tr('Autorización de Meta disponible.','Meta authorization available.'),'success');}catch(err){failLoad(diagnostic(err));}};
 const load=()=>{if(sdkReady||loading)return;if(window.FB?.init){initialize();return;}loading=true;window.fbAsyncInit=initialize;let script=document.getElementById('zynko-meta-sdk');if(script)script.remove();script=document.createElement('script');script.id='zynko-meta-sdk';script.src='https://connect.facebook.net/en_US/sdk.js';script.async=true;script.defer=true;script.crossOrigin='anonymous';script.onload=()=>{if(!sdkReady&&window.FB?.init)initialize();};script.onerror=()=>failLoad(tr('No se pudo cargar el SDK de Meta. Revise la conexión y los bloqueadores del navegador.','Could not load the Meta SDK. Check your connection and browser blockers.'));loadTimer=setTimeout(()=>{if(!sdkReady)failLoad(tr('El SDK de Meta no respondió. Intente nuevamente.','The Meta SDK did not respond. Try again.'));},20000);document.head.appendChild(script);};
 const api=async(action,data,f)=>{const fd=new FormData();fd.set('action',action);fd.set('csrf',f.csrf);fd.set('production',f.production?'1':'0');fd.set('mode',f.mode);if(f.intent)fd.set('intent',f.intent);if(f.reconnect)fd.set('reconnect_channel',f.reconnect);for(const [k,v] of Object.entries(data))fd.set(k,v);const r=await fetch('?page=channels',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},credentials:'same-origin',body:fd});let j;try{j=await r.json();}catch(_){throw new Error(tr('El servidor no devolvió una respuesta válida. Recargue e inicie sesión nuevamente si es necesario.','Invalid server response. Reload and sign in again if necessary.'));}if(!r.ok||!j.ok)throw new Error(j.message||tr('Meta no autorizó la operación.','Meta did not authorize the operation.'));return j.data;};
 const end=(f,kind,msg)=>{if(flow!==f)return;clearTimeout(f.timer);flow=null;notify(kind,msg);};
 const complete=async(f)=>{
   if(flow!==f||!f.exchanged||!f.assets||f.verifying)return;
   f.verifying=true;
   clearTimeout(f.timer);
   try{
     const a=await api('meta_signup_verify',f.assets,f);
     if(a.connected){
       flow=null;
       const sync=Object.values(a.sync||{});
       const accepted=sync.length===2&&sync.every(state=>state==='accepted');
       const message=tr('Meta verificó el 6844 y la suscripción al webhook.','Meta verified the number ending in 6844 and the webhook subscription.')+' '+(a.reconnected
         ?tr('Se conservó el canal existente.','The existing channel was preserved.')
         :accepted
         ?tr('Meta aceptó ambas solicitudes de sincronización. Mantén abierta la app móvil mientras llegan los datos.','Meta accepted both sync requests. Keep the mobile app open while data arrives.')
         :tr('La sincronización inicial requiere revisión. No repitas el alta ni las solicitudes sin confirmar su estado.','Initial synchronization needs review. Confirm its status before repeating onboarding or sync requests.'));
       status(message,'success');
       await Swal.fire({title:tr('WhatsApp Business · 6844','WhatsApp Business · 6844'),text:message,icon:'success',confirmButtonText:tr('Ver canales','View channels')});
       location.reload();
       return;
     }
     if(f.production&&a.channel_id)window.dispatchEvent(new CustomEvent('zynko:meta-signup-verified',{detail:{channelId:a.channel_id}}));
     end(f,'success',tr('Autorización verificada: ','Authorization verified: ')+a.display_phone_number+' · WABA '+a.waba_id+' · Phone Number ID '+a.phone_number_id+' · '+(a.channel_id?tr('Canal creado; valide la conexión.','Channel created; validate connection.'):tr('Canal actual intacto.','Existing channel unchanged.')));
   }catch(e){end(f,'error',e.message);}
 };
 window.addEventListener('message',e=>{if(!flow||!['https://www.facebook.com','https://web.facebook.com'].includes(e.origin))return;let d;try{d=typeof e.data==='string'?JSON.parse(e.data):e.data;}catch(_){return;}if(d?.type!=='WA_EMBEDDED_SIGNUP')return;const f=flow;if(['FINISH','FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'].includes(d.event)){if(f.mode==='coexistence'&&d.event!=='FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING'){end(f,'warning',tr('Meta no confirmó Coexistence. No se activó ningún canal.','Meta did not confirm Coexistence. No channel was activated.'));return;}const info=d.data||{};
 const accounts=info.messaging_account_ids;
 const waba=accounts===undefined?info.waba_id:(Array.isArray(accounts)&&accounts.length===1?accounts[0]:'');
 if(typeof waba!=='string'||!/^\d{5,30}$/.test(waba)||(info.waba_id&&info.waba_id!==waba)){
   end(f,'error',tr('Meta no devolvió una única cuenta de mensajería válida.','Meta did not return a single valid messaging account.'));
   return;
 }
 f.assets={waba_id:waba,phone_number_id:String(info.phone_number_id||''),signup_event:d.event};
 complete(f);}else if(d.event==='CANCEL'){end(f,'warning',tr('Autorización cancelada en Meta.','Authorization canceled in Meta.'));}else if(d.event==='ERROR'){const id=String(d.data?.error_id||'');end(f,'error',tr('Meta informó un error durante la autorización.','Meta reported an authorization error.')+(/^[a-zA-Z0-9_-]{1,80}$/.test(id)?' ID: '+id:''));}});
 document.addEventListener('click',e=>{
 const b=e.target.closest('[data-meta-pilot]');
 if(!b||b.disabled)return;
 e.preventDefault();
 if(!sdkReady){load();notify('info',tr('Meta está cargando. Pulse de nuevo cuando esté disponible.','Meta is loading. Click again when ready.'));return;}
 if(flow){notify('warning',tr('Ya existe una autorización en curso.','An authorization is already in progress.'));return;}
 const intent=b.dataset.metaIntent||'';
 if(b.dataset.metaPilot==='coexistence'&&b.dataset.metaPilotApproved!=='1'){
   Swal.fire({
     title:intent?tr('Conectar mi WhatsApp Business existente','Connect my existing WhatsApp Business'):tr('Probar Coexistencia','Test Coexistence'),
     text:intent?tr('En Meta, elige conectar tu app de WhatsApp Business y selecciona el 6844. Confirma desde el celular. Si Meta solicita eliminar o migrar la cuenta, cancela.','In Meta, choose to connect your WhatsApp Business app and select the number ending in 6844. Confirm on your phone. Cancel if Meta asks you to delete or migrate the account.'):tr('Use primero una cuenta no crítica. Continúe únicamente si Meta ofrece conectar la app WhatsApp Business existente; cancele si solicita eliminar o migrar su cuenta. ¿Abrir Meta?','Use a non-critical account first. Continue only if Meta offers to connect the existing WhatsApp Business app; cancel if asked to delete or migrate it. Open Meta?'),
     icon:'warning',showCancelButton:true,confirmButtonText:tr('Continuar','Continue'),cancelButtonText:tr('Cancelar','Cancel'),allowOutsideClick:false,
     preConfirm:()=>{b.dataset.metaPilotApproved='1';b.click();}
   });
   return;
 }
 delete b.dataset.metaPilotApproved;
 if(intent||b.closest('#channelCatalogModal'))window.ZynkoModal.close('#channelCatalogModal');
 const f={csrf:b.dataset.csrf,mode:b.dataset.metaPilot,production:b.dataset.production==='1',intent,reconnect:Number(b.dataset.metaReconnect)||0};
 const configId=b.dataset.metaConfigId||document.getElementById('metaSignupPilot')?.dataset.configId||'1658678272382670';
 const extras=intent&&b.dataset.metaSignupVersion==='v5'
   ?{version:'v5'}
   :f.mode==='coexistence'?{featureType:'whatsapp_business_app_onboarding'}:{setup:{}};
 flow=f;status(tr('Complete la autorización en la ventana de Meta.','Complete authorization in the Meta window.'));f.timer=setTimeout(()=>end(f,'warning',tr('La autorización venció. Puede iniciarla nuevamente.','The authorization expired. You can start again.')),300000);
 // Invoke synchronously within the click event to preserve browser user activation.
 try{window.FB.login(response=>{if(flow!==f)return;const code=response?.authResponse?.code;if(!code){end(f,'warning',tr('Meta no devolvió un código. Complete el flujo con Finish y permita las ventanas emergentes.','Meta did not return a code. Complete the flow with Finish and allow pop-ups.'));return;}(async()=>{try{status(tr('Verificando autorización con Meta…','Verifying authorization with Meta…'));await api('meta_signup_exchange',{code},f);if(flow!==f)return;f.exchanged=true;complete(f);}catch(err){end(f,'error',err.message);}})();},{config_id:configId,response_type:'code',override_default_response_type:true,extras});if(flow===f)notify('info',tr('Complete la autorización en la ventana de Meta.','Complete authorization in the Meta window.'));}catch(err){end(f,'error',tr('No se pudo abrir la ventana de Meta. ','Could not open the Meta window. ')+diagnostic(err));}});
 let lastPanel=null;const init=()=>{const panel=document.getElementById('metaSignupPilot');if(panel===lastPanel)return;lastPanel=panel;if(panel&&document.documentElement.lang==='en')panel.querySelectorAll('[data-pilot-en]').forEach(el=>{el.textContent=el.dataset.pilotEn;});if(panel?.querySelector('[data-meta-pilot]:not([disabled])')){if(!sdkReady)load();else status(tr('Autorización de Meta disponible.','Meta authorization available.'),'success');}};init();new MutationObserver(init).observe(document.body,{childList:true,subtree:true});
})();

// Additional structured outgoing messages. Existing composer and its handlers are unchanged.
document.addEventListener('click',async e=>{const trigger=e.target.closest?.('.structuredMessageBtn,[data-inbox-approved]');if(!trigger||trigger.disabled)return;const form=document.getElementById('messageForm'),b=form?.querySelector('.structuredMessageBtn');if(!b)return;trigger.disabled=true;try{const options={location:'Ubicación (latitud y longitud)'};if(b.dataset.channel==='whatsapp'){options.buttons='Botones de respuesta (Cloud API)';options.template='Plantilla aprobada (Cloud API)';}const onlyTemplate=trigger.matches('[data-inbox-approved]')||document.querySelector('[data-inbox-window]')?.dataset.status==='closed';const a=onlyTemplate?{isConfirmed:true,value:'template'}:await Swal.fire({title:zynkoUiLang("Mensaje especial","Special message"),input:'select',inputOptions:options,showCancelButton:true});if(!a.isConfirmed)return;const kind=a.value;
 let templateId='';
 if(kind==='template'){
   let after='';const seen=new Set();
   do{
     const fd=new FormData();
     for(const [key,value] of Object.entries({action:'inbox_approved_templates',csrf:form.elements.csrf.value,conversation_id:form.elements.conversation_id.value,after}))fd.append(key,value);
     const answer=await zynkoAuthenticatedFetch('?page=inbox',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});
     const result=await answer.json();
     if(!result.ok)throw new Error(result.message);
     if(!form.isConnected)return;
     const choices=Object.fromEntries(result.data.templates.map(t=>[t.id,t.name+' · '+t.language]));
     if(result.data.after&&!seen.has(result.data.after))choices.next=zynkoUiLang('Siguiente página','Next page');
     if(!Object.keys(choices).length)throw new Error(zynkoUiLang('No hay plantillas aprobadas.','No approved templates were found.'));
     const pick=await Swal.fire({title:zynkoUiLang('Plantillas aprobadas','Approved templates'),input:'select',inputOptions:choices,showCancelButton:true});
     if(!pick.isConfirmed)return;
     if(pick.value!=='next'){templateId=pick.value;break;}
     after=result.data.after;seen.add(after);
   }while(after);
 }
 const d=await Swal.fire({title:options[kind],input:'textarea',inputLabel:kind==='location'?'Latitud y longitud, separadas por coma':kind==='buttons'?'Primera línea: mensaje. Siguientes líneas: uno a tres botones.':zynkoUiLang('Valores en orden, uno por línea. Deja vacío si no hay variables.','Values in order, one per line. Leave empty if there are none.'),showCancelButton:true,confirmButtonText:zynkoUiLang("Enviar","Send"),inputValidator:v=>kind==='template'||v?.trim()?undefined:'Complete los datos.'});if(!d.isConfirmed)return;let payload={kind};const lines=d.value.trim()?d.value.trim().split(/\r?\n/):[];if(kind==='location'){const xy=d.value.split(',');if(xy.length!==2||xy.some(x=>!x.trim()))throw new Error('Ingrese latitud y longitud.');payload.latitude=Number(xy[0]);payload.longitude=Number(xy[1]);if(!Number.isFinite(payload.latitude)||!Number.isFinite(payload.longitude))throw new Error('Coordenadas inválidas.');}else if(kind==='buttons'){payload.body=lines.shift();payload.buttons=lines;}else{payload.template_id=templateId;payload.values=lines;}const fd=new FormData();fd.append('action','message_send');fd.append('csrf',form.elements.csrf?.value||'');fd.append('conversation_id',form.elements.namedItem('conversation_id').value);fd.append('structured_csrf',b.dataset.csrf);fd.append('structured_json',JSON.stringify(payload));b.disabled=true;const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});const j=await r.json();if(!j.ok)throw new Error(j.message||'No se pudo enviar.');if(j.data?.message){const message=j.data.message;document.dispatchEvent(new CustomEvent('zynko:inbox-message-sent',{detail:{conversation_id:message.conversation_id}}));document.dispatchEvent(new CustomEvent('zynko:realtime',{detail:{event:'message.created',data:{conversation_id:message.conversation_id,message}}}));}}catch(err){showNotify('error','Mensaje',err.message);}finally{b.disabled=false;trigger.disabled=false;}});

// Preferencia de envío por usuario, no por empresa ni por navegador compartido.
(()=>{
 const mode=()=>ZynkoUiPrefs.get('inbox.enter','newline')==='send'?'send':'newline';
 const sync=()=>{const hint=document.getElementById('composerKeyHint');if(hint)hint.innerHTML=mode()==='send'?'<kbd>Enter</kbd> '+zynkoUiLang('envía · Shift+Enter nueva línea','sends · Shift+Enter new line'):'<kbd>Ctrl</kbd> + <kbd>Enter</kbd> '+zynkoUiLang('para enviar','to send');const b=document.querySelector('.composer-enter-mode');if(b)b.setAttribute('aria-label',mode()==='send'?'Enter envía':'Enter nueva línea');};
 document.addEventListener('click',async e=>{const b=e.target.closest('.composer-enter-mode');if(!b)return;e.preventDefault();const a=await Swal.fire({title:zynkoUiLang('Comportamiento de Enter','Enter behavior'),input:'select',inputOptions:{send:zynkoUiLang('Enter envía · Shift+Enter nueva línea','Enter sends · Shift+Enter new line'),newline:zynkoUiLang('Enter nueva línea · Ctrl+Enter envía','Enter new line · Ctrl+Enter sends')},inputValue:mode(),showCancelButton:true,confirmButtonText:zynkoUiLang('Guardar','Save')});if(!a.isConfirmed)return;const fd=new FormData();fd.append('action','ui_preference');fd.append('key','inbox.enter');fd.append('value',a.value);try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});const j=await r.json();if(!j.ok)throw new Error(j.message);window.ZYNKO_UI_PREFS['inbox.enter']=a.value;sync();}catch(err){showNotify('error','Preferencia',err.message||'No se pudo guardar.');}});
 document.addEventListener('keydown',e=>{if(e.key!=='Enter'||e.isComposing||e.repeat||e.defaultPrevented)return;const form=e.target.closest?.('#messageForm');if(!form||(!e.target.matches('#messageInput')&&!e.target.closest('.zynko-rte-editor')))return;if(!(e.ctrlKey||e.metaKey)&&!(mode()==='send'&&!e.shiftKey&&!e.altKey))return;e.preventDefault();form.requestSubmit();});
 document.addEventListener('zynko:inbox-conversation-changed',sync);sync();
})();

// Editor de configuración: editar una variable por operación, sin leer secretos del DOM.
(()=>{const key=document.getElementById('envFullKey'),field=document.getElementById('envNewKeyField'),name=document.getElementById('envNewKey'),value=document.getElementById('envNewValue'),reveal=document.getElementById('envRevealValue');if(!key||!field||!name||!value)return;const sync=()=>{const adding=key.value==='__new__';field.hidden=!adding;name.disabled=!adding;name.required=adding;};const changed=()=>{sync();value.value='';};key.addEventListener('change',changed);if(window.jQuery&&jQuery.fn.select2){const el=jQuery(key);if(el.hasClass('select2-hidden-accessible'))el.select2('destroy');el.select2({width:'100%',minimumResultsForSearch:0});el.on('change.zynkoEnv',changed);}reveal?.addEventListener('change',()=>{value.type=reveal.checked?'text':'password'});sync();})();

// Close only the language disclosure, not other menus or dialogs.
document.addEventListener('click',event=>{document.querySelectorAll('.lang-menu[open]').forEach(menu=>{if(!menu.contains(event.target))menu.open=false;});});
document.addEventListener('keydown',event=>{if(event.key==='Escape'){document.querySelectorAll('.lang-menu[open]').forEach(menu=>{menu.open=false;menu.querySelector('summary')?.focus();});}});

/* Vista de teléfono: conserva nodos y acciones existentes, incluso al navegar por AJAX. */
(()=>{
 const mq=matchMedia('(max-width:760px), (max-height:500px) and (max-width:950px) and (pointer:coarse)');
 const q=(s,r=document)=>r.querySelector(s), root=q('.app'), header=q('.main>header'); if(!root||!header)return;
 const en=document.documentElement.lang==='en', t=(es,english)=>en?english:es;
 const button=(label,icon,fn)=>{const b=document.createElement('button');b.type='button';b.className='soft phone-only';b.innerHTML=`<i class="fa-solid ${icon}" aria-hidden="true"></i> <span>${label}</span>`;b.addEventListener('click',fn);return b;};
 const isClientTarget=()=>['#contactProfileForm','#client-activities'].includes(location.hash);
 let moves=[], menu=null, view=isClientTarget()?'info':(new URLSearchParams(location.search).has('conversation')?'chat':'list'), lastId='';
 const closeSide=()=>{root.classList.remove('menu-open');};
 const restore=()=>{for(const [node,anchor] of moves){if(anchor.parentNode)anchor.replaceWith(node);}moves=[];menu?.remove();menu=null;document.body.classList.remove('zynko-phone');q('.inbox-layout')?.removeAttribute('data-phone-view');};
 function setupHeader(){if(menu)return;const actions=q('.header-actions',header), user=q('.user-menu-wrap',header);if(!actions||!user)return;menu=document.createElement('details');menu.className='phone-header-menu phone-only';menu.innerHTML=`<summary aria-label="${t('Más opciones','More options')}"><i class="fa-solid fa-ellipsis" aria-hidden="true"></i></summary><div class="phone-header-items"></div>`;actions.insertBefore(menu,user);
 const fs=q('#fullscreenBtn',header);if(fs){const anchor=document.createComment('phone fullscreen position');fs.before(anchor);moves.push([fs,anchor]);actions.insertBefore(fs,menu);}const dest=q('.phone-header-items',menu);for(const sel of ['.header-public-site','#realtimePill','#theme','.header-language','#helpBtn']){const node=q(sel,header);if(!node)continue;const anchor=document.createComment('phone header position');node.before(anchor);moves.push([node,anchor]);dest.append(node);if(node.matches('button')&&!node.querySelector('.phone-option-label')){const label=document.createElement('span');label.className='phone-option-label phone-only';label.textContent=node.id==='theme'?t('Tema','Theme'):node.id==='helpBtn'?t('Ayuda','Help'):t('Pantalla completa','Full screen');node.append(label);}}}
 function setView(next,scroll=false){const layout=q('.inbox-layout');if(!layout)return;view=next;if(!q('.chat[data-current-conversation]',layout)&&view!=='list')view='list';layout.dataset.phoneView=view;document.dispatchEvent(new Event('zynko:inbox-phone-view'));document.body.classList.toggle('phone-chat-active',mq.matches&&view!=='list');if(scroll){requestAnimationFrame(()=>{const box=q('#messages');if(view==='chat'&&box)box.scrollTop=box.scrollHeight;});}}
 function setupInbox(){const layout=q('.inbox-layout');if(!layout)return;const toolbar=q('.inbox-premium-toolbar');if(toolbar)toolbar.classList.add('phone-filters-open');const chat=q('.chat-head',layout);if(chat&&!q('.phone-chat-nav',chat)){const nav=document.createElement('div');nav.className='phone-chat-nav phone-only';nav.append(button(t('Conversaciones','Conversations'),'fa-arrow-left',()=>setView('list')),button(t('Cliente','Contact'),'fa-address-card',()=>setView('info')));chat.prepend(nav);}const info=q('.info',layout);if(info&&!q('.phone-info-back',info)){const b=button(t('Volver al chat','Back to chat'),'fa-arrow-left',()=>setView('chat'));b.classList.add('phone-info-back');info.prepend(b);}lastId=q('.chat',layout)?.dataset.currentConversation||'';setView(view);}
 function sync(){if(!mq.matches){restore();document.body.classList.remove('phone-chat-active');document.dispatchEvent(new Event('zynko:inbox-phone-view'));return;}document.body.classList.add('zynko-phone');setupHeader();setupInbox();}
 mq.addEventListener?.('change',sync);sync();
 window.addEventListener('hashchange',()=>{
   if(!mq.matches)return;
   if(isClientTarget())setView('info');
   else if(location.hash==='#contact-directory')setView('list');
 });
 // En teléfonos, el viewport declara interactive-widget=resizes-content.
 // Mantener la conversación dentro del flujo normal: no convertirla en fixed
 // ni desplazarla a partir de visualViewport (Edge puede moverlo por separado).
 // El CSS limita el chat a la altura disponible al enfocar el editor.

 document.addEventListener('click',e=>{if(!mq.matches)return;const link=e.target.closest('#sidebar nav a,#flyout a');if(link){if(!e.defaultPrevented)closeSide();}else if(!e.target.closest('#sidebar,#flyout,#menu'))closeSide();if(menu&&!menu.contains(e.target))menu.open=false;if(e.target.closest('.phone-header-items button')){if(menu)menu.open=false;}},false);
 document.addEventListener('keydown',e=>{if(mq.matches&&e.key==='Escape'&&!e.defaultPrevented){closeSide();if(menu)menu.open=false;}});
 document.addEventListener('zynko:inbox-conversation-changed',e=>{if(!mq.matches)return;const id=q('.chat')?.dataset.currentConversation||'';if(id!==lastId)view=id?'chat':'list';setupInbox();setView(view,view==='chat');});
 document.addEventListener('click',e=>{if(!mq.matches)return;const a=e.target.closest('.conversation[href]');if(!a||e.target.closest('.bulk-check')||e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;view='chat';if(a.dataset.conversationId===lastId)setView('chat',true);},true);
})();

/* Inbox: recipient entry, local filtering and authenticated attachment preview. */
(()=>{
 const q=(s,r=document)=>r.querySelector(s),qa=(s,r=document)=>[...r.querySelectorAll(s)];
 const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
 const safeRemote=u=>{try{const x=new URL(u);return x.protocol==='https:'&&!x.username&&!x.password?x.href:''}catch(_){return ''}};
 const urlFor=(f,id,k)=>{const u=String(f.url||'');if(f.provider_id||/^uploads\/(chat|quick-replies|quick_replies)\/\d+\/[A-Za-z0-9_./-]+$/.test(u)&&!u.includes('..'))return `channel-media.php?message_id=${Number(id)}&index=${Number(k)}`;return f.remote?safeRemote(u):''};
 const html=m=>{const rows=zynkoInboxAttachments(m);const items=rows.map((f,k)=>{if(!f||typeof f!=='object')return '';const u=urlFor(f,m.id,k);if(!u)return '';const name=esc(f.name||'Adjunto'),attrs=`data-media-preview-url="${esc(u)}" data-media-preview-name="${name}"`;if(['image/jpeg','image/png','image/webp','image/gif'].includes(f.mime))return `<button type="button" class="message-image-preview" ${attrs} data-media-preview-kind="image"><img loading="lazy" referrerpolicy="no-referrer" src="${esc(u)}" alt="${name}"></button>`;if(f.mime==='application/pdf')return `<button type="button" class="soft message-pdf-preview" ${attrs} data-media-preview-kind="pdf"><i class="fa-solid fa-file-pdf"></i><span>${name}</span></button>`;return `<a class="message-file" data-mime="${esc(f.mime||'')}" data-provider-type="${esc(f.provider_type||'')}" href="${esc(u)}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-paperclip"></i><span>${name}</span></a>`}).join('');return items?`<div class="message-media">${items}</div>`:''};
 let previewUrls=[],quickMedia=[];
 const releasePreviews=()=>{previewUrls.forEach(u=>URL.revokeObjectURL(u));previewUrls=[]};
 const fileState=()=>{
   releasePreviews();const file=q('#chatFile'),box=q('#attachmentPreview');if(!box)return;
   if(!q('#quickReplyId')?.value)quickMedia=[];
   box.replaceChildren();
   const files=[...(file?.files||[])];
   if(!files.length&&!quickMedia.length)return;
   const header=document.createElement('div');header.className='inbox-stage-heading';
   const count=document.createElement('strong');const total=files.length+quickMedia.length;
   count.textContent=total===1?zynkoUiLang('1 archivo adjunto','1 attachment'):zynkoUiLang(total+' archivos adjuntos',total+' attachments');
   header.append(count);
   if(files.length){
     const clear=document.createElement('button');clear.type='button';clear.className='soft inbox-stage-clear';clear.dataset.composeRemoveAll='';
     clear.innerHTML='<i class="fa-solid fa-trash-can" aria-hidden="true"></i>';
     clear.append(zynkoUiLang('Quitar todos','Remove all'));header.append(clear);
   }
   const grid=document.createElement('div');grid.className='inbox-stage-grid';
   box.append(header,grid);
   const append=(f,index,manual)=>{
     const chip=document.createElement('article');chip.className='inbox-stage-card';
     const name=String(f.name||'Adjunto');
     const mime=f.type||f.mime||'',pdf=mime==='application/pdf'||/\.pdf$/i.test(name);
     const image=['image/jpeg','image/png','image/webp','image/gif'].includes(mime);
     const kind=pdf?'pdf':image?'image':mime.startsWith('video/')?'video':mime.startsWith('audio/')?'audio':
       /\.(xlsx?|csv)$/i.test(name)?'sheet':/\.docx?$/i.test(name)?'word':'document';
     const recording=manual&&window.ZynkoComposeFiles?.recorded(file.form,f);
     const text=document.createElement('strong');text.className='inbox-stage-name';text.title=name;
     const extension=recording?'':name.match(/\.[a-z0-9]{1,12}$/i)?.[0]||'';
     const stem=document.createElement('b');
     stem.textContent=recording?zynkoUiLang('Nota de voz','Voice note'):extension?name.slice(0,-extension.length):name;
     text.append(stem,extension);
     const icon=document.createElement('i');icon.dataset.kind=kind;
     const icons={pdf:'fa-file-pdf',image:'fa-image',video:'fa-file-video',audio:recording?'fa-microphone':'fa-file-audio',
       sheet:'fa-file-excel',word:'fa-file-word',document:'fa-file-lines'};
     icon.className='fa-regular inbox-stage-type '+icons[kind];
     if(recording)icon.classList.replace('fa-regular','fa-solid');
     icon.setAttribute('aria-hidden','true');
     if(recording&&window.ZynkoPreviewRecording){
       const player=document.createElement('div');player.className='inbox-stage-recording';
       const url=URL.createObjectURL(f);previewUrls.push(url);
       window.ZynkoPreviewRecording(player,url);chip.classList.add('is-voice');chip.append(player);
     }
     const actions=document.createElement('div');actions.className='inbox-stage-actions';
     if(manual&&!recording&&['pdf','image','video','audio'].includes(kind)){
       const show=document.createElement('button');show.type='button';show.className='soft';
       show.title=zynkoUiLang('Ver archivo','View attachment');
       show.setAttribute('aria-label',show.title+' '+name);
       show.innerHTML='<i class="fa-regular fa-eye" aria-hidden="true"></i>';
       show.addEventListener('click',()=>void viewDraft(f,kind,show));
       actions.append(show);
     }
     if(manual){
       const remove=document.createElement('button');remove.type='button';remove.className='soft inbox-pending-file-remove';
       remove.dataset.removeChatFile=String(index);remove.title=zynkoUiLang('Quitar archivo','Remove file');
       remove.setAttribute('aria-label',remove.title+' '+name);
       remove.innerHTML='<i class="fa-solid fa-xmark" aria-hidden="true"></i>';
       actions.append(remove);
     }
     chip.prepend(icon,text);chip.append(actions);grid.append(chip);
   };
   for(const f of quickMedia)append(f,0,false);
   files.forEach((f,i)=>append(f,i,true));
 };
 window.ZynkoInboxMedia={html,escape:esc,fileState,quickFiles:rows=>{quickMedia=Array.isArray(rows)?rows:[];fileState()}};
 document.addEventListener('zynko:inbox-conversation-changed',()=>{
   const id=q('#quickReplyId')?.value;
   const reply=id&&[...document.querySelectorAll('[data-quick-reply-id]')].find(item=>item.dataset.quickReplyId===id);
   try{quickMedia=JSON.parse(reply?.dataset.quickReplyMedia||'[]');}catch(_){quickMedia=[];}
   fileState();
 });
 if(!q('.inbox-layout'))return;
 const form=q('#conversationCreateForm');let recipientRows=[];try{recipientRows=JSON.parse(q('#inboxRecipientData')?.textContent||'[]')}catch(_){}
 const syncNew=(refreshRecipients=false)=>{if(!form)return;const type=form.elements.channel_id.selectedOptions[0]?.dataset.type,wa=type==='whatsapp';q('#inboxNewPhone').hidden=!wa;q('#inboxKnownRecipient').hidden=!type||wa;const save=form.elements.save_contact.value==='1';q('#inboxNewName').hidden=!save;form.elements.contact_name.required=save;const country=form.elements.country.selectedOptions[0];q('#inboxNumberPreview').textContent=(country?.textContent||'')+' · '+(q('#inboxLocalNumber').value||'Número local');if(refreshRecipients){const saved=q('#inboxSavedPhone');saved.replaceChildren(new Option('Buscar nombre o número…',''));recipientRows.filter(r=>String(r.channel_id)===form.elements.channel_id.value&&r.saved).forEach(r=>saved.add(new Option(`${r.name||'Contacto'} · +${r.external_id}`,r.external_id)));if(window.jQuery)jQuery(saved).trigger('change.select2');const sel=q('#inboxRecipientSelect');sel.replaceChildren(new Option('Buscar contacto del canal…',''));recipientRows.filter(r=>String(r.channel_id)===form.elements.channel_id.value).forEach(r=>sel.add(new Option(`${r.name||'Contacto'} · ${r.external_id}`,r.external_id)));if(window.jQuery)jQuery(sel).trigger('change.select2')}};
 if(form){if(form.elements.channel_id.options.length===2){form.elements.channel_id.selectedIndex=1;if(window.jQuery)jQuery(form.elements.channel_id).trigger('change.select2')}form.addEventListener('change',e=>{syncNew(e.target===form.elements.channel_id);if(e.target.id==='inboxSavedPhone'){const match=recipientRows.find(r=>String(r.channel_id)===form.elements.channel_id.value&&String(r.external_id)===e.target.value);if(match){form.elements.country.value=match.country||'HN';q('#inboxLocalNumber').value=match.local||'';form.elements.contact_name.value=match.name||'';if(window.jQuery)jQuery(form.elements.country).trigger('change.select2');syncNew()}}if(e.target.id==='inboxRecipientSelect'){const match=recipientRows.find(r=>String(r.channel_id)===form.elements.channel_id.value&&r.external_id===e.target.value);if(match&&!form.elements.contact_name.value)form.elements.contact_name.value=match.name||''}});q('#inboxLocalNumber')?.addEventListener('input',()=>syncNew());syncNew(true)}
 const modal=q('#messageMediaModal');
 let draftUrl;
 const releaseDraftViewer=()=>{if(draftUrl)URL.revokeObjectURL(draftUrl);draftUrl=null;};
 if(modal)new MutationObserver(()=>{
   if(!modal.classList.contains('open')){
     releaseDraftViewer();q('#messageMediaModalPdf')?.removeAttribute('src');
     q('#messageMediaModalImage')?.removeAttribute('src');q('#expandedMedia')?.replaceChildren();
   }
 }).observe(modal,{attributes:true,attributeFilter:['class']});
 const viewMedia=(el,kind=el.dataset.mediaPreviewKind,u=el.dataset.mediaPreviewUrl||'',name=el.dataset.mediaPreviewName||'Adjunto',draft=false)=>{
   if(!modal||(!draft&&!/^channel-media\.php\?message_id=\d+&index=\d+$/.test(u)&&!safeRemote(u)))return;
   const img=q('#messageMediaModalImage'),pdf=q('#messageMediaModalPdf'),files=q('#messageMediaModalFiles'),expanded=q('#expandedMedia');
   img.hidden=true;img.removeAttribute('src');pdf.hidden=true;pdf.removeAttribute('src');
   files.hidden=true;files.replaceChildren();expanded.hidden=true;expanded.replaceChildren();
   q('#messageMediaModalName').textContent=name;
   const dl=q('#messageMediaModalDownload');dl.hidden=false;dl.href=u.startsWith('channel-media.php?')?u+'&download=1':u;
   dl.download=draft?name:'';
   if(kind==='pdf'){
     if(!draft&&!u.startsWith('channel-media.php?')){
       files.hidden=false;files.textContent=zynkoUiLang('Abre el archivo desde Descargar.','Open the file using Download.');
     }else if(navigator.pdfViewerEnabled!==false){
       pdf.hidden=false;pdf.src=u;
     }else{
       files.hidden=false;files.textContent=zynkoUiLang('El navegador no tiene visor PDF. Usa Descargar.','The browser has no PDF viewer. Use Download.');
     }
   }else if(kind==='video'||kind==='audio'){
     const player=document.createElement(kind);player.src=u;player.controls=true;player.playsInline=true;
     expanded.append(player);expanded.hidden=false;
   }else{img.hidden=false;img.src=u;}
   ZynkoModal.open(modal,el);
 };
 async function viewDraft(file,kind,trigger) {
   releaseDraftViewer();
   if(kind==='pdf'){
     const signature=await file.slice(0,8).text();
     if(!/^%PDF-[12]\.\d/.test(signature)){
       showNotify('warning',zynkoUiLang('PDF no válido','Invalid PDF'),zynkoUiLang('No se pudo previsualizar el archivo.','This file could not be previewed.'));
       return;
     }
   }
   if(!trigger.isConnected||window.ZynkoSession?.ended)return;
   draftUrl=URL.createObjectURL(kind==='pdf'?file.slice(0,file.size,'application/pdf'):file);
   viewMedia(trigger,kind,draftUrl,file.name,true);
 }
 const copy=async value=>{if(!value)return;try{await navigator.clipboard.writeText(value);showNotify('success','Copiado','Información copiada.')}catch(_){showNotify('error','Portapapeles','No fue posible copiar.')}};
 const search=()=>{const wrap=q('.inbox-chat-search');if(!wrap)return;const term=wrap.querySelector('input').value.trim().toLowerCase();let count=0;qa('#messages .message-wrap').forEach(m=>{const hit=!term||m.textContent.toLowerCase().includes(term);m.classList.toggle('inbox-search-hidden',!hit);if(hit)count++});wrap.querySelector('small').textContent=term?`${count} ${zynkoUiLang('coincidencias','matches')}`:'';window.ZynkoInboxGroupDates?.(q('#messages'))};
 document.addEventListener('input',e=>{if(e.target.matches('.inbox-chat-search input'))search()});
 document.addEventListener('change',e=>{if(e.target.id==='chatFile')fileState()});
 document.addEventListener('click',e=>{const p=e.target.closest('[data-media-preview-url]');if(p){e.preventDefault();viewMedia(p);return}if(e.target.closest('#messageMediaModal .modal-close')){q('#messageMediaModalPdf')?.removeAttribute('src');q('#messageMediaModalImage')?.removeAttribute('src');return}const n=e.target.closest('[data-copy-value]');if(n){copy(n.dataset.copyValue);return}const m=e.target.closest('.inbox-copy-message');if(m){copy(m.closest('.message-wrap')?.querySelector('p')?.textContent);return}if(e.target.closest('[data-inbox-search-toggle]')){const w=q('.inbox-chat-search');if(!w)return;w.hidden=!w.hidden;if(w.hidden){w.querySelector('input').value='';search()}else w.querySelector('input').focus();return}if(e.target.closest('[data-inbox-media-toggle]')&&modal){const files=q('#messageMediaModalFiles');files.replaceChildren();q('#messageMediaModalImage').hidden=true;q('#messageMediaModalPdf').hidden=true;q('#messageMediaModalPdf').removeAttribute('src');q('#messageMediaModalDownload').hidden=true;q('#messageMediaModalName').textContent='Archivos de esta conversación';const rows=qa('#messages .message-media [data-media-preview-url],#messages .message-media a');for(const row of rows){const item=row.cloneNode(true);if(item.tagName==='BUTTON')item.textContent=row.dataset.mediaPreviewName||'Adjunto';if(item.classList.contains('av-download')){item.className='message-file';item.append(document.createTextNode(' '+row.dataset.mediaPreviewName));item.download=''}files.append(item)}if(!rows.length)files.textContent='No hay archivos en esta conversación.';files.hidden=false;ZynkoModal.open(modal,e.target.closest('[data-inbox-media-toggle]'));return}const remove=e.target.closest('[data-remove-chat-file]');if(remove){e.preventDefault();const input=q('#chatFile');if(!input||q('#messageForm')?.dataset.sending==='1')return;const index=Number(remove.dataset.removeChatFile);window.ZynkoComposeFiles?.removeVoice(input.form,input.files[index]);try{if(input.files.length===1&&index===0){input.value=''}else{const next=new DataTransfer(),retained=[...input.files].filter((file,i)=>i!==index);retained.forEach(file=>next.items.add(file));input.files=next.files;window.ZynkoComposeFiles?.retainIds(input.form,retained);}fileState();if(input.files.length)window.ZynkoComposeFiles?.scheduleDraft(input.form)}catch(_){showNotify('error','Adjuntos','No fue posible quitar el archivo.')}}});
 document.addEventListener('zynko:realtime',()=>{if(q('.inbox-chat-search:not([hidden])'))requestAnimationFrame(search)});
})();

/* Message actions use the shared ZYNKO context menu, dialogs and send pipeline. */
(()=>{
 const q=(s,r=document)=>r.querySelector(s),lang=zynkoUiLang;
 const infoModal=q('#inboxMessageInfoModal'),forwardModal=q('#inboxMessageForwardModal');if(!infoModal||!forwardModal)return;
 const labels={infoTitle:['Información del mensaje','Message information'],infoSubtitle:['Estado y detalles del envío','Delivery status and details'],forwardTitle:['Reenviar mensaje','Forward message'],forwardSubtitle:['Selecciona una conversación de destino','Select a destination conversation'],target:['Conversación de destino','Destination conversation'],forwardNote:['Se enviará como un mensaje nuevo, sujeto a las reglas del canal.','It will be sent as a new message, subject to channel rules.']};
 document.querySelectorAll('[data-message-ui]').forEach(n=>{const label=labels[n.dataset.messageUi];if(label)n.textContent=lang(...label)});
 const states={queued:['Pendiente','Pending'],retrying:['Reintentando','Retrying'],sending:['Enviando','Sending'],sent:['Enviado','Sent'],delivered:['Entregado','Delivered'],read:['Leído','Read'],failed:['Fallido','Failed'],uncertain:['Sin confirmación','Unconfirmed'],partial:['Envío parcial','Partial delivery']};
 const stateLabel=value=>states[value]?lang(...states[value]):lang('Sin confirmación','Not confirmed');
 const menu=document.createElement('div');menu.id='inboxMessageContextMenu';menu.className='zynko-context-menu';menu.setAttribute('role','menu');menu.setAttribute('aria-hidden','true');
 const menuItems=[['reply','fa-reply','Responder','Reply'],['forward','fa-share','Reenviar','Forward'],
   ['copy','fa-copy','Copiar mensaje','Copy message'],['star','fa-star','Destacar mensaje','Star message'],
   ['download','fa-download','Descargar archivo','Download attachment'],['info','fa-circle-info','Información del mensaje','Message information'],
   ['retry','fa-rotate-right','Reintentar envío','Retry delivery']];
 for(const [action,icon,es,en] of menuItems){const btn=document.createElement('button');btn.type='button';btn.dataset.messageAction=action;btn.setAttribute('role','menuitem');if(action==='retry')btn.classList.add('danger');const i=document.createElement('i');i.className='fa-solid '+icon;const span=document.createElement('span'),b=document.createElement('b');b.textContent=lang(es,en);span.append(b);btn.append(i,span);menu.append(btn)}document.body.append(menu);
 let ctx=null,forwardCtx=null,forwardLoading=false,infoRequest=0;const pendingRetries=new Set();
 const close=()=>{menu.classList.remove('open');menu.setAttribute('aria-hidden','true')};
 const currentContext=node=>{if(!node)return null;const cid=q('#messageForm [name=conversation_id]')?.value;if(!cid||!node.dataset.messageId)return null;return {id:node.dataset.messageId,cid,body:[...node.querySelectorAll('.message-text')].map(n=>n.innerText).join('\n').trim(),sender:node.querySelector('.message-sender')?.innerText.trim()||q('.chat-identity>b')?.textContent.trim()||lang('Contacto','Contact'),status:node.dataset.messageStatus||'',channel:q('#messages')?.dataset.channelType||'',at:node.dataset.messageAt||'',error:node.dataset.messageError||'',outbox:node.dataset.messageOutbox||'',out:node.classList.contains('out'),media:[...node.querySelectorAll('.message-media [data-media-preview-url],.message-media a')].map(n=>n.dataset.mediaPreviewName||n.textContent.trim()||lang('Archivo adjunto','Attachment'))}};
 const nodeFor=c=>String(q('#messageForm [name=conversation_id]')?.value||'')===String(c?.cid)?q(`#messages [data-message-id="${Number(c?.id)}"]`):null;
 const fresh=c=>currentContext(nodeFor(c))||c;
 const composerQuote=(value,label='')=>{
   const form=q('#messageForm'),box=q('.inbox-compose-quote',form||document);
   if(!form||!box)return;
   form.elements.quote_message_id.value=value;
   box.querySelector('small').textContent=label;
   box.hidden=!value;
 };
 window.ZynkoInboxQuote=composerQuote;
 const getDownloadLinks=c=>[...nodeFor(c)?.querySelectorAll('.message-media [href],.message-media [data-media-preview-url]')||[]]
   .map(el=>(el.getAttribute('href')||el.dataset.mediaPreviewUrl||'').replace(/&download=1$/,''))
   .filter(href=>/^channel-media\.php\?message_id=\d+&index=\d+$/.test(href));
 const allowedReply=node=>node?.dataset.replyable==='1'&&node.dataset.revoked!=='1'
     &&(q('#messageForm[data-threads-public] .composer-send-btn:not(:disabled)')
       ||(['meta_cloud','meta_coexistence'].includes(q('#messages')?.dataset.channelMode)&&q('[data-inbox-window]')?.dataset.status!=='closed'));
 const allowRetry=c=>c.out&&c.status==='failed'&&c.outbox!=='superseded';
 const showMenu=(c,x,y,above)=>{if(!c)return;ctx=c;q('#conversationContextMenu')?.classList.remove('open');
   const node=nodeFor(c),revoked=node?.dataset.revoked==='1';
   q('[data-message-action="copy"]',menu).hidden=revoked||!c.body;
   q('[data-message-action="forward"]',menu).hidden=revoked||c.channel==='threads'||(!c.body&&!c.media.length);
   q('[data-message-action="reply"]',menu).hidden=!allowedReply(node);
   const star=q('[data-message-action="star"]',menu);
   star.hidden=revoked;star.querySelector('b').textContent=node?.dataset.starred==='1'
       ?lang('Quitar destacado','Unstar message'):lang('Destacar mensaje','Star message');
   q('[data-message-action="download"]',menu).hidden=revoked||getDownloadLinks(c).length===0;
   q('[data-message-action="retry"]',menu).hidden=revoked||!allowRetry(c);
   menu.classList.add('open');menu.setAttribute('aria-hidden','false');
   const r=menu.getBoundingClientRect(),pad=9;
   menu.style.left=Math.max(pad,Math.min(x,innerWidth-r.width-pad))+'px';
   const top=y+r.height>innerHeight-pad?(above??y)-r.height-4:y;
   menu.style.top=Math.max(pad,Math.min(top,innerHeight-r.height-pad))+'px';
 };
 const post=async(action,c,extra={})=>{const csrf=q('#messageForm [name=csrf]')?.value;if(!csrf)throw new Error(lang('La sesión del formulario venció.','The form session has expired.'));const fd=new FormData();for(const [key,value] of Object.entries({action,csrf,conversation_id:c?.cid||'',message_id:c?.id||'',...extra}))fd.append(key,String(value));const response=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},credentials:'same-origin',body:fd});let j;try{j=await response.json()}catch(_){throw new Error(lang('Respuesta inválida del servidor.','Invalid server response.'))}return j};
 const publish=m=>{if(m?.id)document.dispatchEvent(new CustomEvent('zynko:realtime',{detail:{event:'message.status',entity_type:'message',entity_id:m.id,data:{conversation_id:m.conversation_id,message_id:m.id,message:m}}}))};
 const errorNotice=e=>showNotify('error',lang('No se pudo completar','Could not complete'),e?.message||lang('Intenta nuevamente.','Try again.'));
 // Presentation-only message details. Statuses are taken from the existing server response.
 const messageInfoTone=status=>({read:'success',delivered:'success',sent:'success',received:'success',failed:'danger',uncertain:'warning',partial:'warning',queued:'neutral',retrying:'neutral',sending:'neutral'})[String(status||'').toLowerCase()]||'neutral';
 const addInfo=(box,label,value,options={})=>{if(value===undefined||value===null||value==='')return;const row=document.createElement('div');row.className='inbox-message-info-row';if(options.kind)row.classList.add('inbox-message-info-row--'+options.kind);const l=document.createElement('small');l.textContent=label;
 const icon=document.createElement('i');
 icon.className='fa-solid fa-'+(options.icon||({[lang('Canal','Channel')]:'comments',[lang('Conexión','Connection')]:'link',[lang('Dirección','Direction')]:'arrow-right-arrow-left',[lang('Origen','Origin')]:'desktop',[lang('Remitente','Sender')]:'user',[lang('Tipo','Type')]:'tag',[lang('Identificador','Message ID')]:'hashtag'})[label]||'circle-info');
 icon.setAttribute('aria-hidden','true');l.prepend(icon);const v=document.createElement('div');v.className='inbox-message-info-value';if(options.kind==='status'){const badge=document.createElement('span');badge.className='inbox-message-status-badge inbox-message-status-badge--'+messageInfoTone(options.status);const dot=document.createElement('span');dot.className='inbox-message-status-dot';dot.setAttribute('aria-hidden','true');const title=document.createElement('span');title.textContent=String(value);badge.append(dot,title);v.append(badge)}else{const b=document.createElement('b');b.textContent=String(value);v.append(b)}row.append(l,v);box.append(row);return row};
 const renderInfo=(c,remote)=>{
   const box=q('#inboxMessageInfoRows'),m=remote.message||{},state=String(remote.status||'');
   box.replaceChildren();
   const channelName=q('#messages')?.dataset.channelLabel||c.channel;
   addInfo(box,lang('Canal','Channel'),remote.channel_name&&remote.channel_name!==channelName?channelName+' · '+remote.channel_name:channelName);
   addInfo(box,lang('Conexión','Connection'),({meta_cloud:'Cloud API',meta_coexistence:'Coexistence',qr_bridge:'QR'})[remote.connection]||remote.connection);
   addInfo(box,lang('Dirección','Direction'),m.direction==='out'?lang('Saliente','Outbound'):lang('Entrante','Inbound'));
   const origin=nodeFor(c)?.querySelector('.inbox-message-source')?.textContent.trim();
   addInfo(box,lang('Origen','Origin'),origin||lang('Sin registro de procedencia','Origin not recorded'));
   addInfo(box,lang('Remitente','Sender'),m.sender_name||m.inbound_name||c.sender);
   addInfo(box,lang('Tipo','Type'),({text:lang('Texto','Text'),media:lang('Adjunto','Attachment'),structured:lang('Estructurado','Structured'),location:lang('Ubicación','Location'),live_location:lang('Ubicación en tiempo real','Live location'),location_unsupported:lang('Ubicación no compatible','Unsupported location'),contacts:lang('Contacto','Contact'),reaction:lang('Reacción','Reaction'),audio:'Audio',video:'Video',image:lang('Imagen','Image'),document:lang('Documento','Document'),template:lang('Plantilla','Template')})[m.type]||m.type);
   addInfo(box,lang('Plantilla','Template'),m.template_name);
   const dateRow=addInfo(box,lang('Fecha y hora local','Local date and time'),m.sent_at,{kind:'date',icon:'calendar-days'});
   const zone=document.createElement('small');zone.textContent=remote.zone||lang('Sin zona registrada','No recorded timezone');
   (dateRow||box).append(zone);
   if(remote.technical_id)box.insertBefore(addInfo(box,lang('Identificador','Message ID'),'#'+remote.technical_id),dateRow||null);
   const title=document.createElement('h3');title.className='inbox-trace-heading';title.textContent=lang('Seguimiento de entrega','Delivery tracking');box.append(title);
   if(remote.events?.length){
     [...remote.events].sort((a,b)=>String(a.time).localeCompare(String(b.time))).forEach(ev=>{const row=addInfo(box,stateLabel(ev.status),ev.time,{kind:'timeline',icon:['read','delivered'].includes(ev.status)?'check-double':ev.status==='sent'?'check':'circle-info'});row?.setAttribute('data-delivery',ev.status);});
   }else addInfo(box,lang('Estado registrado','Recorded status'),m.direction==='out'?stateLabel(state):lang('Recibido','Received'));
   if(remote.delivery_error)addInfo(box,lang('Motivo del error','Failure reason'),remote.delivery_error,{kind:'provider'});
   if(remote.attachments?.length){
     const heading=document.createElement('h3');heading.className='inbox-trace-heading';
     heading.textContent=lang('Estado por adjunto','Status by attachment');box.append(heading);
     for(const file of remote.attachments)addInfo(box,file.name||lang('Adjunto','Attachment'),stateLabel(file.status),
       {kind:'status',icon:'paperclip',status:file.status});
   }
 };
 const openInfo=async c=>{c=fresh(c);if(!c)return;const seq=++infoRequest;
   try{const j=await post('inbox_message_info',c);if(seq!==infoRequest||!nodeFor(c))return;
     if(!j.ok)throw new Error(j.message);renderInfo(fresh(c),j.data||{});ZynkoModal.open(infoModal);
   }catch(e){if(seq===infoRequest)errorNotice(e);}
 };
 const toggleStar=async c=>{
   const node=nodeFor(c);if(!node)return;
   try{
     const result=await post('inbox_message_star',c,{starred:node.dataset.starred==='1'?'0':'1'});
     if(!result.ok)throw new Error(result.message);
     publish({id:c.id,conversation_id:c.cid});
   }catch(e){errorNotice(e);}
 };
 const download=async c=>{
   const links=[...new Set(getDownloadLinks(c))];
   let ref=links[0];
   if(links.length>1){
     const choices=Object.fromEntries(links.map((link,i)=>[String(i),c.media[i]||lang('Adjunto','Attachment')+' '+(i+1)]));
     const selected=await Swal.fire({title:lang('Descargar archivo','Download attachment'),input:'select',inputOptions:choices,showCancelButton:true});
     if(!selected.isConfirmed)return;
     ref=links[Number(selected.value)];
   }
   if(!ref)return;
   const link=document.createElement('a');link.href=ref+'&download=1';link.download='';document.body.append(link);link.click();link.remove();
 };
 const copy=async c=>{if(!c.body)return;try{await navigator.clipboard.writeText(c.body);showNotify('success',lang('Copiado','Copied'),lang('Texto copiado.','Text copied.'))}catch(e){errorNotice(e)}};
 const target=q('#inboxForwardTarget'),forwardSend=q('#inboxForwardSend');
 const updateTarget=()=>{forwardSend.disabled=forwardLoading||!forwardCtx||!target.value};
 const openForward=async c=>{if(forwardLoading)return;c=fresh(c);if(!c||(!c.body&&!c.media.length))return;forwardCtx=c;target.replaceChildren(new Option(lang('Seleccionar conversación…','Select conversation…'),''));const preview=q('#inboxForwardPreview');preview.replaceChildren();if(c.body){const text=document.createElement('div');text.textContent=c.body;preview.append(text)}for(const name of c.media){const file=document.createElement('small');file.textContent='📎 '+name;preview.append(file)}forwardLoading=true;updateTarget();ZynkoModal.open(forwardModal);try{const j=await post('inbox_forward_targets',c);if(!j.ok)throw new Error(j.message);if(!forwardModal.classList.contains('open')||forwardCtx!==c)return;for(const r of j.data?.conversations||[])target.add(new Option(r.label,String(r.id)));if(window.jQuery)jQuery(target).trigger('change.select2');window.ZynkoSearchSelects?.(forwardModal);if(target.options.length===1)showNotify('info',lang('Sin destinos','No destinations'),lang('Abra una conversación conectada antes de reenviar.','Open a connected conversation before forwarding.'));}catch(e){errorNotice(e)}finally{forwardLoading=false;updateTarget()}};
 target.addEventListener('change',updateTarget);
 forwardSend.addEventListener('click',async()=>{if(forwardLoading||!forwardCtx||!target.value)return;const c=forwardCtx,destination=target.value;forwardLoading=true;updateTarget();try{const j=await post('message_send',c,{conversation_id:destination,forward_message_id:c.id,forward_source_conversation_id:c.cid});if(j.data?.message)publish(j.data.message);if(!j.ok){if(j.data?.message){ZynkoModal.close(forwardModal);forwardCtx=null;}throw new Error(j.message)}showNotify('success',lang('Reenvío registrado','Forward registered'),j.message);ZynkoModal.close(forwardModal);forwardCtx=null;}catch(e){errorNotice(e)}finally{forwardLoading=false;updateTarget()}});
 const retry=async c=>{c=fresh(c);if(!c||!allowRetry(c)||pendingRetries.has(c.id))return;pendingRetries.add(c.id);try{const ask=await Swal.fire({title:lang('Reintentar envío','Retry delivery'),text:lang('Se volverá a intentar el mensaje fallido. El sistema comprobará que no exista una entrega previa o incierta.','Retry the failed message. The system will check for prior or uncertain delivery.'),icon:'warning',showCancelButton:true,confirmButtonText:lang('Reintentar','Retry'),cancelButtonText:lang('Cancelar','Cancel')});if(!ask.isConfirmed)return;const j=await post('inbox_message_retry',c);publish(j.data?.original);publish(j.data?.message);if(!j.ok)throw new Error(j.message);showNotify('success',lang('Reintento registrado','Retry registered'),j.message)}catch(e){errorNotice(e)}finally{pendingRetries.delete(c.id)}};
 const run=(action,c)=>{
   if(!c)return;
   if(action==='info')openInfo(c);
   else if(action==='copy')copy(c);
   else if(action==='forward')openForward(c);
   else if(action==='retry')retry(c);
   else if(action==='star')toggleStar(c);
   else if(action==='download')download(c);
   else if(action==='reply'&&allowedReply(nodeFor(c))){
     composerQuote(c.id,c.sender+' · '+(c.body.slice(0,140)||lang('Adjunto','Attachment')));window.ZynkoFocusInboxEditor();
   }
 };
 document.addEventListener('click',e=>{
   const jump=e.target.closest('[data-quote-jump]');
   if(jump){const target=q('#messages [data-message-id="'+Number(jump.dataset.quoteJump)+'"]');
     if(target&&!target.classList.contains('inbox-search-hidden')){target.scrollIntoView({block:'center'});target.classList.add('hash-focus');setTimeout(()=>target.classList.remove('hash-focus'),1400);}
   }
   if(e.target.closest('[data-inbox-clear-quote]')){composerQuote('');window.ZynkoFocusInboxEditor();}
 });
 document.addEventListener('contextmenu',e=>{const el=e.target.closest?.('#messages .message-wrap');if(!el)return;e.preventDefault();e.stopImmediatePropagation();showMenu(currentContext(el),e.clientX,e.clientY)},true);
 document.addEventListener('dblclick',e=>{const el=e.target.closest?.('#messages .message-wrap');if(!el||e.target.closest('button,a'))return;close();openInfo(currentContext(el))});
 document.addEventListener('click',e=>{const b=e.target.closest?.('[data-message-action]');if(b&&menu.contains(b)){const c=ctx;close();run(b.dataset.messageAction,c);return}if(b&&b.closest('#messages')){e.preventDefault();const c=currentContext(b.closest('.message-wrap'));if(b.dataset.messageAction==='menu'){if(menu.classList.contains('open')&&ctx?.id===c?.id){close();return}const r=b.getBoundingClientRect();showMenu(c,r.right-230,r.bottom+4,r.top);if(e.detail===0)menu.querySelector('button:not([hidden])')?.focus();}else{close();run(b.dataset.messageAction,c)}return}close()});
 document.addEventListener('keydown',e=>{if(e.key==='Escape')close();if(menu.classList.contains('open')&&menu.contains(document.activeElement)&&['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();const items=[...menu.querySelectorAll('button:not([hidden])')],i=items.indexOf(document.activeElement);items[(i+(e.key==='ArrowDown'?1:-1)+items.length)%items.length]?.focus()}});
 document.addEventListener('scroll',close,true);window.addEventListener('resize',close);window.addEventListener('blur',close);document.addEventListener('zynko:inbox-conversation-changed',close);
})();

/* Inbox action menu and contact-name modal. Uses existing authenticated contact_update route. */
(()=>{
 const form=document.getElementById('inboxContactNameForm');if(!form)return;
 const menuClose=()=>document.querySelectorAll('.inbox-more-menu[open]').forEach(d=>d.open=false);
 window.ZynkoInboxContactName=(ctx,mode)=>{if(!ctx?.id||!ctx.contact)return;form.elements.contact_id.value=ctx.contact;form.elements.conversation_id.value=ctx.id;form.elements.profile_mode.value=mode;form.elements.name.value=ctx.name||'';document.getElementById('inboxContactNameTitle').textContent=mode==='save'?'Guardar contacto':'Renombrar contacto';window.ZynkoModal.open('#inboxContactNameModal')};
 document.addEventListener('click',e=>{const b=e.target.closest('[data-inbox-contact-action]');if(b){const c=document.querySelector('.chat[data-current-conversation]');if(c)window.ZynkoInboxContactName({id:c.dataset.currentConversation,contact:c.dataset.contactId,name:c.dataset.contactName},b.dataset.inboxContactAction)}if(!e.target.closest('.inbox-more-menu')||e.target.closest('.inbox-more-menu .inbox-menu-option'))menuClose()});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'){const open=document.querySelector('.inbox-more-menu[open]');if(open){menuClose();open.querySelector('summary')?.focus();}}});
 form.addEventListener('submit',async e=>{e.preventDefault();const b=document.querySelector('[form="inboxContactNameForm"]');if(b.disabled)return;b.disabled=true;try{const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:new FormData(form)});const j=await r.json();showNotify(j.ok?'success':'error',j.ok?'Contacto':'Error',j.message);if(j.ok){window.ZynkoModal.close('#inboxContactNameModal');location.reload()}}catch(_){showNotify('error','Contacto','No se pudo guardar el contacto.')}finally{b.disabled=false}});
})();

/* Keep the workspace mounted when its panels change visibility. */
(()=>{
 const layout=()=>document.querySelector('.inbox-layout');
 if(!layout())return;
 const init=window.ZynkoInboxInitial;
 const prefs=init?.prefs??{};
 const preferenceKey=init?.key;
 let expanded=init?.expanded??false;
 let conversation=layout().querySelector('.chat')?.dataset.currentConversation;
 const selectors={list:'.conv-list',chat:'.chat',client:'.info'};
 const scrollPosition=new WeakMap();
 const isPhone=()=>document.body.classList.contains('zynko-phone');
 const show=(name,root)=>{
   if(isPhone())return root.dataset.phoneView===({list:'list',chat:'chat',client:'info'}[name]);
   if(expanded)return name==='chat';
   return !prefs[name];
 };
 const store=()=>{if(preferenceKey)try{localStorage.setItem(preferenceKey,JSON.stringify(prefs))}catch(_){}};
 const setExpanded=value=>{
   expanded=value;
   try{localStorage.setItem(preferenceKey+'.expanded',value?'1':'0')}catch(_){}
 };
 function sync(){
   const root=layout();
   if(!root)return;
   const toolbar=document.querySelector('.inbox-premium-toolbar');
   const scrolls={list:root.querySelector('.conversation-scroll'),chat:root.querySelector('#messages'),client:root.querySelector('.info')};
   const returnScroll=[];
   for(const [name,element] of Object.entries(scrolls)){
     if(!element||isPhone())continue;
     if(!show(name,root)&&element.getClientRects().length)scrollPosition.set(element,element.scrollTop);
     if(show(name,root)&&scrollPosition.has(element)&&!element.getClientRects().length)returnScroll.push(element);
   }
   toolbar?.classList.toggle('inbox-filters-hidden',!!prefs.filters);
   root.classList.toggle('chat-expanded',expanded);
   const recovery=root.querySelector('.inbox-panel-recovery');
   if(recovery)recovery.hidden=Object.keys(selectors).some(name=>show(name,root));
   const reset=document.querySelector('.inbox-distribution-reset');
   if(reset)reset.hidden=!expanded&&!Object.keys(selectors).some(name=>prefs[name]);
   for(const name of Object.keys(selectors)){
     const visible=show(name,root);
     root.classList.toggle('inbox-'+name+'-hidden',!isPhone()&&!visible);
   }
   for(const element of returnScroll)element.scrollTop=scrollPosition.get(element);
   document.querySelectorAll('[data-inbox-toggle]').forEach(button=>{
     const name=button.dataset.inboxToggle;
     const filters=name==='filters';
     const visible=filters?!prefs.filters:show(name,root);
     const title=button.dataset.panelLabel??(filters?zynkoUiLang('filtros','filters'):'Cliente 360°');
     const label=(visible?zynkoUiLang('Ocultar','Hide'):zynkoUiLang('Mostrar','Show'))+' '+title;
     button.setAttribute('aria-expanded',String(visible));
     button.setAttribute('aria-label',label);
     if(button.dataset.zynkoTooltip!==label)button.dataset.zynkoTooltip=label;
     if(filters)button.querySelector('i').className='fa-solid '+(visible?'fa-chevron-up':'fa-chevron-down');
     if(button.dataset.panelGlyph==='client')button.querySelector('i').className='fa-solid '+(visible?'fa-chevron-right':'fa-chevron-left');
     if(button.dataset.panelGlyph==='eye')button.querySelector('i').className='fa-solid '+(visible?'fa-eye':'fa-eye-slash');
     if(button.dataset.panelIcon)button.querySelector('i').className='fa-solid '+(visible?button.dataset.panelIcon:'fa-eye-slash');
   });
   document.querySelectorAll('#chatExpandBtn,[data-chat-expand]').forEach(button=>{
     const compact=button.id==='chatExpandBtn';
     const label=expanded?(compact?zynkoUiLang('Restaurar','Restore'):zynkoUiLang('Restaurar conversación','Restore conversation'))
       :(compact?zynkoUiLang('Expandir','Expand'):zynkoUiLang('Expandir conversación','Expand conversation'));
     const icon=document.createElement('i');
     icon.className='fa-solid '+(expanded?'fa-compress':'fa-expand');
     icon.setAttribute('aria-hidden','true');
     const text=document.createElement('span');
     text.textContent=label;
     button.replaceChildren(icon,text);
     button.setAttribute('aria-expanded',String(expanded));
     button.setAttribute('aria-label',label);
     if(button.dataset.zynkoTooltip!==label)button.dataset.zynkoTooltip=label;
   });
 }
 document.addEventListener('click',event=>{
   const button=event.target.closest('[data-inbox-toggle],[data-inbox-restore],#chatExpandBtn,[data-chat-expand]');
   const root=layout();
   if(!button||!root)return;
   const name=button.dataset.inboxToggle;
   if(button.hasAttribute('data-inbox-restore')){
     setExpanded(false);
     for(const panel of Object.keys(selectors))delete prefs[panel];
     document.querySelector('.inbox-panel-control[data-inbox-toggle="list"]')?.focus({preventScroll:true});
   }else if(name==='filters'){
     prefs.filters=!prefs.filters;
   }else if(!name){
     setExpanded(!expanded);
   }else if(isPhone()){
     if(name==='client')root.querySelector('.phone-info-back')?.click();
     return;
   }else{
     const visible=show(name,root);
     if(expanded)setExpanded(false);
     prefs[name]=visible;
     if(visible&&root.querySelector(selectors[name])?.contains(button)){
       document.querySelector('.inbox-panel-control[data-inbox-toggle="'+name+'"]')?.focus({preventScroll:true});
     }
   }
   store();
   sync();
 });
 document.addEventListener('zynko:inbox-conversation-changed',()=>{
   const next=layout()?.querySelector('.chat')?.dataset.currentConversation;
   if(next&&next!==conversation&&prefs.chat){
     prefs.chat=false;
     store();
   }
   conversation=next;
   sync();
 });
 document.addEventListener('zynko:inbox-phone-view',sync);
 function revealContactAnchor(){
   if(location.hash!=='#contactProfileForm')return;
   const form=document.getElementById('contactProfileForm');
   if(!form)return;
   const details=form.closest('details');
   if(details)details.open=true;
   if(!isPhone()){
     setExpanded(false);
     prefs.client=false;
   }
   sync();
 }
 window.addEventListener('hashchange',revealContactAnchor);
 window.addEventListener('resize',sync);
 sync();
 revealContactAnchor();
})();
/* Dismiss only the active format disclosure, without altering editor selection. */
document.addEventListener('click',event=>{
  const trigger=event.target.closest('[data-client-section]');
  if(!trigger)return;
  requestAnimationFrame(()=>{
    const modal=document.querySelector('#client360DetailsModal.open');
    const section=document.getElementById(trigger.dataset.clientSection);
    if(!modal?.contains(section))return;
    const disclosure=section.closest('details');
    if(disclosure)disclosure.open=true;
    section.scrollIntoView({block:'nearest'});
    const focus=section.querySelector('.select2-selection,input:not([type=hidden]),button,summary');
    if(focus?.getClientRects().length)focus.focus({preventScroll:true});
  });
});
document.addEventListener('click',e=>{document.querySelectorAll('.zynko-rte-toolbar.rte-extra-open').forEach(t=>{if(!t.contains(e.target)){t.classList.remove('rte-extra-open');t.querySelector('.zynko-rte-more')?.setAttribute('aria-expanded','false')}})});
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.zynko-rte-toolbar.rte-extra-open').forEach(t=>{t.classList.remove('rte-extra-open');t.querySelector('.zynko-rte-more')?.setAttribute('aria-expanded','false')})});

/* v051 · Búsqueda local del menú Más. No interfiere con los controladores de acciones. */
(()=>{
  const setup=menu=>{
    if(!menu||menu.dataset.searchReady==='1')return;
    const field=menu.querySelector('.inbox-more-search-input'),clear=menu.querySelector('.inbox-more-search-clear'),empty=menu.querySelector('.inbox-more-empty');
    if(!field)return;menu.dataset.searchReady='1';
    const update=()=>{
      const normalize=value=>value.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase();
      const term=normalize(field.value.trim());let found=0;
      menu.querySelectorAll('button.inbox-menu-option').forEach(button=>{
        const isPhone=document.body.classList.contains('zynko-phone') && window.matchMedia('(max-width:760px)').matches;
        // En teléfono se muestran primero las siete acciones principales; las demás siguen accesibles al buscarlas.
        const isSecondary=Array.from(menu.querySelectorAll('button.inbox-menu-option')).indexOf(button)>=7;
        const match=(!term||normalize(button.textContent).includes(term)) && (!isPhone||!!term||!isSecondary);
        button.hidden=!match;
        // Las reglas antiguas del menú tienen display:flex!important;
        // la propiedad inline important prevalece sin alterar su diseño.
        if(match){button.style.removeProperty('display');found++;}
        else button.style.setProperty('display','none','important');
      });
      if(clear){clear.hidden=!field.value;clear.style.setProperty('display',field.value?'inline-flex':'none','important');}
      if(empty){empty.hidden=found>0;empty.style.setProperty('display',found>0?'none':'block','important');}
    };
    field.addEventListener('input',update);
    clear?.addEventListener('click',()=>{field.value='';update();field.focus()});
    field.addEventListener('keydown',event=>{if(event.key==='Escape'){event.stopPropagation();event.preventDefault();field.value='';update();menu.closest('details')?.removeAttribute('open')}});
    menu.closest('details')?.addEventListener('toggle',event=>{if(event.currentTarget.open){update();}else if(field.value){field.value='';update()}});
    update();
  };
  document.addEventListener('toggle',event=>{if(event.target.matches?.('.inbox-more-menu')&&event.target.open)setup(event.target.querySelector('.inbox-more-options'))},true);
  document.addEventListener('focusin',event=>{if(event.target.matches?.('.inbox-more-search-input'))setup(event.target.closest('.inbox-more-options'))});
  document.querySelectorAll('.inbox-more-options').forEach(setup);
})();

document.addEventListener('click',event=>{
  const trigger=event.target.closest('[data-followup-focus]');
  if(!trigger)return;
  requestAnimationFrame(()=>{
    const form=document.querySelector('#client360DetailsModal.open #followupForm');
    if(!form)return;
    const body=form.closest('.client360-details-body');
    if(body)body.scrollTop+=form.getBoundingClientRect().top-body.getBoundingClientRect().top-8;
    const agent=form.querySelector('#followAgent');
    (agent?.nextElementSibling?.querySelector('.select2-selection')||agent)?.focus({preventScroll:true});
  });
});

/* Menú Más del chat en móvil: ubicarlo respecto a la ventana para evitar el recorte del panel. */
(()=>{
  const isPhone=()=>document.body.classList.contains('zynko-phone')&&matchMedia('(max-width:760px)').matches;
  const position=details=>{
    if(!details?.open||!isPhone())return;
    const trigger=details.querySelector(':scope > summary');
    if(!trigger)return;
    const rect=trigger.getBoundingClientRect();
    const viewport=window.visualViewport;
    const visibleBottom=viewport?viewport.offsetTop+viewport.height:window.innerHeight;
    const visibleTop=viewport?viewport.offsetTop:0;
    const width=Math.min(278,window.innerWidth-24);
    const left=Math.max(12,Math.min(window.innerWidth-width-12,rect.right-width));
    const below=Math.max(0,visibleBottom-rect.bottom-12);
    const above=Math.max(0,rect.top-visibleTop-12);
    const openAbove=below<220&&above>below;
    const height=Math.min(350,Math.max(120,openAbove?above-8:below-8));
    const top=openAbove?Math.max(visibleTop+8,rect.top-height-6):Math.min(visibleBottom-8,rect.bottom+6);
    details.style.setProperty('--zynko-more-left',left+'px');
    details.style.setProperty('--zynko-more-top',top+'px');
    details.style.setProperty('--zynko-more-width',width+'px');
    details.style.setProperty('--zynko-more-height',height+'px');
  };
  document.addEventListener('zynko:phone-menu-open',e=>position(e.target),true);
  window.visualViewport?.addEventListener('resize',()=>document.querySelectorAll('.inbox-more-menu[open]').forEach(position),{passive:true});
  document.addEventListener('toggle',e=>{
    const details=e.target;
    if(!details.matches?.('.inbox-more-menu'))return;
    if(details.open)position(details);
  },true);
  window.addEventListener('resize',()=>document.querySelectorAll('.inbox-more-menu[open]').forEach(position),{passive:true});
  document.addEventListener('scroll',e=>{
    if(!isPhone())return;
    if(e.target.closest?.('.inbox-more-options'))return;
    document.querySelectorAll('.inbox-more-menu[open]').forEach(position);
  },true);
})();


// Cliente 360° — crear y guardar categorías sin recargar ni cerrar el modal padre.
// Se escucha en captura porque la bandeja usa formularios y modales dinámicos.
(()=>{
  let sending=false;
  document.addEventListener('submit',async event=>{
    const form=event.target;
    if(!form||!['categoryForm','contactCategoriesForm'].includes(form.id))return;
    event.preventDefault();event.stopImmediatePropagation();
    if(sending)return;
    sending=true;
    const submit=document.querySelector('button[form="'+form.id+'"]');
    if(submit)submit.disabled=true;
    try{
      const response=await fetch(location.href,{method:'POST',credentials:'same-origin',headers:{'X-ZYNKO-AJAX':'1'},body:new FormData(form)});
      const result=await response.json();
      if(!response.ok||!result.ok){showNotify('error','Categorías',result.message||'No se pudo guardar.');return;}
      if(form.id==='categoryForm'){
        const id=String(result.data?.category_id||'');
        const name=String(result.data?.category_name||form.elements.category_name?.value||'').trim();
        if(id&&name){
          // El selector puede haberse vuelto a crear por la navegación AJAX.
          const select=document.getElementById('client360CategorySelect');
          if(select){
            let option=Array.from(select.options).find(item=>item.value===id);
            if(!option){option=new Option(name,id,false,false);select.add(option);}
            else option.textContent=name;
            if(window.jQuery&&jQuery.fn.select2&&jQuery(select).data('select2'))jQuery(select).trigger('change.select2');
            window.ZynkoRefreshClientCategories?.();
          }
          const filter=document.querySelector('#inboxFilters select[name="category"]');
          if(filter&&!Array.from(filter.options).some(item=>item.value===id))filter.add(new Option(name,id));
        }
        // Permitir crear varias categorías consecutivas sin cerrar este modal ni el de Cliente 360°.
        form.reset();
        const nameField=form.elements.namedItem('category_name');
        if(nameField instanceof HTMLElement)nameField.focus({preventScroll:true});
      }
      showNotify('success','Categorías',result.message||'Cambios guardados.');
      // Guardar categorías no cierra Cliente 360° ni vuelve a cargar la bandeja.
    }catch(error){showNotify('error','Categorías','No se pudo completar la solicitud.');}
    finally{sending=false;if(submit)submit.disabled=false;}
  },true);
})();

// Cliente 360°: selector de categoría de selección única, misma interfaz de Select2
// que Contacto existente en Iniciar conversación. Su dropdown queda dentro del
// bloque Categorías; jamás en la capa del modal ni en la columna de scroll.
(()=>{
  let version=0;
  const getSelect=()=>document.getElementById('client360CategorySelect');
  const setup=()=>{
    const select=getSelect(), field=select?.closest('.client360-category-field');
    if(!select||!field||!window.jQuery||!jQuery.fn.select2)return;
    const $select=jQuery(select);
    if($select.data('select2'))return;
    $select.select2({
      width:'100%',
      minimumResultsForSearch:0,
      dropdownAutoWidth:false,
      dropdownParent:jQuery(field),
      language:{noResults:()=> 'No hay categorías disponibles.'}
    });
    $select.off('select2:select.zynkoCategory').on('select2:select.zynkoCategory',()=>{
      select.dispatchEvent(new Event('change',{bubbles:true}));
    });
  };
  const refresh=async()=>{
    const select=getSelect();if(!select)return;
    setup();
    const current=++version;
    const data=new FormData();data.append('action','contact_categories_list');
    try{
      const response=await fetch(location.href,{method:'POST',credentials:'same-origin',headers:{'X-ZYNKO-AJAX':'1'},body:data});
      const json=await response.json();
      if(!response.ok||!json.ok||!Array.isArray(json.data?.categories))return;
      if(current!==version||select!==getSelect())return;
      const previous=String(select.value||'');
      const categories=json.data.categories;
      select.replaceChildren(new Option('Buscar y seleccionar categoría',''));
      categories.forEach(c=>select.add(new Option(String(c.name),String(c.id))));
      select.value=categories.some(c=>String(c.id)===previous)?previous:'';
      if(window.jQuery&&jQuery(select).data('select2'))jQuery(select).trigger('change.select2');
    }catch(_){/* Conservar las opciones que ya envió PHP si la red falla. */}
  };
  window.ZynkoRefreshClientCategories=refresh;
  document.addEventListener('click',event=>{
    if(event.target.closest?.('[data-open="client360DetailsModal"]')){
      // La navegación AJAX puede sustituir el HTML del modal por uno nuevo.
      setup();refresh();
    }
    const remove=event.target.closest?.('.client360-category-remove');
    if(remove?.closest('#contactCategoriesForm'))remove.closest('.client360-category-chip')?.remove();
  });
  document.addEventListener('change',event=>{
    if(event.target?.id!=='client360CategorySelect')return;
    const select=event.target,form=select.closest('#contactCategoriesForm');
    const list=form?.querySelector('#client360CategoryChips'),id=select.value;
    if(!list||!id)return;
    if(!Array.from(list.children).some(el=>el.dataset.categoryId===id)){
      const label=select.selectedOptions[0]?.textContent?.trim()||id;
      const chip=document.createElement('span');chip.className='client360-category-chip';chip.dataset.categoryId=id;const tag=document.createElement('i');tag.className='fa-solid fa-tag';tag.setAttribute('aria-hidden','true');chip.append(tag);
      const title=document.createElement('span');title.textContent=label;
      const remove=document.createElement('button');remove.type='button';remove.className='client360-category-remove';
      remove.setAttribute('aria-label','Quitar categoría '+label);remove.title='Quitar categoría';
      const icon=document.createElement('i');icon.className='fa-solid fa-xmark';icon.setAttribute('aria-hidden','true');remove.appendChild(icon);
      const input=document.createElement('input');input.type='hidden';input.name='categories[]';input.value=id;
      chip.append(title,remove,input);list.appendChild(chip);
    }
    select.value='';
    if(window.jQuery&&jQuery(select).data('select2'))jQuery(select).trigger('change.select2');
  });
  // Also initialize on a direct URL entry when the modal is already present.
  setup();
})();

document.querySelectorAll('.plan-promotion-form').forEach(form=>form.addEventListener('submit',async event=>{
  event.preventDefault();
  const button=form.querySelector('[type=submit]');
  if(button.disabled)return;
  button.disabled=true;
  try{
    const result=await post(new FormData(form));
    showNotify(result.ok?'success':'error','Promoción',result.message);
    if(result.ok)location.reload();
  }catch(error){showNotify('error','Promoción',error.message||'No se pudo guardar la promoción.');}
  finally{button.disabled=false;}
}));

;(()=>{
 let previous;
 document.addEventListener('click',event=>{
   const button=event.target.closest('[data-fold-editor]');
   if(!button)return;
   const chat=button.closest('.chat');
   const form=chat?.querySelector('#messageForm'),bar=chat?.querySelector('#composerClosed'),box=chat?.querySelector('#messages');
   if(!form||!bar||!box)return;
   const top=box.scrollTop,end=box.scrollHeight-top-box.clientHeight<24,hide=!form.hidden;
   if(hide)previous={top,end};
   bar.hidden=!hide;
   form.hidden=hide;
   if(hide)bar.querySelector('button').focus({preventScroll:true});
   else{
     window.ZynkoFocusInboxEditor({form});
     if(!form.contains(document.activeElement))form.querySelector('[data-fold-editor]').focus({preventScroll:true});
   }
   box.scrollTop=!hide&&previous&&!previous.end&&top===previous.after?previous.top:end?box.scrollHeight:top;
   if(hide)previous.after=box.scrollTop;
 });
 document.addEventListener('submit',event=>{
   if(event.target.id==='messageForm'&&event.target.hidden){event.preventDefault();event.stopImmediatePropagation();}
 },true);
})();

// Company policy is edited only by authorized administrators. No provider calls for previews.
(()=>{
 const form=document.getElementById('attentionForm');
 const post=async fd=>{
  const response=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});
  const result=await response.json();
  showNotify(result.ok?'success':'error',result.message);
  return result;
 };
 const fail=()=>showNotify('error',zynkoUiLang('No se pudo completar la acción','Could not complete the action'));
 document.getElementById('mediaPolicyForm')?.addEventListener('submit',async event=>{
  event.preventDefault();
  try{await post(new FormData(event.currentTarget))}catch{fail()}
 });
 if(form){
  const scope=form.elements.scope,change=()=>{
   const url=new URL(location.href);
   url.searchParams.set('policy_channel',scope.value);
   url.hash='attention-policy';
   location.assign(url);
  };
  if(window.jQuery)jQuery(scope).on('change',change);else scope.addEventListener('change',change);
  form.addEventListener('reset',()=>setTimeout(()=>window.jQuery?.(form).find('select').trigger('change.select2'),0));
  form.addEventListener('submit',async e=>{
   e.preventDefault();
   if(form.dataset.busy)return;
   const op=e.submitter?.value||'simulate',fd=new FormData(form);
   fd.set('operation',op);
   form.dataset.busy='1';
   try{
    const result=await post(fd);
    form.querySelector('output').textContent=result.message;
    if(result.ok&&op!=='simulate')change();
   }catch{fail()}finally{delete form.dataset.busy}
  });
 }
 document.addEventListener('click',async e=>{
  const button=e.target.closest('[data-attention-op]');
  if(!button||button.disabled)return;
  const chat=document.querySelector('.chat[data-current-conversation]'),csrf=document.querySelector('#contactProfileForm [name=csrf]');
  if(!chat||!csrf)return;
  const op=button.dataset.attentionOp,fd=new FormData();
  fd.set('csrf',csrf.value);fd.set('conversation_id',chat.dataset.currentConversation);
  fd.set('action',op==='profile'?'identity_refresh':'attention_hold');fd.set('operation',op);
  button.disabled=true;
  try{
   const result=await post(fd);
   if(!result.ok||!button.isConnected)return;
   if(op==='profile'){document.dispatchEvent(new Event('zynko:page-request'));return}
   renderAttention(button,result.data);
  }catch{fail()}finally{button.disabled=false}
 });
})();

document.addEventListener('input',event=>{
 if(!event.target.matches('[data-agent-search]'))return;
 const picker=event.target.closest('.agent-picker'),term=event.target.value.trim().toLowerCase();
 for(const row of picker.querySelectorAll('.agent-option'))row.hidden=!row.textContent.toLowerCase().includes(term);
 picker.querySelector('[data-no-agent]').hidden=!!picker.querySelector('.agent-option:not([hidden])');
});

function refreshFollowupAvailability(select){
  if(select?.id!=='followAgent')return;
  const form=select.form;
  const statuses=JSON.parse(select.dataset.followupAvailability||'{}')[select.value]||{};
  const sender=form.elements.whatsapp_sender;
  if(sender){
    sender.closest('.field').hidden=!statuses.sender;
    sender.disabled=!statuses.sender;
    sender.replaceChildren();
    if(statuses.sender)sender.add(new Option(statuses.sender.name,statuses.sender.id));
  }
  for(const medium of ['email','whatsapp']){
    const input=form.elements['notify_'+medium],hint=form.querySelector('[data-followup-reason="'+medium+'"]');
    if(!input||!hint)continue;
    const reason=statuses[medium]??medium+'_config';
    input.disabled=Boolean(reason);
    if(input.disabled)input.checked=false;
    hint.hidden=!reason;
    const enabled=hint.parentElement.querySelector("[data-followup-enabled]");
    if(enabled)enabled.hidden=Boolean(reason);
    hint.textContent=reason.endsWith('_recipient')?hint.dataset.recipient:hint.dataset.config;
  }
}
document.addEventListener('change',event=>refreshFollowupAvailability(event.target));
window.jQuery?.(document).on('select2:select','#followAgent',function(){refreshFollowupAvailability(this);});

document.querySelectorAll('.mail-center-form').forEach(form=>{
 const method=form.elements.method;
 if(method){
   const sync=()=>form.querySelectorAll('[data-mail-method]').forEach(field=>{
     field.hidden=field.dataset.mailMethod!==method.value;
     field.querySelector('input,select').disabled=field.hidden;
   });
   method.addEventListener('change',sync);
   if(window.jQuery)window.jQuery(method).on('change.mailCenter',sync);
   sync();
 }
 form.addEventListener('submit',async event=>{
   event.preventDefault();
   const button=event.submitter||form.querySelector('[type=submit]');
   if(!button||button.disabled)return;
   button.disabled=true;
   try{
     const response=await zynkoAuthenticatedFetch('?page=email',{method:'POST',body:new FormData(form),headers:{'X-ZYNKO-AJAX':'1'}});
     const result=await response.json();
     showNotify(result.ok?'success':'error',zynkoUiLang('Correo electrónico','Email'),result.message);
     if(result.ok){setTimeout(()=>location.reload(),850);return;}
   }catch(error){showNotify('error',zynkoUiLang('Correo electrónico','Email'),error.message);}
   button.disabled=false;
 });
});
