(()=>{
  'use strict';
  const esc=v=>String(v??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]));
  const uiText=(es,en)=>document.documentElement.lang==='en'?en:es;
  const dismissFloatingUI=modal=>{
    window.ZynkoActionMenu?.close();
    document.dispatchEvent(new CustomEvent('zynko:modalopen',{detail:{modal}}));
  };
  if(document.documentElement.lang==='es'&&window.jQuery?.fn.select2?.defaults){
    jQuery.fn.select2.defaults.set('language',{
      errorLoading:()=> 'No se pudieron cargar los resultados.',
      loadingMore:()=> 'Cargando más resultados…',
      noResults:()=> 'No se encontraron resultados.',
      searching:()=> 'Buscando…',
      removeAllItems:()=> 'Quitar todas las opciones',
      removeItem:()=> 'Quitar opción',
      search:()=> 'Buscar'
    });
  }
  const dialogIcons={success:'circle-check',error:'circle-xmark',info:'circle-info',warning:'triangle-exclamation',danger:'triangle-exclamation',question:'circle-question'};
  window.Swal=window.Swal||{};
  const dialogActionIcon=(label='',confirmed=true,kind='')=>{
    const t=String(label||'').toLowerCase();
    if(!confirmed||/cancelar|^cerrar$|cerrar ventana|volver|no,|cancel|^close$|^back$/.test(t))return 'fa-solid fa-xmark';
    if(/eliminar|borrar|retirar|delete|remove/.test(t))return 'fa-solid fa-trash-can';
    if(/desconectar|disconnect/.test(t))return 'fa-solid fa-plug-circle-xmark';
    if(/revocar|desautorizar|cerrar sesi|salir|revoke|sign out/.test(t))return 'fa-solid fa-right-from-bracket';
    if(/enviar|correo|enlace|^send\b/.test(t))return 'fa-solid fa-paper-plane';
    if(/guardar|actualizar|^save\b|^update\b/.test(t))return 'fa-solid fa-floppy-disk';
    if(/crear|agregar|añadir|^create\b|^add\b/.test(t))return 'fa-solid fa-plus';
    if(/aprobar|publicar|continuar|confirmar|sí/.test(t))return 'fa-solid fa-check';
    if(/entendido|aceptar/.test(t))return 'fa-solid fa-check';
    return kind==='warning'?'fa-solid fa-check':'fa-solid fa-check';
  };
  // Compatible con las opciones utilizadas por los formularios y canales existentes.
  let activeDialog=null, dialogSequence=0;
  window.Swal.getHtmlContainer=()=>activeDialog?.overlay.querySelector('.zynko-dialog-content')||null;
  window.Swal.getConfirmButton=()=>activeDialog?.overlay.querySelector('.zynko-dialog-confirm')||null;
  window.Swal.clickConfirm=()=>window.Swal.getConfirmButton()?.click();
  window.Swal.getInput=()=>activeDialog?.input||null;
  window.Swal.getPopup=()=>activeDialog?.overlay.querySelector('.zynko-dialog')||null;
  window.Swal.showValidationMessage=(message)=>{if(activeDialog){activeDialog.validation.textContent=String(message||'');activeDialog.validation.hidden=!message;}};
  window.Swal.close=()=>activeDialog?.finish('dismiss');
  window.Swal.fire=(options={})=>new Promise(resolve=>{
    if(typeof options==='string')options={title:options};
    const parent=options.stack?activeDialog:null;
    if(activeDialog&&!parent)activeDialog.finish('dismiss');
    if(parent){parent.overlay.inert=true;parent.overlay.setAttribute('aria-hidden','true');}
    const previous=window.ZynkoActionMenu?.triggerFor(document.activeElement)||document.activeElement;
    const confirmText=options.confirmButtonText||uiText('Aceptar','OK'), cancelText=options.cancelButtonText||uiText('Cancelar','Cancel');
    const overlay=document.createElement('div');overlay.className='zynko-dialog-overlay';overlay.setAttribute('data-zynko-swal','');overlay.style.zIndex=String(100000+(++dialogSequence));
    const icon=Object.hasOwn(dialogIcons,options.icon)?`<span class="zynko-dialog-icon ${esc(options.icon)}" aria-hidden="true"><i class="fa-solid fa-${dialogIcons[options.icon]}"></i></span>`:'';
    const actionLabel=label=>String(label).replace(/^\s*<i\b[^>]*>\s*<\/i>\s*/i,'').trim();
    const destructive=options.confirmTone
      ? options.confirmTone==='danger'
      : options.icon==='danger'||/\b(eliminar|borrar|retirar|revocar|desconectar|descartar|rechazar|delete|remove|revoke|disconnect|dismiss|reject)\b/i.test(actionLabel(confirmText));
    const tones={confirm:destructive?'danger':options.closeOnly?'secondary':'primary',cancel:'secondary',deny:'danger'};
    const button=(kind,title,icon)=>`<button type="button" class="zynko-dialog-${kind}" data-zynko-tone="${tones[kind]}"><i class="${esc(icon)}" aria-hidden="true"></i><span>${esc(actionLabel(title))}</span></button>`;
    overlay.innerHTML=`<div class="zynko-dialog" role="dialog" aria-modal="true" aria-labelledby="zynko-dialog-title">${icon}<h2 id="zynko-dialog-title">${esc(options.title||uiText('Confirmación','Confirmation'))}</h2>${options.text?`<p>${esc(options.text)}</p>`:''}<div class="zynko-dialog-content"></div><div class="zynko-dialog-validation" role="alert" hidden></div><div class="zynko-dialog-actions">${options.showCancelButton?button('cancel',cancelText,options.cancelButtonIcon||dialogActionIcon(cancelText,false)):''}${options.showDenyButton?button('deny',options.denyButtonText||'No','fa-solid fa-trash-can'):''}${options.showConfirmButton===false?'':button('confirm',confirmText,options.confirmButtonIcon||dialogActionIcon(confirmText,true,options.icon))}</div></div>`;
    const popup=overlay.firstElementChild, content=overlay.querySelector('.zynko-dialog-content'),validation=overlay.querySelector('.zynko-dialog-validation');
    if(options.closeOnly)popup.classList.add('zynko-close-only');
    if(options.width){const w=typeof options.width==='number'?`${options.width}px`:String(options.width);if(CSS.supports('width',w)){popup.style.width=w;popup.style.maxWidth='calc(100vw - 32px)';}}
    const extra=options.customClass?.popup;if(typeof extra==='string')for(const c of extra.split(/\s+/).filter(Boolean))popup.classList.add(c);
    if(options.workspace){
      const title=popup.querySelector('h2');
      const head=document.createElement('div');head.className='modal-head zynko-workspace-head';
      head.innerHTML=`<div class="modal-title-with-icon"><span class="modal-title-icon"><i class="${esc(options.workspace.icon||'fa-solid fa-layer-group')}"></i></span><span class="modal-title-copy"><b id="zynko-dialog-title">${esc(options.title||'')}</b><small>${esc(options.workspace.subtitle||'')}</small></span></div><button type="button" class="modal-close zynko-workspace-close" aria-label="${uiText('Cerrar','Close')}"><i class="fa-solid fa-xmark"></i></button>`;
      if(options.workspace.closeButton===false)head.querySelector('.zynko-workspace-close')?.remove();
      title.replaceWith(head);popup.classList.add('zynko-workspace');
    }
    const titleLabel=popup.querySelector('#zynko-dialog-title');if(titleLabel){titleLabel.id='zynko-dialog-title-'+dialogSequence;popup.setAttribute('aria-labelledby',titleLabel.id);}
    if(options.html){if(options.html instanceof Node)content.append(options.html);else content.innerHTML=String(options.html);popup.classList.add('has-content');}
    let input=null;
    if(options.input){
      const field=document.createElement('div');field.className='zynko-dialog-input-wrap field';
      if(options.inputLabel){const label=document.createElement('label');label.textContent=options.inputLabel;field.append(label);}
      if(options.input==='select'){input=document.createElement('select');for(const [value,label] of Object.entries(options.inputOptions||{})){const o=document.createElement('option');o.value=value;o.textContent=String(label);input.append(o);}}
      else if(options.input==='textarea'){input=document.createElement('textarea');input.setAttribute('data-no-rte','1');input.rows=4;}
      else{input=document.createElement('input');input.type=['text','password','email','url','tel','number','search'].includes(options.input)?options.input:'text';}
      input.classList.add('zynko-dialog-input');input.id='zynko-dialog-input';field.querySelector('label')?.setAttribute('for',input.id);if(options.inputPlaceholder)input.placeholder=options.inputPlaceholder;
      for(const [k,v] of Object.entries(options.inputAttributes||{})){if(/^(?:autocomplete|autocapitalize|spellcheck|maxlength|minlength|inputmode|pattern|min|max|step|required|aria-[a-z-]+)$/i.test(k))input.setAttribute(k,String(v));}
      if(options.inputValue!==undefined)input.value=String(options.inputValue??'');field.append(input);content.append(field);
    }
    const credentialField=field=>field instanceof HTMLInputElement
      &&(field===input||dialogPasswords.includes(field)||field.autocomplete==='one-time-code');
    const dialogPasswords=[...content.querySelectorAll('input[type=password]')];
    for(const password of dialogPasswords){
      if(password.closest('.channel-credential-group'))continue;
      const group=document.createElement('span');
      group.className='channel-credential-group zynko-dialog-credential';
      password.before(group);group.append(password);
      const reveal=document.createElement('button');
      reveal.type='button';reveal.className='soft channel-credential-button';
      const label=uiText('Mostrar contraseña','Show password');
      reveal.setAttribute('aria-label',label);reveal.title=label;
      reveal.setAttribute('aria-pressed','false');
      reveal.innerHTML='<i class="fa-solid fa-eye" aria-hidden="true"></i>';
      reveal.addEventListener('click',()=>{
        const show=password.type==='password';
        password.type=show?'text':'password';
        const title=show?uiText('Ocultar contraseña','Hide password'):label;
        reveal.setAttribute('aria-label',title);reveal.title=title;
        reveal.setAttribute('aria-pressed',String(show));
        reveal.firstChild.classList.toggle('fa-eye',!show);
        reveal.firstChild.classList.toggle('fa-eye-slash',show);
      });
      group.append(reveal);
    }
    content.querySelectorAll('textarea:not([data-message-format])').forEach(x=>x.setAttribute('data-no-rte','1'));
    if(!content.childNodes.length)content.hidden=true;
    dismissFloatingUI(overlay);
    document.body.appendChild(overlay);document.body.classList.add('zynko-dialog-open');
    let settled=false,busy=false,timer=null;
    const finish=(kind,value)=>{if(settled)return;settled=true;clearTimeout(timer);document.removeEventListener('keydown',key,true);try{options.willClose?.(popup)}catch(_){}if(window.jQuery&&jQuery.fn.select2)jQuery(popup).find('select.select2-hidden-accessible').select2('destroy');if(activeDialog?.overlay===overlay){activeDialog=parent;if(parent){parent.overlay.inert=false;parent.overlay.removeAttribute('aria-hidden');}}overlay.classList.remove('open');overlay.remove();if(!document.querySelector('.zynko-dialog-overlay'))document.body.classList.remove('zynko-dialog-open');if(previous?.isConnected&&!previous.closest('[hidden]'))try{previous.focus({preventScroll:true})}catch(_){}resolve({isConfirmed:kind==='confirm',isDenied:kind==='deny',isDismissed:kind==='dismiss',value});};
    const confirm=async()=>{
      if(busy||settled)return;
      busy=true;
      const btn=overlay.querySelector('.zynko-dialog-confirm');
      const icon=btn?.querySelector('i');
      const iconClass=icon?.className;
      const loading=Boolean(options.showLoaderOnConfirm);
      if(btn)btn.disabled=true;
      if(loading){
        popup.setAttribute('aria-busy','true');
        if(icon)icon.className='fa-solid fa-spinner fa-spin';
        overlay.querySelectorAll('.zynko-dialog-cancel,.zynko-workspace-close').forEach(control=>control.disabled=true);
      }
      validation.hidden=true;
      try{
        let value=input?input.value:undefined;
        if(input&&!input.checkValidity()){Swal.showValidationMessage(input.validationMessage);input.focus();return;}
        if(options.inputValidator){
          const message=await options.inputValidator(value);
          if(message){Swal.showValidationMessage(message);input?.focus();return;}
        }
        if(options.preConfirm){
          const result=await options.preConfirm(value);
          if(result===false||!validation.hidden)return;
          if(result!==undefined)value=result;
        }
        finish('confirm',value);
      }catch(error){
        Swal.showValidationMessage(error?.message||uiText('No se pudo completar.','Unable to complete the action.'));
      }finally{
        busy=false;
        if(btn)btn.disabled=false;
        if(loading){
          popup.removeAttribute('aria-busy');
          if(icon)icon.className=iconClass;
          overlay.querySelectorAll('.zynko-dialog-cancel,.zynko-workspace-close').forEach(control=>control.disabled=false);
        }
        if(!settled&&!validation.hidden&&!content.contains(document.activeElement)){
          (dialogPasswords[0]||input)?.focus({preventScroll:true});
        }
      }
    };
    const key=e=>{if(settled||activeDialog?.overlay!==overlay)return;if(e.key==='Escape'){
        if(busy){e.preventDefault();e.stopImmediatePropagation();return;}
        const selected=popup.querySelector('.select2-container--open');
        if(selected&&window.jQuery?.fn.select2){
          const select=selected.previousElementSibling;
          if(select?.matches('select.select2-hidden-accessible')){
            e.preventDefault();e.stopImmediatePropagation();jQuery(select).select2('close');
            selected.querySelector('.select2-selection')?.focus({preventScroll:true});return;
          }
        }
        if(options.allowEscapeKey!==false){e.preventDefault();e.stopImmediatePropagation();finish('dismiss');return;}
      }if(e.key==='Enter'&&!e.isComposing&&!e.shiftKey&&!e.ctrlKey&&!e.metaKey&&!e.altKey&&credentialField(e.target)&&!popup.querySelector('.select2-container--open')){e.preventDefault();e.stopImmediatePropagation();confirm();}if(e.key==='Tab'){const list=[...popup.querySelectorAll('button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),a[href]')].filter(x=>x.getClientRects().length&&!x.hidden);if(list.length){const first=list[0],last=list[list.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}}};
    activeDialog={overlay,input,validation,finish};
    overlay.querySelector('.zynko-workspace-close')?.addEventListener('click',()=>{if(!busy)finish('dismiss')});overlay.querySelector('.zynko-dialog-confirm')?.addEventListener('click',confirm);overlay.querySelector('.zynko-dialog-cancel')?.addEventListener('click',()=>finish('dismiss'));overlay.querySelector('.zynko-dialog-deny')?.addEventListener('click',()=>finish('deny',input?.value));
    document.addEventListener('keydown',key,true);
    requestAnimationFrame(()=>{
      if(settled)return;
      overlay.classList.add('open');
      try{options.didOpen?.(popup);window.ZynkoSearchSelects?.(popup);if(!popup.contains(document.activeElement))dialogPasswords[0]?.focus({preventScroll:true});}catch(e){Swal.showValidationMessage(e?.message||'No se pudo abrir el formulario.');}
    });
    if(Number(options.timer)>0)timer=setTimeout(()=>finish('dismiss'),Number(options.timer));
  });
  // API única para modales premium ZYNKO. Evita diálogos nativos y mantiene el mismo comportamiento visual.
  // V2.27.2 · foco inteligente global.
  // Mantiene el cursor en el primer campo realmente utilizable de formularios y modales,
  // sin robar el foco al buscador global/público del dashboard ni a controles ocultos.
  const zynkoFieldIsUsable=(el)=>{
    if(!el || !(el instanceof HTMLElement))return false;
    if(el.matches(':disabled,[readonly],[hidden],[aria-hidden="true"],[tabindex="-1"]'))return false;
    if(el.closest('[hidden],[inert],[aria-hidden="true"],[data-no-modal-focus],.select2-container--disabled'))return false;
    if(el.closest('header,.top-left,.global-search,#globalSearch,#searchModal,.command-overlay,.command-palette,.zynko-rte-toolbar'))return false;
    if(el instanceof HTMLInputElement){
      const type=(el.type||'text').toLowerCase();
      if(['hidden','button','submit','reset','checkbox','radio','file','image'].includes(type))return false;
    }
    const style=getComputedStyle(el);
    if(style.display==='none'||style.visibility==='hidden')return false;
    const r=el.getBoundingClientRect();
    return r.width>0&&r.height>0;
  };
  const zynkoVisibleControl=field=>{
    if(field.matches('select.select2-hidden-accessible')){
      if(field.matches(':disabled'))return null;
      return field.nextElementSibling?.querySelector('.select2-selection')||null;
    }
    return field;
  };
  const pendingInvalid=new WeakSet();
  document.addEventListener('invalid',event=>{
    const field=event.target,form=field.form;
    if(!form)return;
    if(field.matches('select.select2-hidden-accessible'))event.preventDefault();
    if(pendingInvalid.has(form))return;
    pendingInvalid.add(form);
    requestAnimationFrame(()=>{
      pendingInvalid.delete(form);
      window.ZynkoFocusFirst(form,{invalid:true,onlyIfIdle:false});
    });
  },true);
  window.ZynkoFocusFirst=(container=document,options={})=>{
    const root=typeof container==='string'?document.querySelector(container):container;
    if(!root)return null;
    const selector='input, textarea, select, [contenteditable="true"]';
    const first=[...root.querySelectorAll(selector)]
      .filter(field=>!options.invalid||field.matches(':invalid,[aria-invalid="true"],.is-invalid'))
      .map(zynkoVisibleControl).find(zynkoFieldIsUsable);
    if(!first)return null;
    if(options.onlyIfIdle!==false){
      const active=document.activeElement;
      if(active&&active!==document.body&&active!==document.documentElement&&active!==first)return null;
    }
    try{
      first.focus({preventScroll:options.preventScroll!==false});
      if(options.selectText&&typeof first.select==='function')first.select();
    }catch(_){try{first.focus()}catch(__){}}
    return first;
  };
  const zynkoAutoFocusPage=()=>{
    if(document.body.classList.contains('page-inbox'))return; // Inbox coordinates focus with conversation navigation.
    if(document.querySelector('.modal-shell.open,.zynko-dialog-overlay.open'))return;
    // Priorizamos formularios de autenticación/registro y luego formularios reales del contenido.
    const scopes=[
      '.auth-card form:not(.resend-form)',
      '.login-card form',
      'main form[data-autofocus-form]',
      'main form:not([data-no-autofocus])'
    ];
    for(const sel of scopes){
      const scope=[...document.querySelectorAll(sel)].find(el=>el.getClientRects().length>0);
      if(scope&&window.ZynkoFocusFirst(scope,{onlyIfIdle:true,preventScroll:true}))break;
    }
  };
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>setTimeout(zynkoAutoFocusPage,90));
  else setTimeout(zynkoAutoFocusPage,90);
  const topModal=()=>[...document.querySelectorAll('.modal-shell.open,.zynko-dialog-overlay.open')].reverse()
    .find(el=>!el.inert&&el.getAttribute('aria-hidden')!=='true');
  const scheduled=new WeakMap();
  const focusModal=(modal,{force=false}={})=>{
    if(!modal)return;
    const ticket={};
    scheduled.set(modal,ticket);
    requestAnimationFrame(()=>requestAnimationFrame(()=>{
      if(scheduled.get(modal)!==ticket||topModal()!==modal)return;
      const active=document.activeElement;
      if(!force&&modal.contains(active)&&active.matches('input,textarea,select,[contenteditable=true],.select2-selection')&&zynkoFieldIsUsable(active))return;
      if(window.ZynkoFocusFirst(modal,{onlyIfIdle:false,preventScroll:true}))return;
      const safe=modal.querySelector('.modal-close,.zynko-workspace-close,.zynko-dialog-cancel,[data-security-close]');
      if(safe&&safe.getClientRects().length){safe.focus({preventScroll:true});return;}
      const dialog=modal.querySelector('[role=dialog],.modal-card');
      if(dialog){
        if(!dialog.hasAttribute('tabindex'))dialog.tabIndex=-1;
        dialog.focus({preventScroll:true});
      }
    }));
  };

  const modalSelector='.modal-shell,.zynko-dialog-overlay';
  const focusOpenModal=new MutationObserver(records=>{
    const opened=new Set();
    for(const record of records){
      if(record.type==='attributes'){
        if(record.target.matches(modalSelector)&&record.target.classList.contains('open')&&
          !record.oldValue?.split(/\s+/).includes('open'))opened.add(record.target);
      }else{
        for(const node of record.addedNodes){
          if(!(node instanceof Element))continue;
          if(node.matches('.modal-shell.open,.zynko-dialog-overlay.open'))opened.add(node);
          for(const modal of node.querySelectorAll('.modal-shell.open,.zynko-dialog-overlay.open'))opened.add(modal);
        }
      }
    }
    for(const modal of opened)focusModal(modal);
  });
  focusOpenModal.observe(document.body,{subtree:true,childList:true,attributes:true,attributeFilter:['class'],attributeOldValue:true});
  const modalTriggers=new WeakMap();
  const viewportModals=new Map();
  const resolveModal=target=>typeof target==='string'?document.querySelector(target):target;
  window.ZynkoModal={
    focus(target){focusModal(resolveModal(target),{force:true})},
    open(target,from=document.activeElement){
      const modal=resolveModal(target);
      if(!modal)return false;
      if(!modal.classList.contains('open')){
        const trigger=window.ZynkoActionMenu?.triggerFor(from)||from;
        modalTriggers.set(modal,trigger);
        dismissFloatingUI(modal);
        if(modal.hasAttribute('data-zynko-viewport')){
          const background=document.querySelector('body > .app');
          const owner=viewportModals.values().next().value;
          for(const active of viewportModals.keys()){
            active.inert=true;
            active.setAttribute('aria-hidden','true');
            active.setAttribute('data-zynko-underlay','');
          }
          viewportModals.set(modal,owner||{background,inert:background?.inert,x:scrollX,y:scrollY});
          document.body.append(modal);
          if(background)background.inert=true;
        }
      }
      modal.classList.add('open');
      modal.setAttribute('aria-hidden','false');
      document.body.classList.add('modal-open');
      return true;
    },
    close(target){
      const modal=resolveModal(target);
      if(!modal)return false;
      window.ZynkoActionMenu?.close(modal);
      modal.classList.remove('open');
      modal.setAttribute('aria-hidden','true');
      if(!document.querySelector('.modal-shell.open'))document.body.classList.remove('modal-open');
      const viewport=viewportModals.get(modal);
      viewportModals.delete(modal);
      if(viewport){
        modal.inert=false;
        modal.removeAttribute('data-zynko-underlay');
        const previous=[...viewportModals.keys()].at(-1);
        if(previous){
          previous.inert=false;
          previous.setAttribute('aria-hidden','false');
          previous.removeAttribute('data-zynko-underlay');
        }
        else{
          if(viewport.background)viewport.background.inert=viewport.inert;
          window.scrollTo({left:viewport.x,top:viewport.y,behavior:'instant'});
        }
      }
      const trigger=modalTriggers.get(modal);
      modalTriggers.delete(modal);
      if(trigger?.isConnected&&!trigger.closest('[inert],[aria-hidden=true],[hidden]')&&trigger.getClientRects().length){
        trigger.focus({preventScroll:true});
      }
      return true;
    }
  };
  document.addEventListener('click',e=>{const close=e.target.closest('.modal-close');if(close){const modal=close.closest('.modal-shell');if(modal)ZynkoModal.close(modal)}});
  document.addEventListener('keydown',e=>{
    if(e.key!=='Escape'||e.defaultPrevented)return;
    const modal=topModal();
    if(modal?.matches('.modal-shell')&&!modal.querySelector('.select2-container--open')){
      e.preventDefault();
      ZynkoModal.close(modal);
    }
  });
  document.addEventListener('change',event=>{
    if(event.target.matches('[data-zynko-modal-page-size]'))event.target.form?.requestSubmit();
  });
  document.addEventListener('submit',async e=>{
    const form=e.target;if(!(form instanceof HTMLFormElement)||!form.matches('[data-confirm]'))return;e.preventDefault();
    const title=form.dataset.confirmTitle||e.submitter?.textContent?.trim()||uiText('¿Confirmar operación?','Confirm action?');
    const r=await Swal.fire({title,text:form.dataset.confirm||'',icon:form.dataset.confirmIcon||'warning',showCancelButton:true,confirmTone:form.dataset.confirmTone,confirmButtonText:form.dataset.confirmOk||uiText('Sí, continuar','Yes, continue'),confirmButtonIcon:form.dataset.confirmOkIcon||undefined,cancelButtonText:form.dataset.confirmCancel||uiText('Cancelar','Cancel'),cancelButtonIcon:form.dataset.confirmCancelIcon||undefined,allowOutsideClick:false});
    if(r.isConfirmed)form.submit();
  });
})();


