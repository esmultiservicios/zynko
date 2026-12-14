/** ZYNKO · Explorador de secciones. Mantiene controles/formularios existentes. */
(()=>{'use strict';
 const boot=()=>{
  const nav=document.getElementById('zynkoSectionNavigator');if(!nav)return;
  const root=nav.closest('main')||document;
  const sectionPage=nav.dataset.sectionPage||'';
  const panelSelector=sectionPage==='chatbot' ? 'form#botForm > .nivo-section, main .nivo-section' : sectionPage==='settings' ? '#settingsForm > section.panel, section.panel' : 'section.panel';
  const settingsForm=sectionPage==='settings'?root.querySelector('#settingsForm'):null;
  // Settings has first panels inside the main form, but owner/server/SEO panels
  // are direct siblings of that form. All of them must be part of ONE navigator.
  const panels=[...new Set(root.querySelectorAll(panelSelector))].filter(el=>{
    if(el===nav||el.closest('.modal-shell'))return false;
    if(sectionPage==='settings')return (settingsForm&&el.parentElement===settingsForm)||el.parentElement===nav.parentElement;
    return !el.closest('section.panel section.panel');
  });
  if(panels.length<2){nav.remove();document.body.classList.add('zynko-section-ready');return;}
  const title=panel=>{const heading=panel.querySelector('.panel-head b,.panel-head strong,.premium-card-head b,.nivo-section-title,h2,h3');return (heading?.textContent||panel.id||zynkoUiLang('Sección','Section')).trim().replace(/\s+/g,' ').slice(0,90)};
  const data=panels.map((el,index)=>({el,index,name:title(el)}));
  if(sectionPage==='chatbot'){
    const select=nav.querySelector('#zynkoSectionSelect');
    const icons={'attention-policy':['clock','teal'],behavior:['sliders','blue'],solutions:['layer-group','teal'],rules:['bolt','amber'],'knowledge-sites':['globe','sky'],knowledge:['book-open','purple'],learning:['graduation-cap','purple'],'external-ai':['cloud','sky'],playground:['flask','teal'],'demo-agents':['headset','amber'],'nivo-flow-builder':['diagram-project','teal']};
    const anchor=item=>item.el.dataset.sectionAnchor||item.el.id;
    const entries=new Map(data.map(item=>[anchor(item),item]));
    for(const [id,item] of entries)select.add(new Option(item.name,id));
    const reveal=item=>{
      if(!item)return;
      select.value=anchor(item);
      for(const entry of data){
        entry.el.hidden=entry!==item;
        entry.el.classList.toggle('zynko-section-hidden',entry!==item);
      }
    };
    const fallback=data.find(item=>item.el.id==='behavior')||data[0];
    const choose=()=>{
      const item=entries.get(select.value);
      if(!item)return;
      navigate(anchor(item));
      if(anchor(item)!=='conversation-flows')item.el.scrollIntoView({block:'start'});
      else if(item.el.getBoundingClientRect().bottom<0)window.scrollTo(0,0);
    };
    const $=window.jQuery;
    if($?.fn.select2){
      const option=item=>{
        const [icon,tone]=icons[entries.get(item.id)?.el.id]||['layer-group','blue'];
        return $('<span class="nivo-section-choice">').attr('data-tone',tone)
          .append($('<i aria-hidden="true">').addClass('fa-solid fa-'+icon),document.createTextNode(item.text));
      };
      $(select).select2({width:'100%',minimumResultsForSearch:0,dropdownParent:$(document.body),
        dropdownCssClass:'zynko-section-dropdown',templateResult:option,templateSelection:option});
      $(select).on('select2:select',choose);
    }else select.addEventListener('change',choose);
    const navigate=zynkoSectionHistory(key=>{
      const target=document.getElementById(key);
      return entries.get(key)||(target&&data.find(item=>item.el.contains(target)))||fallback;
    },item=>{
      reveal(item);
      if($?.fn.select2)$(select).trigger('change.select2');
    });
    document.body.classList.add('zynko-section-ready');
    return;
  }
  if(!nav.querySelector('#zynkoSectionSelect'))nav.innerHTML='<div class="panel-head premium-card-head"><span class="premium-card-head-icon"><i class="fa-solid fa-layer-group"></i></span><div><b>Explorar secciones</b><small>Busca o selecciona qué configuración deseas consultar. No se pierden los cambios de los formularios.</small></div></div><div class="zynko-section-nav-controls"><div class="zynko-section-search"><i class="fa-solid fa-magnifying-glass"></i><input id="zynkoSectionSearch" type="text" placeholder="Buscar sección o configuración…" autocomplete="off" aria-label="Buscar secciones"><button type="button" id="zynkoSectionClear" title="Borrar búsqueda" aria-label="Borrar búsqueda" hidden><i class="fa-solid fa-xmark"></i></button></div><div class="field"><label for="zynkoSectionSelect">Sección</label><select id="zynkoSectionSelect" class="no-select2" aria-label="Seleccionar sección"></select></div></div><div id="zynkoSectionCount" class="field-help" role="status" aria-live="polite"></div>';
  const search=nav.querySelector('#zynkoSectionSearch'),select=nav.querySelector('#zynkoSectionSelect'),clear=nav.querySelector('#zynkoSectionClear'),counter=nav.querySelector('#zynkoSectionCount');
  const sectionKey=item=>item.el.dataset.sectionAnchor||item.el.id;
  let current=0;
  const $=window.jQuery;
  const refreshSelect=()=>{if($&&$.fn.select2&&$(select).data('select2'))$(select).trigger('change.select2');};
  const activate=index=>{
    const item=data.find(x=>x.index===Number(index))||data[0];if(!item)return;
    current=item.index;
    // Update the original select only AFTER receiving the user's choice.
    if(select.value!==String(current))select.value=String(current);
    data.forEach(x=>{const hide=x.index!==current;x.el.hidden=hide;x.el.classList.toggle('zynko-section-hidden',hide);});
    counter.textContent=zynkoUiLang(select.options.length+' sección(es) encontrada(s) · ',select.options.length+' sections found · ')+item.name;
    refreshSelect();
  };
  const render=()=>{
    const query=search.value.toLocaleLowerCase('es').trim();
    const matched=data.filter(x=>!query||x.name.toLocaleLowerCase('es').includes(query)||x.el.textContent.toLocaleLowerCase('es').includes(query));
    select.replaceChildren();
    const options=matched.some(x=>x.index===current)?matched:[data[current],...matched];
    options.forEach(x=>select.add(new Option(x.name,String(x.index))));
    clear.hidden=!query;
    activate(current);
    if(!matched.length)counter.textContent=zynkoUiLang('No se encontraron secciones. Prueba otra palabra.','No sections found. Try another search.');
  };
  const choose=value=>{
    const index=Number(value);
    if(value==null||value===''||!Number.isInteger(index)||!data.some(x=>x.index===index))return;
    const key=sectionKey(data[index]);
    if(key)navigate(key);
    else activate(index);
  };
  // Listen to native AND Select2 change. Other scripts can reset the widget's displayed state;
  // the selected value remains authoritative and no form gets rebuilt.
  select.addEventListener('change',()=>choose(select.value));
  if($){$(select).on('change.zynkoSectionNav select2:select.zynkoSectionNav',e=>{
      const selected=e.params?.data?.id ?? $(select).val();choose(selected);
    });}
  search.addEventListener('input',render);
  clear.addEventListener('click',()=>{search.value='';render();search.focus();});
  const navigate=zynkoSectionHistory(key=>{
    const target=document.getElementById(key);
    return data.find(item=>sectionKey(item)===key||(target&&item.el.contains(target)))||data[0];
  },item=>{current=item.index;render();});
  if($&&$.fn.select2){
    const $select=$(select);
    if($select.data('select2'))$select.select2('destroy');
    // Body positioning avoids the right-clipped dropdown produced by nested panels.
    $select.removeClass('no-select2').addClass('select2');
    $select.select2({width:'100%',dropdownParent:$(document.body),minimumResultsForSearch:0,dropdownCssClass:'zynko-section-dropdown'});
    refreshSelect();
  }
  document.body.classList.add('zynko-section-ready');
 };
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',boot,{once:true});else boot();
})();
