// emoji-picker-element-data 1.9.0 · CLDR, Apache-2.0. Only loaded on demand.
let catalog;
const normalize=value=>value.toLowerCase().normalize('NFD').replace(/\p{M}/gu,'').trim();
async function load(){
    const sets=await Promise.all(['es','en'].map(async lang=>{
        const response=await fetch(new URL('../vendor/emoji-picker-element-data/'+lang+'-cldr-1.9.0.json',import.meta.url));
        if(!response.ok)throw Error('Emoji data unavailable');
        return response.json();
    }));
    const index=new Map();
    for(const [lang,items] of sets.entries())for(const item of items){
        const row=index.get(item.emoji)||{...item,names:[],search:''};
        row.names[lang]=item.annotation;
        row.search+=' '+normalize([item.emoji,item.annotation,...item.tags,...(item.shortcodes||[])].join(' '));
        index.set(item.emoji,row);
    }
    return [...index.values()];
}
export async function openEmojiPicker(trigger,field,owner){
    if(!trigger.isConnected||!field.isConnected||field.disabled)return;
    const previous=document.querySelector('.zy-symbols');
    if(previous){previous.hidePopover();previous.remove();if(previous.trigger===trigger)return}
    const editor=field.closest('.zynko-rte-shell')?.querySelector('.zynko-rte-editor');
    const selection=getSelection();
    let range=editor&&selection.rangeCount&&editor.contains(selection.getRangeAt(0).commonAncestorContainer)
        ?selection.getRangeAt(0).cloneRange():null;
    owner=owner||document.querySelector('meta[name=zynko-inbox-scope]')?.content;
    const key='zynko.emoji.1.'+owner;
    let tone=0,recent=[];
    try{
        const saved=owner&&JSON.parse(localStorage.getItem(key));
        tone=Number(saved?.tone)||0;
        if(Array.isArray(saved?.recent))recent=saved.recent.filter(v=>typeof v==='string'&&v.length<=32).slice(0,8);
    }catch{}
    const save=()=>{try{if(owner)localStorage.setItem(key,JSON.stringify({tone,recent}))}catch{}};
    const en=document.documentElement.lang.startsWith('en');
    const t=(es,english)=>en?english:es;
    if(!document.querySelector('link[data-zy-symbols]')){
        const css=document.createElement('link');
        css.rel='stylesheet';css.href=new URL('../css/emoji-picker.css?v=190',import.meta.url);css.dataset.zySymbols='';
        document.head.append(css);
    }
    const panel=document.createElement('div');
    panel.trigger=trigger;panel.className='zy-symbols';panel.popover='auto';
    panel.setAttribute('role','dialog');panel.setAttribute('aria-label','Emojis');
    const add=(parent,tag,label='',cls='')=>{
        const element=document.createElement(tag);element.className=cls;element.textContent=label;
        parent.append(element);return element;
    };
    const button=(parent,name,label,fn)=>{
        const b=add(parent,'button',label);b.type='button';b.title=name;b.setAttribute('aria-label',name);
        b.addEventListener('click',fn);return b;
    };
    const head=add(panel,'header');
    add(head,'i','','fa-regular fa-face-smile');
    const title=add(head,'strong','Emojis');
    add(title,'small',t('Exprésate más en tus conversaciones','Express yourself in conversations'));
    button(head,t('Cerrar','Close'),'×',()=>panel.hidePopover());
    const search=add(panel,'input');search.type='search';search.placeholder=t('Buscar emojis…','Search emojis…');
    search.setAttribute('aria-label',search.placeholder);
    const tabs=add(panel,'nav'),list=add(panel,'section',t('Cargando…','Loading…')),footer=add(panel,'footer');
    add(footer,'span',t('Tono de piel','Skin tone'));
    let group=0;
    const names=t(['Recientes','Caras y emociones','Personas y cuerpo','Animales y naturaleza','Comida y bebida','Viajes y lugares','Actividades','Objetos','Símbolos','Banderas'],
        ['Recent','Smileys and emotion','People and body','Animals and nature','Food and drink','Travel and places','Activities','Objects','Symbols','Flags']);
    const groups=[-1,0,1,3,4,5,6,7,8,9];
    const position=()=>{
        const box=trigger.getBoundingClientRect(),w=panel.offsetWidth,h=panel.offsetHeight;
        panel.style.left=Math.max(8,Math.min(innerWidth-w-8,box.left-42))+'px';
        panel.style.top=Math.max(8,Math.min(innerHeight-h-8,box.top-h-6))+'px';
    };
    const lifetime=new AbortController();
    let returnToComposer=false;
    panel.addEventListener('toggle',e=>{
        if(e.newState==='closed'){
            lifetime.abort();trigger.setAttribute('aria-expanded','false');panel.remove();
            if(returnToComposer&&field.isConnected)window.ZynkoFocusInboxEditor?.();
        }
    });
    (trigger.closest('dialog,[role=dialog]')||document.body).append(panel);
    panel.showPopover();trigger.setAttribute('aria-expanded','true');
    addEventListener('resize',position,{signal:lifetime.signal});
    {
        const observer=new ResizeObserver(position);observer.observe(panel);
        lifetime.signal.addEventListener('abort',()=>observer.disconnect());
    }
    position();search.focus({preventScroll:true});
    let data;
    try{data=await(catalog??=load())}
    catch(error){catalog=null;list.textContent=t('Error de carga. Vuelve a abrir el selector.','Loading failed. Reopen the picker.');throw error}
    if(!panel.isConnected)return;
    function insert(value){
        if(!field.isConnected||field.disabled||field.readOnly)return;
        if(editor){
            editor.focus({preventScroll:true});
            if(!range||!editor.contains(range.commonAncestorContainer)){
                range=document.createRange();range.selectNodeContents(editor);range.collapse(false);
            }
            selection.removeAllRanges();selection.addRange(range);
            if(!document.execCommand('insertText',false,value)){
                range.deleteContents();const node=document.createTextNode(value);range.insertNode(node);
                range.setStartAfter(node);range.collapse(true);editor.dispatchEvent(new Event('input',{bubbles:true}));
            }
        }else{
            if(field.maxLength>=0&&field.value.length+value.length-(field.selectionEnd-field.selectionStart)>field.maxLength)return;
            field.setRangeText(value,field.selectionStart,field.selectionEnd,'end');
            field.dispatchEvent(new Event('input',{bubbles:true}));field.focus();
        }
        recent=[value,...recent.filter(x=>x!==value)].slice(0,8);save();returnToComposer=field.id==='messageInput';panel.hidePopover();
    }
    const icons=['clock','face-smile','hand','paw','apple-whole','plane','trophy','lightbulb','heart','flag'];
    const colors=['#64748b','#c28704','#d97706','#a16207','#149757','#2588b5','#b87619','#118480','#ce3050','#8550c4'];
    groups.forEach((id,i)=>{
        const b=button(tabs,names[i],'',()=>{group=id;search.value='';render()});
        add(b,'i','','fa-solid fa-'+icons[i]).style.color=colors[i];
    });
    Array.from({length:6},(_,i)=>{
        const b=button(footer,footer.firstChild.textContent+' '+i,'👋'+(i?String.fromCodePoint(127994+i):''),()=>{tone=i;save();render()});
        b.dataset.tone=i;
    });
    const localGlyphs=new Set(data.filter(item=>item.version===18).flatMap(item=>[item.emoji,...(item.skins||[]).map(s=>s.emoji)]));
    function symbolButton(parent,name,value){
        const control=button(parent,name,value,()=>insert(value));
        if(localGlyphs.has(value)){
            const file=Array.from(value,char=>char.codePointAt(0).toString(16)).join('_');
            const image=new Image();
            image.alt=value;
            image.src=new URL('../vendor/noto-color-emoji/'+file+'.png',import.meta.url);
            control.replaceChildren(image);
        }
        return control;
    }
    function render(){
        const term=normalize(search.value);
        list.replaceChildren();
        [...tabs.children].forEach((b,i)=>b.setAttribute('aria-pressed',String(!term&&groups[i]===group)));
        footer.querySelectorAll('button').forEach(b=>b.setAttribute('aria-pressed',String(+b.dataset.tone===tone)));
        if(!term&&(group===0||group===-1)&&recent.length){
            add(list,'small',names[0]);const used=add(list,'div');
            for(const value of recent)symbolButton(used,value,value);
        }
        if(term||group!==-1){
            const rows=data.filter(item=>term?term.split(/\s+/).every(token=>item.search.includes(token)):item.group===group||(group===1&&item.group===2));
            add(list,'small',term?t('Resultados','Results')+' · '+rows.length:names[groups.indexOf(group)]);
            const grid=add(list,'div');
            for(const item of rows){
                const symbol=item.skins?.find(s=>s.tone===tone)?.emoji||item.emoji;
                symbolButton(grid,item.names[+en]||item.annotation,symbol).dataset.emoji=symbol;
            }
        }else if(!recent.length)add(list,'small',t('Sin recientes','No recent emojis'));
        list.scrollTop=0;
    }
    search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();list.querySelector('button')?.click()}});
    search.addEventListener('input',render);
    render();
}