/* ZYNKO V2.31.12 · Tooltip premium global */
(()=>{
  const tip=document.createElement('div');
  tip.id='zynkoPremiumTooltip';tip.className='zynko-tooltip';tip.setAttribute('role','tooltip');document.body.append(tip);
  const fallbackLabels=new WeakMap();
  let current=null;
  const prepareTitle=el=>{
    const value=el.getAttribute('title')?.trim();
    if(!value)return;
    el.removeAttribute('title');
    if(el.dataset.zynkoTooltip!==value)el.dataset.zynkoTooltip=value;
    if(el.getAttribute('aria-label')===fallbackLabels.get(el)||(!el.hasAttribute('aria-label')&&!el.textContent.trim())){
      el.setAttribute('aria-label',value);fallbackLabels.set(el,value);
    }
  };
  const prepare=root=>{
    if(root.matches?.('[title]'))prepareTitle(root);
    root.querySelectorAll?.('[title]').forEach(prepareTitle);
  };
  const describe=(el,add)=>{
    const ids=new Set((el.getAttribute('aria-describedby')||'').split(/\s+/).filter(Boolean));
    if(add&&el.getAttribute('aria-label')!==tip.textContent)ids.add(tip.id);
    else ids.delete(tip.id);
    if(ids.size)el.setAttribute('aria-describedby',[...ids].join(' '));
    else el.removeAttribute('aria-describedby');
  };
  const hide=()=>{
    if(current)describe(current,false);
    tip.classList.remove('is-visible');current=null;
  };
  const place=()=>{
    if(!current)return;
    const r=current.getBoundingClientRect(),tr=tip.getBoundingClientRect(),pad=10;
    if(!current.getClientRects().length||r.bottom<=0||r.top>=innerHeight||r.right<=0||r.left>=innerWidth){hide();return;}
    const above=r.top-tr.height-9,below=r.bottom+9;
    const top=above>=pad||below+tr.height>innerHeight-pad&&r.top>innerHeight-r.bottom;
    tip.style.left=Math.round(Math.max(pad,Math.min(r.left+(r.width-tr.width)/2,innerWidth-tr.width-pad)))+'px';
    tip.style.top=Math.round(Math.max(pad,Math.min(top?above:below,innerHeight-tr.height-pad)))+'px';
    tip.dataset.placement=top?'top':'bottom';
  };
  const show=el=>{
    const value=el?.dataset.zynkoTooltip;
    if(!value){hide();return;}
    if(current&&current!==el)hide();
    current=el;
    if(tip.textContent!==value)tip.textContent=value;
    describe(el,true);
    tip.classList.add('is-visible');
    place();
  };
  prepare(document);
  document.addEventListener('mouseover',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el)show(el)});
  document.addEventListener('mouseout',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el&&!el.contains(e.relatedTarget))hide()});
  document.addEventListener('focusin',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el)show(el)});
  document.addEventListener('focusout',e=>{if(e.target.closest?.('[data-zynko-tooltip]'))hide()});
  document.addEventListener('zynko:modalopen',hide);
  document.addEventListener('keydown',event=>{if(event.key==='Escape')hide()});
  window.addEventListener('blur',hide);
  window.addEventListener('scroll',place,{capture:true,passive:true});window.addEventListener('resize',place,{passive:true});
  new MutationObserver(records=>{
    let refresh=false;
    for(const record of records){
      if(record.type==='childList'){
        record.addedNodes.forEach(node=>{if(node.nodeType===1)prepare(node)});
        if(current&&!current.isConnected)hide();
      }else if(record.attributeName==='title'){
        prepareTitle(record.target);
      }else if(record.target===current||record.target.contains(current)){
        refresh=true;
      }
    }
    if(current&&refresh)show(current);
  }).observe(document.body,{childList:true,subtree:true,attributes:true,attributeFilter:['title','data-zynko-tooltip','hidden','inert']});
})();


