/* Shared extension for the page and worker; existing Production vaults remain intact. */
(() => {
    const base = self.BoviOfflineStore;
    const fenceReady=vault=>{
        if(!vault.collaborative)return true;
        try{const f=JSON.parse(self.localStorage.getItem('bovisoft-access-fence:'+vault.accountId)||'null');return f?.blocked===0&&f.generation===vault.generation&&f.revision===vault.accessRevision&&f.hash===vault.accessHash;}catch{return false;}
    };
    base.workspace = async account => {
        const db = await base.open();
        return new Promise((resolve, reject) => {
            const request = db.transaction('vaults').objectStore('vaults').get('workspace:' + String(account));
            request.onsuccess = () => resolve(request.result?.payload);
            request.onerror = () => reject(request.error);
        });
    };
    base.commitWorkspace = async (vault, epoch, revision) => {
        const db = await base.open();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(['state', 'vaults'], 'readwrite');
            let failure;
            const stateRequest = tx.objectStore('state').get('security');
            stateRequest.onsuccess = () => {
                const state = stateRequest.result || {};
                if (state.accountId !== vault.accountId || state.epoch !== epoch || state.pendingLogout) {
                    failure = 'La cuenta cambió. Tus cambios anteriores se conservan bloqueados.';
                    tx.abort(); return;
                }
                const previous = tx.objectStore('vaults').get('workspace:' + vault.accountId);
                previous.onsuccess = () => {
                    if ((previous.result?.payload.revision || null) !== revision) {
                        failure = 'La copia cambió en otra pestaña. Vuelve a abrirla antes de guardar.';
                        tx.abort(); return;
                    }
                    tx.objectStore('vaults').put({accountId:'workspace:' + vault.accountId, payload:vault});
                };
            };
            tx.oncomplete = () => resolve();
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(failure ? new Error(failure) : tx.error);
        });
    };
    // A separate namespace preserves earlier passphrase-protected copies untouched.
    base.automaticWorkspace = async account => {
        const db = await base.open();
        return new Promise((resolve, reject) => {
            const request = db.transaction('vaults').objectStore('vaults').get('automatic:' + String(account));
            request.onsuccess = () => resolve(request.result?.payload);
            request.onerror = () => reject(request.error);
        });
    };
    const leaseLive = (lease, actor, now=Date.now()) => lease && lease.accountId===actor.accountId && lease.epoch===actor.epoch
        && now>=lease.updatedAt && now<lease.expiresAt && lease.expiresAt-now<=15000;
    base.syncLease = async (action, actor, holder, fence=null, delay=0) => {
        const db=await base.open();
        return new Promise((resolve,reject)=>{
            const tx=db.transaction('state','readwrite'),state=tx.objectStore('state');
            let result=null;
            const security=state.get('security');
            security.onsuccess=()=>{
                const valid=security.result?.accountId===actor.accountId && security.result?.epoch===actor.epoch && !security.result?.pendingLogout;
                const request=state.get('sync-lease');
                request.onsuccess=()=>{
                    const old=request.result,now=Date.now(),owned=old?.holder===holder && old?.fence===fence;
                    if(action==='release'){
                        if(owned){state.put({...old,expiresAt:0},'sync-lease');result=true;}
                    }else if(valid && action==='claim' && !leaseLive(old,actor,now)){
                        if(old?.accountId===actor.accountId && old?.epoch===actor.epoch && now>=old.updatedAt && old.retryAt>now && old.retryAt-now<=300000)return;
                        result={...actor,holder,fence:(old?.fence||0)+1,updatedAt:now,expiresAt:now+15000,retryAt:0};state.put(result,'sync-lease');
                    }else if(valid && owned && leaseLive(old,actor,now)){
                        if(action==='renew')state.put({...old,updatedAt:now,expiresAt:now+15000},'sync-lease');
                        if(action==='defer'){state.put({...old,retryAt:now+Math.min(300000,Math.max(0,delay))},'sync-lease');result=true;}
                        if(action==='renew'||action==='check')result=true;
                    }
                };
            };
            tx.oncomplete=()=>resolve(result);tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(tx.error);
        });
    };
    // Binary assets share the account vault's non-exportable key, but are kept
    // outside its JSON so a queue edit never copies megabytes of image data.
    base.animalPhotoAsset = async (actor, id, payload=null) => {
        const db=await base.open();
        return new Promise((resolve,reject)=>{
            const tx=db.transaction(['state','vaults'],payload?'readwrite':'readonly');let result,failure;
            const state=tx.objectStore('state').get('security');
            state.onsuccess=()=>{
                if(state.result?.accountId!==actor.accountId||state.result?.epoch!==actor.epoch||state.result?.pendingLogout){failure=new Error('La cuenta cambió. La fotografía anterior permanece protegida.');tx.abort();return;}
                const current=tx.objectStore('vaults').get('automatic:'+actor.accountId);
                current.onsuccess=()=>{
                    if(current.result?.payload.generation!==actor.generation){failure=new Error('La copia local cambió. Vuelve a abrir la ficha.');tx.abort();return;}
                    const policy=current.result.payload;
                    if(!fenceReady(policy)){failure=new Error('El acceso local está bloqueado hasta actualizar los permisos.');tx.abort();return;}
                    if(payload&&Array.isArray(policy.assetAnimals)&&!policy.assetAnimals.includes(payload.animal)&&!(payload.kind==='source'&&policy.assetFarms?.includes(payload.farm))){failure=new Error('La fotografía no está autorizada en esta copia.');tx.abort();return;}
                    const name='animal-photo:'+actor.accountId+':'+id;
                    if(payload){try{tx.objectStore('vaults').put({accountId:name,payload});result=true;}catch(error){failure=error;tx.abort();}}
                    else {const read=tx.objectStore('vaults').get(name);read.onsuccess=()=>{result=read.result?.payload;if(result&&Array.isArray(policy.assetAnimals)&&!policy.assetAnimals.includes(result.animal)){failure=new Error('El acceso a esta fotografía fue retirado.');tx.abort();}};}
                };
            };
            tx.oncomplete=()=>resolve(result);tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(failure||tx.error);
        });
    };
    base.protectedDraft = async(actor,id,payload=null,remove=false)=>{
        const db=await base.open();return new Promise((resolve,reject)=>{
            const tx=db.transaction(['state','vaults'],payload||remove?'readwrite':'readonly');let result,failure;
            const state=tx.objectStore('state').get('security');state.onsuccess=()=>{
                if(state.result?.accountId!==actor.accountId||state.result?.epoch!==actor.epoch||state.result?.pendingLogout){failure=new Error('La cuenta cambió.');tx.abort();return;}
                const vault=tx.objectStore('vaults').get('automatic:'+actor.accountId);vault.onsuccess=()=>{
                    if(vault.result?.payload.generation!==actor.generation){failure=new Error('La copia cambió.');tx.abort();return;}
                    if(id&&!payload&&!remove&&!fenceReady(vault.result.payload)){failure=new Error('Actualiza los permisos antes de recuperar el borrador.');tx.abort();return;}
                    const store=tx.objectStore('vaults'),prefix='protected-draft:'+actor.accountId+':';
                    const policy=vault.result.payload,allowed=p=>!policy.collaborative||p.scope?.module==='perfil'||p.scope?.module!=='fincas'&&(!p.scope?.farm_uuid&&p.scope?.kind==='create'||policy.assetFarms?.includes(p.scope?.farm_uuid))&&(p.scope?.module!=='animales'||p.scope?.kind==='create'||policy.assetAnimals?.includes(p.scope?.record_uuid));
                    if(id){const name=prefix+id;try{if(remove)store.delete(name);else if(payload)store.put({accountId:name,payload});else {const r=store.get(name);r.onsuccess=()=>{result=r.result?.payload;if(result&&!allowed(result)){failure=new Error('El acceso al borrador fue retirado. Se conserva cifrado.');tx.abort();}};}}catch(e){failure=e;tx.abort();}}
                    else {result=[];const r=store.openCursor(IDBKeyRange.bound(prefix,prefix+'\uffff'));r.onsuccess=()=>{const c=r.result;if(c){if(allowed(c.value.payload))result.push({id:c.key.slice(prefix.length),scope:c.value.payload.scope,savedAt:c.value.payload.savedAt});c.continue();}};}
                };
            };tx.oncomplete=()=>resolve(result);tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(failure||tx.error);
        });
    };
    base.commitAutomaticWorkspace = async (vault, epoch, revision, lease=null) => {
        const db = await base.open();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(['state', 'vaults'], 'readwrite');
            let failure;
            const request = tx.objectStore('state').get('security');
            request.onsuccess = () => {
                const state = request.result || {};
                if (state.accountId !== vault.accountId || state.epoch !== epoch || state.pendingLogout) {
                    failure = 'La cuenta cambió. Sus pendientes se conservan.';
                    tx.abort(); return;
                }
                const write = () => {
                const old = tx.objectStore('vaults').get('automatic:' + vault.accountId);
                old.onsuccess = () => {
                    if ((old.result?.payload.revision || null) !== revision) {
                        failure = 'Los datos cambiaron en otra pestaña. Se volverá a intentar.';
                        tx.abort(); return;
                    }
                    try{tx.objectStore('vaults').put({accountId:'automatic:' + vault.accountId, payload:vault});}catch(error){failure=error;tx.abort();return;}
                    if(Array.isArray(vault.assetAnimals)&&JSON.stringify(vault.assetAnimals)!==JSON.stringify(old.result?.payload.assetAnimals)){
                        const allowed=new Set(vault.assetAnimals),store=tx.objectStore('vaults');
                        const prefix='animal-photo:'+vault.accountId+':',blocked='blocked-animal-photo:'+vault.accountId+':';
                        const retire=store.openCursor(IDBKeyRange.bound(prefix,prefix+'\uffff'));
                        retire.onsuccess=()=>{const cursor=retire.result;if(!cursor)return;const entry=cursor.value;if(!allowed.has(entry.payload.animal)){if(entry.payload.kind==='source')store.put({...entry,accountId:blocked+entry.accountId.slice(prefix.length)});cursor.delete();}cursor.continue();};
                        const restore=store.openCursor(IDBKeyRange.bound(blocked,blocked+'\uffff'));
                        restore.onsuccess=()=>{const cursor=restore.result;if(!cursor)return;const entry=cursor.value;if(allowed.has(entry.payload.animal)){store.put({...entry,accountId:prefix+entry.accountId.slice(blocked.length)});cursor.delete();}cursor.continue();};
                    }
                };
                };
                if(lease){
                    const held=tx.objectStore('state').get('sync-lease');
                    held.onsuccess=()=>{
                        if(!leaseLive(held.result,{accountId:vault.accountId,epoch}) || held.result.holder!==lease.holder || held.result.fence!==lease.fence){
                            failure='BOVI_SYNC_LEASE_LOST';tx.abort();return;
                        }
                        write();
                    };
                }else write();
            };
            tx.oncomplete = () => resolve();
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => {
                const error = failure ? failure instanceof Error?failure:new Error(failure) : tx.error;
                if (failure === 'Los datos cambiaron en otra pestaña. Se volverá a intentar.') error.code = 'BOVI_REVISION_CHANGED';
                if (failure === 'BOVI_SYNC_LEASE_LOST') error.code = failure;
                reject(error);
            };
        });
    };
})();
