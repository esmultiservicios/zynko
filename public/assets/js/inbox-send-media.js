(() => {
  const t = zynkoUiLang;
  const form = () => document.getElementById('messageForm');
  const wideFormat=matchMedia('(min-width:1300px)');
  function syncFormat(target){
    const toggle=target?.querySelector('[data-compose-format]');
    if(!toggle)return;
    const open=target.dataset.formatChoice?target.dataset.formatChoice==='open':wideFormat.matches;
    target.classList.toggle('compose-format-open',open);
    toggle.setAttribute('aria-expanded',String(open));
  }
  const categories = {
    image:[ 'fa-image','Imágenes','Images' ], video:[ 'fa-video','Videos','Videos' ],
    audio:[ 'fa-headphones','Audio','Audio' ], document:[ 'fa-file-lines','Documentos','Documents' ],
    camera:[ 'fa-camera','Cámara','Camera' ], record:[ 'fa-microphone','Grabar audio','Record audio' ],
    location:[ 'fa-location-dot','Ubicación','Location' ], contacts:[ 'fa-address-card','Contacto','Contact' ]
  };
  let active;
  const pending = new Map();
  const keyOf = target => target.elements.conversation_id.value;
  const modal = document.createElement('div');
  modal.className = 'modal-shell';
  modal.id = 'inboxShareModal';
  modal.setAttribute('aria-hidden','true');
  modal.setAttribute('data-zynko-viewport','');
  modal.innerHTML = '<div class="modal-card inbox-share" role="dialog" aria-modal="true" aria-labelledby="inboxShareTitle">'
    +'<div class="modal-head"><div class="modal-title-with-icon"><span class="modal-title-icon inbox-share-icon"></span><span class="modal-title-copy"><b id="inboxShareTitle"></b><small></small></span></div></div>'
    +'<div class="modal-body inbox-share-body"></div><footer class="modal-foot inbox-share-actions"></footer></div>';
  document.body.append(modal);
  const get = selector => modal.querySelector(selector);
  const body = get('.inbox-share-body'), footer = get('footer');
  function button(icon, label, fn, color='soft') {
    const node = document.createElement('button');
    node.type='button'; node.className=color;
    node.innerHTML='<i aria-hidden="true" class="fa-solid '+icon+'"></i> ';
    node.append(label); node.addEventListener('click',fn);
    return node;
  }
  function stopInputs(state) {
    state.stream?.getTracks().forEach(track=>track.stop());
    state.stream=null;
    cancelAnimationFrame(state.frame);
    if(state.audio)void state.audio.close().catch(()=>{});
    state.audio=null;
  }
  function cleanup() {
    if(!active)return;
    const state=active;
    active=null;
    state.cancelUpload?.();
    if(state.recorder&&state.recorder.state!=='inactive')state.recorder.stop();
    stopInputs(state);
    body.replaceChildren(); footer.replaceChildren();
    if(modal.dataset.presentation!=='modal'){
      modal.hidden=true;
      modal.classList.remove('open');
      modal.setAttribute('aria-hidden','true');
      document.body.append(modal);
    }
    state.trigger?.setAttribute('aria-expanded','false');
    if(state.inline&&state.form.isConnected){
      state.form.classList.remove('inbox-recording');
      window.ZynkoFocusInboxEditor?.();
    }
  }
  const close = () => {if(modal.dataset.presentation==='modal')window.ZynkoModal.close(modal); cleanup();};
  new MutationObserver(()=>{
    if(modal.dataset.presentation==='modal'&&!modal.classList.contains('open'))cleanup();
  }).observe(modal,{attributes:true,attributeFilter:['class']});
  new MutationObserver(()=>{
    if(active&&!active.form.isConnected)close();
    const current=form();
    restoreDraft(current);
    if(current&&!current.dataset.formatInitialized){
      current.dataset.formatInitialized='1';
      syncFormat(current);
    }
    const mic=current?.querySelector('[data-inbox-record]');
    if(mic) {
      const hidden = !recordType(capabilities(current));
      if(mic.hidden!==hidden)mic.hidden=hidden;
    }
  }).observe(document.body,{childList:true,subtree:true});
  addEventListener('pagehide',cleanup);
  document.addEventListener('zynko:session-ended',()=>{pending.clear();close();});

  const capabilities = target => JSON.parse(target.dataset.sendMedia||'{}');
  const fileKey = file => JSON.stringify([file.name,file.size,file.lastModified,file.type]);
  const recorded = target => new Set(JSON.parse(target.dataset.recordedFiles||'[]'));
  const draftStates=new WeakMap(),fileIds=new WeakMap();
  const draftForm=target=>target?.hasAttribute('data-private-drafts')&&Object.keys(capabilities(target).formats||{}).length;
  function draftRequest(target,operation,data=new FormData()){
    data.set('action','inbox_composer_draft');data.set('operation',operation);
    data.set('conversation_id',target.elements.conversation_id.value);data.set('csrf',target.elements.csrf.value);
    const loadingFiles=operation==='save'&&[...data.keys()].some(key=>key.startsWith('draft_files['));
    return zynkoAuthenticatedFetch('?page=inbox',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:data,keepalive:operation==='discard'},
      loadingFiles?uploadTransport(target,true):undefined);
  }
  async function readDraft(target,operation,data){
    const response=await draftRequest(target,operation,data),result=await response.json();
    if(!result.ok)throw Error(result.message);
    return result.data;
  }
  const discardKey=target=>'zynko.inbox.discard.'+target.dataset.draftScope;
  function queuedDiscards(target){
    try{
      return (JSON.parse(localStorage.getItem(discardKey(target))||'[]')||[])
        .filter(item=>item.until>Date.now());
    }catch{return [];}
  }
  function updateDiscard(target,mutation,remove=false){
    try{
      const queue=queuedDiscards(target).filter(item=>item.id!==mutation.id);
      if(!remove)queue.push(mutation);
      if(queue.length)localStorage.setItem(discardKey(target),JSON.stringify(queue));
      else localStorage.removeItem(discardKey(target));
    }catch{}
  }
  async function transmitDiscard(target,mutation){
    const data=new FormData();
    data.set('discard',mutation.operation);data.set('mutation_id',mutation.id);
    const draft=await readDraft(target,'discard',data);
    updateDiscard(target,mutation,true);
    return draft;
  }
  function applyDraftState(state,draft){
    state.revision=draft.revision;state.existing=new Set(draft.files.map(asset=>asset.id));state.text=draft.text||'';
  }
  function draftAsset(target,id,operation){
    const data=new FormData();data.set('file_id',id);
    return draftRequest(target,operation,data);
  }
  function restoreDraft(target){
    if(!draftForm(target)||draftStates.has(target))return;
    const state={revision:'',existing:new Set(),timer:0};
    draftStates.set(target,state);
    target.dataset.recoveringAttachments='1';
    state.chain=(async()=>{
      for(const mutation of queuedDiscards(target))await transmitDiscard(target,mutation);
      const draft=await readDraft(target,'read');
      applyDraftState(state,draft);
      if(state.changed||!target.isConnected)return;
      const field=target.querySelector('#messageInput');
      if(!field.value&&state.text){field.value=state.text;field.zynkoRender?.();}
      if(!draft.files.length)return;
      const entries=await Promise.all(draft.files.map(async asset=>{
        const response=await draftAsset(target,asset.id,'file');
        if(!response.ok||response.headers.get('Content-Type')!==asset.mime)throw Error();
        const file=new File([await response.blob()],asset.name,{type:asset.mime});
        fileIds.set(file,asset.id);return [file,asset.recorded];
      }));
      const input=target.querySelector('#chatFile');
      if(!target.isConnected||state.changed||input.files.length)return;
      const transfer=new DataTransfer(),voices=[];
      for(const [file,voice] of entries){transfer.items.add(file);if(voice)voices.push(fileKey(file));}
      input.files=transfer.files;
      // DataTransfer may expose a different File wrapper after assignment.
      [...input.files].forEach((file,index)=>fileIds.set(file,draft.files[index].id));
      target.dataset.recordedFiles=JSON.stringify(voices);
      window.ZynkoInboxMedia?.fileState();
    })().catch(()=>{
      state.unavailable=true;
    }).finally(()=>{delete target.dataset.recoveringAttachments;});
  }
  function discardDraft(target,operation){
    restoreDraft(target);
    const state=draftStates.get(target);
    if(!state)return;
    state.changed=true;
    clearTimeout(state.timer);
    if(!operation)return;
    const mutation={id:crypto.randomUUID().replaceAll('-',''),operation,until:Date.now()+86400000};
    updateDiscard(target,mutation);
    // Start immediately so navigating or closing cannot cancel the mutation.
    const request=transmitDiscard(target,mutation).then(draft=>({draft}),error=>({error}));
    state.chain=state.chain.catch(()=>{}).then(async()=>{
      const result=await request;
      if(result.error){
        state.unavailable=true;
        showNotify('warning',t('Descarte pendiente','Discard pending'),t('ZYNKO volverá a intentar el descarte al abrir el hilo.','ZYNKO will retry the discard when the thread opens.'));
      }else{
        state.unavailable=false;
        applyDraftState(state,result.draft);
      }
    });
  }
  function saveDraft(target){
    restoreDraft(target);
    const state=draftStates.get(target);
    if(!state)return Promise.resolve('');
    clearTimeout(state.timer);
    const files=[...target.querySelector('#chatFile').files],voices=recorded(target);
    const draftText=target.querySelector('#messageInput').value;
    const data=new FormData();
    for(const [index,file] of files.entries()){
      if(!fileIds.has(file))fileIds.set(file,crypto.randomUUID().replaceAll('-',''));
      const id=fileIds.get(file);
      data.append('file_ids[]',id);
      if(voices.has(fileKey(file)))data.append('recorded_indexes[]',String(index));
    }
    const ids=data.getAll('file_ids[]');
    const task=state.chain.catch(()=>{}).then(async()=>{
      if(state.unavailable)throw Error(t('No se pudo recuperar el borrador.','Draft could not be recovered.'));
      if(draftText===(state.text||'')&&ids.length===state.existing.size&&ids.every(id=>state.existing.has(id)))return state.revision;
      if(!ids.length&&!state.revision)return '';
      data.set('revision',state.revision);
      data.set('draft_text',draftText);
      files.forEach((file,index)=>{if(!state.existing.has(ids[index]))data.set('draft_files['+index+']',file);});
      const saved=await readDraft(target,'save',data);
      applyDraftState(state,saved);
      return state.revision;
    });
    state.chain=task;
    return task;
  }
  function scheduleDraft(target){
    restoreDraft(target);
    const state=draftStates.get(target);
    if(!state)return;
    state.changed=true;
    clearTimeout(state.timer);
    state.timer=setTimeout(()=>{void saveDraft(target)
      .catch(error=>showNotify('warning',t('Borrador sin guardar','Draft not saved'),error.message));},200);
  }
  function kindFor(file,caps) {
    const ext=file.name.split('.').at(-1)?.toLowerCase();
    return Object.keys(caps.formats||{}).find(kind=>Object.entries(caps.formats[kind]).some(([mime,extension])=>
      mime===file.type||((!file.type||file.type==='application/octet-stream')&&extension===ext)));
  }
  function stage(files,voice=false,target=form()) {
    if(!target||target.dataset.sending==='1'||document.querySelector('[data-inbox-window]')?.dataset.status==='closed')return false;
    const caps=capabilities(target),input=target.querySelector('#chatFile');
    const previous=[...input.files],keys=new Set(previous.map(fileKey));
    const added=files.filter(file=>{const key=fileKey(file);if(keys.has(key))return false;keys.add(key);return true;});
    if(!added.length)return false;
    const joined=[...previous,...added];
    if(joined.length>caps.maxFiles||joined.reduce((sum,file)=>sum+file.size,0)>caps.maxTotal||
      added.some(file=>{const kind=kindFor(file,caps);return !kind||!file.size||file.size>(kind==='image'?caps.maxImageBytes:caps.maxBytes);})){
      showNotify('error',t('Adjuntos no preparados','Attachments could not be prepared'),
        t('Revisa los formatos y el límite de archivos de este canal.','Check the supported formats and attachment limits for this channel.'));
      return false;
    }
    const transfer=new DataTransfer();
    joined.forEach(file=>transfer.items.add(file));
    input.files=transfer.files;
    const voices=recorded(target);
    if(voice)added.forEach(file=>voices.add(fileKey(file)));
    target.dataset.recordedFiles=JSON.stringify([...voices]);
    input.dispatchEvent(new Event('change',{bubbles:true}));
    return true;
  }
  function uploadTransport(target,preparing=false) {
    const box=target.querySelector('[data-compose-upload]');
    return (url,options)=>new Promise((resolve,reject)=>{
      const xhr=new XMLHttpRequest();
      const progress=box.querySelector('progress'),status=box.querySelector('[role=status]'),cancel=box.querySelector('button');
      box.hidden=false;progress.value=0;cancel.hidden=false;
      status.textContent=t('Cargando adjuntos…','Uploading attachments…');
      xhr.open('POST',url);xhr.timeout=120000;
      for(const [name,value] of options.headers||[])xhr.setRequestHeader(name,value);
      cancel.onclick=()=>xhr.abort();
      xhr.upload.onprogress=event=>{if(event.lengthComputable)progress.value=event.loaded/event.total;};
      xhr.upload.onload=()=>{
        cancel.hidden=true;progress.removeAttribute('value');
        status.textContent=preparing?t('Guardando el borrador…','Saving the draft…'):
          t('Confirmando el registro del envío…','Confirming the send record…');
      };
      function clean(){box.hidden=true;cancel.onclick=null;}
      xhr.onload=()=>{
        clean();
        const headers=new Headers();
        for(const line of xhr.getAllResponseHeaders().trim().split(/\r?\n/)){
          const colon=line.indexOf(':');if(colon>0)headers.append(line.slice(0,colon),line.slice(colon+1).trim());
        }
        resolve(new Response(xhr.responseText,{status:xhr.status,headers}));
      };
      xhr.onerror=xhr.ontimeout=xhr.onabort=()=>{clean();reject(new Error('upload'));};
      xhr.send(options.body);
    });
  }
  window.ZynkoComposeFiles={
    kindFor,recorded:(target,file)=>recorded(target).has(fileKey(file)),
    removeVoice:(target,file)=>{if(!file)return;const voices=recorded(target);voices.delete(fileKey(file));target.dataset.recordedFiles=JSON.stringify([...voices]);discardDraft(target,fileIds.get(file));},
    dropAll:(target,operation='all')=>{target.querySelector('#chatFile').value='';delete target.dataset.recordedFiles;window.ZynkoInboxMedia.fileState();discardDraft(target,operation);},
    hasDraft:target=>Boolean(draftStates.get(target)?.revision),
    restoreDraft,scheduleDraft,saveDraft,
    retainIds:(target,files)=>[...target.querySelector('#chatFile').files].forEach((file,index)=>{
      const id=fileIds.get(files[index]);if(id)fileIds.set(file,id);
    }),
    clearDraft:target=>{const state=draftStates.get(target);if(state){clearTimeout(state.timer);draftStates.delete(target);}},
    uploadTransport,
  };
  document.addEventListener('change',event=>{if(event.target.id==='chatFile')scheduleDraft(event.target.form);});
  document.addEventListener('input',event=>{
    const target=event.target.closest?.('#messageForm');
    if(target&&(target.querySelector('#chatFile')?.files.length||draftStates.get(target)?.revision)
      &&event.target.closest('#messageInput,.zynko-rte-editor'))scheduleDraft(target);
  });
  document.addEventListener('paste',event=>{
    const target=event.target.closest?.('#messageForm');
    const files=[...(event.clipboardData?.files||[])];
    if(!target||!files.length)return;
    if(stage(files,false,target)&&!event.clipboardData.getData('text/plain'))event.preventDefault();
  },true);
  document.addEventListener('dragover',event=>{
    const target=event.target.closest?.('#messageForm');
    if(!target||!event.dataTransfer?.types.includes('Files'))return;
    event.preventDefault();
    event.dataTransfer.dropEffect='copy';
  });
  document.addEventListener('drop',event=>{
    const target=event.target.closest?.('#messageForm');
    if(!target||!event.dataTransfer?.files.length)return;
    event.preventDefault();
    stage([...event.dataTransfer.files],false,target);
  });
  function recordType(caps) {
    if(!navigator.mediaDevices?.getUserMedia||!window.MediaRecorder)return '';
    return ['audio/ogg;codecs=opus','audio/mp4;codecs=mp4a.40.2','audio/mp4'].find(mime=>
      caps.formats?.audio?.[mime.split(';')[0]]&&MediaRecorder.isTypeSupported(mime))||'';
  }
  function present(mode){
    if(modal.dataset.presentation===mode&&!modal.hidden&&modal.classList.contains('open'))return;
    if(modal.dataset.presentation==='modal'&&modal.classList.contains('open'))ZynkoModal.close(modal);
    modal.dataset.presentation=mode;
    modal.hidden=false;
    const card=get('.inbox-share');
    if(mode==='modal')card.setAttribute('aria-modal','true');
    else card.removeAttribute('aria-modal');
    modal.setAttribute('aria-hidden','false');
    modal.style.removeProperty('top');modal.style.removeProperty('left');
    modal.style.removeProperty('max-height');modal.style.removeProperty('max-width');
    if(mode==='modal'){
      modal.className='modal-shell';
      document.body.append(modal);
      ZynkoModal.open(modal,active.trigger);
      return;
    }
    modal.className=mode==='inline'?'inbox-record-panel open':'composer-popover open';
    (mode==='inline'?active.form.querySelector('[data-compose-recording]'):document.body).append(modal);
  }
  function panel(action,title,subtitle='') {
    const [icon] = categories[action]||['fa-paperclip'];
    get('.inbox-share-icon').className='modal-title-icon inbox-share-icon tone-'+action;
    get('.inbox-share-icon').innerHTML='<i aria-hidden="true" class="fa-solid '+icon+'"></i>';
    get('#inboxShareTitle').textContent=title;
    get('.modal-head small').textContent=subtitle;
    get('.modal-head .modal-close')?.remove();
    get('.modal-head output')?.remove();
    modal.classList.remove('is-capturing');
    const dismiss=button('fa-xmark','',close,'modal-close');
    dismiss.setAttribute('aria-label',t('Cerrar','Close'));
    dismiss.dataset.zynkoWindow='close';
    dismiss.dataset.zynkoTooltip=dismiss.getAttribute('aria-label');
    if(!active.inline)get('.modal-head').append(dismiss);
    body.replaceChildren(); footer.replaceChildren();
  }
  const labelFor = action => t(...categories[action].slice(1));
  const cancel = () => button('fa-xmark',t('Cancelar','Cancel'),close);
  function open(trigger,record=false) {
    const target=form();
    if(!target||target.dataset.sending==='1')return;
    if(document.querySelector('[data-inbox-window]')?.dataset.status==='closed'&&!pending.has(keyOf(target))){
      showNotify('warning',t('Ventana de atención cerrada','Service window closed'),
        t('Use una plantilla aprobada para continuar.','Use an approved template to continue.'));
      return;
    }
    close();
    active={form:target,caps:capabilities(target),trigger,inline:record};
    const saved=pending.get(keyOf(target));
    if(saved?.structured){structured(saved.action,saved);return;}
    if(record){void recorder();return;}
    menu();
  }
  function menu() {
    const {caps}=active;
    present('popover');
    active.trigger.setAttribute('aria-expanded','true');
    panel('attach',t('Compartir contenido','Share content'),[document.getElementById('messages')?.dataset.channelLabel,t('Archivos y multimedia','Files and media')].filter(Boolean).join(' · '));
    const grid=document.createElement('div');grid.className='inbox-share-grid';
    const options=Object.keys(caps.formats);
    if(caps.formats.image&&navigator.mediaDevices?.getUserMedia)options.push('camera');
    if(recordType(caps))options.push('record');
    if(caps.location)options.push('location');
    if(caps.contacts)options.push('contacts');
    for(const action of options) {
      const tile=button(categories[action][0],labelFor(action),()=>{
        if(action==='camera')void camera();
        else if(action==='record')void recorder();
        else if(action==='location'||action==='contacts')structured(action);
        else choose(action);
      },'inbox-share-tile tone-'+action);
      grid.append(tile);
    }
    body.append(grid);
    window.ZynkoPositionComposerPopover(modal,active.trigger);
    grid.querySelector('button')?.focus({preventScroll:true});
  }
  function withinLimits(files,action) {
    const caps=active.caps;
    const max=action==='image'||action==='camera'?caps.maxImageBytes:caps.maxBytes;
    if(files.length<=caps.maxFiles&&files.reduce((total,file)=>total+file.size,0)<=caps.maxTotal
       &&files.every(file=>file.size>0&&file.size<=max))return true;
    const mib=value=>(value/1048576).toFixed(2);
    showNotify('error',t('Límite de adjuntos','Attachment limit'),
      t('Máximo '+caps.maxFiles+' archivos, '+mib(max)+' MiB por archivo y '+mib(caps.maxTotal)+' MiB por solicitud.',
        'Up to '+caps.maxFiles+' files, '+mib(max)+' MiB per file and '+mib(caps.maxTotal)+' MiB per request.'));
    return false;
  }
  function choose(action) {
    const owner=active;
    const pick=owner.form.querySelector('#chatFile');
    const picker=pick.cloneNode();
    picker.removeAttribute('id');
    picker.dataset.sharePicker=action;
    picker.multiple=owner.caps.maxFiles>1;
    picker.accept=Object.entries(owner.caps.formats[action]).flatMap(([mime,extension])=>[mime,'.'+extension]).join(',');
    picker.addEventListener('cancel',()=>{picker.remove();if(active===owner)get('.tone-'+action)?.focus({preventScroll:true});},{once:true});
    picker.addEventListener('change',()=>{
      picker.remove();
      if(active!==owner||!picker.files.length)return;
      const files=[...picker.files];
      if(!withinLimits(files,action))return;
      stage(files);
      close();
    });
    body.append(picker);
    picker.click();
  }
  async function submit(owner,content,send) {
    if(active!==owner||!owner.form.isConnected||owner.form.dataset.sending==='1')return;
    send.disabled=true;
    const progress=document.createElement('progress');progress.max=1;
    progress.setAttribute('aria-label',t('Progreso de carga','Upload progress'));
    const status=document.createElement('small');status.setAttribute('role','status');
    status.textContent=t('Preparando envío…','Preparing to send…');
    body.append(progress,status);
    pending.set(keyOf(owner.form),content);
    content.transport=(target,options)=>new Promise((resolve,reject)=>{
      const xhr=new XMLHttpRequest();
      xhr.open('POST',target);
      xhr.timeout=120000;
      owner.cancelUpload=()=>xhr.abort();
      for(const [name,value] of options.headers||[])xhr.setRequestHeader(name,value);
      xhr.upload.onprogress=event=>{
        if(event.lengthComputable)progress.value=event.loaded/event.total;
        status.textContent=t('Cargando archivo…','Uploading file…');
      };
      xhr.upload.onload=()=>{
        owner.cancelUpload=null;
        progress.removeAttribute('value');
        status.textContent=t('Esperando resultado del envío…','Waiting for delivery result…');
      };
      xhr.onload=()=>{
        owner.cancelUpload=null;
        const headers=new Headers();
        for(const line of xhr.getAllResponseHeaders().trim().split(/\r?\n/)){
          const colon=line.indexOf(':');
          if(colon>0)headers.append(line.slice(0,colon),line.slice(colon+1).trim());
        }
        resolve(new Response(xhr.responseText,{status:xhr.status,headers}));
      };
      xhr.onerror=xhr.ontimeout=xhr.onabort=()=>reject(new Error('upload'));
      xhr.send(options.body);
    });
    try{
      const saved=await window.ZynkoSendInboxContent(owner.form,content);
      if(saved){
        pending.delete(keyOf(owner.form));
        if(active===owner){close();window.ZynkoFocusInboxEditor({form:owner.form,automatic:true});}
      }else if(active===owner){
        if(content.rejected){pending.delete(keyOf(owner.form));delete content.id;}
        structured(content.action,content);
      }
    }finally{send.disabled=false;}
  }
  function structured(action,retry) {
    present('modal');
    const owner=active;
    panel(action,labelFor(action),action==='location'?t('Compartir un punto fijo','Share a fixed point'):t('Compartir una ficha de contacto','Share a contact card'));
    function field(es,en,value){
      const label=document.createElement('label');label.textContent=t(es,en);
      const input=document.createElement('input');input.type='text';input.value=value??'';input.readOnly=Boolean(retry?.id);
      label.append(input);body.append(label);return input;
    }
    const coordinates=action==='location';
    const first=coordinates?field('Latitud','Latitude',retry?.structured.latitude):field('Nombre','Name',retry?.structured.name);
    const second=coordinates?field('Longitud','Longitude',retry?.structured.longitude):field('Teléfono internacional','International phone',retry?.structured.phone);
    if(coordinates&&!retry?.id&&navigator.geolocation&&isSecureContext)body.append(button('fa-location-crosshairs',t('Usar mi ubicación','Use my location'),()=>{
      navigator.geolocation.getCurrentPosition(({coords})=>{
        if(active===owner){first.value=String(coords.latitude);second.value=String(coords.longitude);}
      },()=>showNotify('warning',labelFor(action),t('No se pudo acceder a la ubicación.','Could not access location.')),{timeout:12000});
    }));
    const send=button('fa-paper-plane',retry?.id?t('Consultar o reintentar','Check or retry'):t('Enviar','Send'),()=>{
      if(!first.value.trim()||!second.value.trim())return;
      const payload=coordinates?{kind:action,latitude:Number(first.value),longitude:Number(second.value)}
        :{kind:action,name:first.value.trim(),phone:second.value.trim()};
      if(coordinates&&(!Number.isFinite(payload.latitude)||!Number.isFinite(payload.longitude)||Math.abs(payload.latitude)>90||Math.abs(payload.longitude)>180)){
        showNotify('error',labelFor(action),t('Revise las coordenadas.','Check the coordinates.'));return;
      }
      if(!coordinates&&(!/^\+[1-9]\d{6,14}$/.test(payload.phone)||payload.name.length>120)){
        showNotify('error',labelFor(action),t('Ingrese un nombre y un teléfono internacional.','Enter a name and international phone.'));return;
      }
      void submit(owner,retry?.id?retry:{action,structured:payload,files:[],comment:''},send);
    },'primary');
    footer.append(cancel(),send);
  }
  async function device(owner, constraints) {
    try{
      const stream=await navigator.mediaDevices.getUserMedia(constraints);
      if(active!==owner){stream.getTracks().forEach(track=>track.stop());return null;}
      owner.stream=stream;return stream;
    }catch(_){
      if(active===owner){
        showNotify('warning',t('Acceso al dispositivo','Device access'),t('Revise el permiso y la disponibilidad del dispositivo.','Check device permissions and availability.'));
        menu();
      }
      return null;
    }
  }
  async function camera() {
    present('modal');
    const owner=active;
    panel('camera',labelFor('camera'),t('Vista previa de la cámara','Camera preview'));
    footer.append(cancel());
    const stream=await device(owner,{video:{facingMode:{ideal:'environment'},width:{ideal:1280}},audio:false});
    if(!stream||active!==owner)return;
    const video=document.createElement('video');video.autoplay=true;video.playsInline=true;video.muted=true;video.srcObject=stream;
    body.append(video);
    footer.append(button('fa-camera',t('Capturar','Capture'),()=>{
      if(!video.videoWidth)return;
      const frame=document.createElement('canvas');frame.width=video.videoWidth;frame.height=video.videoHeight;
      frame.getContext('2d').drawImage(video,0,0);
      stopInputs(owner);
      frame.toBlob(blob=>{
        if(active!==owner)return;
        if(!blob){menu();return;}
        const files=[new File([blob],'captura.jpg',{type:'image/jpeg'})];
        if(withinLimits(files,'camera'))stage(files);
        close();
      },'image/jpeg',0.9);
    },'primary'));
  }
  async function recorder() {
    const owner=active, mime=recordType(owner.caps);
    if(!mime)return;
    present('inline');
    owner.inline=true;owner.form.classList.add('inbox-recording');
    panel('record',t('Permiso del micrófono','Microphone access'));
    footer.append(cancel());
    const stream=await device(owner,{audio:true,video:false});
    if(!stream||active!==owner)return;
    const chunks=[];
    let size=0,segment=performance.now(),elapsed=0;
    try {
      const recording=new MediaRecorder(stream,{mimeType:mime,audioBitsPerSecond:64000});
      owner.recorder=recording;
      const wave=document.createElement('canvas');wave.width=440;wave.height=64;
      wave.setAttribute('aria-hidden','true');
      const timer=document.createElement('output');
      modal.classList.add('is-capturing');get('.modal-head').append(timer);body.append(wave);
      const audio=window.AudioContext?new AudioContext():null;
      owner.audio=audio;
      const analyser=audio?.createAnalyser();
      if(analyser){audio.createMediaStreamSource(stream).connect(analyser);void audio.resume().catch(()=>{});}
      const samples=new Uint8Array(analyser?.fftSize||0);
      const peaks=new Float32Array(64);
      const duration=()=>elapsed+(recording.state==='recording'?performance.now()-segment:0);
      function tick(){
        const seconds=Math.floor(duration()/1000);
        timer.textContent=String(Math.floor(seconds/60)).padStart(2,'0')+':'+String(seconds%60).padStart(2,'0');
        if(analyser&&recording.state==='recording'){
          analyser.getByteTimeDomainData(samples);
          const stride=Math.floor(samples.length/peaks.length);
          for(let i=0;i<peaks.length;i++){
            let peak=0;
            for(let j=0;j<stride;j++)peak=Math.max(peak,Math.abs(samples[i*stride+j]-128)/128);
            peaks[i]=peak;
          }
          window.ZynkoDrawAudioWave(wave,peaks);
        }
        owner.frame=requestAnimationFrame(tick);
      }
      recording.ondataavailable=event=>{
        if(!event.data.size)return;
        size+=event.data.size;
        if(size<=owner.caps.maxBytes)chunks.push(event.data);
        if(size>owner.caps.maxBytes&&recording.state!=='inactive')recording.stop();
      };
      recording.onstop=()=>{
        stopInputs(owner);
        if(active!==owner)return;
        if(size>owner.caps.maxBytes||!chunks.length){
          showNotify('warning',labelFor('record'),t('La grabación está vacía o supera el límite.','The recording is empty or exceeds the limit.'));
          close();return;
        }
        const type=mime.split(';')[0], ext=owner.caps.formats.audio[type];
        const file=new File(chunks,'grabacion.'+ext,{type});
        stage([file],true);
        close();
      };
      recording.onerror=()=>{stopInputs(owner);close();showNotify('error',labelFor('record'),t('No se pudo grabar el audio.','Audio could not be recorded.'));};
      const pause=button('fa-pause',t('Pausar','Pause'),()=>{
        if(recording.state==='recording'){
          elapsed=duration();recording.pause();get('#inboxShareTitle').textContent=t('Grabación en pausa','Recording paused');pause.innerHTML='<i class="fa-solid fa-play"></i> '+t('Continuar','Resume');
        }else if(recording.state==='paused'){
          segment=performance.now();recording.resume();get('#inboxShareTitle').textContent=t('Grabando audio','Recording audio');pause.innerHTML='<i class="fa-solid fa-pause"></i> '+t('Pausar','Pause');
        }
      });
      footer.replaceChildren(button('fa-trash',t('Descartar','Discard'),close,'danger'),pause,
        button('fa-stop',t('Detener','Stop'),()=>{if(recording.state!=='inactive')recording.stop();},'primary'));
      get('#inboxShareTitle').textContent=t('Grabando audio','Recording audio');
      recording.start(500);segment=performance.now();tick();
    }catch(_){
      stopInputs(owner);close();
      showNotify('error',labelFor('record'),t('El navegador no pudo iniciar la grabación.','The browser could not start recording.'));
    }
  }
  document.addEventListener('click',event=>{
    const more=event.target.closest('[data-compose-more]');
    const expanded=form()?.querySelector('[data-compose-more][aria-expanded=true]');
    if(more){
      const opening=more.getAttribute('aria-expanded')!=='true';
      more.setAttribute('aria-expanded',String(opening));
      if(opening)more.nextElementSibling.querySelector('button')?.focus({preventScroll:true});
      return;
    }
    if(expanded&&!expanded.nextElementSibling.contains(event.target))expanded.setAttribute('aria-expanded','false');
    const format=event.target.closest('[data-compose-format]');
    if(format){
      const target=format.form;const opening=!target.classList.contains('compose-format-open');
      target.dataset.formatChoice=opening?'open':'closed';
      syncFormat(target);
      if(expanded){expanded.setAttribute('aria-expanded','false');expanded.focus({preventScroll:true});}
      return;
    }
    if(event.target.closest('[data-compose-summary]')){document.getElementById('nivoSummaryBtn')?.click();return;}
    if(event.target.closest('[data-compose-note]')){
      requestAnimationFrame(()=>{
        const form=document.querySelector('#client360DetailsModal.open #noteForm');
        if(!form)return;
        form.closest('details').open=true;
        form.querySelector('[contenteditable],textarea')?.focus();
      });
    }
    if(active?.inline&&event.target.closest('[data-fold-editor]')){close();return;}
    if(event.target.closest('[data-compose-remove-all]')){
      if(form()?.dataset.sending!=='1')window.ZynkoComposeFiles.dropAll(form());
      return;
    }
    const discard=event.target.closest('[data-compose-discard]');
    if(discard&&discard.form.dataset.sending!=='1'){
      const target=discard.form,field=target.querySelector('#messageInput');
      field.value='';field.zynkoRender?.();
      target.querySelector('#quickReplyId').value='';
      window.ZynkoInboxQuote?.('','');
      window.ZynkoComposeFiles.dropAll(target,'draft');
      window.ZynkoFocusInboxEditor?.({form:target});
      return;
    }
    const trigger=event.target.closest('#attachBtn,[data-inbox-record],[data-compose-image],[data-compose-document]');
    if(trigger?.matches('[data-compose-image],[data-compose-document]')){
      const format=trigger.hasAttribute('data-compose-image')?'image':'document';
      event.preventDefault();open(trigger);
      if(active?.caps.formats[format])choose(format);
      return;
    }
    if(trigger){event.preventDefault();if(active?.trigger===trigger&&modal.dataset.presentation==='popover'){close();return;}open(trigger,trigger.hasAttribute('data-inbox-record'));}
  });
  document.addEventListener('pointerdown',event=>{
    if(active&&modal.dataset.presentation==='popover'&&!modal.contains(event.target)&&!active.trigger.contains(event.target))close();
  });
  document.addEventListener('keydown',event=>{
    const more=form()?.querySelector('[data-compose-more][aria-expanded=true]');
    if(event.key==='Escape'&&more){
      event.preventDefault();event.stopImmediatePropagation();
      more.setAttribute('aria-expanded','false');more.focus({preventScroll:true});return;
    }
    if(event.key!=='Escape'||!active||modal.dataset.presentation!=='popover')return;
    event.preventDefault();event.stopImmediatePropagation();
    const trigger=active.trigger;close();trigger.focus({preventScroll:true});
  },true);
  window.addEventListener('resize',()=>{
    if(active&&modal.dataset.presentation==='popover')window.ZynkoPositionComposerPopover(modal,active.trigger);
  });
  const viewport=window.visualViewport;
  function fitComposer(){
    const root=document.documentElement;
    const editing=document.activeElement?.closest('#messageForm .zynko-rte-editor,#messageForm #messageInput');
    const constrained=editing&&matchMedia('(max-width:900px)').matches&&viewport?.scale===1
      &&innerHeight-viewport.height>95;
    if(constrained)root.style.setProperty('--inbox-visible-height',Math.floor(viewport.height)+'px');
    else root.style.removeProperty('--inbox-visible-height');
    root.toggleAttribute('data-inbox-short-viewport',Boolean(constrained&&viewport.height<=540));
  }
  viewport?.addEventListener('resize',fitComposer,{passive:true});
  document.addEventListener('focusin',fitComposer);
  document.addEventListener('focusout',()=>requestAnimationFrame(fitComposer));
  wideFormat.addEventListener('change',()=>syncFormat(form()));
  syncFormat(form());
  restoreDraft(form());
  const mic=form()?.querySelector('[data-inbox-record]');
  if(mic)mic.hidden=!recordType(capabilities(form()));
})();
