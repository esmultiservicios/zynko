(() => {
  const root = document.getElementById('nivo-flow-builder');
  if (!root) return;
  const q = selector => root.querySelector(selector);
  const en = document.documentElement.lang === 'en';
  const t = (es, english) => en ? english : es;
  const types = {
    start: ['Inicio','Start','play','next'],
    message: ['Mensaje','Message','comment','next'],
    ask: ['Capturar datos','Capture data','circle-question','next'],
    menu: ['Menú de opciones','Options menu','list-ol'],
    variable: ['Guardar variable','Save variable','code','next'],
    condition: ['Condición','Condition','code-branch','yes','no'],
    schedule: ['Horario','Schedule','clock','yes','no'],
    knowledge: ['NIVO IA','NIVO AI','book-open','yes','no'],
    template: ['Plantilla aprobada','Approved template','file-lines','next'],
    integration: ['Integración API','API integration','plug','yes','no'],
    handoff: ['Atención humana','Human handoff','headset'],
    end: ['Fin','End','flag-checkered']
  };
  const status = q('[data-flow-status]');
  const editor = q('[data-flow-editor]');
  const board = q('.nivo-flow-board');
  const nodes = q('[data-flow-nodes]');
  const canvas = q('canvas');
  const properties = q('[data-flow-properties]');
  const list = q('[data-flow-list]');
  const palette = q('[data-flow-palette]');
  const name = q('[data-flow-name]');
  const library = q('[data-flow-library]');
  const tabs = [...root.querySelectorAll('[data-flow-tab]')];
  const directory=q('[data-flow-directory]');
  const libraryContent=q('[data-flow-library-content]');
  const listSearch=q('[data-flow-search]');
  let listPage=0;
  const listSize=8;
  let catalog=JSON.parse(document.getElementById('nivo-flow-bootstrap').textContent), flow, selection = 'start', activeTab = 'editor', dirty = false, busy = false;
  const setTab = key => {
    activeTab = key;
    window.ZynkoActionMenu?.close(root);
    for (const tab of tabs) {
      const active=tab.dataset.flowTab===key;
      tab.setAttribute('aria-selected', String(active));
      tab.tabIndex=active?0:-1;
      q('#'+tab.getAttribute('aria-controls')).hidden=!flow||!active;
    }
  };
  for (const [index,tab] of tabs.entries()) {
    tab.addEventListener('click',()=>setTab(tab.dataset.flowTab));
    tab.addEventListener('keydown',event=>{
      const target={ArrowLeft:(index+tabs.length-1)%tabs.length,ArrowRight:(index+1)%tabs.length,Home:0,End:tabs.length-1}[event.key];
      if(target===undefined)return;
      event.preventDefault();
      setTab(tabs[target].dataset.flowTab);
      tabs[target].focus();
    });
  }
  const initSelects = container => {
    window.ZynkoSearchSelects?.(container);
    if (window.jQuery) jQuery(container).find('select.select2-hidden-accessible').off('select2:select.nivoFlow')
      .on('select2:select.nivoFlow',event=>event.target.dispatchEvent(new Event('change',{bubbles:true})));
  };
  const text = (tag,value) => Object.assign(document.createElement(tag),{textContent:value});
  const typeName = type => t(...types[type].slice(0,2));
  const nodeName = node => node.label || typeName(node.type);
  const stateName = value => ({waiting:t('En espera','Waiting'),completed:t('Completado','Completed'),handoff:t('Atención humana','Human handoff'),limited:t('Límite alcanzado','Limit reached')})[value] || value;
  const tones={start:'teal',message:'blue',ask:'sky',menu:'blue',variable:'purple',condition:'amber',schedule:'amber',knowledge:'purple',template:'sky',integration:'purple',handoff:'teal',end:'slate'};
  const mark=(icon,tone)=>{
    const glyph=document.createElement('i');
    glyph.className='fa-solid fa-'+icon;
    glyph.dataset.tone=tone;
    glyph.setAttribute('aria-hidden','true');
    return glyph;
  };
  const normalizeMenu=node=>String(node.options||'').split(/\r?\n/).map(label=>label.trim()).filter(Boolean).map(label=>({label,value:label,next:node.next||''}));
  const edges=node=>node.type==='menu'
    ?node.options.map((option,index)=>({target:option,key:'next',label:String(index+1),tone:'blue'}))
    :types[node.type].slice(3).map(key=>({target:node,key,label:key==='yes'?t('Sí','Yes'):key==='no'?t('No','No'):'',tone:key==='yes'?'teal':key==='no'?'red':'slate'}));
  const button = (label,icon,handler,style='secondary-action') => {
    const el = text('button','');
    el.type = 'button';
    el.className = style;
    const symbol = document.createElement('i');
    symbol.className = 'fa-solid fa-'+icon;
    symbol.setAttribute('aria-hidden','true');
    el.append(symbol,document.createTextNode(' '+label));
    if(handler)el.addEventListener('click',handler);
    return el;
  };
  const notify = (error,message) => window.showNotify?.(error?'error':'success','NIVO',message);
  const updateStatus = (message,error=false) => {
    status.textContent = message;
    status.classList.toggle('nivo-flow-error',error);
  };
  const request = async (operation,payload={}) => {
    const body = new FormData();
    body.set('action','nivo_flow');
    body.set('csrf',root.dataset.csrf);
    body.set('operation',operation);
    body.set('payload',JSON.stringify(payload));
    const send = window.zynkoAuthenticatedFetch || fetch;
    const response = await send('?page=chatbot',{method:'POST',headers:{'X-ZYNKO-AJAX':'1'},body});
    const result = await response.json();
    if (!result.ok) throw new Error(result.message);
    return result;
  };
  const change = () => {
    dirty = true;
    updateStatus(t('Cambios sin guardar','Unsaved changes'));
  };
  const guard = async () => {
    if (!dirty) return true;
    const answer = await Swal.fire({
      title:t('¿Descartar los cambios del borrador?','Discard draft changes?'),
      icon:'warning',showCancelButton:true,
      confirmButtonText:t('Descartar','Discard'),cancelButtonText:t('Cancelar','Cancel')
    });
    return answer.isConfirmed;
  };
  const run = async work => {
    if (busy) return;
    busy = true;
    root.setAttribute('aria-busy','true');
    try { await work(); }
    catch (error) { updateStatus(error.message,true); notify(true,error.message); }
    finally { busy = false; root.removeAttribute('aria-busy'); }
  };
  const use = (next,preserveCanvas=false) => {
    flow = next;
    for(const node of flow?.graph.nodes||[])if(node.type==='menu'&&!Array.isArray(node.options))node.options=normalizeMenu(node);
    dirty = false;
    if(!preserveCanvas){resetCanvas();selection = 'start';}
    updateStatus('');
    render();
  };
  const load = (id,tab='editor') => run(async () => {
    if (!(await guard())) return;
    activeTab=tab;
    use((await request('detail',{id})).data);
    library.open=false;
    name.focus({preventScroll:true});
  });
  const syncLibrary=()=>{libraryContent.hidden=!library.open;};
  library.addEventListener('toggle',syncLibrary);
  const bindDirectoryRow=item=>{
    for(const action of item.querySelectorAll('[data-library-action]'))action.addEventListener('click',()=>{
      window.ZynkoActionMenu?.close(directory);
      load(item.dataset.libraryRow,action.dataset.libraryAction);
    });
  };
  const renderList=()=>{
    window.ZynkoActionMenu?.close(directory);
    const rows=catalog.flows||[];
    const search=listSearch.value.trim().toLocaleLowerCase();
    const matches=rows.filter(row=>row.name.toLocaleLowerCase().includes(search));
    const pages=Math.max(1,Math.ceil(matches.length/listSize));
    listPage=Math.max(0,Math.min(pages-1,listPage));
    q('[data-flow-count]').textContent=rows.length;
    list.replaceChildren(...matches.slice(listPage*listSize,(listPage+1)*listSize).map(row=>{
      const item=q('[data-flow-row-template]').content.querySelector('tr').cloneNode(true);
      const published=(catalog.channels||[]).some(channel=>Number(channel.flow_id)===Number(row.id));
      item.dataset.libraryRow=row.id;
      item.querySelector('th span').textContent=row.name;
      if(Number(row.id)===Number(flow?.id))item.setAttribute('aria-current','true');
      const state=item.querySelector('[data-state]');
      state.dataset.state=published?'published':'draft';
      state.querySelector('span').textContent=published?t('Publicado','Published'):t('Borrador','Draft');
      bindDirectoryRow(item);
      return item;
    }));
    q('[data-flow-list-empty]').hidden=!!matches.length;
    q('[data-flow-pagination]').hidden=pages<2;
    q('[data-flow-page-label]').textContent=(listPage+1)+' / '+pages;
    q('[data-flow-page="-1"]').disabled=listPage===0;
    q('[data-flow-page="1"]').disabled=listPage>=pages-1;
  };
  listSearch.addEventListener('input',()=>{listPage=0;renderList();});
  for(const button of root.querySelectorAll('[data-flow-page]'))button.addEventListener('click',()=>{listPage+=Number(button.dataset.flowPage);renderList();});
  const viewport=q('.nivo-flow-board-wrap');
  const paletteItems=q('[data-flow-objects]');
  const tools=q('[data-flow-tools]');
  const hint=q('[data-flow-canvas-status]');
  const selectedIds=new Set();
  const undoStack=[],redoStack=[];
  let zoom=1, logicalWidth=570, logicalHeight=360, connection=null, multiSelect=false;
  const maxX=2180,maxY=1600;
  const snapshot=()=>structuredClone(flow.graph.nodes);
  const identifier=()=> 'n'+Array.from(crypto.getRandomValues(new Uint8Array(8)),n=>n.toString(16).padStart(2,'0')).join('');
  const selectedNodes=()=>flow.graph.nodes.filter(node=>selectedIds.has(node.id));
  const resetCanvas=()=>{
    selectedIds.clear();selectedIds.add('start');connection=null;multiSelect=false;
    undoStack.length=0;redoStack.length=0;zoom=1;
    viewport.scrollTo(0,0);setHint('');
  };
  const setHint=message=>{hint.textContent=message;hint.hidden=!message;};
  const record=(before=snapshot())=>{
    undoStack.push(before);
    if(undoStack.length>60)undoStack.shift();
    redoStack.length=0;
    change();syncTools();
  };
  const restoreStep=(from,to)=>{
    if(!from.length||busy)return;
    to.push(snapshot());
    flow.graph.nodes=from.pop();
    connection=null;setHint('');
    for(const id of selectedIds)if(!flow.graph.nodes.some(node=>node.id===id))selectedIds.delete(id);
    selection=selectedNodes().at(-1)?.id;
    redraw();change();
  };
  const selectNode=(id,additive=false)=>{
    if(!additive)selectedIds.clear();
    if(additive&&selectedIds.has(id))selectedIds.delete(id);else if(id)selectedIds.add(id);
    selection=selectedIds.has(id)?id:selectedNodes().at(-1)?.id;
    syncSelection();renderProperties();syncTools();
  };
  const syncSelection=()=>{
    for(const card of nodes.children)card.setAttribute('aria-pressed',String(selectedIds.has(card.dataset.nodeId)));
  };
  const updateLayout=()=>{
    const graph=flow.graph.nodes;
    logicalWidth=Math.max(570,Math.ceil(viewport.clientWidth/zoom),...graph.map(n=>n.x+190));
    logicalHeight=Math.max(360,Math.ceil(viewport.clientHeight/zoom),...graph.map(n=>n.y+90));
    board.style.width=Math.ceil(logicalWidth*zoom)+'px';
    board.style.height=Math.ceil(logicalHeight*zoom)+'px';
    nodes.style.transform='scale('+zoom+')';
    nodes.style.width=logicalWidth+'px';
    nodes.style.height=logicalHeight+'px';
    board.style.backgroundSize=(16*zoom)+'px '+(16*zoom)+'px';
    q('[data-flow-zoom]').value=Math.round(zoom*100)+'%';
  };
  const draw = () => {
    if (!flow||!viewport.clientWidth) return;
    const dpr=window.devicePixelRatio||1;
    const width=Math.ceil(logicalWidth*zoom),height=Math.ceil(logicalHeight*zoom);
    if(canvas.width!==Math.round(width*dpr)||canvas.height!==Math.round(height*dpr)){
      canvas.width=Math.round(width*dpr);canvas.height=Math.round(height*dpr);
    }
    canvas.style.width=width+'px';canvas.style.height=height+'px';
    const ctx=canvas.getContext('2d');
    ctx.setTransform(dpr*zoom,0,0,dpr*zoom,0,0);
    ctx.clearRect(0,0,logicalWidth,logicalHeight);
    ctx.strokeStyle=getComputedStyle(board).getPropertyValue('--flow-edge');
    ctx.fillStyle=ctx.strokeStyle;
    ctx.lineWidth=2;
    const index=new Map(flow.graph.nodes.map(n=>[n.id,n]));
    const cards=new Map([...nodes.children].map(card=>[card.dataset.nodeId,card]));
    for(const node of flow.graph.nodes){
      const card=cards.get(node.id),ports=edges(node);
      if(!card)continue;
      ports.forEach((port,i)=>{
        const id=port.target[port.key];
        const target=index.get(id),targetCard=cards.get(id);
        if(!target||!targetCard)return;
        const x=node.x+card.offsetWidth,y=node.y+card.offsetHeight*(i+1)/(ports.length+1);
        const tx=target.x,ty=target.y+targetCard.offsetHeight/2,bend=Math.max(25,Math.abs(tx-x)/2);
        ctx.strokeStyle=getComputedStyle(board).getPropertyValue('--nivo-icon-'+port.tone).trim()||'#59809c';
        ctx.fillStyle=ctx.strokeStyle;
        ctx.beginPath();ctx.moveTo(x,y);
        ctx.bezierCurveTo(x+bend,y,tx-bend,ty,tx,ty);ctx.stroke();
        ctx.beginPath();ctx.moveTo(tx,ty);ctx.lineTo(tx-7,ty-4);ctx.lineTo(tx-7,ty+4);ctx.fill();
        if(ports.length>1){
          ctx.font='12px sans-serif';
          ctx.fillText(port.label,x+5,y-4);
        }
      });
    }
  };
  const reposition=()=>{
    updateLayout();
    for(const node of flow.graph.nodes){
      const card=nodes.querySelector('[data-node-id="'+node.id+'"]');
      if(card){card.style.left=node.x+'px';card.style.top=node.y+'px';}
    }
    draw();
  };
  const moveGroup=(original,dx,dy)=>{
    const shiftX=Math.max(-Math.min(...original.map(n=>n.x)),Math.min(maxX-Math.max(...original.map(n=>n.x)),Math.round(dx)));
    const shiftY=Math.max(-Math.min(...original.map(n=>n.y)),Math.min(maxY-Math.max(...original.map(n=>n.y)),Math.round(dy)));
    for(const point of original){
      point.node.x=point.x+shiftX;point.node.y=point.y+shiftY;
    }
    reposition();
  };
  let drag=null;
  window.addEventListener('pointermove',event=>{
    if(!drag||drag.pointer!==event.pointerId)return;
    const dx=event.clientX-drag.x,dy=event.clientY-drag.y;
    if(!drag.moved&&Math.abs(dx)+Math.abs(dy)<4)return;
    drag.moved=true;
    moveGroup(drag.points,dx/zoom,dy/zoom);
  },true);
  const finishDrag=(cancel=false)=>{
    if(!drag)return;
    const {id,before,points,moved}=drag;
    drag=null;
    if(cancel){if(moved)moveGroup(points,0,0);return;}
    if(!moved){selectNode(id,multiSelect);return;}
    if(points.some(point=>point.node.x!==point.x||point.node.y!==point.y))record(before);
  };
  window.addEventListener('pointerup',event=>{if(drag?.pointer===event.pointerId)finishDrag();},true);
  window.addEventListener('pointercancel',event=>{if(drag?.pointer===event.pointerId)finishDrag(true);},true);
  window.addEventListener('blur',()=>finishDrag(true));
  const renderNodes=()=>{
    nodes.replaceChildren(...flow.graph.nodes.map(node=>{
      const el=button(nodeName(node),types[node.type][2],event=>{
        if(connection){
          if(node.id==='start'){setHint(t('Selecciona un destino distinto de Inicio.','Select a destination other than Start.'));return;}
          if(!busy){record();connection.target[connection.key]=node.id;}
          connection=null;setHint('');draw();renderProperties();return;
        }
        if(event.detail===0)selectNode(node.id,multiSelect||event.shiftKey||event.ctrlKey||event.metaKey);
      },'nivo-flow-node');
      el.dataset.nodeId=node.id;el.dataset.nodeType=node.type;el.dataset.tone=tones[node.type];
      el.addEventListener('pointerdown',event=>{
        if(busy||event.button!==0||connection||!event.isPrimary)return;
        if(event.shiftKey||event.ctrlKey||event.metaKey){selectNode(node.id,true);return;}
        if(!selectedIds.has(node.id)&&!multiSelect)selectNode(node.id);
        drag={pointer:event.pointerId,id:node.id,x:event.clientX,y:event.clientY,
          before:snapshot(),points:(selectedIds.has(node.id)?selectedNodes():[node]).map(n=>({node:n,x:n.x,y:n.y})),moved:false};
      });
      el.addEventListener('keydown',event=>{
        const delta={ArrowLeft:[-12,0],ArrowRight:[12,0],ArrowUp:[0,-12],ArrowDown:[0,12]}[event.key];
        if(busy||!event.altKey||!delta)return;
        event.preventDefault();
        if(!selectedIds.has(node.id))selectNode(node.id);
        record();moveGroup(selectedNodes().map(n=>({node:n,x:n.x,y:n.y})),...delta);
      });
      return el;
    }));
    syncSelection();reposition();
  };
  const redraw=()=>{renderNodes();renderProperties();syncTools();};
  const addNode=(type,x=viewport.scrollLeft/zoom+24,y=viewport.scrollTop/zoom+34)=>{
    if(!flow||busy||type==='start'||!types[type])return;
    if(flow.graph.nodes.length>=60){setHint(t('El flujo admite hasta 60 bloques.','A flow supports up to 60 blocks.'));return;}
    record();
    while(flow.graph.nodes.some(node=>Math.abs(x-node.x)<35&&Math.abs(y-node.y)<35)&&y<maxY)y+=60;
    const node={id:identifier(),type,x:Math.max(0,Math.min(maxX,Math.round(x))),y:Math.max(0,Math.min(maxY,Math.round(y)))};
    if(type==='menu'){node.variable='product';node.options=[{label:'',value:'',next:''},{label:'',value:'',next:''}];}
    flow.graph.nodes.push(node);
    selectedIds.clear();selectedIds.add(node.id);selection=node.id;
    redraw();
  };
  const renderPalette=()=>{
    const term=palette.value.trim().toLocaleLowerCase();
    const items=Object.keys(types).filter(type=>type!=='start'&&typeName(type).toLocaleLowerCase().includes(term));
    paletteItems.replaceChildren(...items.map(type=>{
      const item=button(typeName(type),types[type][2],()=>addNode(type));
      item.draggable=true;item.dataset.tone=tones[type];
      item.addEventListener('dragstart',event=>{event.dataTransfer.effectAllowed='copy';event.dataTransfer.setData('application/x-zynko-flow-block',type);});
      return item;
    }));
    if(!items.length)paletteItems.append(text('p',t('No se encontraron bloques.','No blocks matched.')));
  };
  palette.addEventListener('input',renderPalette);
  viewport.addEventListener('dragover',event=>{
    if(event.dataTransfer.types.includes('application/x-zynko-flow-block')){event.preventDefault();event.dataTransfer.dropEffect='copy';}
  });
  viewport.addEventListener('drop',event=>{
    const type=event.dataTransfer.getData('application/x-zynko-flow-block');
    if(!type)return;
    event.preventDefault();
    const rect=board.getBoundingClientRect();
    addNode(type,(event.clientX-rect.left)/zoom,(event.clientY-rect.top)/zoom);
  });
  const duplicate=()=>{
    const originals=selectedNodes().filter(n=>n.id!=='start');
    if(!originals.length)return;
    if(originals.length+flow.graph.nodes.length>60){setHint(t('No hay espacio para duplicar todos los bloques seleccionados.','There is no room to duplicate all selected blocks.'));return;}
    record();
    const ids=new Map(originals.map(n=>[n.id,identifier()]));
    const copies=originals.map(node=>{
      const copy={...structuredClone(node),id:ids.get(node.id),x:Math.min(maxX,node.x+28),y:Math.min(maxY,node.y+28)};
      for(const edge of edges(copy))edge.target[edge.key]=ids.get(edge.target[edge.key])||edge.target[edge.key]||'';
      return copy;
    });
    flow.graph.nodes.push(...copies);selectedIds.clear();
    for(const copy of copies)selectedIds.add(copy.id);
    selection=copies.at(-1).id;redraw();
  };
  const align=axis=>{
    const group=selectedNodes();
    if(group.length<2)return;
    const value=Math.min(...group.map(node=>node[axis]));
    if(group.every(node=>node[axis]===value))return;
    record();for(const node of group)node[axis]=value;
    reposition();
  };
  const scale=next=>{
    const centerX=(viewport.scrollLeft+viewport.clientWidth/2)/zoom;
    const centerY=(viewport.scrollTop+viewport.clientHeight/2)/zoom;
    zoom=Math.max(.5,Math.min(1.5,next));
    updateLayout();draw();
    viewport.scrollTo(centerX*zoom-viewport.clientWidth/2,centerY*zoom-viewport.clientHeight/2);
    syncTools();
  };
  const removeBlocks=async blocks=>{
    const draft=flow;
    const ids=new Set(blocks.filter(node=>node.id!=='start').map(node=>node.id));
    if(!ids.size)return;
    const result=await Swal.fire({
      title:ids.size===1?t('¿Eliminar este bloque?','Delete this block?'):t('¿Eliminar los bloques seleccionados?','Delete the selected blocks?'),
      text:t('Se quitarán sus conexiones del borrador.','Their connections will be removed from the draft.'),
      icon:'warning',showCancelButton:true,
      confirmButtonText:t('Eliminar','Delete'),cancelButtonText:t('Cancelar','Cancel')
    });
    if(!result.isConfirmed||busy||flow!==draft)return;
    record();
    flow.graph.nodes=flow.graph.nodes.filter(node=>!ids.has(node.id));
    for(const node of flow.graph.nodes)for(const edge of edges(node)){
      if(ids.has(edge.target[edge.key]))edge.target[edge.key]='';
    }
    for(const id of ids)selectedIds.delete(id);
    selection=selectedNodes().at(-1)?.id;
    connection=null;setHint('');redraw();
  };
  const createActionMenu=(label,icon,tone)=>{
    const wrap=document.createElement('div');
    wrap.className='user-action-wrap';
    const trigger=button(label,icon);
    trigger.classList.add('user-action-toggle');trigger.dataset.tone=tone;
    trigger.setAttribute('aria-expanded','false');
    trigger.append(mark('chevron-down',tone));
    const menu=document.createElement('div');
    menu.className='user-action-menu nivo-flow-action-menu nivo-flow-tool-menu';
    wrap.append(trigger,menu);tools.append(wrap);
    return menu;
  };
  const organize=createActionMenu(t('Organizar','Organize'),'layer-group','blue');
  const edit=createActionMenu(t('Edición','Edit'),'pen-to-square','purple');
  const zoomTools=document.createElement('div');
  zoomTools.className='nivo-flow-zoom-tools';
  zoomTools.role='group';
  zoomTools.setAttribute('aria-label',t('Zoom del lienzo','Canvas zoom'));
  tools.append(zoomTools);
  const toolButtons=new Map();
  const actions=[
    ['multi',t('Selección múltiple','Multiple selection'),'square-check',()=>{multiSelect=!multiSelect;syncTools();}],
    ['selectAll',t('Seleccionar todo','Select all'),'object-group',()=>{flow.graph.nodes.forEach(node=>selectedIds.add(node.id));selection=selectedNodes().at(-1)?.id;syncSelection();renderProperties();syncTools();}],
    ['duplicate',t('Duplicar','Duplicate'),'copy',duplicate],
    ['alignX',t('Alinear a la izquierda','Align left'),'align-left',()=>align('x')],
    ['alignY',t('Alinear arriba','Align top'),'arrows-up-to-line',()=>align('y')],
    ['undo',t('Deshacer','Undo'),'rotate-left',()=>restoreStep(undoStack,redoStack)],
    ['redo',t('Rehacer','Redo'),'rotate-right',()=>restoreStep(redoStack,undoStack)],
    ['delete',t('Eliminar selección','Delete selection'),'trash',()=>removeBlocks(selectedNodes())],
    ['zoomOut',t('Alejar','Zoom out'),'minus',()=>scale(zoom-.1)],
    ['zoomReset',t('Restablecer zoom','Reset zoom'),'magnifying-glass',()=>scale(1)],
    ['zoomIn',t('Acercar','Zoom in'),'plus',()=>scale(zoom+.1)]
  ];
  for(const [key,label,icon,action] of actions){
    const control=button(label,icon,()=>{if(flow&&!busy)action();});
    control.dataset.canvasAction=key;
    const tone={multi:'blue',selectAll:'blue',duplicate:'purple',alignX:'teal',alignY:'teal',undo:'amber',redo:'amber',delete:'red'}[key];
    control.dataset.tone=tone||'slate';
    if(key.startsWith('zoom')){
      control.title=label;
      control.setAttribute('aria-label',label);
      control.lastChild.remove();
      if(key==='zoomReset'){
        control.replaceChildren(text('output','100%'));
        control.firstChild.dataset.flowZoom='';
        control.firstChild.setAttribute('aria-live','polite');
      }
      zoomTools.append(control);
    }else{
      const caption=text('b',label);
      control.lastChild.replaceWith(text('span',''));
      control.lastChild.append(caption);
      (['undo','redo','delete'].includes(key)?edit:organize).append(control);
    }
    toolButtons.set(key,control);
  }
  const syncTools=()=>{
    const canRemove=selectedNodes().some(n=>n.id!=='start');
    const disabled={duplicate:!canRemove,delete:!canRemove,alignX:selectedIds.size<2,alignY:selectedIds.size<2,undo:!undoStack.length,redo:!redoStack.length,zoomOut:zoom<=.5,zoomIn:zoom>=1.5};
    for(const [key,control] of toolButtons)control.disabled=!!disabled[key];
    const multi=toolButtons.get('multi');
    multi.setAttribute('aria-pressed',String(multiSelect));
    multi.querySelector('b').textContent=multiSelect?t('Salir de selección múltiple','Exit multiple selection'):t('Selección múltiple','Multiple selection');
    q('[data-flow-select-mode]').setAttribute('aria-pressed',String(!multiSelect&&!connection));
  };
  q('[data-flow-select-mode]').addEventListener('click',()=>{
    multiSelect=false;connection=null;setHint('');syncTools();
  });
  const editorPanel=q('[data-flow-panel=editor]');
  editorPanel.addEventListener('keydown',event=>{
    if(!flow||busy||event.target.closest('input,textarea,select,[contenteditable=true]'))return;
    if(event.key==='Escape'){connection=null;setHint('');selectNode(null);return;}
    if(event.key==='Delete'){toolButtons.get('delete').click();return;}
    if(!(event.ctrlKey||event.metaKey))return;
    const key=event.key.toLowerCase();
    const action={a:'selectAll',d:'duplicate',z:event.shiftKey?'redo':'undo',y:'redo'}[key];
    if(!action)return;
    event.preventDefault();
    toolButtons.get(action).click();
  });

  const field = (label,control) => {
    const wrapper = text('label',label);
    wrapper.className='field';
    wrapper.append(control);
    properties.append(wrapper);
  };
  const destinations=()=>flow.graph.nodes.filter(node=>node.id!=='start').map(node=>[node.id,nodeName(node)]);
  const destination=(parent,label,target,key='next',tone='teal')=>{
    const wrap=document.createElement('div'),group=document.createElement('div');
    wrap.className='field';
    group.className='input-group nivo-flow-connection';
    const select=document.createElement('select');
    select.setAttribute('aria-label',label);
    select.add(new Option(t('Seleccionar…','Select…'),''));
    for(const [value,caption] of destinations())select.add(new Option(caption,value));
    select.value=target[key]||'';
    select.addEventListener('change',()=>{
      if(busy||target[key]===select.value)return;
      record();target[key]=select.value;draw();
    });
    const link=button(t('Conectar','Connect'),'link',()=>{
      connection={target,key};
      setHint(t('Selecciona un bloque en el lienzo. Pulsa Escape para cancelar.','Select a block on the canvas. Press Escape to cancel.'));
      viewport.focus({preventScroll:true});
    });
    link.dataset.tone=tone;
    link.classList.add('nivo-flow-icon-button');
    link.setAttribute('aria-label',t('Conectar','Connect')+' · '+label);
    link.title=link.getAttribute('aria-label');
    link.lastChild.remove();
    const caption=text('span',label);
    caption.className='nivo-flow-field-title';
    group.append(select,link);wrap.append(caption,group);parent.append(wrap);
  };
  const menuEditor=(node,preview)=>{
    const heading=text('h4',t('Opciones','Options'));
    const group=document.createElement('div');
    group.className='nivo-flow-options';
    properties.append(heading,group);
    const refresh=()=>{connection=null;setHint('');draw();renderProperties();};
    const reorder=(from,to)=>{
      if(busy||from===to||from<0||to<0||from>=node.options.length||to>=node.options.length)return;
      record();
      const [option]=node.options.splice(from,1);
      node.options.splice(to,0,option);
      refresh();
      properties.querySelectorAll('[data-option-grip]')[to]?.focus({preventScroll:true});
    };
    for(const [index,option] of node.options.entries()){
      const card=document.createElement('fieldset'), legend=text('legend',t('Opción ','Option ')+(index+1));
      legend.className='nivo-flow-visually-hidden';
      card.dataset.menuOption=index;
      card.className='nivo-flow-option';
      const actions=document.createElement('div');actions.className='nivo-flow-option-actions';
      const grip=button(legend.textContent,'grip-vertical');
      grip.classList.add('nivo-flow-option-grip');
      grip.dataset.optionGrip='';
      grip.draggable=true;
      grip.title=t('Arrastra o usa ↑ y ↓ para reordenar','Drag or press ↑ and ↓ to reorder');
      grip.setAttribute('aria-label',legend.textContent+' · '+grip.title);
      grip.addEventListener('keydown',event=>{
        if(!['ArrowUp','ArrowDown','Home','End'].includes(event.key))return;
        event.preventDefault();
        const to={ArrowUp:index-1,ArrowDown:index+1,Home:0,End:node.options.length-1}[event.key];
        reorder(index,to);
      });
      let touchPointer=null;
      grip.addEventListener('pointerdown',event=>{
        if(event.pointerType==='mouse')return;
        grip.setPointerCapture(event.pointerId);touchPointer=event.pointerId;
      });
      grip.addEventListener('pointercancel',()=>{touchPointer=null;});
      grip.addEventListener('pointerup',event=>{
        if(touchPointer!==event.pointerId)return;
        touchPointer=null;
        const target=document.elementFromPoint(event.clientX,event.clientY)?.closest('[data-menu-option]');
        if(target&&group.contains(target))reorder(index,Number(target.dataset.menuOption));
      });
      grip.addEventListener('dragstart',event=>{
        event.dataTransfer.effectAllowed='move';
        event.dataTransfer.setData('application/x-zynko-menu-option',node.id+':'+index);
      });
      card.addEventListener('dragover',event=>{
        if(event.dataTransfer.types.includes('application/x-zynko-menu-option')){event.preventDefault();event.dataTransfer.dropEffect='move';}
      });
      card.addEventListener('drop',event=>{
        const [id,from]=event.dataTransfer.getData('application/x-zynko-menu-option').split(':');
        if(id!==node.id||!/^\d+$/.test(from))return;
        event.preventDefault();reorder(Number(from),index);
      });
      const smallAction=(label,icon,tone,handler)=>{
        const control=button(label,icon,handler);
        control.dataset.tone=tone;
        control.title=label;
        control.setAttribute('aria-label',label+' · '+legend.textContent);
        control.classList.add('nivo-flow-icon-button');
        control.lastChild.remove();
        return control;
      };
      const remove=smallAction(t('Eliminar opción','Delete option'),'trash','red',()=>{
        if(busy)return;record();node.options.splice(index,1);refresh();
      });
      actions.append(grip,remove);
      const fields=document.createElement('div');fields.className='nivo-flow-option-fields';
      card.append(legend,actions,fields);
      for(const [key,label] of [['label',t('Texto visible','Display text')],['value',t('Valor interno','Internal value')]]){
        const field=text('label',label),input=document.createElement('input');
        field.className='field';input.value=option[key];
        input.maxLength=70;
        input.dataset.optionField=key;
        let started=false;
        input.addEventListener('focus',()=>started=false);
        input.addEventListener('input',()=>{
          if(busy||input.value===option[key])return;
          if(!started){record();started=true;}else change();
          option[key]=input.value;preview();
        });
        field.append(input);fields.append(field);
      }
      destination(card,t('Continuar hacia','Continue to'),option);
      group.append(card);
    }
    const add=button(t('Agregar opción','Add option'),'plus',()=>{
      if(busy||node.options.length>=9)return;
      record();node.options.push({label:'',value:'',next:''});refresh();
      properties.querySelector('[data-menu-option="'+(node.options.length-1)+'"] input')?.focus({preventScroll:true});
    });
    add.dataset.tone='blue';add.disabled=node.options.length>=9;properties.append(add);
  };
  const renderProperties = () => {
    if(window.jQuery?.fn.select2)jQuery(properties).find('select.select2-hidden-accessible').select2('destroy');
    properties.replaceChildren();
    const node = flow.graph.nodes.find(n=>n.id===selection);
    if(!node){properties.append(text('p',t('Selecciona un bloque para editar sus propiedades.','Select a block to edit its properties.')));return;}
    if(selectedIds.size>1)properties.append(text('p',selectedIds.size+' '+t('bloques seleccionados','blocks selected')));
    const typeHeader=text('div','');
    typeHeader.className='nivo-flow-type-heading';
    typeHeader.append(mark(types[node.type][2],tones[node.type]),text('strong',typeName(node.type)));
    properties.append(typeHeader);
    let previewMenu=()=>{};
    const input = (key,label,max,type='text',placeholder='')=>{
      const el = document.createElement(type==='textarea'?'textarea':'input');
      if(type==='textarea'){el.dataset.noRte='1';el.rows=3;}
      else el.type=type;
      el.maxLength=max;el.value=node[key]??'';el.placeholder=placeholder;
      let started=false;
      el.addEventListener('focus',()=>{started=false;});
      el.addEventListener('input',()=>{
        if(busy||node[key]===el.value)return;
        if(!started){record();started=true;}else change();
        node[key]=el.value;
        if(key==='text')previewMenu();
      });
      if (key==='label') el.addEventListener('change',renderNodes);
      field(label,el);
    };
    const choice = (key,label,choices,fallback='',onChange) => {
      const el=document.createElement('select');
      el.add(new Option(t('Seleccionar…','Select…'),''));
      for (const [value,caption] of choices) el.add(new Option(caption,value));
      el.value=node[key]||fallback;
      el.addEventListener('change',()=>{if(busy||node[key]===el.value)return;record();node[key]=el.value;draw();onChange?.();});
      field(label,el);
    };
    input('label',t('Título del bloque','Block title'),100);
    if (['message','ask','menu','knowledge','integration','handoff','end'].includes(node.type)) input('text',
      node.type==='knowledge'?t('Consulta opcional','Optional query'):node.type==='integration'?t('Datos enviados a la integración','Data shared with the integration'):t('Mensaje','Message'),2000,'textarea','{{message}}');
    if (['ask','menu','variable','condition','integration'].includes(node.type)) input('variable',
      node.type==='menu'?t('Guardar respuesta en variable','Save reply to variable'):t('Nombre de variable','Variable name'),32);
    if(node.type==='menu'){
      const preview=document.createElement('section');
      preview.className='nivo-flow-menu-preview';
      preview.dataset.menuPreview='';
      previewMenu=()=>{
        const list=document.createElement('ol');
        for(const option of node.options){
          list.append(text('li',option.label||t('Opción sin texto','Untitled option')));
        }
        preview.replaceChildren(
          text('h4',t('Vista previa','Preview')),
          text('p',node.text||t('Escribe el mensaje del menú.','Enter the menu message.')),
          list,
          text('small',t('Web Chat, WhatsApp, Messenger, Instagram, Telegram y X usan un menú numerado por texto.','Web Chat, WhatsApp, Messenger, Instagram, Telegram and X use a numbered text menu.'))
        );
      };
      menuEditor(node,previewMenu);
      previewMenu();properties.append(preview);
    }
    if (node.type==='knowledge'){
      input('scope',t('Variable con el producto (opcional)','Variable containing the product (optional)'),32,'text','product');
      input('result',t('Guardar respuesta en variable (opcional)','Save answer to variable (optional)'),32,'text','answer');
    }
    if (node.type==='condition') choice('operator',t('Comparación','Comparison'),[['equals',t('Es igual a','Equals')],['contains',t('Contiene','Contains')],['empty',t('Está vacío','Is empty')]]);
    if (['variable','condition'].includes(node.type)) input('value',t('Valor','Value'),500);
    if (node.type==='schedule') {
      choice('scheduleMode',t('Tipo de horario','Schedule type'),[
        ['custom',t('Horario del bloque','Block schedule')],['company',t('Horario de la empresa','Company business hours')]
      ],'custom',renderProperties);
      if(node.scheduleMode!=='company'){
        input('from',t('Desde','From'),5,'time'); input('to',t('Hasta','To'),5,'time');
        input('days',t('Días (1 = lunes, 7 = domingo)','Days (1 = Monday, 7 = Sunday)'),20,'text','1,2,3,4,5');
        input('timezone',t('Zona horaria','Time zone'),64,'text','America/Tegucigalpa');
      }
    }
    if (node.type==='integration') {
      choice('reference',t('Clave autorizada para Flujos','Key authorized for Flows'),(catalog.keys||[]).map(key=>[key.id,key.name]));
      input('value',t('Mensaje mientras espera el resultado','Message while awaiting the result'),500,'textarea');
    }
    if (node.type==='template') {
      input('reference',t('ID de plantilla aprobada','Approved template ID'),30);
      input('text',t('Valores de plantilla, uno por línea','Template values, one per line'),2000,'textarea');
    }
    for(const port of types[node.type].slice(3)){
      const label=port==='next'?t('Continuar a','Continue to'):port==='yes'?t('Si coincide o tiene éxito','On match or success'):t('Si no coincide o falla','On no match or failure');
      destination(properties,label,node,port,port==='no'?'amber':'teal');
    }
    if(node.id!=='start'){
      const footer=document.createElement('div');footer.className='nivo-flow-remove';
      const remove=button(t('Eliminar bloque','Delete block'),'trash',()=>removeBlocks([node]));
      remove.dataset.tone='red';footer.append(remove);properties.append(footer);
    }
    initSelects(properties);
  };
  const renderChannels = () => {
    const fieldset=q('[data-flow-channels] div');
    fieldset.replaceChildren();
    for (const channel of catalog.channels||[]) {
      const input=document.createElement('input');
      input.type='checkbox';input.value=channel.id;
      input.checked=!!flow.id&&Number(channel.flow_id)===Number(flow.id);
      const occupied=!!channel.flow_id&&Number(channel.flow_id)!==Number(flow.id);
      if(channel.unavailable)input.checked=false;
      input.disabled=occupied||!!channel.unavailable;
      const label=text('label','');
      const copy=document.createElement('span');
      const channelType={webchat:'NIVO Web Chat',whatsapp:'WhatsApp',messenger:'Messenger',instagram:'Instagram',telegram:'Telegram',x:'X'}[channel.type];
      const mode={meta_cloud:'Cloud API',meta_coexistence:'Coexistence',qr_bridge:'QR'}[channel.mode];
      const reason={
        plan:t('Fuera del plan','Outside the plan'),
        policy:t('Deshabilitado en la política de NIVO','Disabled by the NIVO policy'),
        external:t('Atención por agente externo','External agent mode'),
        human:t('Solo atención humana','Human-only mode'),
        identity:t('Identidad del canal en conflicto','Channel identity conflict'),
      }[channel.unavailable];
      const caption=reason||(occupied?t('Asignado a otro flujo','Assigned to another flow'):
        channel.type!=='webchat'&&channel.status!=='connected'?t('Pendiente de conexión','Awaiting connection'):
        channel.templates?t('Texto y plantillas aprobadas','Text and approved templates'):t('Texto','Text'));
      copy.append(text('strong',[channel.name,channelType!==channel.name?channelType:null,mode].filter(Boolean).join(' · ')),text('small',caption));
      label.append(input,copy);
      fieldset.append(label);
    }
    if (!fieldset.children.length) fieldset.append(text('p',t('No hay canales habilitados para NIVO.','There are no channels enabled for NIVO.')));
  };
  const renderHistory = () => {
    const container=q('[data-flow-history]');
    container.replaceChildren();
    const section=(title,empty,rows)=>{
      const card=document.createElement('section');
      card.className='nivo-flow-card';
      card.append(text('h3',title));
      container.append(card);
      if(!rows.length){card.append(text('p',empty));return;}
      const ul=document.createElement('ul');
      for(const row of rows){const li=text('li','');li.append(row);ul.append(li);}
      card.append(ul);
    };
    if(flow.statistics){
      const {conversations,completed,handoff,waiting}=flow.statistics;
      container.append(text('p',[
        (conversations||0)+' '+t('conversaciones','conversations'),
        (completed||0)+' '+t('completadas','completed'),
        (handoff||0)+' '+t('transferidas','handed off'),
        (waiting||0)+' '+t('en espera','waiting')
      ].join(' · ')));
    }
    section(t('Versiones publicadas','Published versions'),t('Este flujo aún no tiene versiones publicadas.','This flow has no published versions yet.'),(flow.versions||[]).map(version=>{
      const item=text('span','#'+version.number+' · '+version.published_at+' ');
      item.append(button(t('Restaurar al borrador','Restore to draft'),'rotate-left',()=>run(async ()=>{
        if(!(await guard()))return;
        await mutate('restore',{version:version.number});
      })));
      return item;
    }));
    section(t('Turnos recientes','Recent turns'),t('Todavía no hay turnos registrados.','No turns have been recorded yet.'),(flow.history||[]).map(turn=>document.createTextNode(
      turn.day+' · '+t('Conversación','Conversation')+' #'+turn.conversation_id+' · v'+turn.version+' · '+stateName(turn.outcome))));
    section(t('Uso diario (UTC)','Daily usage (UTC)'),t('Todavía no hay datos de uso diario.','Daily usage has not been recorded yet.'),(flow.usage||[]).map(day=>document.createTextNode(
      day.day+' · '+day.turns+' '+t('turnos','turns')+' · '+day.steps+' '+t('bloques ejecutados','blocks executed'))));
  };
  const render = () => {
    renderList();
    editor.hidden=!flow;
    q('[role=tablist]').hidden=!flow;
    directory.hidden=!flow&&!catalog.flows?.length;
    q('[data-flow-empty]').hidden=!!flow||!catalog.flows||catalog.flows.length>0;
    setTab(activeTab);
    if (!flow) {
      return;
    }
    name.value=flow.name;
    const published=!!flow.id&&(catalog.channels||[]).some(ch=>Number(ch.flow_id)===Number(flow.id));
    const badge=q('[data-flow-state]');
    badge.classList.toggle('connected',published);
    badge.querySelector('span').textContent=published?t('Publicado','Published'):t('Borrador','Draft');
    for(const input of root.querySelectorAll('[data-flow-setting]')) {
      const value=String(flow.graph[input.dataset.flowSetting]??'');
      if(input.value===value)continue;
      input.value=value;
      const rich=input.closest('.zynko-rte-shell');
      if(rich){
        rich.querySelector('.zynko-rte-editor').innerText=value;
        rich.querySelector('.zynko-rte-count').textContent=new Intl.NumberFormat(en?'en':'es').format(value.length)+' '+(value.length===1?t('carácter','character'):t('caracteres','characters'));
      }
    }
    renderChannels();renderHistory();redraw();
    q('[data-flow-action=archive]').hidden=!flow.id;
  };
  const mutate = async (action,extra={}) => {
    const selected=action==='save'?[...root.querySelectorAll('[data-flow-channels] input:checked')].map(input=>input.value):null;
    const result=await request(action,{id:flow.id,revision:flow.revision,...extra});
    catalog={...catalog,...result.data};
    use(result.data.flow||null,action==='save'||action==='publish');
    if(selected)for(const input of root.querySelectorAll('[data-flow-channels] input:not(:disabled)'))input.checked=selected.includes(input.value);
    notify(false,result.message);
  };
  const save = async () => {
    if (!name.reportValidity()) return false;
    await mutate('save',{name:name.value,graph:flow.graph});
    return true;
  };
  const simulate = () => {
    const graph=structuredClone(flow.graph);
    const nodeLabel=id=>{const node=graph.nodes.find(item=>item.id===id);return node?nodeName(node):'—';};
    const layout=text('div',''), timeline=text('div',''), debug=text('aside',''), error=text('p','');
    layout.className='nivo-sim-layout';timeline.className='nivo-sim-log';debug.className='nivo-sim-debug';error.className='nivo-sim-error';
    timeline.setAttribute('role','log');timeline.setAttribute('aria-label',t('Conversación simulada','Simulated conversation'));
    error.setAttribute('role','status');error.hidden=true;
    const select=document.createElement('select');
    select.className='no-select2';
    for(const [value,label] of Object.entries({webchat:'NIVO Web Chat',whatsapp:'WhatsApp',messenger:'Messenger',instagram:'Instagram',telegram:'Telegram',x:'X'}))select.add(new Option(label,value));
    const channel=text('label',t('Canal simulado','Simulated channel'));
    channel.className='nivo-sim-channel';channel.append(select);
    const chat=text('section',''), chatHead=text('header',''), toolbar=text('div','');
    chat.className='nivo-sim-chat';chatHead.className='nivo-sim-chat-head';toolbar.className='nivo-sim-tools';
    chatHead.append(mark('comments','teal'),text('strong','NIVO'));
    const form=document.createElement('form'), input=document.createElement('input');
    form.className='nivo-sim-compose';input.type='text';input.maxLength=2000;input.autocomplete='off';
    input.placeholder=t('Escribe un mensaje…','Write a message…');
    input.setAttribute('aria-label',t('Mensaje del visitante','Visitor message'));
    const send=button(t('Enviar','Send'),'paper-plane',null,'primary');
    send.type='submit';form.append(input,send);
    let id='', pending=false, ended=false, dismissed=false, deferred=null, route=[], decisions=[];
    const clock=new Intl.DateTimeFormat(en?'en':'es',{hour:'2-digit',minute:'2-digit'});
    const line=(label,value)=>{
      const field=text('div','');field.append(text('dt',label),text('dd',value));return field;
    };
    const tracking=(turn)=>{
      const list=text('dl','');
      const trace=turn?.trace||[];
      list.append(line(t('Estado','State'),turn?stateName(turn.state):t('Lista','Ready')),
        line(t('Nodo actual','Current block'),nodeLabel(turn?.node||trace.at(-1))),
        line(t('Recorrido','Path'),route.length?route.map(nodeLabel).join(' → '):'—'),
        line(t('Condiciones y decisiones','Conditions and decisions'),decisions.length?decisions.map(item=>nodeLabel(item.node)+' · '+(item.branch==='yes'?t('Sí','Yes'):t('No','No'))).join(' · '):'—'));
      const variables=Object.entries(turn?.variables||{});
      list.append(line(t('Variables','Variables'),variables.length?variables.map(([key,value])=>key+' = '+value).join('\n'):'—'));
      debug.replaceChildren(text('h3',t('Seguimiento','Execution')),list,error);
    };
    const lockOptions=()=>{
      for(const option of timeline.querySelectorAll('[data-sim-option]'))option.disabled=true;
    };
    const bubble=(author,value)=>{
      const entry=text('article','');entry.className='nivo-sim-bubble';entry.dataset.author=author;
      if(author==='nivo'){
        const avatar=document.createElement('img');avatar.src='assets/img/nivo-email.png';avatar.alt='';entry.append(avatar);
      }
      const card=text('div','');card.className='nivo-sim-card';
      card.append(text('strong',author==='nivo'?'NIVO':t('Visitante','Visitor')));
      if(value)card.append(text('p',value));
      const time=text('time',clock.format(new Date()));time.dateTime=new Date().toISOString();card.append(time);
      entry.append(card);timeline.append(entry);return card;
    };
    const submit=async(value,caption=value)=>{
      if(pending||ended||!value.trim())return;
      pending=true;send.disabled=true;error.hidden=true;
      const retry=deferred?.value===value?deferred:{value,turn:crypto.randomUUID?.()||[...crypto.getRandomValues(new Uint8Array(16))].map(n=>n.toString(16).padStart(2,'0')).join('').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/,'$1-$2-$3-$4-$5')};
      deferred=retry;
      try{
        const payload={simulation:id,turn:retry.turn,message:value};
        if(!id){payload.graph=graph;payload.channel=select.value;}
        const {data}=await request('simulate_turn',payload);
        if(dismissed)return;
        id=data.simulation;deferred=null;select.disabled=true;lockOptions();
        const turn=data.turn;
        bubble('visitor',caption);input.value='';route.push(...turn.trace);decisions.push(...turn.decisions||[]);
        for(const element of turn.outputs){
          const card=bubble('nivo',element.text||(element.template?t('Plantilla de WhatsApp ','WhatsApp template ')+element.template:''));
          if(element.options?.length){
            const compact=(select.value==='whatsapp'&&element.options.length>3)||['instagram','x'].includes(select.value);
            const choices=text('div','');choices.className='nivo-sim-options';
            if(compact){
              const picker=document.createElement('select');picker.className='no-select2';picker.dataset.simOption='';picker.setAttribute('aria-label',t('Elegir opción','Choose an option'));
              picker.add(new Option(t('Elegir opción…','Choose an option…'),''));
              for(const choice of element.options)picker.add(new Option(choice.label,choice.value));
              picker.addEventListener('change',()=>{const choice=element.options.find(option=>option.value===picker.value);picker.value='';if(choice)submit(choice.value,choice.label);});
              choices.append(picker);
            }else{
              for(const choice of element.options){
                const option=button(choice.label,'chevron-right',()=>submit(choice.value,choice.label));option.dataset.simOption='';choices.append(option);
              }
            }
            card.append(choices);
          }
        }
        ended=turn.state!=='waiting';input.disabled=ended;
        if(ended)lockOptions();
        tracking(turn);timeline.scrollTop=timeline.scrollHeight;
      }catch(failure){if(!dismissed){error.textContent=failure.message||t('No se pudo simular este turno.','Unable to simulate this turn.');error.hidden=false;}}
      finally{pending=false;send.disabled=ended;if(!dismissed&&!ended)input.focus({preventScroll:true});}
    };
    form.addEventListener('submit',event=>{event.preventDefault();submit(input.value.trim());});
    const reset=button(t('Reiniciar','Restart'),'rotate-left',()=>{
      if(pending)return;
      id='';ended=false;route=[];decisions=[];deferred=null;select.disabled=false;input.disabled=false;send.disabled=false;
      timeline.replaceChildren();input.value='';error.hidden=true;tracking();input.focus({preventScroll:true});
    });
    toolbar.append(channel,reset);chat.append(chatHead,timeline,form);layout.append(toolbar,chat,debug);tracking();
    Swal.fire({title:t('Simulador de NIVO','NIVO simulator'),width:'min(920px, calc(100vw - 32px))',
      customClass:{popup:'nivo-simulator-dialog'},workspace:{icon:'fa-solid fa-play',subtitle:t('Prueba el borrador con conocimiento autorizado. Las integraciones se simulan.','Test the draft with approved knowledge. Integrations are simulated.')},
      html:layout,closeOnly:true,confirmButtonText:t('Cerrar','Close'),
      didOpen:()=>input.focus({preventScroll:true}),willClose:()=>{dismissed=true;}});
  };
  const newDraft=(title,graph)=>{
    activeTab='editor';library.open=false;
    use({id:0,revision:0,name:title,graph:structuredClone(graph),versions:[],history:[],usage:[]});
    if(title)change();
    name.focus({preventScroll:true});
  };
  const choosePreset=async()=>{
    const gallery=text('div','');
    gallery.className='nivo-flow-presets';
    let selected=null;
    for(const preset of Object.values(catalog.presets||{})){
      const tile=button(preset.name,preset.icon,()=>{selected=preset;Swal.close();});
      tile.dataset.tone=preset.tone;
      const title=text('strong',preset.name),description=text('small',preset.description);
      const content=text('span','');
      content.append(title,description);
      tile.lastChild.replaceWith(content);
      gallery.append(tile);
    }
    await Swal.fire({title:t('Plantillas de flujo','Flow templates'),html:gallery,closeOnly:true,
      workspace:{icon:'fa-solid fa-layer-group',subtitle:t('Abra una plantilla para crear un borrador editable.','Open a template to create an editable draft.')},
      confirmButtonText:t('Cerrar','Close')});
    if(selected&&await guard())newDraft(selected.name,selected.graph);
  };
  renderPalette();
  viewport.addEventListener('pointerdown',event=>{
    if(!flow||busy||event.button!==0||event.target.closest('[data-node-id]'))return;
    if(!connection)selectNode(null);
  });
  name.addEventListener('input',change);
  for(const input of root.querySelectorAll('[data-flow-setting]')) input.addEventListener('input',()=>{
    flow.graph[input.dataset.flowSetting]=input.value;change();
  });
  root.addEventListener('click',event=>{
    const action=event.target.closest('[data-flow-action]')?.dataset.flowAction;
    if(!action||busy)return;
    if(action==='simulate'){simulate();return;}
    run(async()=>{
      if(action==='presets'){await choosePreset();return;}
      if(action==='new'){
        if(!catalog.initial||!(await guard()))return;
        newDraft('',catalog.initial);return;
      }
      if(action==='save'){await save();return;}
      if(action==='publish'){
        const channels=[...root.querySelectorAll('[data-flow-channels] input:checked')].map(el=>Number(el.value));
        if(!channels.length){
          setTab('settings');
          q('[data-flow-channels] input:not(:disabled)')?.focus({preventScroll:true});
          updateStatus(t('Selecciona los canales de publicación.','Select publishing channels.'),true);
          return;
        }
        if((dirty||!flow.id)&&!(await save()))return;
        await mutate('publish',{channels});
      }
      if(action==='archive'){
        const result=await Swal.fire({title:t('¿Archivar este flujo?','Archive this flow?'),text:t('Los canales dejarán de iniciar conversaciones con este flujo.','Channels will stop starting conversations with this flow.'),icon:'warning',showCancelButton:true,confirmButtonText:t('Archivar','Archive'),cancelButtonText:t('Cancelar','Cancel')});
        if(result.isConfirmed) await mutate('archive');
      }
    });
  });
  new ResizeObserver(()=>{if(flow&&viewport.clientWidth){updateLayout();draw();}}).observe(viewport);
  if(catalog.error)updateStatus(catalog.error,true);
  else for(const row of list.rows)bindDirectoryRow(row);
})();
