(() => {
 const t=zynkoUiLang, clock=s=>Number.isFinite(s)?Math.floor(s/60)+':'+String(Math.floor(s%60)).padStart(2,'0'):'–:––';
 const el=(tag,cls='',text='')=>Object.assign(document.createElement(tag),{className:cls,textContent:text});
 const button=(icon,title,label='')=>{
   const b=el('button','av-control',label); b.type='button'; b.title=title;b.setAttribute('aria-label',title);
   b.prepend(el('i','fa-solid fa-'+icon));return b;
 };
 let active;
 const visible=new IntersectionObserver(entries=>entries.forEach(({target,isIntersecting})=>{
   if(!isIntersecting)return;
   visible.unobserve(target);
   const node=target.querySelector('audio,video');if(node&&!node.src)node.src=node.dataset.src;
 }),{rootMargin:'80px'});
 function drawWave(canvas,peaks,fraction=1){
   const width=canvas.clientWidth,height=canvas.clientHeight;
   if(!width||!height||!peaks.length)return;
   const ratio=window.devicePixelRatio||1;
   canvas.width=Math.round(width*ratio);canvas.height=Math.round(height*ratio);
   const pen=canvas.getContext('2d');
   const step=canvas.width/peaks.length,bar=Math.max(1,Math.round(step*.52));
   for(let index=0;index<peaks.length;index++){
     const h=Math.max(Math.round(2*ratio),Math.round(Math.sqrt(peaks[index])*canvas.height*.88));
     pen.fillStyle=index/peaks.length<fraction?'#0c9489':'#88abb5';
     pen.fillRect(Math.round(index*step+(step-bar)/2),Math.round((canvas.height-h)/2),bar,h);
   }
 }
 window.ZynkoDrawAudioWave=drawWave;
 async function waveform(url){
   if(!window.AudioContext)return null;
   let context;
   try{
     const response=await fetch(url,{credentials:'same-origin'});
     if(!response.ok||Number(response.headers.get('Content-Length'))>5242880)return null;
     context=new AudioContext();
     const data=(await context.decodeAudioData(await response.arrayBuffer())).getChannelData(0);
     return Array.from({length:80},(_,index)=>{
       let peak=0;
       const end=Math.floor((index+1)*data.length/80);
       for(let j=Math.floor(index*data.length/80);j<end;j+=4)peak=Math.max(peak,Math.abs(data[j]));
       return peak;
     });
   }catch{return null}
   finally{if(context)void context.close().catch(()=>{});}
 }
 function intelligence(box,url,video){
   const params=new URL(url,location.href).searchParams;
   const title=video?t('Analizar con NIVO IA','Analyze with NIVO AI'):t('Transcribir con NIVO IA','Transcribe with NIVO AI');
   const trigger=button('wand-magic-sparkles',title,title),panel=el('div','av-panel');
   trigger.classList.add('av-nivo');panel.hidden=true;panel.setAttribute('aria-live','polite');
   box.append(trigger,panel);
   let busy=false, timer;
   const run=async(start=false)=>{
     if(busy||!box.isConnected||panel.hidden)return;
     busy=true;panel.textContent=t('Consultando…','Checking…');
     try{
       const fd=new FormData();
       fd.set('csrf',document.querySelector('#messageForm [name=csrf]')?.value||'');
       fd.set('action','inbox_media_ai');fd.set('operation',start?'start':'read');
       for(const key of ['message_id','index'])fd.set(key,params.get(key));
       const r=await zynkoAuthenticatedFetch(location.href,{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body:fd});
       const j=await r.json();
       if(!j.ok){panel.textContent=j.message;return}
       const d=j.data;panel.replaceChildren();
       for(const [key,label] of Object.entries({language:t('Idioma','Language'),text:t('Transcripción','Transcript'),summary:t('Resumen','Summary'),translation:t('Traducción','Translation'),visual:t('Fotogramas','Frames')})){
         const value=d.result?.[key];if(!value)continue;
         const copy=button('copy',t('Copiar ','Copy ')+label);
         copy.onclick=async()=>{try{await navigator.clipboard.writeText(value);copy.firstChild.className='fa-solid fa-check'}catch{copy.title=t('Selecciona el texto para copiar','Select the text to copy')}};
         const h=el('strong','',label);h.append(copy);panel.append(h,el('div','av-copy',value));
       }
       for(const seg of d.result?.segments||[])panel.append(el('div','',clock(seg.start)+' · '+seg.text));
       if(d.state==='ready'){
          const go=button('bolt',title,title);
          panel.append(el('small','',t('Se enviará contenido al proveedor autorizado. Puede generar consumo.','Content will be sent to the authorized provider. Charges may apply.')),go);
          go.onclick=()=>run(true);
       }else if(['queued','running'].includes(d.state)){
          panel.append(el('small','',t('Procesamiento pendiente…','Processing pending…')));
          timer=setTimeout(()=>run(),5000);
       }else if(d.state!=='done')panel.append(el('small','',({
          blocked:t('Revisa permisos, límites y configuración multimedia.','Check permissions, limits and media settings.'),
          review:t('Requiere revisión. No se repetirá la solicitud.','Review required. The request will not be repeated.'),
          format:t('Formato o pista no compatible.','Unsupported format or track.'),
          duration:t('El archivo supera los límites de procesamiento.','File exceeds processing limits.'),
          unavailable:t('Proveedor o conversión no disponible para este canal.','Provider or conversion unavailable for this channel.')
       })[d.state]||t('Procesamiento no disponible.','Processing unavailable.')));
     }catch{panel.textContent=t('No se pudo consultar el resultado.','Unable to retrieve results.')}
     finally{busy=false}
   };
   trigger.onclick=()=>{clearTimeout(timer);panel.hidden=!panel.hidden;trigger.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)run()};
 }
 function player(link,url,video,local=false){
   const inline=local?url:url+'&inline=1';
   const box=el('div','av-player'), media=el(video?'video':'audio'),bar=el('div','av-bar');
   media.preload='metadata';media.playsInline=true;media.dataset.src=inline+(video?'#t=0.01':'');
   const play=button('play',t('Reproducir','Play')), speed=button('gauge',t('Velocidad','Speed'),'1×');
   const range=(title,max,value)=>{const input=el('input');input.type='range';input.min=0;input.step=.01;input.max=max;input.value=value;input.title=title;input.setAttribute('aria-label',title);return input};
   const seek=range(t('Posición','Position'),1,0),volume=range(t('Volumen','Volume'),1,1);
   seek.disabled=true;
   const time=el('small','','0:00 / –:––'),timeline=el('div','av-time'),canvas=el('canvas');
   canvas.hidden=true;
   const wave=el('div','av-wave-track');wave.append(canvas,seek);timeline.append(wave,time);
   let peaks;
   const redraw=()=>{if(peaks)drawWave(canvas,peaks,media.duration>0?media.currentTime/media.duration:0)};
   const prepare=async()=>{
     if(video||canvas.dataset.read||!Number.isFinite(media.duration)||media.duration>600)return;
     canvas.dataset.read='1';
     peaks=await waveform(inline);
     if(peaks&&canvas.isConnected){
       canvas.hidden=false;wave.classList.add('has-wave');redraw();
     }
   };
   media.addEventListener('durationchange',prepare);
   const resize=new ResizeObserver(redraw);resize.observe(wave);
   box.zynkoStopObserving=()=>resize.disconnect();
   const error=el('small','av-error');error.setAttribute('role','status');
   const fail=()=>error.textContent=t('Formato incompatible o archivo no disponible. Prueba la descarga.','Unsupported format or unavailable file. Try downloading.');
   media.onerror=fail;
   const toggle=()=>{if(media.paused){if(!media.src)media.src=media.dataset.src;media.play().catch(fail)}else media.pause()};
   play.onclick=toggle;
   media.onplay=()=>{
     if(active!==media)active?.pause();active=media;
     void prepare();
   };
   const update=()=>{
     time.textContent=clock(media.currentTime)+' / '+clock(media.duration);
     if(Number.isFinite(media.duration)&&media.duration>0){seek.max=media.duration;seek.disabled=false;seek.value=media.currentTime}
     play.firstChild.className='fa-solid fa-'+(media.paused?'play':'pause');
     play.title=media.paused?t('Reproducir','Play'):t('Pausar','Pause');play.setAttribute('aria-label',play.title);
     box.classList.toggle('playing',!media.paused);redraw();
   };
   for(const event of ['timeupdate','durationchange','play','pause','ended'])media.addEventListener(event,update);
   seek.oninput=()=>media.currentTime=+seek.value;volume.oninput=()=>media.volume=+volume.value;
   speed.onclick=()=>{media.playbackRate=media.playbackRate===2?1:media.playbackRate+.5;speed.lastChild.textContent=media.playbackRate+'×'};
   const controls=el('div','av-actions');volume.className='av-volume';
   if(video)controls.append(speed,el('i','fa-solid fa-volume-high'),volume);
   else{
     const volumeMenu=el('details','av-volume-menu'),toggle=el('summary','av-control');
     toggle.title=t('Volumen','Volume');toggle.setAttribute('aria-label',toggle.title);
     toggle.append(el('i','fa-solid fa-volume-high'));volumeMenu.append(toggle,volume);
     controls.append(speed,volumeMenu);
   }
   bar.append(play,timeline);
   box.classList.add(video?'av-video-player':'av-audio-player');
   if(!video)bar.append(controls);
   box.append(media,bar,error);
   if(video){
     const expand=button('up-right-and-down-left-from-center',t('Ampliar','Expand')),full=button('expand',t('Pantalla completa','Full screen'));
     controls.append(expand,full);
     const frame=el('div','av-video-frame');
     const overlay=button('play',t('Reproducir video','Play video'));
     overlay.classList.add('av-video-overlay');
     overlay.onclick=toggle;
     media.onclick=toggle;
     frame.append(media,overlay,bar,controls);
     box.prepend(frame);
     media.addEventListener('play',()=>{
       frame.classList.add('has-played');
       if(document.activeElement===overlay)play.focus({preventScroll:true});
     });
     full.onclick=async()=>{try{if(media.requestFullscreen){media.controls=true;await media.requestFullscreen()}else media.webkitEnterFullscreen()}catch{media.controls=false;expand.click()}};
     media.onfullscreenchange=()=>media.controls=document.fullscreenElement===media;
     expand.onclick=()=>{
       const modal=document.querySelector('#messageMediaModal'),slot=modal.querySelector('#expandedMedia');
       for(const node of slot.parentNode.children)node.hidden=node!==slot;
       modal.querySelector('#messageMediaModalName').textContent=link.dataset.mediaPreviewName;
       const download=modal.querySelector('#messageMediaModalDownload');
       download.hidden=false;download.href=url+'&download=1';
       const pos=media.currentTime;media.pause();media.controls=true;slot.append(media);
       if(Number.isFinite(media.duration))media.currentTime=pos;
       ZynkoModal.open(modal,expand);
       const observer=new MutationObserver(()=>{
         if(modal.classList.contains('open'))return;
         observer.disconnect();const at=media.currentTime;media.pause();media.controls=false;frame.prepend(media);if(Number.isFinite(media.duration))media.currentTime=at;slot.hidden=true;
       });observer.observe(modal,{attributes:true,attributeFilter:['class']});
     };
   }
   link.before(box);
   if(local){
     link.remove();
     media.src=inline;
     return;
   }
   link.dataset.mediaPreviewName=link.textContent.trim();
   link.title=t('Descargar','Download')+' · '+link.dataset.mediaPreviewName;
   link.className='av-download';link.setAttribute('aria-label',link.title);link.removeAttribute('target');
   link.replaceChildren(el('i','fa-solid fa-download'));
   link.href=url+'&download=1';
   link.download='';
   const footer=el('div','av-footer');
   footer.append(link);
   const text=box.closest('.message-bubble')?.querySelector('.message-text');
   if(text&&/^\[(audio|voice|nota de voz|video|vídeo)\]$/i.test(text.textContent.trim()))text.hidden=true;
   if(document.querySelector('#messages')?.dataset.mediaAi==='1')intelligence(box,url,video);
   box.append(footer);
   visible.observe(box);
 }
 window.ZynkoPreviewRecording=(container,url)=>{
   const placeholder=document.createElement('span');
   container.append(placeholder);
   player(placeholder,url,false,true);
 };
 const enhance=root=>{
   for(const link of root.querySelectorAll('.message-media a.message-file[data-mime]')){
     const url=link.getAttribute('href');
     if(!/^channel-media\.php\?message_id=\d+&index=\d+$/.test(url))continue;
     const mime=link.dataset.mime.trim().toLowerCase();
     const name=link.textContent.trim().toLowerCase();
     const format=mime.startsWith('audio/')?'audio':mime.startsWith('video/')?'video':'';
     const hint=link.dataset.providerType?.toLowerCase();
     const kind=format||(['audio','video'].includes(hint)?hint:'')||(mime==='application/ogg'?'audio':'')||
       (/^(?:audio|voice)(?: \(\d+\))?$|\.(?:ogg|opus|mp3|aac|m4a|wav|flac)$/.test(name)?'audio':
        /^(?:video|vídeo)(?: \(\d+\))?$|\.(?:mp4|webm|ogv|mov|3gp)$/.test(name)?'video':'');
     if(['audio','video'].includes(kind))player(link,url,kind==='video');
   }
 };
 enhance(document);
 new MutationObserver(records=>{
   for(const record of records){
     for(const node of record.addedNodes)if(node.nodeType===1&&node.isConnected)enhance(node);
     for(const node of record.removedNodes)if(node.nodeType===1&&!node.isConnected){
       for(const media of [...(node.matches?.('.av-player audio,.av-player video')?[node]:[]),...node.querySelectorAll('.av-player audio,.av-player video')]){visible.unobserve(media.parentElement);media.closest('.av-player')?.zynkoStopObserving?.();media.pause();if(media===active)active=null}
     }
   }
 }).observe(document.body,{childList:true,subtree:true});
})();
