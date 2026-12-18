import {writeFile} from 'node:fs/promises';
import {join} from 'node:path';
import assert from 'node:assert/strict';

export async function check({command,metrics,navigate,evaluate,waitFor,capture,delay,evidence,baseline}) {
    const rows=[];
    const prefix=baseline?'antes':'actual';
    for(const width of [820,320,1440,390]) for(const theme of ['light','dark']){
        const height=width===320?640:width===390?844:900;
        await metrics(width,height);
        await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
        await navigate('?page=inbox&conversation=1');
        await waitFor("document.readyState==='complete' && !!document.querySelector('[data-open=inboxViewsModal]')",'inbox');
        if(!baseline){
            const menus=await evaluate(`(()=>{
              const pick=s=>document.querySelector(s),account=pick('.inbox-compose-channel'),more=pick('.inbox-more-menu'),actions=pick('.inbox-conversation-actions .user-action-toggle');
              account.querySelector('summary').click();const opened=account.open;
              document.body.click();const outside=!account.open;
              more.querySelector('summary').click();const second=more.open;
              actions.click();const exclusive=!more.open&&actions.getAttribute('aria-expanded')==='true';
              actions.click();account.querySelector('summary').click();
              account.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true,cancelable:true}));
              return {opened,outside,second,exclusive,escape:!account.open};
            })()`);
            assert.ok(Object.values(menus).every(Boolean),JSON.stringify(menus));
        }
        await evaluate("document.querySelector('[data-open=inboxViewsModal]').click()");
        await waitFor("!!document.querySelector('#inboxViewsModal.open [data-view-key=mine]')",'classifications');
        await delay(390);
        const row=await evaluate(`(()=>{
          const modal=document.querySelector('#inboxViewsModal'), head=modal.querySelector('.modal-head');
          const rect=el=>{const r=el.getBoundingClientRect();return [r.x,r.y,r.width,r.height]};
          return {theme:document.documentElement.className,width:innerWidth,head:rect(head),
            buttons:[...head.querySelectorAll('button')].map(el=>[rect(el),getComputedStyle(el).backgroundColor,el.dataset.zynkoTooltip])};
        })()`);
        rows.push(row);
        await capture([prefix,'clasificaciones',theme,width].join('-'));
        console.log(JSON.stringify(row));
        if(!baseline){
            assert.equal(row.theme.includes('theme-dark'),theme==='dark');
            const read=async selector=>evaluate(`(()=>{
                const root=document.querySelector('${selector}');
                const card=root.querySelector('.modal-card,.zynko-dialog,.search-box')||root;
                const head=card.querySelector('[data-zynko-window-head]');
                const rect=el=>{const r=el.getBoundingClientRect();return [r.x,r.y,r.width,r.height]};
                const footer=[...card.querySelectorAll('.modal-actions,.zynko-dialog-actions,.zc-dialog-foot')].find(el=>el.offsetHeight);
                return {card:rect(card),footer:footer&&rect(footer),head:rect(head),
                    buttons:[...head.querySelectorAll('[data-zynko-window]')].map(el=>{
                      const style=getComputedStyle(el);
                      return {box:rect(el),color:style.backgroundColor,radius:style.borderRadius,opacity:style.opacity,
                          icon:getComputedStyle(el.firstElementChild).color,
                          label:el.getAttribute('aria-label'),tip:el.dataset.zynkoTooltip};
                    })};
            })()`);
            const verify=(data,name)=>{
                const {buttons,card,head,footer}=data;
                const msg=name+' '+JSON.stringify(data);
                assert.equal(buttons.length,2,msg);
                assert.ok(head[0]>=card[0]-1 && head[0]+head[2]<=card[0]+card[2]+1,msg);
                if(footer)assert.ok(footer[1]+footer[3]<=height+1,msg);
                for(const [i,b] of buttons.entries()){
                    assert.deepEqual(b.box.slice(2),[36,36],msg);
                    assert.equal(b.color,i?'rgb(71, 85, 105)':'rgb(183, 124, 32)',msg);
                    assert.equal(b.icon,'rgb(255, 255, 255)',msg);
                    assert.equal(b.radius,'8px',msg);
                    assert.equal(b.opacity,'1',msg);
                    assert.ok(b.tip && b.tip===b.label,msg);
                    assert.ok(b.box[0]>=0 && b.box[0]+36<=width+1 && b.box[1]>=0,msg);
                }
                assert.equal(buttons[1].box[0]-buttons[0].box[0],44,msg);
                assert.equal(buttons[1].box[1],buttons[0].box[1],msg);
            };
            const toggle=async selector=>{
                const data=await read(selector);
                verify(data,selector);
                const [x,y]=data.buttons[0].box;
                for(const type of ['mouseMoved','mousePressed','mouseReleased']){
                    await command('Input.dispatchMouseEvent',{type,x:x+18,y:y+18,button:'left',clickCount:1});
                    if(type==='mouseMoved'){
                        await delay(160);
                        verify(await read(selector),selector+' hover');
                    }
                }
                await delay(160);
                return data;
            };
            const cycle=async selector=>{
                const before=await toggle(selector);
                const full=await read(selector);
                assert.deepEqual(full.card,[0,0,width,height],selector+' '+JSON.stringify(full));
                assert.notEqual(full.buttons[0].tip,before.buttons[0].tip);
                if(selector==='#inboxViewsModal')await capture(['editor',theme,width].join('-'));
                await toggle(selector);
                const restored=await read(selector);
                assert.deepEqual(restored.card,before.card,selector+' restore');
                return {before,full,restored};
            };
            verify(await read('#inboxViewsModal'),'list');
            await evaluate("document.querySelector('[data-inbox-view-new]').click()");
            await delay(240);
            const state=`(()=>{
                const field=document.querySelector('#inboxViewEditor [name=name]');
                const scroll=field.closest('.inbox-views-scroll');
                return [field.value,document.activeElement===field,field.selectionStart,field.selectionEnd,scroll.scrollTop];
            })()`;
            await evaluate(`(()=>{
                const field=document.querySelector('#inboxViewEditor [name=name]');
                field.focus();field.value='Borrador local';field.setSelectionRange(2,7);
                field.closest('.inbox-views-scroll').scrollTop=120;
            })()`);
            const expected=await evaluate(state);
            row.editor=await cycle('#inboxViewsModal');
            assert.deepEqual(await evaluate(state),expected);
            await evaluate("document.querySelector('#inboxViewsModal .modal-close').click()");
            for(const id of ['client360DetailsModal','messageMediaModal','assignModal','zynkoReportPreviewModal']){
                await evaluate("ZynkoModal.open(document.getElementById('"+id+"'))");
                await delay(230);
                if(id==='client360DetailsModal'){
                    const input='#clientInterests';
                    const selection=await evaluate(`(()=>{
                      const el=document.querySelector('${input}'),field=el.nextElementSibling.querySelector('.select2-selection--multiple');
                      field.scrollIntoView({block:'center'});
                      const r=field.getBoundingClientRect();
                      const modal=el.closest('.modal-shell');
                      return [r.x+r.width/2,r.y+r.height/2,el.options.length,field.offsetHeight,modal.scrollWidth-modal.clientWidth,modal.clientWidth,field.closest(".modal-card").offsetWidth];
                    })()`);
                    assert.equal(selection[2],1);
                    assert.equal(selection[4],0,"Cliente 360° desborda a "+width+" "+JSON.stringify(selection));
                    for(const type of ['mouseMoved','mousePressed','mouseReleased']){
                        await command('Input.dispatchMouseEvent',{type,x:selection[0],y:selection[1],button:'left',clickCount:1});
                    }
                    await delay(180);
                    await capture(['intereses',theme,width].join('-'));
                    const found=await evaluate(`(()=>{
                      const result=document.querySelector('#client360DetailsModal .select2-results__option[aria-selected]');
                      return [result?.textContent,result?.offsetHeight,result?.offsetWidth,document.querySelectorAll('#client360DetailsModal .select2-dropdown').length];
                    })()`);
                    assert.ok(found[0]?.includes('Producto QA')&&found[1]>0&&found[2]>100&&found[3]===1,JSON.stringify({found,selection}));
                    await command('Input.insertText',{text:'Producto'});
                    await delay(130);
                    await evaluate("jQuery('#client360DetailsModal .select2-results__option[aria-selected]').first().trigger('mouseup');true");
                    assert.equal(await evaluate("document.querySelector('#clientInterests').selectedOptions.length"),1);
                }
                row[id]=await cycle('#'+id);
                if(id==='client360DetailsModal'){
                    assert.equal(await evaluate("document.querySelector('#clientInterests').selectedOptions.length"),1);
                    await evaluate("document.querySelector('#clientInterests + span .select2-selection__choice__remove').click();jQuery('#clientInterests').select2('close');true");
                    assert.equal(await evaluate("document.querySelector('#clientInterests').selectedOptions.length"),0);
                    await evaluate("document.querySelector('.client-opportunity summary').click()");
                    await delay(230);
                    assert.equal(await evaluate("document.activeElement.name"),'title');
                    await evaluate("document.querySelector('.client-opportunity').scrollIntoView({block:'start'})");
                    await capture(['oportunidad',theme,width].join('-'));
                }
                await evaluate("ZynkoModal.close(document.getElementById('"+id+"'))");
            }
            await evaluate("void Swal.fire({title:'QA',workspace:{subtitle:'Editor'},input:'text',showCancelButton:true})");
            await delay(280);
            row.workspace=await cycle('.zynko-dialog-overlay');
            await evaluate("document.querySelector('.zynko-workspace-close').click()");
            await evaluate("void Swal.fire({title:'QA',showCancelButton:true})");
            await delay(120);
            assert.equal(await evaluate("document.querySelectorAll('[data-zynko-swal] .zynko-modal-size').length"),0);
            await evaluate("Swal.close()");
            if(width===1440&&theme==='light'){
                await evaluate("void Swal.fire({title:'QA',workspace:{subtitle:'Busy'},showLoaderOnConfirm:true,preConfirm:()=>new Promise(resolve=>window.qaFinish=resolve)})");
                await delay(220);
                await evaluate("Swal.clickConfirm();document.querySelector('.zynko-workspace-close').click()");
                assert.equal(await evaluate("!!document.querySelector('.zynko-workspace[aria-busy=true] .zynko-workspace-close:disabled')"),true);
                await evaluate("qaFinish(true)");
                await delay(200);
                await command('Input.dispatchMouseEvent',{type:'mouseMoved',x:10,y:height-10});
                await evaluate(`(()=>{
                    window.qaInfo=showNotify('info','QA','Aviso');
                    window.qaError=showNotify('error','QA','Error');
                    window.qaCritical=showNotify('error','QA','Crítico',{critical:true});
                    showNotify('info','QA','Aviso');
                })()`);
                assert.equal(await evaluate("document.querySelectorAll('.zynko-notify.show').length"),3);
                await delay(1200);
                const ratio=await evaluate("qaInfo.querySelector('.zynko-notify-track span').getBoundingClientRect().width/qaInfo.querySelector('.zynko-notify-track').offsetWidth");
                assert.ok(ratio>0&&ratio<1);
                await delay(4300);
                assert.equal(await evaluate("!qaInfo.isConnected && qaError.isConnected"),true);
                await delay(3000);
                assert.equal(await evaluate("!qaError.isConnected && qaCritical.isConnected"),true);
                await evaluate("qaCritical.querySelector('button').click()");
            }
        }else await evaluate("document.querySelector('#inboxViewsModal .modal-close').click()");
    }
    if(!baseline)await checkSurfaces({command,metrics,navigate,evaluate,waitFor,capture,delay});
    if(evidence)await writeFile(join(evidence,prefix+'.json'),JSON.stringify(rows,null,2));
}

