(()=>{
  'use strict';
  const text=(es,en)=>document.documentElement.lang.toLowerCase().startsWith('en')?en:es;
  const types={
    success:['circle-check','Operación completada','Operation completed',5000],
    error:['circle-xmark','No se pudo completar la operación','Unable to complete the operation',8000],
    warning:['triangle-exclamation','Se requiere atención','Attention required',5000],
    info:['circle-info','Información del sistema','System information',5000],
    loading:['spinner','Procesando','Processing'],
    progress:['rotate','Progreso','Progress'],
    security:['shield-halved','Aviso de seguridad','Security notice'],
    offline:['plug-circle-xmark','Conexión interrumpida','Connection interrupted']
  };
  let host;
  let offline;
  const timers=new Set();
  const reloadKey='zynko.notification.reload';
  const remaining=(time,elapsed)=>Math.max(0,time-elapsed);
  const unit=percent=>Math.max(0,Math.min(100,percent));

  window.showNotify=(type='info',title='',message='',options={})=>{
    if(window.ZynkoSession?.ended){
      const dismissed=document.createElement('article');
      dismissed.dismiss=()=>{};
      dismissed.update=()=>dismissed;
      return dismissed;
    }
    if(!host){
      host=document.createElement('section');
      host.className='zynko-notify-host';
      host.setAttribute('aria-label',text('Notificaciones','Notifications'));
      document.body.appendChild(host);
    }
    // Merge repeated informational outcomes only. Actionable notices keep their own handlers.
    if(types[type]?.[3]&&!options?.critical){
      const duplicate=[...host.children].find(item=>!item.inert&&item.dataset.kind===type&&
        item.querySelector('b')?.textContent===(title||text(types[type][1],types[type][2]))&&
        item.querySelector('p')?.textContent===(message||'')&&!item.querySelector('.zynko-notify-copy button,.zynko-notify-copy a'));
      if(duplicate)return duplicate;
    }
    const notice=document.createElement('article');
    notice.className='zynko-notify';
    notice.innerHTML='<span class="zynko-notify-icon" aria-hidden="true"><i></i></span><div class="zynko-notify-copy"><b></b><p></p></div><button type="button"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button><div class="zynko-notify-track"><span></span></div>';
    const icon=notice.querySelector('.zynko-notify-icon i');
    const copy=notice.querySelector('.zynko-notify-copy');
    const heading=copy.querySelector('b');
    const description=copy.querySelector('p');
    const button=notice.querySelector('button');
    const track=notice.querySelector('.zynko-notify-track');
    const bar=track.firstElementChild;
    const pauses=new Set(document.hidden?['visibility']:[]);
    let closed=false,timer=0,start=0,left=0,total=0;
    button.setAttribute('aria-label',text('Cerrar notificación','Dismiss notification'));

    button.dataset.zynkoWindow='close';
    button.dataset.zynkoTooltip=button.getAttribute('aria-label');
    const suspend=()=>{
      if(!timer)return;
      clearTimeout(timer);
      timer=0;
      left=remaining(left,performance.now()-start);
      bar.style.transitionDuration='0ms';
      bar.style.transform='scaleX('+left/total+')';
    };
    const resume=()=>{
      if(closed||pauses.size||!total||timer)return;
      if(left<=0){notice.dismiss();return;}
      start=performance.now();
      bar.style.transitionDuration=left+'ms';
      bar.style.transform='scaleX(0)';
      timer=setTimeout(()=>{
        if(notice.contains(document.activeElement))pause('focus',true);
        else notice.dismiss();
      },left);
    };
    const pause=(key,on)=>{
      if(on){pauses.add(key);suspend();}
      else{pauses.delete(key);resume();}
    };
    const onVisibility=()=>pause('visibility',document.hidden);
    const reduced=()=>window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    notice.dismiss=()=>{
      if(closed)return;
      closed=true;
      suspend();
      timers.delete(onVisibility);
      notice.classList.remove('show');
      notice.inert=true;
      setTimeout(()=>notice.remove(),reduced()?0:180);
    };
    notice.reload=()=>{
      if(!closed&&notice.dataset.kind==='success'){
        try{sessionStorage.setItem(reloadKey,JSON.stringify({url:location.href,expires:Date.now()+15000}));}catch(_){}
      }
      location.reload();
    };
    const paint=(nextType,nextTitle,nextMessage,nextOptions)=>{
      if(closed)return notice;
      const fallback=nextType==='danger'?'error':'info';
      const kind=Object.hasOwn(types,nextType)?nextType:fallback;
      const [glyph,es,en,duration=0]=types[kind];
      const progress=kind==='progress'&&Number.isFinite(nextOptions?.progress)?unit(nextOptions.progress):null;
      const indeterminate=kind==='loading'||kind==='offline'||(kind==='progress'&&progress===null);
      suspend();
      total=left=nextOptions?.critical?0:duration;
      track.hidden=!total&&!indeterminate&&kind!=='progress';
      notice.dataset.kind=kind;
      icon.className='fa-solid fa-'+glyph+(kind==='loading'?' fa-spin':'');
      copy.setAttribute('role',kind==='security'||kind==='error'?'alert':'status');
      copy.setAttribute('aria-atomic','true');
      heading.textContent=nextTitle||text(es,en);
      description.textContent=nextMessage||'';
      description.hidden=!description.textContent;
      track.classList.toggle('indeterminate',indeterminate);
      track.setAttribute('aria-hidden',kind==='progress'?'false':'true');
      if(kind==='progress'){
        track.setAttribute('role','progressbar');
        track.setAttribute('aria-label',text('Progreso de la operación','Operation progress'));
      }else{
        track.removeAttribute('role');
        track.removeAttribute('aria-label');
      }
      if(progress===null)track.removeAttribute('aria-valuenow');
      else track.setAttribute('aria-valuenow',String(progress));
      bar.style.transitionDuration='0ms';
      bar.style.transform=progress===null?'scaleX(1)':'scaleX('+progress/100+')';
      notice.classList.add('show');
      // Commit the initial bar width before animating a new timed notice.
      if(total)bar.getBoundingClientRect();
      resume();
      return notice;
    };
    notice.update=paint;
    notice.addEventListener('pointerenter',e=>{if(e.pointerType!=='touch')pause('hover',true);});
    notice.addEventListener('pointerleave',()=>pause('hover',false));
    button.addEventListener('focus',()=>pause('focus',true));
    button.addEventListener('blur',()=>pause('focus',false));
    button.addEventListener('click',notice.dismiss);
    timers.add(onVisibility);
    host.appendChild(notice);
    return paint(type,title,message,options);
  };
  document.addEventListener('visibilitychange',()=>timers.forEach(refresh=>refresh()));
  document.addEventListener('zynko:session-ended',()=>{
    host?.querySelectorAll('.zynko-notify').forEach(notice=>notice.dismiss?.());
  });
  const showOffline=()=>{
    if(!document.body)return;
    offline?.dismiss();
    offline=window.showNotify('offline','',text('Esperando a que se restablezca la conexión.','Waiting for the connection to return.'));
  };
  addEventListener('offline',showOffline);
  addEventListener('online',()=>{offline?.dismiss();offline=null;});
  const initialize=()=>{
    if(navigator.onLine===false)showOffline();
    try{
      const saved=JSON.parse(sessionStorage.getItem(reloadKey));
      sessionStorage.removeItem(reloadKey);
      if(saved?.url===location.href&&saved.expires>Date.now())
        window.showNotify('success','',text('Los cambios se aplicaron correctamente.','Changes were applied successfully.'));
    }catch(_){}
  };
  if(document.body)initialize();
  else document.addEventListener('DOMContentLoaded',initialize,{once:true});
})();