/* ZYNKO · RTE universal seguro: conserva el valor plano de backend para no romper lógica existente. */
(()=>{
 const english=document.documentElement.lang==='en';
 const uiText=(es,en)=>english?en:es;
 const EXCLUDE='[hidden],.legal-html-source,[data-no-rte],.swal2-textarea:not([data-message-format]),.select2-search__field,.select2-search textarea';
 const esc=s=>String(s??'').replace(/[&<>\"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','\"':'&quot;'}[m]||m));
 // Only conversational fields use the channel grammar. Keep native editing and undo history.
 const markers={B:'*',STRONG:'*',I:'_',EM:'_',S:'~',STRIKE:'~',DEL:'~',CODE:'`',PRE:'```'};
 const syntax=/\\[*_~`\\]|```[\s\S]+?```|`[^`\n]+`|https?:\/\/[^\s<>]+|^(?:[-*+] |\d+\. |> )|(?<![\p{L}\p{N}*_~\\])(\*\*|__|~~|\*|_|~)(?=\S)([^\n]*?\S)\1(?![\p{L}\p{N}*_~])/gmu;
 const formatted=value=>{
   let html='',pos=0;
   for(const m of value.matchAll(syntax)){
     const [raw,mark,inner]=m;
     html+=esc(value.slice(pos,m.index));pos=m.index+raw.length;
     if(mark&&!inner.includes(mark[0])&&!inner.endsWith('\\')){
        const tag={'*':'b','_':'i','~':'s'}[mark[0]];
        html+='<'+tag+'>'+esc(inner)+'</'+tag+'>';
     }else if(raw.startsWith('`')){
        const n=raw.startsWith('```')?3:1;
        html+='<code data-length="'+n+'">'+esc(raw.slice(n,-n))+'</code>';
     }else if(raw.startsWith('http'))html+='<a href="'+esc(raw)+'" rel="noopener noreferrer" target="_blank">'+esc(raw)+'</a>';
     else if(['* ','- ','+ '].includes(raw))html+='• ';
     else if(raw==='> ')html+='<span data-quote="1">❯ </span>';
     else html+=esc(raw);
   }
   return (html+esc(value.slice(pos))).replace(/\r?\n/g,'<br>');
 };
 function serialize(root){
   let out='',block=false;
   for(const node of root.childNodes){
     if(node.nodeType===3){
       if(block&&!node.data.trim())continue;
       if(block)out+='\n';
       block=false;out+=node.data.replace(/\u200b/g,'');continue;
     }
     const tag=node.tagName;
     if(!tag||/^(SCRIPT|STYLE|TEMPLATE|OBJECT|IFRAME|SVG|NOSCRIPT)$/.test(tag))continue;
     if(tag==='BR'){out+='\n';block=false;continue}
     if(tag==='SPAN'&&node.dataset.quote==='1'&&node.textContent==='❯ '){out+='> ';continue}
     const line=/^(DIV|P|LI|UL|OL|H[1-6]|BLOCKQUOTE|PRE)$/.test(tag);
     if((block||line)&&out&&!out.endsWith('\n'))out+='\n';
     block=line;
     let value=tag==='PRE'?node.textContent:serialize(node);
     if(tag==='LI')out+=root.tagName==='OL'?(Array.from(root.children).indexOf(node)+1)+'. ':'- ';
     if(tag==='BLOCKQUOTE')value=value.replace(/^/gm,'> ');
     if(tag==='A'&&/^https?:\/\//i.test(node.getAttribute('href')||'')&&node.getAttribute('href')!==value)value+=' '+node.getAttribute('href');
     const marker=tag==='CODE'&&node.dataset.length==='3'?'```':markers[tag];
     if(marker&&value.trim()&&!(value.startsWith(marker)&&value.endsWith(marker)))value=value.replace(/^(\s*)([\s\S]*?)(\s*)$/,(_,a,b,c)=>a+marker+b+marker+c);
     out+=value;
   }
   return out.replace(/^• /gm,'- ').replace(/^❯ /gm,'> ');
 }
 function bindMessage(editor,ta,status){
   const type=document.querySelector('#messages')?.dataset.channelType;
   if(ta.id==='messageInput'){
     const label={whatsapp:'WhatsApp',webchat:'NIVO Web Chat',messenger:'Messenger',instagram:'Instagram',telegram:'Telegram'}[type]||uiText('texto plano','plain text');
     status.firstChild.lastChild.textContent=uiText(' Formato adaptado a ',' Format adapted to ')+label;
   }
   editor.addEventListener('drop',e=>{if(e.dataTransfer?.types.includes('text/html'))e.preventDefault()});
   editor.addEventListener('paste',event=>{
      const clip=event.clipboardData;
      if(!clip?.types.includes('text/plain')&&!clip?.types.includes('text/html'))return;
      event.preventDefault();
      let text=clip.getData('text/plain');
      const fragment=document.createElement('template');
      fragment.innerHTML=clip.getData('text/html');
      if(!text||fragment.content.querySelector('strong,b,i,em,del,s,code,pre,li,a,blockquote'))text=serialize(fragment.content)||text;
      document.execCommand('insertHTML',false,formatted(text));
   });
   editor.addEventListener('beforeinput',event=>{
     if(event.inputType!=='insertText'||event.isComposing||!event.cancelable||!event.data)return;
     const sel=getSelection(),node=sel.anchorNode;
     if(!sel.isCollapsed||node?.nodeType!==3||!editor.contains(node)||node.parentElement.closest('pre,code,a'))return;
     const previous=node.data.slice(0,sel.anchorOffset),candidate=previous+event.data;
     const m=Array.from(candidate.matchAll(syntax)).pop();
     if(!m||m.index>previous.length||m.index+m[0].length!==candidate.length||/^[\p{L}\p{N}*_~]/u.test(node.data.slice(sel.anchorOffset)))return;
     const html=formatted(m[0]);
     if(html===esc(m[0])||m[0].startsWith('http'))return;
     event.preventDefault();
     sel.setBaseAndExtent(node,m.index,node,sel.anchorOffset);
     // Keep the next character outside the style, including in Chromium's undo stack.
     document.execCommand('insertHTML',false,html+'\u200b');
   });
 }
 const enhance=ta=>{
  if(!ta||ta.dataset.zynkoRteReady==='1'||ta.matches(EXCLUDE)||ta.closest('.legal-rich-editor-shell,.zynko-rte-shell,.select2-container,.select2-dropdown,.select2-search'))return;
  if(ta.type==='hidden'||getComputedStyle(ta).display==='none')return;
  ta.dataset.zynkoRteReady='1';
  const shell=document.createElement('div');shell.className='zynko-rte-shell';
  const toolbar=document.createElement('div');toolbar.className='zynko-rte-toolbar';toolbar.setAttribute('role','toolbar');toolbar.innerHTML=`<select class="zynko-rte-format no-select2" aria-label="${uiText('Formato','Format')}"><option value="div">${uiText('Párrafo','Paragraph')}</option><option value="h4">${uiText('Título corto','Short heading')}</option></select><span></span><button type="button" data-rte-cmd="bold" title="${uiText('Negrita','Bold')}"><i class="fa-solid fa-bold"></i></button><button type="button" data-rte-cmd="italic" title="${uiText('Cursiva','Italic')}"><i class="fa-solid fa-italic"></i></button><button type="button" data-rte-cmd="underline" title="${uiText('Subrayado','Underline')}"><i class="fa-solid fa-underline"></i></button><span></span><button type="button" data-rte-cmd="insertUnorderedList" title="${uiText('Lista','Bulleted list')}"><i class="fa-solid fa-list-ul"></i></button><button type="button" data-rte-cmd="insertOrderedList" title="${uiText('Lista numerada','Numbered list')}"><i class="fa-solid fa-list-ol"></i></button><button type="button" data-rte-link title="${uiText('Agregar enlace','Add link')}"><i class="fa-solid fa-link"></i></button><span></span><button type="button" data-rte-align="left" title="${uiText('Alinear izquierda','Align left')}"><i class="fa-solid fa-align-left"></i></button><button type="button" data-rte-align="center" title="${uiText('Centrar','Center')}"><i class="fa-solid fa-align-center"></i></button><button type="button" data-rte-align="justify" title="${uiText('Justificar','Justify')}"><i class="fa-solid fa-align-justify"></i></button><button type="button" data-rte-cmd="removeFormat" title="${uiText('Limpiar formato','Clear formatting')}"><i class="fa-solid fa-eraser"></i></button>`;
  if(ta.id==='messageInput'&&['whatsapp','webchat','telegram'].includes(ta.dataset.editorChannel)){
    for(const [kind,value,icon,label] of [
      ['rteCmd','strikeThrough','fa-strikethrough',uiText('Tachado','Strikethrough')],
      ['rteBlock','BLOCKQUOTE','fa-quote-left',uiText('Cita','Quote')],
      ['rteBlock','PRE','fa-code',uiText('Bloque de código','Code block')]
    ]){
      const button=document.createElement('button');
      button.type='button';
      button.dataset[kind]=value;
      button.title=label;
      button.setAttribute('aria-label',label);
      const glyph=document.createElement('i');
      glyph.className='fa-solid '+icon;
      glyph.setAttribute('aria-hidden','true');
      button.append(glyph);
      toolbar.append(button);
    }
  }
  const more=document.createElement('button');more.type='button';more.className='zynko-rte-more';more.title=uiText('Más formato','More formatting');more.setAttribute('aria-label',more.title);more.setAttribute('aria-expanded','false');more.innerHTML='<i class="fa-solid fa-ellipsis"></i>';const extras=document.createElement('div');extras.className='zynko-rte-extra';toolbar.querySelectorAll('[data-rte-cmd]:not([data-rte-cmd="bold"]):not([data-rte-cmd="italic"]):not([data-rte-cmd="underline"]),[data-rte-link],[data-rte-align],[data-rte-block]').forEach(b=>{b.classList.add('zynko-rte-secondary')});toolbar.append(more,extras);toolbar.querySelectorAll('.zynko-rte-secondary').forEach(original=>{const item=document.createElement('button');item.type='button';item.className='rte-menu-item';item.innerHTML=original.innerHTML;const label=document.createElement('span');label.textContent=original.title||original.dataset.zynkoTooltip||original.dataset.rteCmd||original.dataset.rteAlign||uiText('Enlace','Link');item.append(label);item.addEventListener('mousedown',e=>e.preventDefault());item.addEventListener('click',()=>{toolbar.classList.remove('rte-extra-open');more.setAttribute('aria-expanded','false');original.click()});extras.append(item)});more.addEventListener('mousedown',e=>e.preventDefault());more.addEventListener('click',()=>{const on=toolbar.classList.toggle('rte-extra-open');more.setAttribute('aria-expanded',String(on));if(on){const r=more.getBoundingClientRect();const popupHeight=Math.min(extras.scrollHeight,320,innerHeight*.6);const roomBelow=innerHeight-r.bottom-8;const roomAbove=r.top-8;const above=roomBelow<popupHeight&&roomAbove>roomBelow;extras.style.maxHeight=Math.max(80,Math.min(popupHeight,above?roomAbove:roomBelow))+'px';extras.style.left=Math.max(8,Math.min(r.right-220,innerWidth-228))+'px';extras.style.top=(above?Math.max(8,r.top-extras.getBoundingClientRect().height-6):r.bottom+6)+'px';}});toolbar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});toolbar.addEventListener('click',e=>{if(e.target.closest('.zynko-rte-secondary')){toolbar.classList.remove('rte-extra-open');more.setAttribute('aria-expanded','false')}});
  const editor=document.createElement('div');editor.className='zynko-rte-editor';editor.contentEditable='true';editor.spellcheck=true;editor.setAttribute('role','textbox');editor.setAttribute('aria-multiline','true');editor.dataset.placeholder=ta.placeholder||uiText('Escribe aquí…','Write here…');
  const status=document.createElement('div');status.className='zynko-rte-status';status.innerHTML=`<span><i class="fa-solid fa-pen-nib"></i> ${uiText('Editor de texto enriquecido','Rich text editor')}</span><span class="zynko-rte-count"></span>`;
  ta.parentNode.insertBefore(shell,ta);shell.append(toolbar,editor,status,ta);ta.classList.add('zynko-rte-native');
  if(ta.id==='messageInput'){
    const mic=ta.form?.querySelector(':scope:not(.inbox-premium-compose) [data-inbox-record]');
    if(mic)status.append(mic);
  }
  const smart=ta.matches('#messageInput,#quickReplyBody,[data-message-format]');
  if(smart){
    bindMessage(editor,ta,status);
    if(ta.id==='quickReplyBody'){
      const legacy=ta.form?.querySelector('.whatsapp-format-toolbar');
      legacy?.addEventListener('mousedown',event=>event.preventDefault());
    }
  }
  const render=()=>{if(smart){editor.innerHTML=formatted(ta.value);updateCount();return}editor.innerHTML='';const lines=String(ta.value||'').split(/\r?\n/);lines.forEach((line,i)=>{const d=document.createElement('div');if(!line&&i===lines.length-1)d.innerHTML='<br>';else d.textContent=line;editor.appendChild(d)});updateCount()};
  const count=shell.querySelector('.zynko-rte-count');
  ta.form?.querySelector('[data-compose-metrics]')?.prepend(status);
  const formatter=new Intl.NumberFormat(english?'en-US':'es-HN');
  const updateCount=()=>{
    const length=ta.value.length;
    const label=length===1?uiText('carácter','character'):uiText('caracteres','characters');
    count.textContent=formatter.format(length)+' '+label;
  };
  if(smart){
    ta.zynkoRender=render;
    ta.zynkoInsertReply=(text,range)=>{
      editor.focus({preventScroll:true});
      const selection=getSelection();
      if(!range||!editor.contains(range.commonAncestorContainer)){
        range=document.createRange();
        range.selectNodeContents(editor);
        range.collapse(false);
        if(editor.textContent.trim())text='\n'+text;
      }
      selection.removeAllRanges();
      selection.addRange(range);
      document.execCommand('insertHTML',false,formatted(text)+'\u200b');
      sync();
    };
    ta.form?.addEventListener('reset',()=>queueMicrotask(render));
  }
  const sync=()=>{let val=(smart?serialize(editor):editor.innerText||'').replace(/\u00a0/g,' ');if(!val.trim()&&!editor.querySelector('img,video,iframe'))val='';const max=parseInt(ta.getAttribute('maxlength')||'0',10);if(max>0&&val.length>max){val=val.slice(0,max);ta.value=val;render();return}ta.value=val;ta.dispatchEvent(new Event('input',{bubbles:true}));updateCount()};
  editor.addEventListener('input',sync);toolbar.querySelectorAll('[data-rte-cmd]').forEach(b=>b.addEventListener('click',()=>{editor.focus();document.execCommand(b.dataset.rteCmd,false,null);sync()}));toolbar.querySelectorAll('[data-rte-align]').forEach(b=>b.addEventListener('click',()=>{editor.focus();document.execCommand({left:'justifyLeft',center:'justifyCenter',justify:'justifyFull'}[b.dataset.rteAlign]||'justifyLeft',false,null);sync()}));toolbar.querySelector('.zynko-rte-format')?.addEventListener('change',e=>{editor.focus();document.execCommand('formatBlock',false,e.target.value==='h4'?'H4':'DIV');sync()});toolbar.querySelector('[data-rte-link]')?.addEventListener('click',async()=>{const r=await Swal.fire({title:uiText('Agregar enlace','Add link'),input:'url',inputPlaceholder:uiText('https://ejemplo.com','https://example.com'),showCancelButton:true,confirmButtonText:uiText('Agregar','Add'),cancelButtonText:uiText('Cancelar','Cancel'),allowOutsideClick:false});if(r.isConfirmed&&/^https?:\/\//i.test(r.value)){editor.focus();document.execCommand('createLink',false,r.value);sync()}});
  toolbar.querySelectorAll('[data-rte-block]').forEach(button=>button.addEventListener('click',()=>{
    editor.focus({preventScroll:true});
    document.execCommand('formatBlock',false,button.dataset.rteBlock);
    sync();
  }));
  ta.addEventListener('invalid',()=>{setTimeout(()=>editor.focus(),0)});ta.form?.addEventListener('submit',sync,true);render();
 };
 window.ZynkoRichText={mount:enhance};
 const scan=root=>root.querySelectorAll?.('textarea:not(.legal-html-source):not([hidden]):not([data-no-rte])').forEach(enhance);
 const start=()=>{scan(document);new MutationObserver(ms=>ms.forEach(m=>m.addedNodes.forEach(n=>{if(n.nodeType===1){if(n.matches?.('textarea'))enhance(n);scan(n)}}))).observe(document.body,{childList:true,subtree:true})};
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();


/* Select2 de formato: aislado de los selectores de formularios y compartido por todos los editores. */
(()=>{
 const selector='.zynko-rte-toolbar select.zynko-rte-format,.legal-editor-toolbar select.legal-format-select,.quick-rte-toolbar select';
 const enhance=select=>{
  if(!window.jQuery||!jQuery.fn.select2||select.dataset.rteSelectReady==='1')return;
  const toolbar=select.closest('.zynko-rte-toolbar,.legal-editor-toolbar,.quick-rte-toolbar');
  const shell=toolbar?.closest('.zynko-rte-shell,.legal-rich-editor-shell');
  const editor=shell?.querySelector('[contenteditable="true"]');
  if(!toolbar||!editor)return;
  const $select=jQuery(select);
  if($select.hasClass('select2-hidden-accessible'))$select.select2('destroy');
  select.dataset.rteSelectReady='1';
  select.classList.add('no-select2');
  const wrapper=document.createElement('div');wrapper.className='zynko-rte-format-control';
  select.before(wrapper);wrapper.append(select);
  let range=null;
  const remember=()=>{const selection=window.getSelection();if(selection?.rangeCount){const current=selection.getRangeAt(0);if(editor.contains(current.startContainer)&&editor.contains(current.endContainer))range=current.cloneRange();}};
  const restore=()=>{editor.focus({preventScroll:true});if(range&&editor.contains(range.startContainer)&&editor.contains(range.endContainer)){const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);}};
  editor.addEventListener('keyup',remember);editor.addEventListener('mouseup',remember);editor.addEventListener('input',remember);editor.addEventListener('focusout',remember);
  wrapper.addEventListener('pointerdown',remember,true);
  const parent=toolbar.closest('.modal-shell,.zynko-dialog-overlay')||document.body;
  $select.select2({width:'100%',minimumResultsForSearch:0,dropdownAutoWidth:false,dropdownParent:jQuery(parent)});
  const instance=$select.data('select2');
  instance?.$dropdownContainer?.addClass('zynko-rte-format-dropdown');
  instance?.$dropdown?.addClass('zynko-rte-format-dropdown-inner');
  instance?.$selection?.attr('aria-label',select.getAttribute('aria-label')||'Formato');
  $select.on('select2:opening.zynkoRte',remember);
  $select.on('select2:select.zynkoRte',()=>{restore();select.dispatchEvent(new Event('change',{bubbles:true}));remember();});
 };
 const scan=root=>{if(root.matches?.(selector))enhance(root);root.querySelectorAll?.(selector).forEach(enhance);};
 window.ZynkoRichText.mountFormat=scan;
 const start=()=>{scan(document);new MutationObserver(records=>records.forEach(record=>record.addedNodes.forEach(node=>{if(node.nodeType===1)scan(node);}))).observe(document.body,{childList:true,subtree:true});};
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();


/* ZYNKO V2.31.67 · Cabeceras premium universales para tarjetas administrativas */
(()=>{
  const rules=[
    [/sitio público|redes sociales/i,['fa-solid fa-globe','Sitio público']],
    [/servidor|dominio|\.env/i,['fa-solid fa-server','Infraestructura']],
    [/proveedor de envío|correo|smtp|microsoft graph/i,['fa-solid fa-envelope-circle-check','Mensajería']],
    [/identidad|empresa/i,['fa-solid fa-building','Empresa']],
    [/branding|apariencia|marca/i,['fa-solid fa-palette','Identidad visual']],
    [/experiencia|preferencias/i,['fa-solid fa-sliders','Experiencia']],
    [/seo|posicionamiento|robots|sitemap/i,['fa-solid fa-magnifying-glass-chart','SEO']],
    [/versión|version/i,['fa-solid fa-code-branch','Sistema']],
    [/nivo|chatbot|ia/i,['fa-solid fa-robot','NIVO']],
    [/integracion|api|webhook/i,['fa-solid fa-plug','Integraciones']],
    [/canal|whatsapp|messenger/i,['fa-solid fa-tower-broadcast','Canales']],
    [/suscrip|plan|factur|billing/i,['fa-solid fa-credit-card','Suscripciones']],
    [/usuario|equipo|rol/i,['fa-solid fa-users-gear','Accesos']],
    [/seguridad|sesion/i,['fa-solid fa-shield-halved','Seguridad']],
    [/dashboard|resumen|actividad|métrica/i,['fa-solid fa-chart-line','Resumen']],
    [/convers|bandeja|contacto/i,['fa-solid fa-inbox','Conversaciones']],
    [/onboarding|inicio guiado/i,['fa-solid fa-route','Configuración']],
  ];
  const findMeta=text=>{
    for(const [rx,meta] of rules)if(rx.test(text))return meta;
    return ['fa-solid fa-layer-group','ZYNKO'];
  };
  const enhance=head=>{
    if(!head||head.dataset.zynkoCardHead==='1'||head.classList.contains('premium-card-head'))return;
    if(head.closest('.conv-list,.chat,.info,.modal-shell,.hero-panel,.metric-grid'))return;
    const copy=head.querySelector(':scope > div');
    if(!copy)return;

    // Las cabeceras que ya renderizan su propio icono no deben recibir otro
    // icono desde el mejorador universal. Esto evita duplicados visuales.
    if(copy.querySelector(':scope > .env-panel-icon, :scope > .premium-card-head-icon, :scope > .zynko-card-head-icon')){
      head.dataset.zynkoCardHead='1';
      return;
    }
    const title=copy.querySelector('b,h2,h3,h4');
    if(!title)return;
    const text=(title.textContent||'').trim();
    if(!text)return;
    const [iconClass,context]=findMeta(text);
    let icon=title.querySelector(':scope > i');
    const iconBox=document.createElement('span');
    iconBox.className='zynko-card-head-icon';
    if(icon){icon.remove();iconBox.append(icon)}else{icon=document.createElement('i');icon.className=iconClass;iconBox.append(icon)}
    copy.classList.add('zynko-card-head-copy');
    const inner=document.createElement('span');inner.className='zynko-card-head-text';
    while(copy.firstChild)inner.append(copy.firstChild);
    copy.append(iconBox,inner);
    head.classList.add('zynko-card-head');
    head.dataset.zynkoCardHead='1';
    if(head.children.length===1){
      const chip=document.createElement('span');chip.className='zynko-card-head-context';chip.innerHTML=`<i class="fa-solid fa-circle-check"></i><span>${context}</span>`;head.append(chip);
    }else{
      [...head.children].slice(1).forEach(el=>el.classList.add('zynko-card-head-side'));
    }
  };
  const scan=root=>root.querySelectorAll?.('.panel > .panel-head,.panel.spaced > .panel-head').forEach(enhance);
  const start=()=>{
    scan(document);
    new MutationObserver(records=>records.forEach(r=>r.addedNodes.forEach(n=>{if(n.nodeType===1){if(n.matches?.('.panel-head'))enhance(n);scan(n)}}))).observe(document.body,{childList:true,subtree:true});
  };
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();

// Floating composer panels share viewport positioning without blocking the application.
window.ZynkoPositionComposerPopover=(panel,anchor)=>{
  const rect=anchor.getBoundingClientRect();
  const viewport=window.visualViewport;
  const left=viewport?.offsetLeft||0,top=viewport?.offsetTop||0;
  const width=viewport?.width||innerWidth,height=viewport?.height||innerHeight;
  const above=rect.top-top-12,below=top+height-rect.bottom-12;
  panel.style.maxWidth=Math.min(380,width-16)+'px';
  panel.style.maxHeight=Math.max(80,Math.max(above,below))+'px';
  panel.style.left=Math.max(left+8,Math.min(rect.left,left+width-panel.offsetWidth-8))+'px';
  panel.style.top=(above>=panel.offsetHeight||above>=below
    ? Math.max(top+8,rect.top-panel.offsetHeight-8)
    : rect.bottom+8)+'px';
};
