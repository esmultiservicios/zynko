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
  const canvas = q('[data-flow-links]');
  const properties = q('[data-flow-properties]');
  const list = q('[data-flow-list]');
  const palette = q('[data-flow-palette]');
  const name = q('[data-flow-name]');
  const displayName = q('[data-flow-display-name]');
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
  const edges=node=>{
    if(node.type==='menu')return node.options.map((option,index)=>({target:option,key:'next',label:String(index+1),tone:'blue'}))
      .concat(node.fallback?[{target:node,key:'fallback',label:t('Texto libre','Free text'),tone:'teal'}]:[]);
    const ports=types[node.type].slice(3);
    if(node.type==='start')ports.push(...['handoff','query'].filter(key=>node[key]));
    return ports.map(key=>({target:node,key,label:({yes:t('Sí','Yes'),no:t('No','No'),handoff:t('Atención humana','Human assistance'),query:t('Consulta inicial','Initial question')})[key]||'',tone:key==='yes'?'teal':key==='no'?'red':'slate'}));
  };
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
    if(!preserveCanvas){resetCanvas();selection = 'start';activeBranch=0;workZoom=.85;}
    updateStatus('');
    render();
    if(!preserveCanvas&&flow)showWorkView(true,true);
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
  const mini=q('.nivo-flow-minimap');
  const miniCanvas=mini.querySelector('canvas');
  const designer=q('.nivo-flow-designer');
  const paletteItems=q('[data-flow-objects]');
  const tools=q('[data-flow-tools]');
  const hint=q('[data-flow-canvas-status]');
  const selectedIds=new Set();
  const undoStack=[],redoStack=[];
  const minZoom=.08,maxZoom=1.75;
  let zoom=1, logicalWidth=570, logicalHeight=360, padX=0,padY=0, connection=null, multiSelect=false, focusedBranch=null;
  let fitPending=false, parkedCanvas=null;
  const maxX=2180,maxY=1600;
  const snapshot=()=>structuredClone(flow.graph.nodes);
  const identifier=()=> 'n'+Array.from(crypto.getRandomValues(new Uint8Array(8)),n=>n.toString(16).padStart(2,'0')).join('');
  const selectedNodes=()=>flow.graph.nodes.filter(node=>selectedIds.has(node.id));
  const resetCanvas=()=>{
    selectedIds.clear();selectedIds.add('start');connection=null;multiSelect=false;focusedBranch=null;
    undoStack.length=0;redoStack.length=0;zoom=1;
    parkedCanvas=null;
    geometry=null;viewport.scrollTo(0,0);setHint('');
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
  const connectionRoute=(source,target,fraction,boxes)=>{
    const x=source.x+source.w*fraction,y=source.y+source.h;
    const tx=target.x+target.w/2,ty=target.y;
    const above=ty-18,below=y+18;
    const obstacles=boxes.filter(box=>box!==source&&box!==target);
    const clear=points=>{
      for(let i=2;i<points.length;i+=2){
        const [a,b,c,d]=points.slice(i-2,i+2);
        if(obstacles.some(box=>Math.min(a,c)<box.x+box.w+5&&Math.max(a,c)>box.x-5
          &&Math.min(b,d)<box.y+box.h+5&&Math.max(b,d)>box.y-5))return false;
      }
      return true;
    };
    const middle=(y+ty)/2;
    const direct=[x,y,x,middle,tx,middle,tx,ty];
    if(above>=below&&clear(direct))return direct;
    const lanes=[...new Set(boxes.flatMap(box=>[box.x-14,box.x+box.w+14]))]
      .sort((a,b)=>Math.abs(a-x)+Math.abs(a-tx)-Math.abs(b-x)-Math.abs(b-tx));
    for(const lane of lanes){
      if(lane>source.x-6&&lane<source.x+source.w+6||lane>target.x-6&&lane<target.x+target.w+6)continue;
      const route=[x,y,x,below,lane,below,lane,above,tx,above,tx,ty];
      if(clear(route))return route;
    }
    return direct;
  };
  const branchNodes=()=>{
    if(!focusedBranch)return null;
    const graph=new Map(flow.graph.nodes.map(node=>[node.id,edges(node).map(port=>port.target[port.key]).filter(Boolean)]));
    if(!graph.has(focusedBranch))return null;
    const parents=new Map([['start',null]]),pending=['start'];
    for(const id of pending)for(const child of graph.get(id)??[]){
      if(!parents.has(child)){parents.set(child,id);pending.push(child);}
    }
    const visible=new Set();
    for(let id=parents.get(focusedBranch);id;id=parents.get(id))visible.add(id);
    const descendants=[focusedBranch];
    for(const id of descendants){
      if(visible.has(id))continue;
      visible.add(id);
      for(const child of graph.get(id)??[])if(!visible.has(child))descendants.push(child);
    }
    return visible;
  };
  const graphGeometry=()=>{
    const cards=new Map([...nodes.children].map(card=>[card.dataset.nodeId,card]));
    const rectangles=new Map(flow.graph.nodes.map(node=>{
      const card=cards.get(node.id);
      return [node.id,{x:node.x,y:node.y,w:card?.offsetWidth||150,h:card?.offsetHeight||44,tone:tones[node.type]}];
    }));
    const boxes=[...rectangles.values()];
    const links=[];
    for(const node of flow.graph.nodes){
      const source=rectangles.get(node.id),ports=edges(node);
      ports.forEach((port,index)=>{
        const target=rectangles.get(port.target[port.key]);
        if(!target)return;
        const fraction=(index+1)/(ports.length+1);
        links.push({points:connectionRoute(source,target,fraction,boxes),from:node.id,to:port.target[port.key],port});
      });
    }
    const xs=links.flatMap(link=>link.points.filter((_,i)=>i%2===0));
    const ys=links.flatMap(link=>link.points.filter((_,i)=>i%2===1));
    return {boxes,links,left:Math.min(...boxes.map(b=>b.x),...xs)-18,top:Math.min(...boxes.map(b=>b.y),...ys)-18,
      right:Math.max(...boxes.map(b=>b.x+b.w),...xs)+18,bottom:Math.max(...boxes.map(b=>b.y+b.h),...ys)+18};
  };
  let geometry;
  const updateLayout=()=>{
    const prior=geometry;
    const priorX=viewport.scrollLeft,priorY=viewport.scrollTop;
    geometry=graphGeometry();
    logicalWidth=Math.ceil(geometry.right-geometry.left);
    logicalHeight=Math.ceil(geometry.bottom-geometry.top);
    padX=Math.round(viewport.clientWidth/2);
    padY=Math.round(viewport.clientHeight/2);
    board.style.width=Math.ceil(logicalWidth*zoom+2*padX)+'px';
    board.style.height=Math.ceil(logicalHeight*zoom+2*padY)+'px';
    nodes.style.left=(padX-geometry.left*zoom)+'px';
    nodes.style.top=(padY-geometry.top*zoom)+'px';
    nodes.style.transform='scale('+zoom+')';
    nodes.style.width=Math.max(0,geometry.right)+'px';
    nodes.style.height=Math.max(0,geometry.bottom)+'px';
    const gridSize=Math.max(9,16*zoom)+'px';
    board.style.backgroundSize=gridSize+' '+gridSize;
    q('[data-flow-zoom]').value=Math.round(zoom*100)+'%';
    if(prior)viewport.scrollTo(priorX+(prior.left-geometry.left)*zoom,priorY+(prior.top-geometry.top)*zoom);
  };
  const miniMetrics=()=>{
    const w=miniCanvas.clientWidth,h=miniCanvas.clientHeight;
    const mapWidth=workingView?geometry.right-geometry.left:logicalWidth;
    const mapHeight=workingView?geometry.bottom-geometry.top:logicalHeight;
    const ratio=Math.min((w-12)/mapWidth,(h-12)/mapHeight);
    return {w,h,ratio,x:(w-mapWidth*ratio)/2,y:(h-mapHeight*ratio)/2};
  };
  const drawMinimap=()=>{
    if(!geometry||!miniCanvas.clientWidth)return;
    const {w,h,ratio,x,y}=miniMetrics(),dpr=Math.min(2,window.devicePixelRatio||1);
    if(miniCanvas.width!==Math.round(w*dpr)||miniCanvas.height!==Math.round(h*dpr)){
      miniCanvas.width=Math.round(w*dpr);miniCanvas.height=Math.round(h*dpr);
    }
    const ctx=miniCanvas.getContext('2d'),style=getComputedStyle(board);
    ctx.setTransform(dpr,0,0,dpr,0,0);ctx.clearRect(0,0,w,h);
    for(const box of geometry.boxes){
      ctx.fillStyle=style.getPropertyValue('--nivo-icon-'+box.tone).trim();
      ctx.fillRect(x+(box.x-geometry.left)*ratio,y+(box.y-geometry.top)*ratio,Math.max(2,box.w*ratio),Math.max(2,box.h*ratio));
    }
    if(workingView)return;
    const left=x+(viewport.scrollLeft-padX)/zoom*ratio,top=y+(viewport.scrollTop-padY)/zoom*ratio;
    ctx.strokeStyle=style.getPropertyValue('--nivo-icon-teal').trim();ctx.lineWidth=1.5;
    ctx.setLineDash([3,2]);ctx.strokeRect(Math.max(1,left),Math.max(1,top),
      Math.max(2,Math.min(w-2,left+viewport.clientWidth/zoom*ratio)-Math.max(1,left)),
      Math.max(2,Math.min(h-2,top+viewport.clientHeight/zoom*ratio)-Math.max(1,top)));
  };
  const draw = () => {
    if (!flow||!viewport.clientWidth) return;
    const dpr=Math.min(2,window.devicePixelRatio||1);
    const width=Math.ceil(logicalWidth*zoom),height=Math.ceil(logicalHeight*zoom);
    if(canvas.width!==Math.round(width*dpr)||canvas.height!==Math.round(height*dpr)){
      canvas.width=Math.round(width*dpr);canvas.height=Math.round(height*dpr);
    }
    canvas.style.width=width+'px';canvas.style.height=height+'px';
    canvas.style.left=padX+'px';canvas.style.top=padY+'px';
    const ctx=canvas.getContext('2d');
    ctx.setTransform(dpr*zoom,0,0,dpr*zoom,0,0);
    ctx.clearRect(0,0,logicalWidth,logicalHeight);
    ctx.strokeStyle=getComputedStyle(board).getPropertyValue('--flow-edge');
    ctx.fillStyle=ctx.strokeStyle;
    ctx.lineWidth=2;
    ctx.translate(-geometry.left,-geometry.top);
    const style=getComputedStyle(board);
    const focused=branchNodes(), labels=[];
    for(const card of nodes.children)card.classList.toggle('is-branch-muted',!!focused&&!focused.has(card.dataset.nodeId));
    for(const {points,port,from,to} of geometry.links){
        const [x,y]=points,[tx,ty]=points.slice(-2);
        const muted=focused&&(!focused.has(from)||!focused.has(to));
        ctx.globalAlpha=muted ? .18 : 1;
        ctx.strokeStyle=style.getPropertyValue('--nivo-icon-'+port.tone).trim()||'#59809c';
        ctx.fillStyle=ctx.strokeStyle;
        ctx.beginPath();ctx.moveTo(x,y);
        for(let i=2;i<points.length;i+=2)ctx.lineTo(points[i],points[i+1]);
        ctx.stroke();
        ctx.beginPath();ctx.moveTo(tx,ty);
        const arrowSide=points.at(-3)>ty?7:-7;
        ctx.lineTo(tx-4,ty+arrowSide);ctx.lineTo(tx+4,ty+arrowSide);ctx.fill();
        if(port.label&&zoom>=.47&&!muted){
          ctx.font='12px sans-serif';
          const w=ctx.measureText(port.label).width+10;
          for(let i=2;i<points.length;i+=2){
            const [a,b,c,d]=points.slice(i-2,i+2);
            if(Math.abs(a-c)+Math.abs(b-d)<28)continue;
            const box={x:(a+c-w)/2+(a===c?w/2+8:0),y:(b+d)/2-24,w,h:17};
            if([...geometry.boxes,...labels].some(other=>box.x<other.x+other.w+5&&box.x+box.w+5>other.x
              &&box.y<other.y+other.h+5&&box.y+box.h+5>other.y))continue;
            labels.push(box);
            const ink=ctx.fillStyle;
            ctx.fillStyle=style.getPropertyValue('--surface').trim()||'#fff';
            ctx.fillRect(box.x,box.y,box.w,box.h);
            ctx.fillStyle=ink;
            ctx.fillText(port.label,box.x+5,box.y+12);
            break;
          }
        }
    }
    ctx.globalAlpha=1;
    drawMinimap();
  };
  const reposition=()=>{
    if(workingView){renderWorkMap();return;}
    for(const node of flow.graph.nodes){
      const card=nodes.querySelector('[data-node-id="'+node.id+'"]');
      if(card){card.style.left=node.x+'px';card.style.top=node.y+'px';}
    }
    if(!viewport.clientWidth)return;
    updateLayout();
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
          connection=null;setHint('');reposition();renderProperties();return;
        }
        if(event.detail===0)selectNode(node.id,multiSelect||event.shiftKey||event.ctrlKey||event.metaKey);
      },'nivo-flow-node');
      el.title=nodeName(node);
      el.lastChild.replaceWith(text('span',nodeName(node)));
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
  const addNode=(type,x=(geometry?.left??0)+(parkedCanvas?.left??viewport.scrollLeft)/zoom-75,
    y=(geometry?.top??0)+(parkedCanvas?.top??viewport.scrollTop)/zoom-22)=>{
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
    const rect=nodes.getBoundingClientRect();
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
  const scale=(next,anchorX=workingView?viewport.clientWidth/2:padX,anchorY=workingView?viewport.clientHeight/2:padY,remember=true)=>{
    if(workingView){
      const offset=workMap.getBoundingClientRect().left-viewport.getBoundingClientRect().left+viewport.scrollLeft;
      const pointX=(viewport.scrollLeft+anchorX-offset)/workZoom;
      const pointY=(viewport.scrollTop+anchorY)/workZoom;
      workZoom=Math.max(workMinZoom(),Math.min(maxZoom,next));
      workMap.style.zoom=String(workZoom);
      const newOffset=workMap.getBoundingClientRect().left-viewport.getBoundingClientRect().left+viewport.scrollLeft;
      viewport.scrollTo(pointX*workZoom+newOffset-anchorX,pointY*workZoom-anchorY);
      q('[data-flow-zoom]').value=Math.round(workZoom*100)+'%';
      try{const key=workZoomKey();if(remember&&key)localStorage.setItem(key,String(workZoom));}catch(_){}
      syncTools();return;
    }
    if(!geometry)return;
    const worldX=geometry.left+(viewport.scrollLeft+anchorX-padX)/zoom;
    const worldY=geometry.top+(viewport.scrollTop+anchorY-padY)/zoom;
    zoom=Math.max(minZoom,Math.min(maxZoom,next));
    updateLayout();draw();
    viewport.scrollTo((worldX-geometry.left)*zoom+padX-anchorX,(worldY-geometry.top)*zoom+padY-anchorY);
    syncTools();
  };
  const centerFlow=()=>workingView?viewport.scrollTo(0,0):viewport.scrollTo(logicalWidth*zoom/2,logicalHeight*zoom/2);
  const workMap=q('[data-flow-work-map]');
  const viewTools=document.createElement('div');
  viewTools.className='nivo-flow-map-views';
  viewTools.setAttribute('role','group');
  viewTools.setAttribute('aria-label',t('Vistas del flujo','Flow views'));
  viewport.parentElement.querySelector('.nivo-flow-area-head').before(viewTools);
  let workingView=true, activeBranch=0, workZoom=.85;
  const workMinZoom=()=>viewport.clientWidth<520?1:.6;
  const workZoomKey=()=>flow?.id?'zynko.flow-work-zoom.'+flow.id:null;
  const focusWorkNode=id=>[...workMap.querySelectorAll('[data-work-node]')]
    .find(card=>card.dataset.workNode===id)?.focus();
  const workCard=(node,label=nodeName(node))=>{
    const control=button(label,types[node.type][2],event=>{
      if(connection){
        if(node.id==='start'){setHint(t('Selecciona un destino distinto de Inicio.','Select a destination other than Start.'));return;}
        if(!busy){record();connection.target[connection.key]=node.id;}
        connection=null;setHint('');reposition();renderProperties();
      }else{
        selectNode(node.id,multiSelect||event.shiftKey||event.ctrlKey||event.metaKey);
        renderWorkMap();
      }
      focusWorkNode(node.id);
    },'nivo-flow-node nivo-flow-work-card');
    control.dataset.workNode=node.id;
    control.dataset.tone=tones[node.type];
    control.setAttribute('aria-pressed',String(selectedIds.has(node.id)));
    return control;
  };
  const renderWorkMap=()=>{
    if(!workingView||!flow)return;
    const graph=new Map(flow.graph.nodes.map(node=>[node.id,node]));
    const start=graph.get('start'),path=[];
    const seen=new Set();
    for(let node=start;node&&!seen.has(node.id);node=graph.get(node.next)){
      path.push(node);seen.add(node.id);
      if(node.type==='menu'||edges(node).filter(port=>graph.has(port.target[port.key])).length>1&&node!==start)break;
    }
    const hub=path.at(-1);
    const ports=hub?edges(hub).filter(port=>{
      const target=port.target[port.key];
      return graph.has(target)&&port.key!=='query'&&!(port.key==='fallback'&&target===start?.query);
    }):[];
    const column=document.createElement('div');column.className='nivo-flow-work-path';
    const branches=document.createElement('div');branches.className='nivo-flow-work-branches';
    const shortcut=(id,returning=false,edgeLabel='',direct=false)=>{
      const node=graph.get(id);
      const title=returning&&node.type==='menu'?t('Volver al menú','Return to menu'):nodeName(node);
      const caption=direct?edgeLabel:edgeLabel?edgeLabel+' · '+title:title;
      const control=button(caption,direct?'comment':'arrow-turn-up',()=>{
        selectNode(id);
        renderWorkMap();
        focusWorkNode(id);
      },'nivo-flow-work-return');
      control.title=nodeName(node);
      return control;
    };
    for(const node of path){
      const card=workCard(node,node===hub&&node.type==='menu'&&!node.label?t('Menú principal','Main menu'):nodeName(node));
      const row=document.createElement('div');row.className='nivo-flow-work-stage';
      row.append(card);
      if(node===start&&graph.has(start.query)){
        const direct=shortcut(start.query,false,t('Pregunta directa','Direct question'),true);
        direct.classList.add('nivo-flow-work-direct');
        row.append(direct);
      }
      column.append(row);
    }
    let steps=null;
    for(const [index,port] of ports.entries()){
      const destination=graph.get(port.target[port.key]);
      const title=hub.type==='menu'&&port.key!=='fallback'?port.target.label:port.key==='fallback'?port.label:nodeName(destination);
      const opener=button(title||nodeName(destination),types[destination.type][2],()=>{
        activeBranch=activeBranch===index?null:index;renderWorkMap();
        workMap.querySelector('[data-work-branch="'+index+'"]')?.focus({preventScroll:true});
      },'nivo-flow-work-branch');
      opener.lastChild.replaceWith(text('span',title||nodeName(destination)));
      opener.dataset.workBranch=String(index);
      opener.setAttribute('aria-expanded',String(activeBranch===index));
      branches.append(opener);
      if(activeBranch===index){
        steps=document.createElement('div');steps.className='nivo-flow-work-path nivo-flow-work-detail';
        const visited=new Set(seen);
        const appendSteps=(container,id,edgeLabel='')=>{
          if(visited.has(id)){container.append(shortcut(id,true,edgeLabel));return;}
          const node=graph.get(id);
          if(!node)return;
          if(node.type==='menu'&&id!==destination.id){container.append(shortcut(id,true,edgeLabel));return;}
          visited.add(id);container.append(workCard(node,edgeLabel?edgeLabel+' · '+nodeName(node):nodeName(node)));
          const outgoing=edges(node).filter(edge=>graph.has(edge.target[edge.key]));
          if(node.type==='menu'){
            for(const edge of outgoing){
              container.append(shortcut(edge.target[edge.key],false,edge.key==='next'?edge.target.label:edge.label));
            }
            return;
          }
          if(outgoing.length)appendSteps(container,outgoing[0].target[outgoing[0].key]);
          if(outgoing.length>1){
            const alternatives=document.createElement('div');alternatives.className='nivo-flow-work-alternatives';
            for(const edge of outgoing.slice(1))alternatives.append(shortcut(edge.target[edge.key],true,edge.label));
            container.append(alternatives);
          }
        };
        appendSteps(steps,destination.id);
      }
    }
    workMap.replaceChildren(column);
    if(ports.length)workMap.append(branches);
    if(steps)workMap.append(steps);
    if(graph.has(selection)&&![...workMap.querySelectorAll('[data-work-node]')].some(card=>card.dataset.workNode===selection)){
      const selected=document.createElement('div');selected.className='nivo-flow-work-selected';
      selected.append(text('small',t('Bloque seleccionado','Selected block')),workCard(graph.get(selection)));
      workMap.append(selected);
    }
    workMap.style.zoom=String(workZoom);
    layoutWorkMap();
  };
  const layoutWorkMap=()=>{
    if(!workingView||!viewport.clientWidth)return;
    if(workZoom<workMinZoom()){
      workZoom=workMinZoom();
      workMap.style.zoom=String(workZoom);
      q('[data-flow-zoom]').value=Math.round(workZoom*100)+'%';
      syncTools();
    }
    workMap.style.width=Math.floor(viewport.clientWidth/(viewport.clientWidth<520?1:.85))+'px';
    const base=workMap.getBoundingClientRect(),toLocal=(value,offset)=>(value-offset)/workZoom;
    const branchRow=workMap.querySelector('.nivo-flow-work-branches');
    if(!branchRow)return;
    const hub=workMap.querySelector('.nivo-flow-work-stage:last-child [data-work-node]').getBoundingClientRect();
    const controls=[...branchRow.children];
    const active=controls.find(control=>control.getAttribute('aria-expanded')==='true');
    const detail=workMap.querySelector('.nivo-flow-work-detail');
    if(active&&detail){
      const box=active.getBoundingClientRect();
      detail.style.setProperty('--work-branch-center',toLocal((box.left+box.right)/2,base.left)+'px');
    }
    workMap.querySelector('.nivo-flow-work-links')?.remove();
    const svg=document.createElementNS('http://www.w3.org/2000/svg','svg');
    svg.classList.add('nivo-flow-work-links');svg.setAttribute('aria-hidden','true');
    const addLine=d=>{
      const line=document.createElementNS(svg.namespaceURI,'path');
      line.setAttribute('d',d);svg.append(line);
    };
    const x=toLocal((hub.left+hub.right)/2,base.left),y=toLocal(hub.bottom,base.top);
    const boxes=controls.map(control=>control.getBoundingClientRect());
    const busY=toLocal(boxes[0].top,base.top)-12;
    const wraps=boxes.some(box=>Math.abs(box.top-boxes[0].top)>2);
    for(const box of boxes){
      const endX=toLocal((box.left+box.right)/2,base.left),endY=toLocal(box.top,base.top);
      addLine(wraps?`M${x} ${y}V${busY}H8V${endY-5}H${endX}V${endY}`:`M${x} ${y}V${busY}H${endX}V${endY}`);
      addLine(`M${endX-3} ${endY-4}L${endX} ${endY}L${endX+3} ${endY-4}`);
    }
    if(active&&detail?.firstElementChild){
      const from=active.getBoundingClientRect(),to=detail.firstElementChild.getBoundingClientRect();
      const startX=toLocal((from.left+from.right)/2,base.left),startY=toLocal(from.bottom,base.top);
      const endX=toLocal((to.left+to.right)/2,base.left),endY=toLocal(to.top,base.top);
      const bendY=endY-10;
      if(!wraps)addLine(`M${startX} ${startY}V${bendY}H${endX}V${endY}`);
      else addLine(`M${startX} ${startY}v4H12V${bendY}H${endX}V${endY}`);
      addLine(`M${endX-3} ${endY-4}L${endX} ${endY}L${endX+3} ${endY-4}`);
    }
    workMap.prepend(svg);
  };
  const showWorkView=(enabled,fitOnOpen=false)=>{
    if(!flow)return;
    workingView=enabled;
    board.hidden=enabled;workMap.hidden=!enabled;
    viewport.parentElement.classList.toggle('is-work-map',enabled);
    workViewButton.setAttribute('aria-pressed',String(enabled));
    fullViewButton.setAttribute('aria-pressed',String(!enabled));
    if(enabled){
      try{const stored=Number(localStorage.getItem(workZoomKey()));if(stored>=minZoom&&stored<=maxZoom)workZoom=stored;}catch(_){}
      workZoom=Math.max(workMinZoom(),workZoom);
      geometry=graphGeometry();
      renderWorkMap();viewport.scrollTo(0,0);drawMinimap();
      q('[data-flow-zoom]').value=Math.round(workZoom*100)+'%';
      if(fitOnOpen)fitFlow();
    }else if(viewport.clientWidth){updateLayout();draw();fitFlow();}
    syncTools();
  };
  const workViewButton=button(t('Vista de trabajo','Work view'),'sitemap',()=>showWorkView(true),'nivo-flow-map-view');
  const fullViewButton=button(t('Vista completa','Full view'),'layer-group',()=>showWorkView(false),'nivo-flow-map-view');
  workViewButton.setAttribute('aria-pressed','true');fullViewButton.setAttribute('aria-pressed','false');
  viewTools.append(workViewButton,fullViewButton,q('[data-flow-area-toggle="canvas"]'));
  const fitFlow=()=>{
    fitPending=!viewport.clientWidth||!viewport.clientHeight;
    if(fitPending)return;
    if(workingView){
      layoutWorkMap();
      if(!viewport.clientHeight)return;
      const height=workMap.scrollHeight;
      scale(Math.min(1,viewport.clientWidth/workMap.offsetWidth,(viewport.clientHeight-16)/height),0,0,false);
      layoutWorkMap();
      const detail=workMap.querySelector('.nivo-flow-work-detail');
      if(detail&&height*workZoom>viewport.clientHeight){
        viewport.scrollTo(0,viewport.scrollTop+detail.getBoundingClientRect().top-viewport.getBoundingClientRect().top-32);
      }else centerFlow();
      drawMinimap();
      return;
    }
    updateLayout();
    scale(Math.min(1,(viewport.clientWidth-24)/logicalWidth,(viewport.clientHeight-24)/logicalHeight));
    centerFlow();
  };
  const arrange=()=>{
    const graph=flow.graph.nodes;
    const byId=new Map(graph.map(node=>[node.id,node]));
    const outgoing=new Map(), visiting=new Set(), visited=new Set(), order=[];
    const visit=node=>{
      if(visited.has(node.id))return;
      visiting.add(node.id);
      const ports=node.id==='start'?edges(node).filter(port=>port.key==='next'):edges(node);
      const children=ports.map(port=>port.target[port.key]).filter(id=>byId.has(id)&&!visiting.has(id));
      outgoing.set(node.id,children);
      children.forEach(id=>visit(byId.get(id)));
      visiting.delete(node.id);visited.add(node.id);order.unshift(node.id);
    };
    visit(byId.get('start'));graph.forEach(visit);
    const levels=new Map([['start',0]]);
    for(const id of order){
      const level=levels.get(id)??1;
      if(!levels.has(id))levels.set(id,level);
      for(const child of outgoing.get(id))levels.set(child,Math.max(levels.get(child)??0,level+1));
    }
    const rows=[];
    const preferredOrder=new Map(),parents=new Map(),placed=new Map();
    for(const id of levels.keys()){
      for(const child of outgoing.get(id)){
        if(!preferredOrder.has(child))preferredOrder.set(child,preferredOrder.size);
        if(!parents.has(child))parents.set(child,[]);
        parents.get(child).push(id);
      }
    }
    const parentCenter=id=>{
      const positions=(parents.get(id)||[]).filter(parent=>placed.has(parent)).map(parent=>placed.get(parent));
      return positions.length?positions.reduce((sum,x)=>sum+x,0)/positions.length:.5;
    };
    for(const level of [...new Set(levels.values())].sort((a,b)=>a-b)){
      const row=graph.filter(node=>levels.get(node.id)===level)
        .sort((a,b)=>parentCenter(a.id)-parentCenter(b.id)||(preferredOrder.get(a.id)??graph.length)-(preferredOrder.get(b.id)??graph.length));
      row.forEach((node,index)=>placed.set(node.id,(index+.5)/row.length));
      for(let i=0;i<row.length;i+=11)rows.push(row.slice(i,i+11));
    }
    const deep=rows.length>20;
    const flat=rows.flat();
    const lanes=deep?Math.ceil(flat.length/20):0;
    const width=Math.max(...rows.map(row=>row.length));
    const points=flat.map((node,index)=>{
      if(deep)return {node,x:24+Math.floor(index/20)*Math.floor(2150/lanes),y:30+index%20*80};
      const row=rows.findIndex(list=>list.includes(node));
      const column=rows[row].indexOf(node)+(width-rows[row].length)/2;
      return {node,x:24+Math.round(column*188),y:30+row*Math.min(100,Math.floor(1570/Math.max(1,rows.length-1)))};
    });
    if(points.some(({node,x,y})=>node.x!==x||node.y!==y)){
      record();points.forEach(({node,x,y})=>Object.assign(node,{x,y}));reposition();
    }
    fitFlow();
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
  const viewButton=(label,icon,tone,handler)=>{
    const control=button(label,icon,handler);
    control.dataset.tone=tone;
    tools.append(control);
    return control;
  };
  viewButton(t('Ajustar a vista','Fit to view'),'expand','teal',fitFlow).dataset.canvasView='fit';
  viewButton(t('Centrar','Center'),'crosshairs','slate',centerFlow).dataset.canvasView='center';
  const narrowWorkspace=window.matchMedia('(max-width:1050px)');
  const panelControls=new Map();
  const setPanelVisible=(key,visible)=>{
    const {control,head,edge,label,collapse,open}=panelControls.get(key);
    designer.classList.toggle('hide-'+key,!visible);
    control.setAttribute('aria-expanded',String(visible));
    const caption=(visible?t('Plegar','Collapse'):t('Abrir','Open'))+' '+label;
    control.setAttribute('aria-label',caption);
    control.title=caption;
    control.firstElementChild.className='fa-solid fa-chevron-'+(visible?collapse:open);
    const target=visible?head:edge;
    if(control.parentElement!==target)target.append(control);
  };
  for(const [key,label,collapse,open] of [['library',t('Biblioteca','Library'),'left','right'],['properties',t('Configuración del paso','Step settings'),'right','left']]){
    const control=document.createElement('button');
    const head=q('#nivo-flow-side-'+key+' .nivo-flow-area-head'),edge=q('[data-flow-panel-edge="'+key+'"]');
    control.type='button';control.className='nivo-flow-panel-chevron';
    control.append(mark('chevron-'+collapse));
    panelControls.set(key,{control,head,edge,label,collapse,open});
    control.dataset.canvasView=key;
    control.setAttribute('aria-controls','nivo-flow-side-'+key);
    control.addEventListener('click',()=>{
      const visible=designer.classList.contains('hide-'+key);
      if(visible&&narrowWorkspace.matches)setPanelVisible(key==='library'?'properties':'library',false);
      setPanelVisible(key,visible);
      control.focus({preventScroll:true});
    });
    setPanelVisible(key,!narrowWorkspace.matches);
  }
  narrowWorkspace.addEventListener('change',()=>{
    if(narrowWorkspace.matches&&!designer.classList.contains('hide-library')&&!designer.classList.contains('hide-properties')){
      setPanelVisible('library',false);
    }
  });
  const zoomTools=document.createElement('div');
  zoomTools.className='nivo-flow-zoom-tools';
  zoomTools.role='group';
  zoomTools.setAttribute('aria-label',t('Zoom del lienzo','Canvas zoom'));
  viewport.parentElement.append(zoomTools);
  const toolButtons=new Map();
  const actions=[
    ['arrange',t('Organizar automáticamente','Auto arrange'),'diagram-project',arrange],
    ['focusBranch',t('Enfocar rama','Focus branch'),'crosshairs',()=>{
      focusedBranch=focusedBranch?null:selection;
      draw();syncTools();
    }],
    ['multi',t('Selección múltiple','Multiple selection'),'square-check',()=>{multiSelect=!multiSelect;syncTools();}],
    ['selectAll',t('Seleccionar todo','Select all'),'object-group',()=>{flow.graph.nodes.forEach(node=>selectedIds.add(node.id));selection=selectedNodes().at(-1)?.id;syncSelection();renderProperties();syncTools();}],
    ['duplicate',t('Duplicar','Duplicate'),'copy',duplicate],
    ['alignX',t('Alinear a la izquierda','Align left'),'align-left',()=>align('x')],
    ['alignY',t('Alinear arriba','Align top'),'arrows-up-to-line',()=>align('y')],
    ['undo',t('Deshacer','Undo'),'rotate-left',()=>restoreStep(undoStack,redoStack)],
    ['redo',t('Rehacer','Redo'),'rotate-right',()=>restoreStep(redoStack,undoStack)],
    ['delete',t('Eliminar selección','Delete selection'),'trash',()=>removeBlocks(selectedNodes())],
    ['zoomOut',t('Alejar','Zoom out'),'minus',()=>scale((workingView?workZoom:zoom)-.1)],
    ['zoomReset',t('Restablecer zoom','Reset zoom'),'magnifying-glass',()=>scale(1)],
    ['zoomIn',t('Acercar','Zoom in'),'plus',()=>scale((workingView?workZoom:zoom)+.1)]
  ];
  for(const [key,label,icon,action] of actions){
    const control=button(label,icon,()=>{if(flow&&!busy)action();});
    control.dataset.canvasAction=key;
    const tone={arrange:'teal',multi:'blue',selectAll:'blue',duplicate:'purple',alignX:'teal',alignY:'teal',undo:'amber',redo:'amber',delete:'red'}[key];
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
    const activeZoom=workingView?workZoom:zoom;
    const disabled={duplicate:!canRemove,delete:!canRemove,focusBranch:workingView||!focusedBranch&&!selection,alignX:selectedIds.size<2,alignY:selectedIds.size<2,undo:!undoStack.length,redo:!redoStack.length,zoomOut:activeZoom<=(workingView?workMinZoom():minZoom),zoomIn:activeZoom>=maxZoom};
    for(const [key,control] of toolButtons)control.disabled=!!disabled[key];
    const multi=toolButtons.get('multi');
    const branch=toolButtons.get('focusBranch');
    branch.setAttribute('aria-pressed',String(!!focusedBranch));
    branch.querySelector('b').textContent=focusedBranch?t('Mostrar todas las ramas','Show all branches'):t('Enfocar rama','Focus branch');
    multi.setAttribute('aria-pressed',String(multiSelect));
    multi.querySelector('b').textContent=multiSelect?t('Salir de selección múltiple','Exit multiple selection'):t('Selección múltiple','Multiple selection');
    q('[data-flow-select-mode]').setAttribute('aria-pressed',String(!multiSelect&&!connection));
  };
  q('[data-flow-select-mode]').addEventListener('click',()=>{
    multiSelect=false;connection=null;setHint('');syncTools();
  });
  const editorPanel=q('[data-flow-panel=editor]');
  const areaButtons=[...editorPanel.querySelectorAll('[data-flow-area-toggle]')];
  const editorHome=document.createComment('NIVO flow builder');
  let previousPanels=null,canvasView=null;
  const resetWorkspacePanels=()=>{
    for(const key of panelControls.keys())setPanelVisible(key,!narrowWorkspace.matches);
  };
  const toggleArea=control=>{
    const area=control.dataset.flowAreaToggle;
    const expanded=editorPanel.dataset.expandedArea!==area;
    if(expanded&&area!=='canvas'){
      parkedCanvas={left:viewport.scrollLeft,top:viewport.scrollTop};
    }
    editorPanel.classList.toggle('is-expanded',expanded);
    if(area==='canvas'){
      if(expanded){
        canvasView={workingView,zoom:workingView?workZoom:zoom,left:viewport.scrollLeft,top:viewport.scrollTop,x:scrollX,y:scrollY};
        previousPanels=[...panelControls.keys()].map(key=>[key,!designer.classList.contains('hide-'+key)]);
        resetWorkspacePanels();
      }else{
        for(const [key,visible] of previousPanels??[]){
          setPanelVisible(key,visible&&(!narrowWorkspace.matches||key==='properties'||!previousPanels.find(([panel])=>panel==='properties')?.[1]));
        }
        previousPanels=null;
      }
    }
    if(expanded){
      editorPanel.dataset.expandedArea=area;
      root.before(editorHome);
      document.body.append(root);
    }else{
      delete editorPanel.dataset.expandedArea;
      if(editorHome.isConnected)editorHome.replaceWith(root);
    }
    root.classList.toggle('is-flow-portal',expanded);
    const title=expanded?control.dataset.restoreLabel:control.dataset.expandLabel;
    control.setAttribute('aria-pressed',String(expanded));
    control.setAttribute('aria-label',title);
    if(control.hasAttribute('data-zynko-tooltip'))control.dataset.zynkoTooltip=title;
    else control.title=title;
    control.firstElementChild.className='fa-solid fa-'+(expanded?'compress':'expand');
    control.lastElementChild.textContent=expanded?t('Restaurar','Restore'):t('Expandir','Expand');
    for(const action of editorPanel.querySelectorAll('[data-flow-expanded-action]'))action.hidden=!expanded;
    window.ZynkoActionMenu?.close(root);
    if(area==='canvas'){
      if(expanded||canvasView?.workingView!==workingView)fitFlow();
      else{
        scale(canvasView.zoom,0,0,false);
        viewport.scrollTo({left:canvasView.left,top:canvasView.top,behavior:'instant'});
        window.scrollTo({left:canvasView.x,top:canvasView.y,behavior:'instant'});
      }
      if(!expanded)canvasView=null;
    }
    else if(!expanded&&parkedCanvas){
      if(viewport.clientWidth){updateLayout();viewport.scrollTo(parkedCanvas.left,parkedCanvas.top);draw();}
      parkedCanvas=null;
    }
    control.focus({preventScroll:true});
    if(!expanded&&area!=='canvas')control.scrollIntoView({block:'nearest',inline:'nearest'});
  };
  for(const control of areaButtons)control.addEventListener('click',()=>toggleArea(control));
  editorPanel.addEventListener('keydown',event=>{
    if(!flow||busy)return;
    const expanded=editorPanel.classList.contains('is-expanded');
    if(expanded&&event.key==='Tab'){
      const usable=[...editorPanel.querySelectorAll('button,input,select,textarea,[tabindex]')]
        .filter(control=>!control.disabled&&control.tabIndex>=0&&control.getClientRects().length);
      const first=usable[0],last=usable.at(-1);
      if(event.shiftKey&&event.target===first){event.preventDefault();last.focus();}
      if(!event.shiftKey&&event.target===last){event.preventDefault();first.focus();}
    }
    if(event.key==='Escape'&&!event.defaultPrevented&&!connection&&expanded){
      if(editorPanel.querySelector('.select2-container--open'))return;
      event.preventDefault();
      if(editorPanel.querySelector('.user-action-toggle[aria-expanded=true]'))window.ZynkoActionMenu?.close(editorPanel);
      else areaButtons.find(control=>control.dataset.flowAreaToggle===editorPanel.dataset.expandedArea)?.click();
      return;
    }
    if(event.target.closest('input,textarea,select,[contenteditable=true]'))return;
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
      record();target[key]=select.value;reposition();
    });
    const link=button(t('Conectar','Connect'),'link',()=>{
      connection={target,key};
      if(narrowWorkspace.matches){
        setPanelVisible('properties',false);
        viewport.scrollIntoView({block:'nearest',inline:'nearest'});
      }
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
    const refresh=()=>{connection=null;setHint('');reposition();renderProperties();};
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
      if(type==='textarea'){
        if(key==='text'&&['message','ask','menu','handoff','end'].includes(node.type))el.dataset.messageFormat='1';
        else el.dataset.noRte='1';
        el.rows=3;
      }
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
      el.name=key;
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
      choice('menuMode',t('Comportamiento del menú','Menu behavior'),[
        ['required',t('Selección obligatoria','Selection required')],
        ['free',t('Selección o pregunta libre','Selection or free text')],
        ['equivalent',t('Selección mediante texto equivalente','Selection by matching text')]
      ]);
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
      destination(properties,t('Si escribe otra consulta (opcional)','If the visitor writes another question (optional)'),node,'fallback','teal');
    }
    if (node.type==='knowledge'){
      input('scope',t('Variable con el producto (opcional)','Variable containing the product (optional)'),32,'text','product');
      input('context',t('Contexto para priorizar fuentes (opcional)','Context for ranking sources (optional)'),120,'text','{{topic}}');
      input('result',t('Guardar respuesta en variable (opcional)','Save answer to variable (optional)'),32,'text','answer');
    }
    if (node.type==='condition') choice('operator',t('Comparación','Comparison'),[['equals',t('Es igual a','Equals')],['contains',t('Contiene','Contains')],['empty',t('Está vacío','Is empty')]]);
    if (['variable','condition'].includes(node.type)) input('value',t('Valor','Value'),500);
    if (node.type==='schedule') {
      choice('scheduleMode',t('Tipo de horario','Schedule type'),[
        ['custom',t('Horario del bloque','Block schedule')],['company',t('Horario de la empresa','Company business hours')],
        ['agents',t('Disponibilidad de agentes','Agent availability')]
      ],'custom',renderProperties);
      if(!['company','agents'].includes(node.scheduleMode)){
        input('from',t('Desde','From'),5,'time'); input('to',t('Hasta','To'),5,'time');
        input('days',t('Días (1 = lunes, 7 = domingo)','Days (1 = Monday, 7 = Sunday)'),20,'text','1,2,3,4,5');
        input('timezone',t('Zona horaria','Time zone'),64,'text','America/Tegucigalpa');
      }
    }
    if (node.type==='integration') {
      const managedConnections=catalog.managedConnections||[];
      const connections=managedConnections.map(connection=>[connection.id,connection.name]);
      const sources=[['legacy',t('Clave autorizada para Flujos','Key authorized for Flows')]];
      if(connections.length||node.managedOperation)sources.push(['managed',t('Conexión de IZZY Empresarial','IZZY Empresarial connection')]);
      const source=document.createElement('select');
      for(const [id,label] of sources)source.add(new Option(label,id));
      source.value=node.managedOperation?'managed':'legacy';
      source.addEventListener('change',()=>{
        if(busy)return;
        record();
        node.reference='';
        node.managedOperation=source.value==='managed'?'izzy:billing-help:read':'';
        draw();renderProperties();
      });
      field(t('Tipo de integración','Integration type'),source);
      if(node.managedOperation){
        choice('reference',t('Conexión autorizada','Authorized connection'),connections,'',renderProperties);
        const selected=managedConnections.find(connection=>String(connection.id)===String(node.reference));
        const operation=document.createElement('select');
        if(selected?.operations.includes('izzy:billing-help:read')){
          operation.add(new Option(t('Consultar guías aprobadas de Facturación','Read approved Billing guides'),'izzy:billing-help:read',true,true));
        }else{
          operation.add(new Option(t('Selecciona una conexión autorizada','Select an authorized connection'),''));
          operation.disabled=true;
        }
        field(t('Operación de solo lectura','Read-only operation'),operation);
        field(t('Disponibilidad','Availability'),text('small',t('Solo en el simulador con sesión administrativa.','Available in the simulator with an administrative session.')));
      }else{
        choice('reference',t('Clave autorizada para Flujos','Key authorized for Flows'),(catalog.keys||[]).map(key=>[key.id,key.name]));
        input('value',t('Mensaje mientras espera el resultado','Message while awaiting the result'),500,'textarea');
      }
    }
    if (node.type==='template') {
      input('reference',t('ID de plantilla aprobada','Approved template ID'),30);
      input('text',t('Valores de plantilla, uno por línea','Template values, one per line'),2000,'textarea');
    }
    for(const port of types[node.type].slice(3)){
      const label=port==='next'?t('Continuar a','Continue to'):port==='yes'?t('Si coincide o tiene éxito','On match or success'):t('Si no coincide o falla','On no match or failure');
      destination(properties,label,node,port,port==='no'?'amber':'teal');
    }
    if(node.type==='start'){
      destination(properties,t('Si solicita atención humana (opcional)','If the visitor requests human assistance (optional)'),node,'handoff','teal');
      destination(properties,t('Si inicia con una consulta (opcional)','If the visitor starts with a question (optional)'),node,'query','blue');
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
    const empty=q('[data-flow-empty]');
    empty.hidden=!!flow||!catalog.flows||catalog.flows.length>0;
    const presetsTrigger=q('.nivo-flow-presets-trigger');
    if(presetsTrigger)presetsTrigger.hidden=!empty.hidden;
    setTab(activeTab);
    if (!flow) {
      return;
    }
    name.value=flow.name;
    syncDisplayName();
    const published=!!flow.id&&(catalog.channels||[]).some(ch=>Number(ch.flow_id)===Number(flow.id));
    const badge=q('[data-flow-state]');
    badge.classList.toggle('connected',published);
    badge.querySelector('span').textContent=published?t('Publicado','Published'):t('Borrador','Draft');
    for(const input of root.querySelectorAll('[data-flow-setting]')) {
      const value=String(flow.graph[input.dataset.flowSetting]??'');
      if(input.value===value)continue;
      input.value=value;
      const rich=input.closest('.zynko-rte-shell');
      if(input.zynkoRender)input.zynkoRender();
      else if(rich){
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
    const simulationName=name.value.trim()||t('Flujo sin nombre','Untitled flow');
    const graph=structuredClone(flow.graph);
    const graphNodes=new Map(graph.nodes.map(node=>[node.id,node]));
    const nodeLabel=id=>graphNodes.has(id)?nodeName(graphNodes.get(id)):'—';
    const greeting=t('Hola','Hello');
    const now=new Intl.DateTimeFormat(en?'en':'es',{hour:'2-digit',minute:'2-digit'});
    const stamp=()=>{const date=new Date(),time=text('time',now.format(date));time.dateTime=date.toISOString();return time;};
    const layout=text('div',''), side=text('div',''), config=text('section',''), chat=text('section',''), debug=text('section','');
    layout.className='nivo-sim-layout';config.className='nivo-sim-config';chat.className='nivo-sim-chat';debug.className='nivo-sim-debug';
    side.className='nivo-sim-side';
    const avatar=()=>Object.assign(document.createElement('img'),{src:'assets/img/nivo-email.png',alt:''});
    const panelHead=(title,icon,tone)=>{
      const head=text('div','');
      head.className='nivo-sim-panel-head';head.append(mark(icon,tone),text('h3',title));return head;
    };
    const setup=document.createElement('form'), initial=document.createElement('textarea');
    setup.className='nivo-sim-setup';initial.value=greeting;initial.required=true;initial.maxLength=2000;initial.rows=2;
    const prompt=text('label',t('Mensaje del visitante','Visitor message'));
    prompt.className='nivo-sim-field';const required=text('span',' *');required.className='nivo-sim-required';required.setAttribute('aria-hidden','true');
    prompt.append(required,initial);
    const select=document.createElement('select');
    const channels={webchat:['NIVO Web Chat','fa-comment-dots','teal'],whatsapp:['WhatsApp','fa-phone','teal'],messenger:['Messenger','fa-bolt','blue'],instagram:['Instagram','fa-camera','purple'],telegram:['Telegram','fa-paper-plane','sky'],x:['X','fa-comment','slate']};
    const channelLabel=text('label','');
    channelLabel.className='nivo-sim-field';channelLabel.append(text('span',t('Canal simulado','Simulated channel')),select);
    for(const [value,[label,icon,tone]] of Object.entries(channels)){
      const option=new Option(label,value);option.dataset.icon=icon;option.dataset.tone=tone;select.add(option);
    }
    select.dataset.select2Icons='';
    const actions=text('div','');actions.className='nivo-sim-actions';
    const execute=button(t('Ejecutar conversación','Run conversation'),'play',null,'nivo-sim-execute');execute.type='submit';
    const close=button(t('Cerrar','Close'),'xmark',()=>Swal.close());close.classList.add('nivo-sim-close');
    const reset=button(t('Reiniciar','Restart'),'rotate-left',()=>resetSimulation());
    const sites=catalog.surveySites||[];
    const surveySite=document.createElement('select');
    surveySite.add(new Option(t('Sin sitio seleccionado','No site selected'),''));
    for(const site of sites)surveySite.add(new Option(site.name,String(site.id)));
    if(sites.length===1)surveySite.value=String(sites[0].id);
    const surveyLabel=text('label','');surveyLabel.className='nivo-sim-field';
    surveyLabel.append(text('span',t('Sitio para probar la encuesta','Site for survey preview')),surveySite);
    surveyLabel.hidden=!sites.length;
    select.addEventListener('change',()=>{surveyLabel.hidden=!sites.length||select.value!=='webchat';});
    actions.append(reset,close,execute);setup.append(prompt,channelLabel,surveyLabel,actions);
    config.append(panelHead(t('Configuración de prueba','Test configuration'),'gear','teal'),setup);

    const log=text('div',''), empty=text('p',t('Ejecuta la conversación para empezar.','Run the conversation to get started.'));
    log.className='nivo-sim-log';empty.className='nivo-sim-empty';
    log.setAttribute('role','log');log.setAttribute('aria-label',t('Conversación simulada','Simulated conversation'));
    log.append(empty);
    const chatHead=text('div',''), brand=avatar(), identity=text('div','');
    chatHead.className='nivo-sim-chat-head';brand.className='nivo-sim-brand';
    const chatTitle=text('strong',channels.webchat[0]), presence=text('small','');
    const online=text('b',t('En línea','Online'));presence.append(online,document.createTextNode(t(' · Responde al instante',' · Replies instantly')));
    identity.append(chatTitle,presence);
    select.addEventListener('change',()=>{chatTitle.textContent=channels[select.value][0];});
    const chatTools=text('div','');chatTools.className='nivo-sim-chat-tools';
    const iconButton=(label,icon,handler,style)=>{
      const control=button(label,icon,handler,style);control.lastChild.remove();
      control.title=label;control.setAttribute('aria-label',label);return control;
    };
    const toggleChat=(control,className,inactiveLabel,activeLabel)=>{
      const active=layout.classList.toggle(className);
      control.setAttribute('aria-pressed',String(active));control.title=active?activeLabel:inactiveLabel;
      control.setAttribute('aria-label',control.title);
    };
    const expand=iconButton(t('Ampliar chat','Expand chat'),'up-right-and-down-left-from-center',()=>{
      toggleChat(expand,'is-chat-expanded',t('Ampliar chat','Expand chat'),t('Restaurar distribución','Restore layout'));
    });
    chatTools.append(expand);chatHead.append(brand,identity,chatTools);
    const form=document.createElement('form'), input=document.createElement('input'), composeField=text('div','');
    form.className='nivo-sim-compose';composeField.className='nivo-sim-compose-field';input.type='text';input.maxLength=2000;input.autocomplete='off';
    input.placeholder=t('Escriba un mensaje…','Write a message…');
    input.setAttribute('aria-label',t('Mensaje del visitante','Visitor message'));
    const showChoices=iconButton(t('Ir a las opciones','Go to options'),'plus',()=>{
      const option=log.querySelector('[data-sim-option]:not(:disabled)');
      option?.focus();
    });
    showChoices.disabled=true;
    const emoji=iconButton(t('Añadir emoji','Add emoji'),'face-smile',async()=>{
      try{
        const {openEmojiPicker}=await import('./emoji-picker.js?v=190');
        await openEmojiPicker(emoji,input);
      }catch{
        error.textContent=t('No se pudo cargar el selector de emojis.','Unable to load emojis.');
        error.hidden=false;
      }
    });
    emoji.setAttribute('aria-expanded','false');
    emoji.setAttribute('aria-haspopup','dialog');
    const send=iconButton(t('Enviar','Send'),'paper-plane',null,'primary');
    send.type='submit';composeField.append(input,emoji);form.append(showChoices,composeField,send);
    const powered=text('footer','');powered.className='nivo-sim-powered';powered.append(mark('shield','slate'),document.createTextNode(t('Con tecnología de ','Powered by ')),text('b','ZYNKO'));
    chat.append(chatHead,log,form,powered);

    const progress=text('ol',''), limits=text('div',''), knowledgePanel=text('section',''), error=text('p','');
    progress.className='nivo-sim-progress';limits.className='nivo-sim-inspection';error.className='nivo-sim-error';
    error.setAttribute('role','alert');error.hidden=true;
    const debugBody=text('div','');debugBody.className='nivo-sim-debug-body';
    knowledgePanel.className='nivo-sim-knowledge';knowledgePanel.hidden=true;
    debugBody.append(progress,limits,knowledgePanel,error);debug.append(panelHead(t('Seguimiento','Execution tracking'),'wave-square','teal'),debugBody);
    let id='',pending=false,ended=false,dismissed=false,deferred=null,steps=[],decisions=[],knowledge=[],selectionRequired=false;
    const step=(title,description,tone,time)=>{
      const item=text('li','');item.dataset.tone=tone;
      const detail=text('div','');detail.append(text('strong',title),text('small',description));
      item.append(mark(tone==='done'?'check':'circle',tone==='next'?'slate':'teal'),detail);
      if(time)item.append(time.cloneNode(true));return item;
    };
    const tracking=(turn)=>{
      const current=turn?.node||turn?.trace.at(-1);
      const waiting=graphNodes.get(turn?.node);
      const entries=[];
      if(steps.length){
        entries.push(step(t('Inicio del flujo','Flow started'),t('Se recibió el mensaje del visitante','Visitor message received'),'done',steps[0].time));
        for(const item of steps)if(item.id!=='start'&&item!==steps.at(-1)){
          entries.push(step(nodeLabel(item.id),typeName(graphNodes.get(item.id).type),'done',item.time));
        }
      }
      if(turn)entries.push(step(t('Nodo actual','Current block')+': '+nodeLabel(current),stateName(turn.state),'current',steps.at(-1)?.time));
      else entries.push(step(t('Inicio del flujo','Flow started'),t('En espera del mensaje inicial','Waiting for the initial message'),'next'));
      if(waiting?.type==='menu')entries.push(step(t('Condición: selección de opción','Condition: option selection'),t('En espera de respuesta…','Waiting for a reply…'),'next'));
      entries.push(step(t('Siguiente nodo','Next block'),waiting?.type==='ask'?nodeLabel(waiting.next):'—','next'));
      progress.replaceChildren(...entries);
      const items=text('dl','');
      for(const [label,value] of [
        [t('Estado','State'),turn?stateName(turn.state):t('Lista','Ready')],
        [t('Variables','Variables'),Object.entries(turn?.variables||{}).map(([key,value])=>key+' = '+value).join('\n')||'—'],
        [t('Condiciones y decisiones','Conditions and decisions'),decisions.map(item=>nodeLabel(item.node)+' · '+(item.branch==='yes'?t('Sí','Yes'):t('No','No'))).join(' · ')||'—'],
      ])items.append(text('dt',label),text('dd',value));
      limits.replaceChildren(items);
      const reasons={
        answered:t('Respuesta respaldada','Grounded reply'),
        no_match:t('Sin coincidencias pertinentes','No relevant matches'),
        catalog_without_match:t('Catálogo registrado sin respuesta para esta consulta','Registered catalog has no answer for this query'),
        disabled:t('Conocimiento desactivado en el perfil de NIVO','Knowledge is disabled in the NIVO profile'),
        forbidden:t('Canal no autorizado por el plan o la política de NIVO','The plan or NIVO policy does not authorize this channel'),
        unconfigured:t('Perfil o fuentes aprobadas sin configurar','Profile or approved sources are missing'),
        unknown_scope:t('El producto seleccionado no está activo o no existe','The selected product is missing or inactive'),
        scope_without_sources:t('El producto no tiene fuentes aprobadas para esta consulta','The product has no approved sources for this query'),
        scope_conflict:t('La consulta menciona un producto distinto del seleccionado','The query names a different product than the selected one'),
        retrieval_error:t('Falló la consulta al repositorio de conocimiento','The knowledge repository query failed'),
        provider_error:t('El proveedor de IA devolvió un error','The AI provider returned an error')
      };
      knowledgePanel.hidden=!knowledge.length;
      knowledgePanel.replaceChildren();
      if(knowledge.length){
        knowledgePanel.append(text('h4',t('Diagnóstico NIVO IA','NIVO AI diagnostics')));
        for(const entry of knowledge.slice(-8).reverse()){
          const record=text('details',''),fields=text('dl','');
          record.open=entry===knowledge.at(-1);
          record.append(text('summary',nodeLabel(entry.node)+' · '+(reasons[entry.status]||entry.status)));
          for(const [label,value] of [
            [t('Consulta procesada','Processed query'),entry.query],
            [t('Documentos aprobados revisados','Approved documents scanned'),String(entry.consulted)],
            [t('Resultados recuperados','Results retrieved'),String(entry.matches)],
            [t('Fuentes coincidentes','Matching sources'),entry.sources.map(source=>source.name).join(' · ')||'—'],
            [t('Proveedor de IA','AI provider'),entry.provider==='not_called'?t('Motor local, sin llamada externa','Local engine, no external call'):entry.provider],
          ])fields.append(text('dt',label),text('dd',value));
          record.append(fields);knowledgePanel.append(record);
        }
      }
      const active=progress.querySelector('[data-tone=current]');
      if(active)debugBody.scrollTop+=active.getBoundingClientRect().top-debugBody.getBoundingClientRect().top-8;
    };
    const lockOptions=()=>{
      for(const option of log.querySelectorAll('[data-sim-option]'))option.disabled=true;
      showChoices.disabled=true;
    };
    const bubble=author=>{
      const entry=text('article','');entry.className='nivo-sim-bubble';entry.dataset.author=author;
      entry.setAttribute('aria-label',author==='nivo'?'NIVO':t('Visitante','Visitor'));
      if(author==='nivo')entry.append(avatar());
      const card=text('div','');card.className='nivo-sim-card';
      entry.append(card);log.append(entry);return card;
    };
    const renderChoices=(card,options,primaryMenu)=>{
      const compact=(select.value==='whatsapp'&&options.length>3)||['instagram','x'].includes(select.value);
      const choices=text('div','');choices.className='nivo-sim-options';
      choices.dataset.level=primaryMenu?'opening':'followup';
      if(compact){
        const picker=document.createElement('select');picker.className='no-select2';picker.dataset.simOption='';
        picker.setAttribute('aria-label',t('Elegir opción','Choose an option'));
        picker.add(new Option(t('Elegir opción…','Choose an option…'),''));
        for(const choice of options)picker.add(new Option(choice.label,choice.value));
        picker.addEventListener('change',()=>{const choice=options.find(option=>option.value===picker.value);picker.value='';if(choice)submit(choice.value,choice.label);});
        choices.append(picker);
      }else{
        for(const choice of options){
          const label=choice.label;
          const handoff=/humano|humana|human|agent|agente|persona/i.test(label+' '+choice.value);
          const option=button(label,handoff?'user':'circle-info',()=>submit(choice.value,label));
          option.dataset.simOption='';option.append(mark('chevron-right','slate'));choices.append(option);
        }
      }
      card.append(choices);showChoices.disabled=false;
    };
    const syncControls=()=>{
      initial.disabled=select.disabled=surveySite.disabled=pending||Boolean(id);
      execute.disabled=pending||Boolean(id);send.disabled=pending||ended||selectionRequired;reset.disabled=pending;
      input.disabled=emoji.disabled=ended||selectionRequired;
    };
    const previewSurvey=()=>{
      const questions=sites.find(site=>String(site.id)===surveySite.value)?.questions;
      if(select.value!=='webchat'||!questions)return;
      const preview=document.createElement('form');preview.className='nivo-sim-card';
      preview.append(text('strong',t('Encuesta de prueba','Survey preview')));
      for(const [key,label] of Object.entries(questions)){
        const field=text('label',label);field.className='nivo-sim-field';
        const answer=document.createElement('select');answer.required=true;answer.className='no-select2';
        answer.add(new Option(t('Seleccionar…','Select…'),''));
        for(const value of key==='rating'?['1','2','3','4','5']:[t('Sí','Yes'),'No'])answer.add(new Option(value,value));
        field.append(answer);preview.append(field);
      }
      const finish=button(t('Probar envío','Test submission'),'check',null,'nivo-sim-execute');finish.type='submit';
      preview.append(finish);
      preview.addEventListener('submit',event=>{
        event.preventDefault();
        const confirmed=text('p',t('Encuesta simulada. No se guardó ninguna evaluación.','Survey simulated. No evaluation was saved.'));
        confirmed.setAttribute('role','status');preview.replaceWith(confirmed);
      });
      log.append(preview);
    };
    const submit=async(value,caption=value)=>{
      value=value.trim();
      if(pending||ended||!value)return;
      if(!id)initial.value=value;
      pending=true;syncControls();error.hidden=true;
      const retry=deferred?.value===value?deferred:{value,turn:crypto.randomUUID?.()||[...crypto.getRandomValues(new Uint8Array(16))].map(n=>n.toString(16).padStart(2,'0')).join('').replace(/^(.{8})(.{4})(.{4})(.{4})(.{12})$/,'$1-$2-$3-$4-$5')};
      deferred=retry;
      try{
        const payload={simulation:id,turn:retry.turn,message:value};
        if(!id){payload.graph=graph;payload.channel=select.value;}
        const {data}=await request('simulate_turn',payload);
        if(dismissed)return;
        id=data.simulation;deferred=null;lockOptions();empty.remove();
        const turn=data.turn;
        selectionRequired=Boolean(turn.outputs.at(-1)?.selection_required);
        const primaryMenu=!steps.length;
        const visitor=bubble('visitor');visitor.append(text('p',caption),stamp());input.value='';
        for(const node of turn.trace)steps.push({id:node,time:stamp()});
        decisions.push(...turn.decisions||[]);
        knowledge.push(...turn.knowledge||[]);
        if(turn.outputs.length){
          const reply=bubble('nivo');
          const texts=turn.outputs.map(element=>element.text||(element.template?t('Plantilla de WhatsApp ','WhatsApp template ')+element.template:'')).filter(Boolean);
          for(const [index,value] of texts.entries()){
            const paragraph=text('p',value);
            const welcome=value.match(/^(¡Bienvenido a |Welcome to )([^\n]+?)(!.*?\n)(Soy |I’m )(NIVO)(?=,)/u);
            if(welcome)paragraph.replaceChildren(welcome[1],text('strong',welcome[2]),welcome[3]+welcome[4],
              text('strong',welcome[5]),value.slice(welcome[0].length));
            if(index===0&&texts.length>1)paragraph.className='nivo-sim-greeting';
            reply.append(paragraph);
          }
          reply.append(stamp());
          for(const element of turn.outputs)if(element.options?.length)renderChoices(reply,element.options,primaryMenu);
        }
        ended=turn.state!=='waiting';
        if(ended)lockOptions();
        if(turn.state==='completed')previewSurvey();
        tracking(turn);log.scrollTop=log.scrollHeight;
      }catch(failure){if(!dismissed){error.textContent=failure.message||t('No se pudo simular este turno.','Unable to simulate this turn.');error.hidden=false;debugBody.scrollTop=debugBody.scrollHeight;}}
      finally{
        pending=false;syncControls();
        if(!dismissed)(ended?(log.querySelector('form select:enabled')||reset):
          selectionRequired?log.querySelector('[data-sim-option]:enabled'):id?input:initial)?.focus({preventScroll:true});
      }
    };
    const resetSimulation=()=>{
      if(pending)return;
      selectionRequired=false;
      id='';ended=false;steps=[];decisions=[];knowledge=[];deferred=null;
      log.replaceChildren(empty);input.value='';error.hidden=true;showChoices.disabled=true;
      const picker=document.querySelector('.zy-symbols');
      if(picker?.trigger===emoji)picker.hidePopover();
      if(layout.classList.contains('is-chat-expanded'))expand.click();
      syncControls();tracking();initial.focus({preventScroll:true});
    };
    setup.addEventListener('submit',event=>{event.preventDefault();submit(initial.value);});
    form.addEventListener('submit',event=>{event.preventDefault();submit(input.value);});
    side.append(config,debug);layout.append(side,chat);tracking();
    const expanded=editorPanel.classList.contains('is-expanded');
    Swal.fire({title:t('Simulador de NIVO','NIVO simulator'),width:'min(1200px, calc(100vw - 40px))',
      customClass:{popup:'nivo-simulator-dialog'},workspace:{icon:'fa-solid fa-play',subtitle:simulationName},
      html:layout,showConfirmButton:false,
      didOpen:()=>{
        if(expanded)editorPanel.inert=true;
        initial.focus({preventScroll:true});
      },willClose:()=>{
        if(expanded)editorPanel.inert=false;
        dismissed=true;
      }});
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
      content.append(title,description,text('small',t('Usar plantilla','Use template')));
      tile.lastChild.replaceWith(content);
      gallery.append(tile);
    }
    await Swal.fire({title:t('Plantillas de flujo','Flow templates'),html:gallery,closeOnly:true,
      workspace:{icon:'fa-solid fa-layer-group',subtitle:t('Pulsa Usar plantilla para abrir un borrador editable.','Choose Use template to open an editable draft.')},
      confirmButtonText:t('Cerrar','Close')});
    if(selected&&await guard())newDraft(selected.name,selected.graph);
  };
  renderPalette();
  let pan;
  viewport.addEventListener('pointerdown',event=>{
    if(!flow||busy||connection||event.target.closest('[data-node-id]')||![0,1].includes(event.button)||!board.contains(event.target))return;
    event.preventDefault();viewport.focus({preventScroll:true});
    viewport.setPointerCapture(event.pointerId);
    pan={pointer:event.pointerId,x:event.clientX,y:event.clientY,left:viewport.scrollLeft,top:viewport.scrollTop,moved:false};
  });
  viewport.addEventListener('pointermove',event=>{
    if(pan?.pointer!==event.pointerId)return;
    const dx=event.clientX-pan.x,dy=event.clientY-pan.y;
    if(!pan.moved&&Math.abs(dx)+Math.abs(dy)<4)return;
    pan.moved=true;
    viewport.scrollTo(pan.left-dx,pan.top-dy);
  });
  viewport.addEventListener('pointerup',event=>{
    if(pan?.pointer!==event.pointerId)return;
    if(!pan.moved&&event.button===0)selectNode(null);
    pan=null;
  });
  viewport.addEventListener('lostpointercapture',()=>{pan=null;});
  viewport.addEventListener('wheel',event=>{
    if(!flow||busy||event.ctrlKey||event.shiftKey||!event.deltaY)return;
    event.preventDefault();
    const rect=viewport.getBoundingClientRect();
    const factor=Math.exp(-Math.sign(event.deltaY)*Math.min(.22,Math.abs(event.deltaY)*.0025*(event.deltaMode?16:1)));
    scale((workingView?workZoom:zoom)*factor,event.clientX-rect.left,event.clientY-rect.top);
  },{passive:false});
  viewport.addEventListener('scroll',drawMinimap,{passive:true});
  const navigateMini=event=>{
    if(workingView)showWorkView(false);
    if(!geometry)return;
    const rect=miniCanvas.getBoundingClientRect();
    const {ratio,x,y}=miniMetrics();
    viewport.scrollTo((event.clientX-rect.left-x)*zoom/ratio,(event.clientY-rect.top-y)*zoom/ratio);
  };
  mini.addEventListener('pointerdown',event=>{
    if(event.button!==0)return;
    mini.setPointerCapture(event.pointerId);navigateMini(event);
  });
  mini.addEventListener('pointermove',event=>{if(mini.hasPointerCapture(event.pointerId))navigateMini(event);});
  mini.addEventListener('keydown',event=>{
    const delta={ArrowLeft:[-65,0],ArrowRight:[65,0],ArrowUp:[0,-65],ArrowDown:[0,65]}[event.key];
    if(delta){event.preventDefault();viewport.scrollBy(...delta);}
    if(event.key==='Enter'||event.key===' '){event.preventDefault();centerFlow();}
  });
  const syncDisplayName=()=>{
    displayName.textContent=name.value.trim();
    displayName.hidden=displayName.textContent==='';
  };
  name.addEventListener('input',()=>{syncDisplayName();change();});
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
  new ResizeObserver(()=>{
    if(!flow||!viewport.clientWidth)return;
    if(fitPending)fitFlow();
    else if(workingView){layoutWorkMap();drawMinimap();}
    else{updateLayout();draw();}
  }).observe(viewport);
  const openRequestedView=()=>{
    if(location.hash!=='#conversation-flows'||catalog.error)return;
    const view=new URL(location.href).searchParams.get('flow_view');
    if(view==='presets')run(choosePreset);
    if(view==='simulation'&&(flow||catalog.initial)){
      if(!flow)newDraft('',catalog.initial);
      simulate();
    }
  };
  openRequestedView();
  window.addEventListener('hashchange',openRequestedView);
  if(catalog.error)updateStatus(catalog.error,true);
  else for(const row of list.rows)bindDirectoryRow(row);
})();
