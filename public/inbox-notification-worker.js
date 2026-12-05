self.addEventListener('notificationclick',event=>{
  const data=event.notification.data;
  if(!data||!/^\d+:\d+$/.test(data.scope)||!/^\d+$/.test(data.conversation)||!/^\d+$/.test(data.message))return;
  event.notification.close();
  const action=['open','read'].includes(event.action)?event.action:'reply';
  const destination=new URL(self.registration.scope);
  destination.search=new URLSearchParams({page:'inbox',notice:action,notice_scope:data.scope,notice_conversation:data.conversation,notice_message:data.message});
  event.waitUntil((async()=>{
    const windows=await self.clients.matchAll({type:'window',includeUncontrolled:true});
    for(const client of windows){
      const url=new URL(client.url);
      if(url.pathname!==destination.pathname||!url.searchParams.has('page')||url.searchParams.get('page')==='login')continue;
      try{
        await client.focus();
        client.postMessage({type:'zynko-inbox-notice',action,...data});
        return;
      }catch(_){}
    }
    await self.clients.openWindow(destination.href);
  })());
});