async function checkSurfaces({command,metrics,navigate,evaluate,waitFor,capture,delay}) {
    const surfaces=[
        ['?page=dashboard','#globalSearch','document.querySelector("#globalSearch").click()', '#searchModal'],
        ['?page=home','dialog.zc-dialog','document.querySelector("dialog.zc-dialog").showModal()', 'dialog.zc-dialog[open]'],
        ['?page=home','[data-lightbox-src]','document.querySelector("[data-lightbox-src]").click()', '#showcaseLightbox'],
        ['?page=channels','#channelCatalogModal','ZynkoModal.open("#channelCatalogModal")','#channelCatalogModal'],
        ['?page=chatbot#conversation-flows','[data-flow-action=new]','document.querySelector("[data-flow-action=new]").click()', '#nivo-flow-builder']
    ];
    for(const [page,ready,open,selector] of surfaces){
        await metrics(1440,900);
        await navigate(page);
        await waitFor(`document.readyState==='complete'&&!!document.querySelector('${ready}')`,page+' '+ready);
        await evaluate(open);
        const root=`document.querySelector('${selector}')`;
        const button=selector==='#nivo-flow-builder'?'[data-flow-area-toggle]':'.zynko-modal-size';
        await waitFor(`!!${root}?.querySelector('${button}')?.offsetWidth`,selector+' controls');
        for(const width of [1440,820,390,320])for(const theme of ['light','dark']){
            await command('Emulation.setEmulatedMedia',{features:[{name:'prefers-color-scheme',value:theme}]});
            await metrics(width,844);
            await delay(200);
            const run=async()=>evaluate(`(()=>{
                const root=${root},size=root.querySelector('${button}');
                const card=root.querySelector('.modal-card,.search-box,[data-flow-panel=editor]')||root;
                const b=size.getBoundingClientRect(),close=root.querySelector('[data-zynko-window=close]');
                const r=card.getBoundingClientRect(),style=getComputedStyle(size);
                const result={x:r.x,y:r.y,w:r.width,h:r.height,button:[b.width,b.height,style.backgroundColor],gap:close?close.getBoundingClientRect().x-b.right:null};
                size.click();return result;
            })()`);
            if(selector==='#searchModal'){
                await delay(250);
                const colors=await evaluate(`[getComputedStyle(document.querySelector('.command-item b')).color,
                    getComputedStyle(document.querySelector('#searchModal .search-box')).backgroundColor]`);
                const [dark,light]=colors.map(color=>color.match(/[0-9]+/g).slice(0,3).reduce((sum,n,i)=>{
                    const c=Number(n)/255;
                    return sum+[.2126,.7152,.0722][i]*(c<=.04045?c/12.92:((c+.055)/1.055)**2.4);
                },0)).sort((a,b)=>a-b);
                assert.ok((light+.05)/(dark+.05)>=4.5,'Contraste del buscador '+theme+' '+colors.join(' / '));
            }
            const normal=await run();
            await delay(180);
            if(width===390&&theme==='dark')await capture('ventana-'+selector.replace(/[^a-zA-Z]/g,''));
            const full=await run();
            const msg=selector+' '+width+' '+JSON.stringify({normal,full});
            assert.deepEqual(full.button,[36,36,'rgb(183, 124, 32)'],msg);
            assert.deepEqual(normal.button,full.button,msg);
            if(normal.gap!==null)assert.equal(normal.gap,8,msg);
            assert.ok(Math.abs(full.w-width)<1&&Math.abs(full.h-844)<1&&Math.abs(full.x)<1&&Math.abs(full.y)<1,msg);
        }
        console.log('OK',selector);
    }
}
