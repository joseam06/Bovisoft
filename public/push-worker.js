/* Helpers for the ONE existing root Service Worker, never a second registration. */
(() => {
    const receipts='bovisoft-offline-control-v1';
    const uuid=value=>typeof value==='string'&&/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(value);
    function safePath(path){
        if(typeof path!=='string'||!path.startsWith('/')||path.startsWith('//'))return '/dashboard';
        const url=new URL(path,self.location.origin);
        if(url.origin!==self.location.origin||!/^\/(dashboard|perfil|calendario|reproduccion|salud|potreros)(\/|$)/.test(url.pathname))return '/dashboard';
        return url.pathname+url.search;
    }
    async function belongs(account){const state=await self.BoviOfflineStore.security();return !state.pendingLogout&&!!state.accountId&&String(state.accountId)===String(account);}
    async function isolate(){if(typeof self.registration.getNotifications!=='function')return;let visible;try{visible=await self.registration.getNotifications();}catch{return;}const state=await self.BoviOfflineStore.security();for(const notification of visible)if(state.pendingLogout||String(notification.data?.account_id)!==String(state.accountId))notification.close();}
    self.BoviPushNotifications={isolate};
    async function receive(event){
        let payload;try{payload=event.data?.json();}catch{return;}
        if(!payload||!uuid(payload.id)||!/^\d+$/.test(String(payload.account_id))||!await belongs(payload.account_id))return;
        const cache=await caches.open(receipts),key='/offline/push-seen/'+payload.id;
        if(await cache.match(key))return;
        if(!await belongs(payload.account_id))return;
        await self.registration.showNotification(String(payload.title||'BoviSoft').slice(0,160),{
            body:String(payload.body||'Abre BoviSoft para revisar tus actividades.').slice(0,240),icon:'/images/pwa/icon-192.png',badge:'/images/pwa/icon-192.png',
            tag:'bovisoft-'+payload.id,renotify:false,data:{id:payload.id,account_id:String(payload.account_id),url:safePath(payload.url)},
        });
        if(!await belongs(payload.account_id)){await isolate();return;}
        // Only an opaque receipt is cached; never credentials or a notification's content.
        await cache.put(key,new Response(String(Date.now())));
        for(const request of await cache.keys())if(new URL(request.url).pathname.startsWith('/offline/push-seen/')){const previous=Number(await(await cache.match(request)).text());if(previous<Date.now()-30*86400000)await cache.delete(request);}
    }
    let receiving=Promise.resolve();
    self.addEventListener('push',event=>{receiving=receiving.catch(()=>{}).then(()=>receive(event));event.waitUntil(receiving);});
    self.addEventListener('notificationclick',event=>{
        event.notification.close();event.waitUntil((async()=>{
            const data=event.notification.data||{},path=await belongs(data.account_id)?safePath(data.url):'/dashboard',url=new URL(path,self.location.origin).href;
            const clients=await self.clients.matchAll({type:'window',includeUncontrolled:true});const client=clients.find(c=>new URL(c.url).origin===self.location.origin);
            if(client){await client.navigate(url);return client.focus();}return self.clients.openWindow(url);
        })());
    });
    self.addEventListener('pushsubscriptionchange',event=>event.waitUntil((async()=>{for(const client of await self.clients.matchAll({type:'window'}))client.postMessage({type:'BOVI_PUSH_REFRESH'});})()));
    self.addEventListener('message',event=>{if(event.data?.type==='BOVI_PUSH_ACCOUNT_CHANGED')event.waitUntil(isolate());});
})();
