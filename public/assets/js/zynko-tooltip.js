/* ZYNKO V2.31.12 · Tooltip premium global */
(()=>{
  const root=document.currentScript?.zynkoTooltipRoot||document;
  const embedded=root instanceof ShadowRoot;
  const host=embedded?root:document.body;
  if(root.querySelector('#zynkoPremiumTooltip'))return;
  const tip=document.createElement('div');
  tip.id='zynkoPremiumTooltip';tip.className='zynko-tooltip';tip.setAttribute('role','tooltip');host.append(tip);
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
    tracker.disconnect();
    if(current)describe(current,false);
    tip.classList.remove('is-visible');current=null;
  };
  const place=()=>{
    if(!current)return;
    const r=current.getBoundingClientRect(),tr=tip.getBoundingClientRect(),pad=10;
    if(current.closest('[hidden],[inert],[aria-hidden=true]')||!current.getClientRects().length||r.bottom<=0||r.top>=innerHeight||r.right<=0||r.left>=innerWidth){hide();return;}
    const above=r.top-tr.height-9,below=r.bottom+9;
    const top=above>=pad||below+tr.height>innerHeight-pad&&r.top>innerHeight-r.bottom;
    tip.style.left=Math.round(Math.max(pad,Math.min(r.left+(r.width-tr.width)/2,innerWidth-tr.width-pad)))+'px';
    tip.style.top=Math.round(Math.max(pad,Math.min(top?above:below,innerHeight-tr.height-pad)))+'px';
    tip.dataset.placement=top?'top':'bottom';
  };
  const tracker=new ResizeObserver(place);
  const show=el=>{
    const value=el?.dataset.zynkoTooltip;
    if(!value||el.closest('[hidden],[inert],[aria-hidden=true]')){hide();return;}
    if(current&&current!==el)hide();
    // Native dialogs live in the top layer, above the document tooltip portal.
    const portal=el.closest('dialog:modal')||host;
    if(tip.parentNode!==portal)portal.append(tip);
    current=el;
    tracker.observe(el.closest('[role=dialog],.modal-card,dialog')||el);
    if(tip.textContent!==value)tip.textContent=value;
    describe(el,true);
    tip.classList.add('is-visible');
    place();
  };
  if(!embedded)root.addEventListener('close',event=>{
    if(event.target.contains(tip)){hide();host.append(tip);}
  },true);
  prepare(root);
  root.addEventListener('mouseover',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el)show(el)});
  root.addEventListener('mouseout',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el&&!el.contains(e.relatedTarget))hide()});
  root.addEventListener('focusin',e=>{const el=e.target.closest?.('[data-zynko-tooltip]');if(el)show(el)});
  root.addEventListener('focusout',e=>{if(e.target.closest?.('[data-zynko-tooltip]'))hide()});
  root.addEventListener('zynko:modalopen',hide);
  root.addEventListener('keydown',event=>{if(event.key==='Escape')hide()});
  if(!embedded)window.addEventListener('blur',hide);
  root.addEventListener('scroll',place,{capture:true,passive:true});
  if(!embedded)window.addEventListener('resize',place,{passive:true});
  new MutationObserver(records=>{
    let refresh=false;
    for(const record of records){
      if(record.type==='childList'){
        record.addedNodes.forEach(node=>{if(node.nodeType===1)prepare(node)});
        if(current&&!current.isConnected){hide();if(!tip.isConnected)host.append(tip);}
      }else if(record.attributeName==='title'){
        prepareTitle(record.target);
      }else if(record.target===current||record.target.contains(current)){
        refresh=true;
      }
    }
    if(current&&refresh)show(current);
  }).observe(host,{childList:true,subtree:true,attributes:true,attributeFilter:['title','data-zynko-tooltip','hidden','inert']});
})();
