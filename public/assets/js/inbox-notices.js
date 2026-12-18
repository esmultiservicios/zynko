(()=>{
  const scope=document.querySelector('meta[name=zynko-inbox-scope]')?.content;
  const csrf=document.querySelector('meta[name=zynko-identity-csrf]')?.content;
  if(!scope||!csrf)return;
  const t=zynkoUiLang;
  const valid=notice=>notice?.scope===scope&&/^\d+$/.test(notice.conversation)&&/^\d+$/.test(notice.message);
  const headers={'X-ZYNKO-AJAX':'1'};
  const context=async(notice,delivery)=>{
    const params=new URLSearchParams({page:'inbox',conversation:notice.conversation,notification_context:notice.message,notice_scope:scope});
    if(delivery)params.set('notice_delivery',delivery);
    const result=await fetch('?'+params,{headers,cache:'no-store'});
    if(!result.ok)throw new Error(t('La notificación ya no está disponible para esta sesión.','This notification is no longer available to this session.'));
    return (await result.json()).data;
  };
  const post=async(notice,fields)=>{
    const body=new FormData();
    for(const [name,value] of Object.entries({csrf,conversation_id:notice.conversation,notice_scope:scope,notice_message:notice.message,...fields}))body.set(name,value);
    const response=await zynkoAuthenticatedFetch('?page=inbox',{method:'POST',headers,body});
    return {...await response.json(),httpStatus:response.status};
  };
  const changed=()=>document.dispatchEvent(new Event('zynko:inbox-notice-changed'));
  const element=(tag,value,css)=>{
    const node=document.createElement(tag);
    node.textContent=value;
    if(css)node.className=css;
    return node;
  };
  const actionButton=(label,icon,css)=>{
    const btn=element('button','',css);
    const glyph=element('i','','fa-solid fa-'+icon);
    glyph.setAttribute('aria-hidden','true');
    btn.type='button';btn.append(glyph,document.createTextNode(' '+label));
    return btn;
  };
  const open=async notice=>{
    const onInbox=new URLSearchParams(location.search).get('page')==='inbox'&&window.ZynkoInboxNavigate;
    const url=new URL(onInbox?location.href:'?page=inbox',location.href);
    url.searchParams.set('conversation',notice.conversation);
    if(onInbox)await window.ZynkoInboxNavigate(url.href,true);
    else location.assign(url);
  };
  const markRead=async notice=>{
    const result=await post(notice,{action:'conversation_mark_state',conversation_action:'read'});
    if(!result.ok)throw new Error(result.message);
    changed();
  };
  const active=new Set();
  const drafts=new Map();
  const panel=async(notice,chat,id)=>{
    const draft=drafts.get(id)||{body:'',pending:false};
    const form=element('form','','inbox-notice-response');
    const preview=element('blockquote',chat.preview||t('Mensaje con contenido adjunto.','Message with an attachment.'));
    if(chat.sent_at){
      const time=element('time',chat.sent_at.slice(11,16));
      time.title=chat.sent_at;
      time.dateTime=chat.sent_utc?chat.sent_utc.replace(' ','T')+'Z':chat.sent_at.replace(' ','T');
      preview.append(time);
    }
    const input=element('textarea','');
    input.rows=2;input.maxLength=4000;input.name='body';input.value=draft.body;
    input.dataset.messageFormat='';
    input.zynkoQuickReplies=chat.quick_replies||[];
    input.placeholder=t('Escribir respuesta…','Write a reply…');
    input.setAttribute('aria-label',t('Respuesta rápida','Quick reply'));
    const row=element('div','','inbox-notice-compose');
    const replyLabel=element('label',t('Respuesta rápida','Quick reply'));
    input.id='inbox-notice-reply';replyLabel.htmlFor=input.id;
    row.append(replyLabel,input);row.hidden=!chat.can_reply;
    const send=actionButton(t('Enviar','Send'),'paper-plane','primary');
    send.type='submit';send.hidden=!chat.can_reply;
    const read=actionButton(t('Marcar leído','Mark as read'),'check-double','secondary-action');
    const go=actionButton(t('Abrir chat','Open chat'),'up-right-from-square','secondary-action');
    const actions=element('div','','inbox-notice-actions');
    const status=element('p',chat.can_reply?'':t('Esta conversación no admite una respuesta rápida.','This conversation is unavailable for a quick reply.'),'inbox-notice-result');
    status.setAttribute('role','status');
    actions.append(read,go,send);
    form.append(element('p',t('Mensaje recibido','Incoming message'),'inbox-notice-eyebrow'),preview,row,status,actions);
    let busy=false,terminal=false,closeButton=null;
    const closeReply=()=>{if(Swal.getPopup()?.contains(form))Swal.close();};
    const editor=()=>row.querySelector('.zynko-rte-editor');
    const lock=()=>{
      const locked=busy||draft.pending||terminal;
      if(editor())editor().contentEditable=String(!locked);
      input.readOnly=locked;
      row.querySelectorAll('button,select').forEach(control=>control.disabled=locked);
      send.disabled=busy||terminal;
      if(terminal)send.hidden=true;
      read.disabled=busy;
      go.disabled=busy;
      if(closeButton)closeButton.disabled=busy;
    };
    input.addEventListener('input',()=>{
      if(busy||terminal||draft.pending)return;
      draft.body=input.value;
      if(draft.body.trim())drafts.set(id,draft);
      else drafts.delete(id);
    });
    read.addEventListener('click',async()=>{
      read.disabled=true;
      try{await markRead(notice);closeReply();showNotify('success',t('Bandeja','Inbox'),t('Conversación marcada como leída.','Conversation marked as read.'));}
      catch(error){showNotify('error',t('Bandeja','Inbox'),error.message);read.disabled=false;}
    });
    go.addEventListener('click',()=>{closeReply();void open(notice);});
    form.addEventListener('keydown',event=>{
      if(event.key==='Enter'&&event.ctrlKey&&!event.isComposing&&chat.can_reply&&!send.disabled){
        event.preventDefault();form.requestSubmit(send);
      }
    });
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      if(busy||terminal||!chat.can_reply||window.ZynkoSession?.ended)return;
      const body=(draft.pending?draft.body:input.value).trim();
      if(!body){editor()?.focus();return;}
      draft.body=body;draft.pending=true;drafts.set(id,draft);
      busy=true;lock();
      status.textContent='';
      const feedback=showNotify('loading',t('Enviando mensaje…','Sending message…'),t('Procesando su respuesta.','Processing your reply.'));
      try{
        const result=await post(notice,{action:'message_send',body});
        if(window.ZynkoSession?.ended){feedback.dismiss();return;}
        const sent=result.data?.message;
        if(!sent){
          if(result.ok===false&&result.httpStatus<500)draft.pending=false;
          throw new Error(result.message||t('No se pudo confirmar el envío.','Could not confirm the send.'));
        }
        changed();
        if(result.data.already_registered&&sent.body!==body){
          terminal=true;
          status.textContent=t('Ya se registró otra respuesta a este aviso. Abra el chat para continuar.','Another reply to this alert is already on record. Open the chat to continue.');
          feedback.update('warning',t('Respuesta previa','Previous reply'),status.textContent);
          return;
        }
        if(!result.ok||['failed','uncertain','partial'].includes(sent.status)){
          terminal=true;
          status.textContent=t('La respuesta quedó registrada. Abra el chat para revisar su estado antes de reintentar.','The reply was recorded. Open the chat to check its status before retrying.');
          feedback.update('error',t('Revise el envío','Check the send'),status.textContent);
          return;
        }
        if(!result.data.already_registered&&['sent','delivered','read'].includes(sent.status))window.ZynkoInboxNotices?.sent(sent.id);
        drafts.delete(id);
        closeReply();
        feedback.update('success',t('Respuesta registrada','Reply accepted'),
          ['sent','delivered','read'].includes(sent.status)
            ? t('Envío confirmado para ','Send confirmed for ')+(chat.contact_name||chat.channel_name)+'.'
            : t('El mensaje está en cola. Consulte su estado en el chat.','The message is queued. Check its status in the chat.'));
      }catch(error){
        status.textContent=draft.pending
          ?t('Reintente la misma respuesta para confirmar el resultado.','Retry the same reply to confirm the result.')
          :error.message;
        feedback.update('error',t('No se pudo completar el envío','Could not complete the send'),status.textContent);
      }finally{
        busy=false;lock();
        if(form.isConnected&&!draft.pending&&!terminal&&!window.ZynkoSession?.ended)editor()?.focus({preventScroll:true});
      }
    });
    return Swal.fire({title:chat.contact_name||t('Nuevo mensaje','New message'),html:form,closeOnly:true,stack:true,
      showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,
      customClass:{popup:'inbox-notice-popup'},workspace:{icon:'fa-solid fa-comments',subtitle:chat.channel_label||chat.channel_name},
      didOpen:popup=>{
        closeButton=popup.querySelector('.zynko-workspace-close');
        popup.addEventListener('keydown',event=>{
          if(event.key==='Escape'&&!busy&&!popup.querySelector('.zy-symbols:popover-open')){
            event.preventDefault();closeReply();
          }
        });
        requestAnimationFrame(()=>{
          if(!form.isConnected)return;
          const area=editor();
          if(chat.can_reply&&area){
            area.setAttribute('aria-label',replyLabel.textContent);
            const toolbar=row.querySelector('.zynko-rte-toolbar');
            area.after(toolbar);
            const emoji=actionButton('','face-smile','inbox-notice-emoji');
            emoji.title=t('Emojis','Emoji');emoji.setAttribute('aria-label',emoji.title);
            emoji.setAttribute('aria-expanded','false');
            emoji.addEventListener('pointerdown',event=>event.preventDefault());
            emoji.addEventListener('click',async()=>{
              try{const picker=await import('./emoji-picker.js?v=190');await picker.openEmojiPicker(emoji,input,scope.replace(':','-'));}
              catch(_){showNotify('error',emoji.title,t('No se pudo abrir el selector.','Could not open the picker.'));}
            });
            toolbar.prepend(emoji,element('kbd','Ctrl + Enter','inbox-notice-shortcut'));
          }
          lock();(chat.can_reply?(area||input):go).focus({preventScroll:true});
        });
      }});
  };
  document.addEventListener('zynko:session-ended',()=>{
    drafts.clear();
    if(Swal.getPopup()?.querySelector('.inbox-notice-response'))Swal.close();
  });
  const handle=async(notice,action)=>{
    if(!valid(notice)){
      if(notice?.scope&&notice.scope!==scope)showNotify('warning',t('Bandeja','Inbox'),t('El aviso pertenece a otra sesión.','This alert belongs to another session.'));
      return;
    }
    const id=notice.conversation+':'+notice.message;
    if(action==='reply'&&active.size)return;
    if(action==='reply')active.add(id);
    try{
      if(notice.message==='0'){await open(notice);return;}
      const chat=await context(notice);
      if(action==='open'){await open(notice);return;}
      if(action==='read'){
        await markRead(notice);
        showNotify('success',t('Bandeja','Inbox'),t('Conversación marcada como leída.','Conversation marked as read.'));
        return;
      }
      if(action==='reply')await panel(notice,chat,id);
    }catch(error){showNotify('error',t('Bandeja','Inbox'),error.message);}
    finally{if(action==='reply')active.delete(id);}
  };
  navigator.serviceWorker?.addEventListener('message',event=>{
    if(event.data?.type==='zynko-inbox-notice-scope'){
      event.ports[0]?.postMessage(event.data.scope===scope&&!window.ZynkoSession?.ended);
      return;
    }
    if(event.data?.type==='zynko-inbox-notice')void handle(event.data,event.data.action);
  });
  const initial=new URL(location.href);
  if(initial.searchParams.has('notice')){
    const notice={scope:initial.searchParams.get('notice_scope'),conversation:initial.searchParams.get('notice_conversation'),message:initial.searchParams.get('notice_message')};
    const action=initial.searchParams.get('notice');
    for(const key of ['notice','notice_scope','notice_conversation','notice_message'])initial.searchParams.delete(key);
    history.replaceState(history.state,'',initial);
    handle(notice,action);
  }
  let registration;
  window.ZynkoInboxNotices={
    scope,
    prepare(){
      registration??=navigator.serviceWorker?.register('inbox-notification-worker.js').catch(()=>null);
      return registration;
    },
    async show(title,options,notice){
      const worker=await this.prepare();
      if(worker?.active){
        const actions=notice.message==='0'?[]:[
          {action:'reply',title:t('Responder','Reply')},
          {action:'read',title:t('Marcar como leído','Mark as read')},
          {action:'open',title:t('Abrir conversación','Open conversation')}
        ].slice(0,Notification.maxActions??3);
        try{await worker.showNotification(title,{...options,actions,data:notice});return;}catch(_){}
      }
      const alert=new Notification(title,options);
      alert.onclick=()=>{
        window.focus();alert.close();
        if(notice.message==='0'){location.assign('?page=inbox&conversation='+notice.conversation);return;}
        void handle(notice,'open');
      };
    }
  };
  const prefsKey='inbox.alerts';
  const cacheKey='zynko.inbox.alertPrefs.'+scope;
  const activeKey='zynko.inbox.reading.'+scope;
  const tabId=crypto.randomUUID?.()||Math.random().toString(36);
  const seenKey='zynko.inbox.alertLedger.'+scope;
  const fields=['desktop','incoming','sent','handoff','active'];
  const soundKinds=['incoming','sent','handoff'];
  const defaults='012';
  const form=document.querySelector('#browserAlertSettings');
  const storeGet=key=>{try{return localStorage.getItem(key)}catch{return null}};
  const storeSet=(key,value)=>{try{localStorage.setItem(key,value)}catch{}};
  const validPrefs=value=>/^[01]{5}:(?:100|[1-9]?[0-9])(?::[0-5]{3})?$/.test(value||'');
  let saved=window.ZYNKO_UI_PREFS?.[prefsKey];
  const legacy=(storeGet('zynko.inbox.desktopNotifications')==='1'?'1':'0')
    +(storeGet('zynko.inbox.notificationSound')==='0'?'0':'1')+'010:65';
  const decode=value=>Object.fromEntries([...fields.map((key,i)=>[key,value[i]==='1']),['volume',Number(value.split(':')[1])],['sounds',value.split(':')[2]||defaults]]);
  const settings=()=>decode(validPrefs(saved)?saved:legacy);
  const notificationIcon=new URL('assets/img/favicon.svg',location.href).href;
  const permission=()=>isSecureContext&&'Notification' in window?Notification.permission:'unsupported';
  let audio, stopped=false, cursor=null, timer, fetching=false;
  const enableAudio=()=>{
    if(!window.AudioContext)return;
    try{
      audio??=new AudioContext();
      return audio.resume().catch(()=>{});
    }catch{}
  };
  const samples=new Map();
  let currentSound;
  const loadSound=id=>{
    if(!samples.has(id)){
      samples.set(id,fetch('assets/audio/notifications/'+id+'.wav').then(response=>{
        if(!response.ok)throw Error('Sound unavailable');
        return response.arrayBuffer();
      }).then(bytes=>audio.decodeAudioData(bytes)).catch(error=>{
        samples.delete(id);
        throw error;
      }));
    }
    return samples.get(id);
  };
  const play=async(volume,kind,selection=settings().sounds,preview=false)=>{
    if(audio?.state!=='running'||!volume||stopped)return false;
    const id=selection[soundKinds.indexOf(kind)];
    if(!/^[0-5]$/.test(id))return false;
    try{
      const buffer=await loadSound(id);
      const playExclusive=async()=>{
        if(stopped||audio.state!=='running'||currentSound)return false;
        const source=audio.createBufferSource();
        const gain=audio.createGain();
        source.buffer=buffer;
        gain.gain.value=volume/100;
        source.connect(gain).connect(audio.destination);
        currentSound=source;
        try{
          await new Promise(resolve=>{
            source.onended=resolve;
            source.start();
          });
          return true;
        }finally{
          currentSound=null;
          source.disconnect();
          gain.disconnect();
        }
      };
      return await (navigator.locks
        ?navigator.locks.request('zynko-notification-audio',{ifAvailable:preview},lock=>lock?playExclusive():false)
        :playExclusive());
    }catch{return false}
  };
  document.addEventListener('pointerdown',()=>{const p=settings();if(p.incoming||p.sent||p.handoff)enableAudio()},{passive:true});
  document.addEventListener('keydown',event=>{if(event.isTrusted&&(settings().incoming||settings().sent||settings().handoff))enableAudio()});
  const claim=async(id,show)=>{
    const run=async()=>{
      if(stopped||window.ZynkoSession?.ended)return;
      let ledger={};
      try{ledger=JSON.parse(storeGet(seenKey)||'{}')}catch{}
      const now=Date.now();
      if(now-Number(ledger[id]||0)<900000)return;
      const retained=Object.fromEntries(Object.entries(ledger).filter(([,at])=>now-at<900000).slice(-511));
      storeSet(seenKey,JSON.stringify({...retained,[id]:now}));
      await show();
    };
    // Browsers without Web Locks still use persistent event IDs and notification tags.
    try{await (navigator.locks?navigator.locks.request(seenKey,run):run())}catch{}
  };
  const readConversation=()=>{
    const chat=document.querySelector('.chat[data-current-conversation]');
    const messages=chat?.querySelector('#messages');
    return !document.hidden&&document.hasFocus()&&messages?.clientHeight&&
      messages.scrollHeight-messages.clientHeight-messages.scrollTop<64?chat.dataset.currentConversation:null;
  };
  let lastReading=null;
  const recordReading=()=>{
    if(!document.hasFocus())return;
    const cid=readConversation(),at=Date.now();
    if(lastReading?.cid===cid&&at-lastReading.at<3000)return;
    lastReading={tabId,cid,at};
    storeSet(activeKey,JSON.stringify(lastReading));
  };
  const reading=cid=>{
    if(document.hasFocus())return readConversation()===cid;
    try{const state=JSON.parse(storeGet(activeKey));return state?.cid===cid&&Date.now()-state.at<7000}catch{return false}
  };
  const deliver=async event=>{
    const p=settings(),data=event.data||{};
    const handoff=event.event!=='message.created';
    if(handoff&&!p.handoff)return;
    const cid=String(data.conversation_id||''),mid=String(data.message?.id||'0');
    if(!/^\d+$/.test(cid)||(!handoff&&!/^\d+$/.test(mid)))return;
    const visual=p.desktop&&permission()==='granted';
    const audible=handoff?p.handoff:p.incoming;
    if(!visual&&!audible)return;
    const id=handoff?'handoff:'+event.id:'message:'+mid;
    await claim(id,async()=>{
      if(!handoff&&!p.active&&reading(cid))return;
      if(audible)play(p.volume,handoff?'handoff':'incoming');
      const title=handoff?t('ZYNKO · Atención humana','ZYNKO · Human assistance'):t('ZYNKO · Nuevo mensaje','ZYNKO · New message');
      if(handoff&&!document.hidden&&document.hasFocus())showNotify('warning',title,t('Una conversación requiere atención.','A conversation needs attention.'));
      if(visual)await window.ZynkoInboxNotices.show(title,{body:handoff?t('Una conversación requiere atención.','A conversation needs attention.'):t('Abra Bandeja para leer el mensaje.','Open Inbox to read the message.'),icon:notificationIcon,silent:true,tag:scope+':'+id},{scope,conversation:cid,message:mid});
    });
  };
  window.ZynkoInboxNotices.sent=id=>{
    const p=settings();
    if(id&&p.sent)claim('sent:'+id,()=>play(p.volume,'sent'));
  };
  const poll=async()=>{
    clearTimeout(timer);
    if(stopped||window.ZynkoSession?.ended||fetching)return;
    const p=settings();
    const remindersOnly=!(p.desktop&&permission()==='granted')&&!p.incoming&&!p.handoff;
    const retry=zynkoRetryDelay();
    if(retry){timer=setTimeout(poll,retry);return;}
    recordReading();
    fetching=true;
    let delay=6500;
    try{
      const url=new URL('?page=inbox&browser_notifications=1',location.href);
      if(cursor!==null)url.searchParams.set('after',cursor);
      const response=await fetch(url,{cache:'no-store',headers:{'X-ZYNKO-AJAX':'1'}});
      zynkoObserveRetry(response);
      if([401,403,409].includes(response.status)){stopped=true;return;}
      if(!response.ok)throw Error();
      const data=await response.json();
      if(data.scope!==scope){stopped=true;return;}
      cursor=data.cursor;
      if(!document.hidden)for(const item of data.followups??[]){
        await claim('followup:'+item.followup_id,async()=>{
          const notice={conversation:String(item.conversation_id || 0),message:'0',scope};
          const toast=showNotify('warning',t('Seguimiento pendiente','Follow-up due'),t('Recordatorio privado','Private reminder'),{critical:true});
          const link=item.conversation_id ? actionButton(t('Abrir chat','Open chat'),'comments','soft') : actionButton(t('Abrir ficha','Open record'),'address-card','soft');
          toast.querySelector('.zynko-notify-copy')?.append(link);
          link.onclick=async()=>{
            link.disabled=true;
            try{
              const result=await post(notice,{action:'followup_seen',followup_id:item.followup_id});
              if(!result.ok)throw Error();
              toast.dismiss();
              if(item.conversation_id)await open(notice);
              else location.href='?page=clients&contact='+encodeURIComponent(item.contact_id)+'#client-activities';
            }catch{link.disabled=false;showNotify('error',t('Revise el seguimiento en Bandeja','Review the follow-up in Inbox'));}
          };
        });
      }
      if(remindersOnly){delay=60000;cursor=null;return;}
      for(const event of data.events??[])await deliver(event);
      if(data.more)delay=250;
    }catch{delay=12000}
    finally{fetching=false;if(!stopped)timer=setTimeout(poll,Math.max(delay,zynkoRetryDelay()));}
  };
  const drawPermission=()=>{
    const label=form?.querySelector('[data-alert-permission]');
    const state=permission();
    if(form){
      form.querySelector('.browser-alert-permissions').dataset.permission=state;
      form.querySelector('[data-alert-state]').textContent={
        granted:t('Notificaciones permitidas','Notifications allowed'),
        denied:t('Notificaciones bloqueadas','Notifications blocked'),
        default:t('Permiso pendiente','Permission pending'),
        unsupported:t('Avisos no disponibles','Notifications unavailable')
      }[state];
    }
    if(label)label.textContent={
      granted:t('Permitido en este navegador.','Allowed in this browser.'),
      denied:t('Bloqueado. Revise los permisos de este sitio en el navegador.','Blocked. Review this site’s browser permissions.'),
      default:t('Pendiente. Use Probar aviso para solicitar permiso.','Pending. Use Test alert to request permission.'),
      unsupported:t('No disponible en este contexto. Se requiere un navegador compatible y HTTPS.','Unavailable here. A compatible browser and HTTPS are required.')
    }[state];
  };
  let soundButton;
  const drawSound=()=>{
    if(!soundButton)return;
    const active=settings().incoming;
    const label=active?t('Silenciar sonido','Mute sound'):t('Activar sonido','Enable sound');
    soundButton.setAttribute('aria-pressed',String(active));
    soundButton.setAttribute('aria-label',label);
    soundButton.dataset.zynkoTooltip=label;
    soundButton.firstElementChild.className='fa-solid '+(active?'fa-volume-high':'fa-volume-xmark');
  };
  const draw=()=>{
    drawSound();
    if(!form)return;
    const p=settings();
    for(const key of fields)form.elements[key].checked=p[key];
    form.elements.volume.value=p.volume;
    drawSounds(p.sounds);
    drawVolume();

    drawPermission();
  };
  const save=async(value,button,confirm=false)=>{
    if(button)button.disabled=true;
    const body=new FormData();
    for(const [key,val] of Object.entries({action:'ui_preference',csrf,key:prefsKey,value}))body.set(key,val);
    try{
      const res=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers,body});
      if(!(await res.json()).ok)throw Error();
      saved=value;
      storeSet(cacheKey,value);
      draw();
      poll();
      if(confirm)showNotify('success',t('Preferencias guardadas','Preferences saved'));
    }catch{if(!window.ZynkoSession?.ended)showNotify('error',t('No se pudieron guardar las preferencias','Could not save preferences'))}
    finally{if(button)button.disabled=false}
  };
  const encode=p=>fields.map(key=>p[key]?'1':'0').join('')+':'+p.volume+':'+p.sounds;
  const soundField=kind=>form.elements['sound_'+kind];
  const soundSelection=()=>soundKinds.map(kind=>soundField(kind).value).join('');
  const drawSounds=ids=>soundKinds.forEach((kind,index)=>{
    const field=soundField(kind);
    field.value=ids[index];
    window.jQuery?.(field).trigger('change.select2');
  });
  const drawVolume=()=>{
    const value=form.elements.volume.value+'%';
    form.querySelector('output').textContent=value;
    form.elements.volume.style.setProperty('--alert-level',value);
  };
  if(form){
    form.hidden=false;draw();
    form.elements.volume.addEventListener('input',drawVolume);
    form.addEventListener('submit',event=>{
      event.preventDefault();
      const p=Object.fromEntries(fields.map(key=>[key,form.elements[key].checked]));
      p.volume=form.elements.volume.value;
      p.sounds=soundSelection();
      save(encode(p),event.submitter,true);
    });
    form.querySelector('[data-sound-restore]').addEventListener('click',()=>drawSounds(defaults));
    for(const button of form.querySelectorAll('[data-sound-preview]')){
      button.addEventListener('click',async()=>{
        await enableAudio();
        const played=await play(Number(form.elements.volume.value),button.dataset.soundPreview,soundSelection(),true);
        if(!played)showNotify('info',t('No se reprodujo sonido. Revise el volumen y el navegador.','No sound played. Check the volume and browser.'));
      });
    }
    form.querySelector('[data-alert-test]').addEventListener('click',async()=>{
      const ready=enableAudio();
      const request=permission()==='default'?Notification.requestPermission():Promise.resolve(permission());
      await ready;
      const sound=play(Number(form.elements.volume.value),'incoming',soundSelection(),true);
      try{
        if(await request==='granted'){
          const title=t('ZYNKO · Aviso de prueba','ZYNKO · Test alert');
          const options={body:t('Prueba de notificación de escritorio.','Desktop notification test.'),icon:notificationIcon,silent:true,tag:'zynko-test-'+scope};
          const registration=await window.ZynkoInboxNotices.prepare();
          if(registration?.active)await registration.showNotification(title,options);
          else new Notification(title,options);
        }else showNotify('warning',t('Permiso de escritorio no concedido','Desktop permission unavailable'));
      }catch{showNotify('error',t('No se pudo mostrar el aviso','Could not show the alert'))}
      drawPermission();
      if(!await sound)showNotify('info',t('No se reprodujo sonido. Revise el volumen y el navegador.','No sound played. Check the volume and browser.'));
    });
  }
  document.addEventListener('zynko:session-ended',()=>{stopped=true;clearTimeout(timer);currentSound?.stop();audio?.suspend().catch(()=>{})});
  document.addEventListener('zynko:realtime',event=>{if(['message.created','conversation.updated','conversation.assigned'].includes(event.detail?.event))poll()});
  const forgetReading=()=>{
    lastReading=null;
    try{if(JSON.parse(storeGet(activeKey))?.tabId===tabId)storeSet(activeKey,'null')}catch{}
  };
  window.addEventListener('blur',forgetReading);
  window.addEventListener('pagehide',forgetReading);
  window.addEventListener('focus',()=>{drawPermission();poll()});
  document.addEventListener('zynko:inbox-conversation-changed',recordReading);
  document.addEventListener('scroll',event=>{if(event.target.id==='messages')recordReading()},{capture:true,passive:true});
  window.addEventListener('storage',event=>{if(event.key===cacheKey&&validPrefs(event.newValue)){saved=event.newValue;draw();poll()}});
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)poll();else if(readConversation()===null)recordReading()});
  const actions=document.querySelector('body.page-inbox .inbox-view-title .inbox-view-actions');
  if(actions){
    const link=document.createElement('a');link.className='soft inbox-section-toggle inbox-browser-notification-toggle';link.href='?page=email#browserAlertSettings';
    link.setAttribute('aria-label',t('Sonidos y notificaciones','Sounds and notifications'));
    link.innerHTML='<i class="fa-solid fa-bell" aria-hidden="true"></i> <span>'+t('Avisos','Alerts')+'</span>';
    if(form?.closest('#inboxPersonalAlerts'))link.addEventListener('click',event=>{
      event.preventDefault();window.ZynkoModal.open('#inboxPersonalAlerts',link);
    });
    soundButton=document.createElement('button');
    soundButton.type='button';
    soundButton.className='soft inbox-section-toggle inbox-compact-icon inbox-browser-notification-sound';
    const icon=document.createElement('i');
    icon.setAttribute('aria-hidden','true');
    soundButton.append(icon);
    soundButton.addEventListener('click',()=>{
      const p=settings();
      p.incoming=!p.incoming;
      if(p.incoming)enableAudio();
      save(encode(p),soundButton);
    });
    drawSound();
    actions.prepend(link,soundButton);
  }
  poll();
})();
