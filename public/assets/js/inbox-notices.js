(()=>{
  const scope=document.querySelector('meta[name=zynko-inbox-scope]')?.content;
  const csrf=document.querySelector('meta[name=zynko-identity-csrf]')?.content;
  if(!scope||!csrf)return;
  const t=zynkoUiLang;
  const valid=notice=>notice?.scope===scope&&/^\d+$/.test(notice.conversation)&&/^\d+$/.test(notice.message);
  const route=(notice,action)=>'?'+new URLSearchParams({page:'inbox',notice:action,notice_scope:scope,notice_conversation:notice.conversation,notice_message:notice.message});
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
    return response.json();
  };
  const changed=()=>document.dispatchEvent(new Event('zynko:inbox-notice-changed'));
  const deliveryStates={
    sent:t('Enviado','Sent'),delivered:t('Entregado','Delivered'),read:t('Leído','Read'),
    pending:t('Pendiente de envío','Pending send'),queued:t('En cola','Queued'),
    sending:t('Enviando','Sending'),retrying:t('En reintento','Retrying'),partial:t('Envío parcial','Partial delivery'),
    failed:t('No entregado','Delivery failed'),uncertain:t('Entrega por verificar','Delivery needs review')
  };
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
    const url=new URL(window.ZynkoInboxNavigate?location.href:'?page=inbox',location.href);
    url.searchParams.set('conversation',notice.conversation);
    if(window.ZynkoInboxNavigate)await window.ZynkoInboxNavigate(url.href,true);
    else location.assign(url);
  };
  const markRead=async notice=>{
    const result=await post(notice,{action:'conversation_mark_state',conversation_action:'read'});
    if(!result.ok)throw new Error(result.message);
    changed();
  };
  const active=new Set();
  const panel=async(notice,chat)=>{
    const form=element('form','','inbox-notice-response');
    const preview=element('blockquote',chat.preview||t('Mensaje recibido con contenido adjunto.','Message received with an attachment.'));
    const input=element('textarea','');
    input.rows=2;input.maxLength=4000;input.required=true;input.name='body';
    input.placeholder=t('Escribir respuesta…','Write a reply…');
    const label=element('label',t('Respuesta','Reply'),'field');
    label.append(input);
    const row=element('div','','inbox-notice-compose');
    const send=actionButton(t('Enviar','Send'),'paper-plane','primary');
    send.type='submit';
    const read=actionButton(t('Marcar como leído','Mark as read'),'envelope-open','secondary-action');
    const go=actionButton(t('Abrir conversación','Open conversation'),'up-right-from-square','secondary-action');
    const actions=element('div','','inbox-notice-actions');
    const status=element('p',chat.can_reply?'':t('Esta conversación no admite una respuesta rápida.','This conversation is unavailable for a quick reply.'),'inbox-notice-result');
    status.role='status';status.setAttribute('aria-live','polite');
    row.append(label,send);row.hidden=!chat.can_reply;
    actions.append(read,go);
    form.append(element('strong',t('Mensaje recibido','Incoming message')),preview,row,actions,status);
    let pending=null,sent=null,busy=false,closeButton=null;
    read.addEventListener('click',async()=>{
      read.disabled=true;
      try{await markRead(notice);status.textContent=t('Conversación marcada como leída.','Conversation marked as read.');}
      catch(error){status.textContent=error.message;read.disabled=false;}
    });
    go.addEventListener('click',()=>{Swal.close();open(notice);});
    const refreshDelivery=async(attempt=0)=>{
      if(!sent||!form.isConnected||attempt>=18)return;
      try{
        const data=await context(notice,sent.id);
        if(data.delivery){
          status.textContent=deliveryStates[data.delivery]||t('Sin confirmación de entrega','Delivery not confirmed');
          if(['delivered','read','failed','uncertain','partial'].includes(data.delivery))return;
        }
      }catch(_){}
      setTimeout(()=>refreshDelivery(attempt+1),2500);
    };
    form.addEventListener('submit',async event=>{
      event.preventDefault();
      const body=input.value.trim();
      if(!body||busy||sent)return;
      const responseBody=pending??(pending=body);
      input.readOnly=true;send.disabled=true;go.disabled=true;busy=true;
      if(closeButton)closeButton.disabled=true;
      status.textContent=t('Enviando…','Sending…');
      try{
        const result=await post(notice,{action:'message_send',body:responseBody});
        sent=result.data?.message;
        if(!sent){pending=null;input.readOnly=false;throw new Error(result.message);}
        if(result.data.already_registered&&sent.body!==responseBody){
          status.textContent=t('Ya respondiste desde otro intento. Abre la conversación para continuar.','You already replied from another attempt. Open the conversation to continue.');
        }else{
          input.value='';
          status.textContent=deliveryStates[sent.status]||t('Mensaje registrado.','Message recorded.');
          refreshDelivery();
        }
        changed();
      }catch(error){
        status.textContent=pending?t('Confirma el envío reintentando con la misma respuesta.','Retry the same reply to confirm whether it was sent.'):error.message;
      }finally{
        busy=false;go.disabled=false;
        if(closeButton)closeButton.disabled=false;
        if(!sent)send.disabled=false;
      }
    });
    return Swal.fire({title:chat.contact_name||t('Nuevo mensaje','New message'),html:form,closeOnly:true,stack:true,
      showConfirmButton:false,allowOutsideClick:false,allowEscapeKey:false,
      customClass:{popup:'inbox-notice-popup'},workspace:{icon:'fa-solid fa-comments',subtitle:chat.channel_name+' · '+(window.ZYNKO_COMPANY||'ZYNKO')},
      didOpen:popup=>{
        closeButton=popup.querySelector('.zynko-workspace-close');
        popup.addEventListener('keydown',event=>{
          if(event.key==='Escape'&&!busy){event.preventDefault();Swal.close();}
        });
        (chat.can_reply?input:go).focus({preventScroll:true});
      }});
  };
  const handle=async(notice,action)=>{
    if(!valid(notice)){
      if(notice?.scope&&notice.scope!==scope)showNotify('warning',t('Bandeja','Inbox'),t('El aviso pertenece a otra sesión.','This alert belongs to another session.'));
      return;
    }
    const id=notice.conversation+':'+notice.message;
    if(active.has(id))return;
    active.add(id);
    try{
      const chat=await context(notice);
      if(action==='open'){await open(notice);return;}
      if(action==='read'){
        await markRead(notice);
        showNotify('success',t('Bandeja','Inbox'),t('Conversación marcada como leída.','Conversation marked as read.'));
        return;
      }
      await panel(notice,chat);
    }catch(error){showNotify('error',t('Bandeja','Inbox'),error.message);}
    finally{active.delete(id);}
  };
  navigator.serviceWorker?.addEventListener('message',event=>{
    if(event.data?.type==='zynko-inbox-notice')handle(event.data,event.data.action);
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
        const actions=[
          {action:'reply',title:t('Responder','Reply')},
          {action:'read',title:t('Marcar como leído','Mark as read')},
          {action:'open',title:t('Abrir conversación','Open conversation')}
        ].slice(0,Notification.maxActions??3);
        try{await worker.showNotification(title,{...options,actions,data:notice});return;}catch(_){}
      }
      const alert=new Notification(title,options);
      alert.onclick=()=>{
        window.focus();alert.close();
        if(document.visibilityState==='visible')handle(notice,'reply');
        else location.assign(route(notice,'reply'));
      };
    }
  };
  if('Notification' in window&&Notification.permission==='granted')window.ZynkoInboxNotices.prepare();
})();
