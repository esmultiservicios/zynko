self.addEventListener('notificationclick',event=>{
  const data=event.notification.data;
  if(!data||!/^\d+:\d+$/.test(data.scope)||!/^\d+$/.test(data.conversation)||!/^\d+$/.test(data.message))return;
  event.notification.close();
  const action=['reply','read'].includes(event.action)?event.action:'open';
  const destination=new URL(self.registration.scope);
  destination.search=new URLSearchParams({page:'inbox',notice:action,notice_scope:data.scope,notice_conversation:data.conversation,notice_message:data.message});
  const matchesScope=client=>new Promise(resolve=>{
    const check=new MessageChannel();
    const finish=matches=>{clearTimeout(timeout);check.port1.close();resolve(matches);};
    const timeout=setTimeout(()=>finish(false),250);
    check.port1.onmessage=event=>finish(event.data===true);
    try{client.postMessage({type:'zynko-inbox-notice-scope',scope:data.scope},[check.port2]);}
    catch(_){finish(false);}
  });
  event.waitUntil((async()=>{
    const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});
    for(const client of windows){
      const url=new URL(client.url);
      if(url.pathname!==destination.pathname||!url.searchParams.has('page')||url.searchParams.get('page')==='login')continue;
      if(!await matchesScope(client))continue;
      try{
        if(action!=='read')await client.focus();
        client.postMessage({type:'zynko-inbox-notice',...data,action});
        return;
      }catch(_){}
    }
    await self.clients.openWindow(destination.href);
  })());
});
