(() => {
  const t = zynkoUiLang;
  const form = () => document.getElementById('messageForm');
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
    state.urls.forEach(URL.revokeObjectURL);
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
    const mic=current?.querySelector('[data-inbox-record]');
    if(mic) {
      const hidden = !recordType(capabilities(current));
      if(mic.hidden!==hidden)mic.hidden=hidden;
    }
  }).observe(document.body,{childList:true,subtree:true});
  addEventListener('pagehide',cleanup);
  document.addEventListener('zynko:session-ended',()=>{pending.clear();close();});

  const capabilities = target => JSON.parse(target.dataset.sendMedia||'{}');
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
    (mode==='inline'?active.form.querySelector('.composer-line'):document.body).append(modal);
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
    if(!active.inline)get('.modal-head').append(dismiss);
    active.urls.splice(0).forEach(URL.revokeObjectURL);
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
    active={form:target,caps:capabilities(target),urls:[],trigger,inline:record};
    const saved=pending.get(keyOf(target));
    if(saved){active.inline=saved.action==='record';if(saved.structured)structured(saved.action,saved);else preview(saved);return;}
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
      preview({files,comment:''},action);
    });
    body.append(picker);
    picker.click();
  }
  function url(file) {
    const local=URL.createObjectURL(file);
    active.urls.push(local);
    return local;
  }
  function preview(content,action=content.action||'audio') {
    content.action=action;
    const owner=active;
    if(action==='record'){
      present('inline');
      owner.inline=true;owner.form.classList.add('inbox-recording');
      panel('record',t('Nota de voz','Voice note'),t('Lista para enviar','Ready to send'));
      window.ZynkoPreviewRecording(body,url(content.files[0]));
      footer.append(button('fa-trash',t('Descartar','Discard'),close,'danger'),
        button('fa-rotate',t('Volver a grabar','Record again'),()=>void recorder()),
        button('fa-paper-plane',content.id?t('Consultar o reintentar','Check or retry'):t('Enviar','Send'),e=>submit(owner,content,e.currentTarget),'primary'));
      return;
    }
    present('modal');
    panel(action,t('Vista previa del envío','Send preview'),labelFor(action));
    for(const [index,file] of content.files.entries()){
      const card=document.createElement('section');card.className='inbox-share-file';
      const local=url(file);
      let media;
      if(action==='image'||action==='camera'){
        media=document.createElement('img');media.alt=file.name;
        const zoom=button('fa-magnifying-glass-plus',t('Zoom','Zoom'),()=>media.classList.toggle('is-zoomed'));
        card.append(zoom);
      }else if(action==='audio'||action==='video'||action==='record'){
        media=document.createElement(action==='video'?'video':'audio');media.controls=true;media.preload='metadata';
      }else if(file.type==='application/pdf'||/\.pdf$/i.test(file.name)){
        media=document.createElement('iframe');media.title=file.name;media.setAttribute('sandbox','');
      }
      if(media){media.src=local;card.prepend(media);}
      const meta=document.createElement('small');meta.textContent=file.name+' · '+(file.size/1048576).toFixed(2)+' MB';
      if(media?.matches('video,audio'))media.addEventListener('loadedmetadata',()=>{
        if(Number.isFinite(media.duration)){
          const length=Math.floor(media.duration);
          meta.textContent+=' · '+Math.floor(length/60)+':'+String(length%60).padStart(2,'0');
        }
      },{once:true});
      card.append(meta);
      if(!content.id)card.append(button('fa-trash',t('Quitar','Remove'),()=>{
        content.files.splice(index,1);
        if(!content.files.length)menu();else preview(content);
      }));
      body.append(card);
    }
    const comment=document.createElement('textarea');
    comment.placeholder=t('Agregar un comentario…','Add a comment…');
    comment.setAttribute('aria-label',comment.placeholder);
    comment.rows=2;comment.value=content.comment;comment.readOnly=Boolean(content.id);
    comment.addEventListener('input',()=>content.comment=comment.value);
    body.append(comment);
    const send=button('fa-paper-plane',content.id?t('Consultar o reintentar','Check or retry'):t('Enviar','Send'),()=>submit(owner,content,send),'primary');
    footer.append(cancel(),send);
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
        if(content.structured)structured(content.action,content);
        else preview(content);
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
        if(withinLimits(files,'camera'))preview({files,comment:''},'camera');
        else menu();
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
        preview({files:[new File(chunks,'grabacion.'+ext,{type})],comment:''},'record');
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
    if(active?.inline&&event.target.closest('[data-fold-editor]')){close();return;}
    const trigger=event.target.closest('#attachBtn,[data-inbox-record]');
    if(trigger){event.preventDefault();if(active?.trigger===trigger&&modal.dataset.presentation==='popover'){close();return;}open(trigger,trigger.hasAttribute('data-inbox-record'));}
  });
  document.addEventListener('pointerdown',event=>{
    if(active&&modal.dataset.presentation==='popover'&&!modal.contains(event.target)&&!active.trigger.contains(event.target))close();
  });
  document.addEventListener('keydown',event=>{
    if(event.key!=='Escape'||!active||modal.dataset.presentation!=='popover')return;
    event.preventDefault();event.stopImmediatePropagation();
    const trigger=active.trigger;close();trigger.focus({preventScroll:true});
  },true);
  window.addEventListener('resize',()=>{
    if(active&&modal.dataset.presentation==='popover')window.ZynkoPositionComposerPopover(modal,active.trigger);
  });
  const mic=form()?.querySelector('[data-inbox-record]');
  if(mic)mic.hidden=!recordType(capabilities(form()));
})();
