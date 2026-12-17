/** ZYNKO — Tarjetas plegables, un solo diseño para todos los módulos.
 * Conserva los nodos y formularios originales (sin clonar controles ni reemplazar eventos).
 */
(()=>{'use strict';
 const start=()=>{
  const page=new URLSearchParams(location.search).get('page')||'';
  const supported=['dashboard','users','companies','chatbot','billing','webchat','inbox'];
  if(!supported.includes(page))return;
  const source=document.querySelector('script[src*="zynko-fold-panels.js"]');
  const prefix='zynko:panel:v1:'+String(source?.dataset.tenant||'0')+':'+String(source?.dataset.user||'0')+':'+page+':';
  const get=id=>{try{return localStorage.getItem(prefix+id)}catch(_){return null}};
  const save=(id,value)=>{try{localStorage.setItem(prefix+id,value)}catch(_){}};
  const el=(tag,cls,text)=>{const node=document.createElement(tag);if(cls)node.className=cls;if(text!==undefined)node.textContent=text;return node};
  const icon=(name)=>{const i=el('i','fa-solid fa-'+name);i.setAttribute('aria-hidden','true');return i};
  const toggle=(head,body,id,defaultOpen=true,preserveLayout=update=>update())=>{
    if(!head||!body||head.querySelector('.zynko-fold-button'))return;
    let open=get(id)!=='closed'&&(get(id)==='open'||defaultOpen);
    const button=el('button','zynko-fold-button');button.type='button';
    if(head.closest('[data-zynko-fold=nivo-explore]'))button.classList.add('secondary-action');
    const action=()=>open?zynkoUiLang('Ocultar','Hide'):zynkoUiLang('Mostrar','Show');
    const title=head.querySelector('b,strong,h2,h3')?.textContent?.trim()||'';
    const glyph=icon(open?'chevron-up':'chevron-down'),label=el('span','',action());
    button.append(glyph,label);
    // Accessibility: keep aria-expanded synchronized with the content state.
    const contentId='zynko-fold-'+page+'-'+id;body.id=body.id||contentId;button.setAttribute('aria-controls',body.id);
    head.append(button);
    const apply=()=>{
      const tooltip=[action(),title].filter(Boolean).join(' ');
      body.hidden=!open;
      button.setAttribute('aria-expanded',String(open));
      button.setAttribute('aria-label',tooltip);
      button.dataset.zynkoTooltip=tooltip;
      label.textContent=action();
      glyph.className='fa-solid fa-'+(open?'chevron-up':'chevron-down');
      head.closest('.zynko-fold-shell')?.classList.toggle('zynko-fold-closed',!open);
    };
    button.addEventListener('click',()=>{open=!open;save(id,open?'open':'closed');preserveLayout(apply)});
    apply();
  };
  window.ZynkoFoldPanels={attach:toggle};
  const shell=(target,id,title,description,fa,defaultOpen=true)=>{
    if(!target||target.dataset.zynkoFolded)return;
    const wrapper=el('div','panel spaced zynko-fold-shell');
    wrapper.dataset.zynkoFold=id;wrapper.setAttribute('aria-label',title);
    if(target.classList.contains('widget-hidden'))wrapper.classList.add('widget-hidden');
    const head=el('div','panel-head premium-card-head zynko-fold-head');
    const mark=el('span','premium-card-head-icon');mark.append(icon(fa||'layer-group'));
    const copy=el('div','zynko-fold-head-copy');copy.append(el('b','',title),el('small','',description));head.append(mark,copy);
    const body=el('div','zynko-fold-content');target.before(wrapper);wrapper.append(head,body);body.append(target);target.dataset.zynkoFolded='1';
    toggle(head,body,id,defaultOpen);return wrapper;
  };
  const internal=(section,id,defaultOpen=true)=>{
    if(!section||section.dataset.zynkoFolded)return;
    const head=section.querySelector(':scope > .panel-head, :scope > .premium-card-head');if(!head)return;
    // Preserve forms, buttons and labels exactly where their existing listeners expect them.
    const body=el('div','zynko-fold-content');
    const other=[...section.children].filter(child=>child!==head);
    if(!other.length)return;
    head.after(body);other.forEach(child=>body.append(child));
    section.classList.add('zynko-fold-shell');head.classList.add('zynko-fold-existing-head');section.dataset.zynkoFolded='1';
    toggle(head,body,id,defaultOpen);
  };
  const choose=(selector,id,title,description,fa,defaultOpen)=>{
    const target=document.querySelector(selector);
    if(!target)return;
    const prerendered=target.closest('.zynko-server-fold[data-zynko-fold="'+id+'"]');
    if(prerendered){
      const head=prerendered.querySelector(':scope > .zynko-fold-head');
      const body=prerendered.querySelector(':scope > .zynko-fold-content');
      if(head&&body){target.dataset.zynkoFolded='1';toggle(head,body,id,defaultOpen);return prerendered;}
    }
    return shell(target,id,title,description,fa,defaultOpen);
  };
  if(page==='dashboard'){
    internal(document.querySelector('.dashboard-quick-actions'),'quick-actions',true);
    internal(document.querySelector('.service-center'),'critical-services',true);
    choose('section[data-widget="kpis"]','channel-kpis',zynkoUiLang('Indicadores de canales','Channel indicators'),zynkoUiLang('Canales configurados y conversaciones abiertas.','Configured channels and open conversations.'),'chart-simple',true);
    choose('section.dashboard-grid','activity-channels',zynkoUiLang('Actividad de mensajes y canales','Message and channel activity'),zynkoUiLang('Últimos mensajes y estado de tus canales.','Recent messages and channel status.'),'chart-column',true);
  }
  if(page==='users'){
    choose('.users-kpis','users-kpis',zynkoUiLang('Indicadores de usuarios','User indicators'),zynkoUiLang('Resumen actualizado de tu equipo.','Current overview of your team.'),'users',true);
    internal(document.querySelector('.users-filter-panel'),'users-filters',true);
  }
  if(page==='companies'){
    choose('section.premium-kpis','companies-kpis',zynkoUiLang('Indicadores de empresas','Company indicators'),zynkoUiLang('Resumen de empresas y suscripciones.','Overview of companies and subscriptions.'),'building',true);
    internal(document.querySelector('.company-control-panel'),'companies-filters',true);
  }
  if(page==='billing'){
    choose('.billing-kpis','billing-kpis',zynkoUiLang('Indicadores de suscripciones','Subscription indicators'),zynkoUiLang('Estado general del catálogo comercial.','Current status of the plan catalog.'),'layer-group',true);
    internal(document.querySelector('.billing-filter-panel'),'billing-filters',true);
  }
  if(page==='chatbot'){
    choose('#zynkoSectionNavigator .zynko-section-nav-controls','nivo-explore','','','layer-group',false);
    choose('.nivo-kpis','nivo-kpis',zynkoUiLang('Indicadores de NIVO IA','NIVO AI indicators'),zynkoUiLang('Estado, conocimiento, reglas y aprendizaje.','Status, knowledge, rules and learning.'),'robot',location.hash!=='#conversation-flows');
    choose('.nivo-ai-explainer','nivo-flow',zynkoUiLang('NIVO IA y Web Chat','NIVO AI and Web Chat'),zynkoUiLang('Reglas, conocimiento, transferencia y bandeja.','Rules, knowledge, handoff and inbox.'),'diagram-project',location.hash!=='#conversation-flows');
    // El explorador de secciones existente conserva su propia navegación y guardado.
  }
  if(page==='webchat'){
    // One navigable section selector (Select2 with its own search) plus a separate KPI card.
    // The original preview stays in the right column; never clone form elements.
    const root=document.querySelector('.nivo-webchat-page');
    const layout=root?.querySelector('.webchat-layout');
    if(root&&layout){
      const sections={design:layout.querySelector(':scope > section.panel'),installations:root.querySelector('#installations')};
      const kpis=root.querySelector('.premium-kpis');
      const entries=[['design',zynkoUiLang('Diseño y comportamiento','Appearance and behavior')],['installations',zynkoUiLang('Instalación en sitios web','Website installation')]].filter(([key])=>sections[key]);
      const navigator=root.querySelector('.zynko-webchat-nav')||el('div','panel zynko-webchat-nav');
      if(!navigator.querySelector('#zynkoWebchatSectionSelect'))navigator.innerHTML='<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-layer-group"></i></span><div><b>Explorar secciones</b><small>Selecciona la sección que deseas configurar; la vista previa permanece visible.</small></div></div><div class="zynko-section-nav-controls"><div class="zynko-section-search"><i class="fa-solid fa-magnifying-glass"></i><input id="zynkoWebchatSectionSearch" placeholder="Buscar sección…" autocomplete="off"><button type="button" id="zynkoWebchatSectionClear" hidden aria-label="Borrar búsqueda"><i class="fa-solid fa-xmark"></i></button></div><div class="field"><label for="zynkoWebchatSectionSelect">Sección</label><select id="zynkoWebchatSectionSelect" aria-label="Seleccionar sección"></select></div></div>';
      const select=navigator.querySelector('#zynkoWebchatSectionSelect');
      if(!select.options.length)entries.forEach(([id,title])=>{const option=el('option','',title);option.value=id;select.append(option)});
      if(!navigator.isConnected)layout.before(navigator);
      // Indicators always appear directly below the section picker, independently of the chosen section.
      if(kpis){if(!kpis.closest('.zynko-server-fold'))navigator.after(kpis);choose('.premium-kpis','webchat-usage',zynkoUiLang('Indicadores de uso','Usage indicators'),zynkoUiLang('Sitios registrados, visitantes y mensajes.','Registered sites, visitors and messages.'),'chart-column',true)}
      const left=el('div','zynko-webchat-config-column');
      const preview=layout.querySelector(':scope > .nivo-webchat-rail');
      if(preview)layout.insertBefore(left,preview);else layout.prepend(left);
      entries.forEach(([id])=>left.append(sections[id]));
      if(sections.design)sections.design.id='design';
      const show=key=>{
        if(!sections[key])return;
        entries.forEach(([id])=>sections[id].classList.toggle('zynko-webchat-section-hidden',id!==key));
        if(select.value!==key){select.value=key;if(window.jQuery&&jQuery.fn.select2&&jQuery(select).hasClass('select2-hidden-accessible'))jQuery(select).trigger('change.select2')}
      };
      // Select2 emits change through jQuery; addEventListener alone does not observe that event.
      // Bind both event systems without changing the original select, its options or existing handlers.
      select.addEventListener('change',()=>navigate(select.value));
      if(window.jQuery){
        jQuery(select).on('change.zynkoWebchatSections',()=>navigate(select.value));
      }
      // Reuse Select2 with its searchable dropdown. The plugin remains the single visible selector.
      if(window.jQuery&&jQuery.fn.select2){
        jQuery(select).select2({width:'100%',minimumResultsForSearch:0,dropdownAutoWidth:false,dropdownParent:jQuery(navigator)});
      }else if(typeof window.ZynkoSearchSelects==='function')window.ZynkoSearchSelects(navigator);
      const search=navigator.querySelector('#zynkoWebchatSectionSearch');
      const clear=navigator.querySelector('#zynkoWebchatSectionClear');
      search.addEventListener('input',()=>{
        const q=search.value.trim().toLocaleLowerCase();clear.hidden=!q;
        if(!q)return;
        const first=entries.find(([,title])=>title.toLocaleLowerCase().includes(q));
        if(first)navigate(first[0]);
      });
      clear.addEventListener('click',()=>{search.value='';clear.hidden=true;search.focus()});
      const navigate=zynkoSectionHistory(key=>entries.some(([id])=>id===key)?key:entries[0]?.[0],show);
      root.classList.add('zynko-webchat-ready');
    }
  }
 };
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})();
