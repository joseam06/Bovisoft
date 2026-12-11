import {sameDownloadState} from './sync/idle-delta.js';
import {storeReady as identityStoreReady, ensureWorker, workerCall, identity} from './offline-guard';
import {createAutomaticVault, seal, readVault} from './workspace-crypto';
import {acknowledge, applyDelta as applyRemoteChanges, nextOperation, missingParents, prepareOperation, sameActor, syncError, retryAfterMs, backoffMs} from './sync/protocol';
import {leadership} from './sync/leadership';
import {modules} from './sync/protocol';
import {enrich, hydrateModule, relatedForm, validateLocal, localDate, addDays} from './sync/module-views';
import {updateDashboard} from './sync/dashboard';
import {hydrateFinance,financialForm,validateFinancial} from './sync/finance';
import {alerts,hydrateAlerts,hydrateBell} from './sync/alerts';
import {renderReport,hydrateReports} from './sync/reports';
import {cents,format as formatMoney} from './sync/money';
import {assembleSnapshot} from './sync/snapshot';
import {collectionPages} from './sync/collection-pages';
import {globalSearch} from './global-search';
import {clearDashboardMap} from './dashboard-map';
import {calendarRange,renderCalendar} from './calendar';
import {localCalendarEvents,validateActivity,hydrateActivity} from './calendar-records';
import {projectCalves,validateReproduction,hydrateReproduction,hydrateAnimalReproduction,calfValues} from './reproduction';
import {animalPhotoUI} from './animal-photos';
import {animalThumbnails} from './animal-thumbnails';
import {sealPhoto,readPhoto,photoValues,validatePhotoReply} from './sync/photo-assets';
import {validateReply,validateDelta} from './sync/protocol';
import {operationContext} from './sync/operation-context';
import {applyAccess,assetPolicy,quarantineCodec,resumeAuthorized,validateAccess,recoverArchives} from './sync/collaboration';
import {accessFence} from './sync/access-fence';
import {sealDraft,readDraft,captureFields} from './sync/form-drafts';

if (document.getElementById('offline-indicator')) startWorkspace();

function startWorkspace() {
    const extensionUrl = '/workspace-store.js';
    let storePromise;
    function workspaceStore() {
        return storePromise ||= identityStoreReady.then(async store => {
            await ensureWorker();
            // Load through the current worker, after replacing any earlier manual-mode worker.
            await import(/* @vite-ignore */ extensionUrl+'?automatic='+Date.now());
            if (!store.automaticWorkspace || !store.commitAutomaticWorkspace) throw new Error('Se está actualizando el guardado automático. Tus datos anteriores se conservan.');
            return {...store,workspace:store.automaticWorkspace,commitWorkspace:store.commitAutomaticWorkspace};
        }).catch(failure=>{storePromise=null;throw failure;});
    }
    const $ = id => document.getElementById(id);
    const channel = 'BroadcastChannel' in window ? new BroadcastChannel('bovisoft-workspace-v1') : null;
    const endpoint = '/api/offline/v1/workspace';
    const main = document.querySelector('main');
    const shell = document.body.dataset.workspaceShell === 'true';
    let session, vault, data, key, epoch, editing, syncTimer, noticeTimer;
    let syncing = false, syncFailed = false, preparing = false, active = false, retry = 1000;
    let localView = shell, connectionLost = !navigator.onLine, uploading = false;
    let bootPromise, warmPromise, muted = false, productionRefreshing=false;
    let pendingDownload;
    const dirtyForms = new WeakSet();
    const senderId=crypto.randomUUID();
    let queueSignature = '', archiveSignature = '';
    const unchanged = Symbol('unchanged workspace');
    const interactiveWrites=new Set(), submittedForms=new WeakMap(), busyForms=new WeakSet();
    let syncPromise,profileCheckedAt=0;
    let searchControl,bellRows;
    let projectionSource, projectionModel, projectionDay;
    let accessBlocked=false,draftTimer,draftListTimer;
    const formDrafts=new WeakMap(),volatileDrafts=new Map(),consumedDrafts=new Set();
    const collaborative=()=>data?.profile?.account_role==='veterinario';
    const accessReady=()=>!collaborative()||!accessBlocked&&accessFence(vault.accountId).allowed(vault.generation,data.access);
    function draftScope(form){
        if(form.method.toUpperCase()==='GET')return null;
        if(form.closest('[data-online-sensitive],[data-account-security],[data-push-settings]'))return null;
        const action=new URL(form.action,location.href),match=routeInfo(action.pathname)||action.pathname.match(/^\/(animales|potreros|produccion|salud|reproduccion)(?:\/([^/]+))?$/);
        if(!match||form.querySelector('[name=password],[name=current_password]')||new FormData(form).get('_method')==='DELETE')return null;
        const model=projected({...data}),lookup=(module,id)=>model[module]?.[id]||Object.values(model[module]||{}).find(row=>String(row.id)===String(id));
        const module=match[1],row=module==='perfil'?Object.values(model.perfil)[0]:match[2]&&lookup(module,match[2]);
        const farm=lookup('fincas',form.querySelector('[name=finca_id]')?.value);
        const previous=formDrafts.get(form);return {module,record_uuid:row?.record_uuid||previous?.scope.record_uuid||crypto.randomUUID(),farm_uuid:row?.finca_uuid||farm?.record_uuid||null,kind:row?'edit':'create',path:location.pathname};
    }
    function captureDrafts(){
        if(!key||!data||!collaborative())return;
        for(const form of main.querySelectorAll('form')){
            const photo=photoUI.selection(form);if(!dirtyForms.has(form)&&!photo)continue;
            const scope=draftScope(form);if(!scope)continue;
            const old=formDrafts.get(form),entry={id:old?.id||crypto.randomUUID(),accountId:vault.accountId,generation:vault.generation,scope,fields:captureFields(form),photo};
            formDrafts.set(form,entry);volatileDrafts.set(entry.id,entry);
            form.dataset.protectedDraft=entry.id;
        }
    }
    async function saveDrafts(){
        if(!key||!data||!collaborative())return;
        const expected={...actor(),generation:vault.generation},encryptionKey=key;
        for(const entry of [...volatileDrafts.values()]){
            if(consumedDrafts.has(entry.id)){volatileDrafts.delete(entry.id);continue;}
            if(entry.accountId!==expected.accountId||entry.generation!==expected.generation)continue;
            const payload=await sealDraft(encryptionKey,expected,entry.id,entry.scope,entry.fields,entry.photo);await assertActor(expected);
            if(consumedDrafts.has(entry.id))continue;
            await (await workspaceStore()).protectedDraft(expected,entry.id,payload);
            if(consumedDrafts.has(entry.id))await (await workspaceStore()).protectedDraft(expected,entry.id,null,true);
            if(volatileDrafts.get(entry.id)===entry)volatileDrafts.delete(entry.id);
        }
        refreshDraftControls();
    }
    function shieldAccess(message='Tus permisos están actualizándose. Los cambios pendientes se conservan protegidos.'){
        accessBlocked=true;photoUI.clear();thumbnails.clear();searchControl?.clear();clearDashboardMap(main);bellRows=null;hydrateBell([]);
        main.replaceChildren();const p=document.createElement('p');p.className='glass-effect rounded-xl p-6 text-gray-900';p.textContent=message;main.append(p);error(message);
    }
    function beginAccess(delta){
        validateAccess(delta,vault.accountId);captureDrafts();let nonce;
        try{nonce=accessFence(vault.accountId).block(vault.generation,delta.access);}
        finally{shieldAccess();channel?.postMessage({type:'access-blocked',accountId:vault.accountId,generation:vault.generation});}
        return nonce;
    }
    async function releaseAccess(nonce){
        const current=await (await workspaceStore()).workspace(vault.accountId);
        if(current.revision!==vault.revision)throw new Error('Otra pestaña actualizó los permisos.');
        accessFence(vault.accountId).release(vault.generation,data.access,nonce);accessBlocked=false;active=true;
    }
    function canReadDraft(scope){return scope.module==='perfil'||scope.module!=='fincas'&&(!scope.farm_uuid&&scope.kind==='create'||data.access?.farms.includes(scope.farm_uuid))&&(scope.kind==='create'||!!data.base[scope.module]?.[scope.record_uuid]);}
    function refreshDraftControls(){
        clearTimeout(draftListTimer);if(!collaborative()||!key||!accessReady())return;
        draftListTimer=setTimeout(async()=>{try{
            const expected={...actor(),generation:vault.generation},list=await (await workspaceStore()).protectedDraft(expected);await assertActor(expected);if(!accessReady())return;
            $('offline-changes')?.querySelector('[data-draft-list]')?.remove();const allowed=list.filter(row=>canReadDraft(row.scope));if(!allowed.length)return;
            const box=document.createElement('section');box.dataset.draftList='true';box.className='bg-white p-4 rounded-xl text-gray-900';const title=document.createElement('h3');title.textContent='Borradores guardados en este dispositivo';title.className='font-bold';box.append(title);
            for(const row of allowed){const b=document.createElement('button');b.type='button';b.dataset.restoreDraft=row.id;b.className='block py-3 text-red-800 underline font-bold';b.textContent='Revisar borrador de '+row.scope.module;box.append(b);}
            $('offline-changes')?.append(box);feedback();
        }catch{/* A session transition must never expose a previous account's drafts. */}},100);
    }
    async function restoreDraft(id){
        await assertAccount();if(!accessReady())throw new Error('Actualiza los permisos antes de abrir el borrador.');
        const expected={...actor(),generation:vault.generation},payload=await (await workspaceStore()).protectedDraft(expected,id);
        if(!payload||!canReadDraft(payload.scope))throw new Error('El acceso a este borrador no está disponible. Se conserva cifrado.');
        const draft=await readDraft(key,expected,id,payload);await assertAccount();if(!accessReady()||!canReadDraft(draft.scope))throw new Error('El acceso cambió.');
        const existing=findRecord(draft.scope.module,draft.scope.record_uuid);
        if(draft.scope.kind==='create'&&existing){navigate(recordPath(draft.scope.module,existing.id||existing.record_uuid));notice('Este registro ya está guardado o en la cola. No se creó otra copia.');return;}
        navigate(draft.scope.path);const form=main.querySelector('form[data-animal-photo-form]')&&draft.photo&&!draft.fields.length?main.querySelector('form[data-animal-photo-form]'):[...main.querySelectorAll('form')].find(f=>new FormData(f).get('_method')!=='DELETE');
        if(!form)throw new Error('Abre el formulario con conexión para recuperar este borrador.');
        for(const [name,value]of draft.fields){const controls=[...form.elements].filter(n=>n.name===name);for(const node of controls){if(['checkbox','radio'].includes(node.type))node.checked=draft.fields.some(([key,v])=>key===name&&v===node.value);else node.value=value;}}
        photoUI.restoreSelection(form,draft.photo);form.dataset.protectedDraft=id;dirtyForms.add(form);formDrafts.set(form,{id,scope:draft.scope});notice('Borrador recuperado. Revisa sus valores y confirma para guardar.');
    }
    const photoUI=animalPhotoUI({load:loadAnimalPhoto,save:saveAnimalPhoto});
    const thumbnails=animalThumbnails(loadAnimalPhoto);
    const photoMeta=(row,photo,kind)=>({accountId:vault.accountId,generation:vault.generation,animal:row.record_uuid,photo,kind});
    async function persistPhoto(row,photo,kind,blob){
        const expected={...actor(),generation:vault.generation},meta=photoMeta(row,photo,kind),encryptionKey=key;
        const payload=await sealPhoto(await blob.arrayBuffer(),encryptionKey,{...meta,mime:blob.type,farm:row.finca_uuid});
        await assertActor(expected);
        try{await (await workspaceStore()).animalPhotoAsset(expected,photo+':'+kind,payload);}
        catch(failure){if(failure.name==='QuotaExceededError')throw Object.assign(new Error('No hay espacio para guardar la fotografía en este dispositivo. Libera espacio y conserva la selección antes de reintentar.'),{code:'BOVI_PHOTO_QUOTA'});throw failure;}
        await assertActor(expected);
    }
    async function localPhoto(row,kind){
        if(!accessReady())throw new Error('El acceso a la fotografía está bloqueado.');
        const expected={...actor(),generation:vault.generation};
        const payload=await (await workspaceStore()).animalPhotoAsset(expected,row.photo_uuid+':'+kind);
        if(!payload)return null;
        const bytes=await readPhoto(payload,key,photoMeta(row,row.photo_uuid,kind));await assertActor(expected);if(!accessReady())throw new Error('Los permisos cambiaron durante la lectura.');
        return new Blob([bytes],{type:/^image\/(jpeg|png|webp|gif)$/.test(payload.mime)?payload.mime:'image/jpeg'});
    }
    async function loadAnimalPhoto(row,kind){
        if(!row.photo_uuid)throw new Error('Sin fotografía registrada.');
        const expected=key&&data?actor():null;
        if(expected){
            await assertActor(expected);const local=await localPhoto(row,kind);if(local)return local;
            const pending=data.queue.some(op=>op.photo_upload?.photo_uuid===row.photo_uuid);
            if(!connected()||pending){const source=await localPhoto(row,'source');if(source)return source;}
        }
        if(!connected())throw new Error('Conecta para guardar esta fotografía en el dispositivo.');
        const response=await fetch(`/animales/${row.record_uuid}/fotografias/${row.photo_uuid}/${kind}`,{cache:'no-store',headers:{Accept:'image/jpeg'}});
        if(!response.ok)throw new Error('La fotografía no está disponible o ya no tienes acceso a ella.');
        const blob=await response.blob();if(blob.type!=='image/jpeg'||blob.size>5*1024*1024)throw new Error('La respuesta no contiene una fotografía válida.');
        if(expected&&!accessReady())throw new Error('Los permisos cambiaron durante la lectura.');
        if(expected){await assertActor(expected);try{await persistPhoto(row,row.photo_uuid,kind,blob);}catch(failure){if(failure.code!=='BOVI_PHOTO_QUOTA')throw failure;notice('La fotografía se puede ver con Internet, pero no hay espacio para guardarla sin conexión.');}}
        return blob;
    }
    async function uploadAnimalPhoto(row,keys,file,signal,csrf=session?.csrf_token){
        const body=new FormData();body.set('photo_uuid',keys.photo_uuid);body.set('operation_uuid',keys.operation_uuid);body.set('photo',file,'animal-photo');
        const response=await fetch(`/animales/${row.record_uuid}/fotografias`,{method:'POST',body,signal,cache:'no-store',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf||''}});
        const reply=await response.json().catch(()=>({}));
        if(!response.ok)throw Object.assign(new Error(reply.message||'No se pudo guardar la fotografía. Tus cambios se conservan.'),{status:response.status});
        return validatePhotoReply(reply,row.record_uuid,keys.photo_uuid);
    }
    async function saveAnimalPhoto(row,file,keys){
        await bootPromise;
        const photo=file?keys.photo_uuid:null;
        if(key&&data){
            await assertAccount();
            if(file)await persistPhoto(row,photo,'source',file);
            const delivery={immediate:connected(),photo_upload:file?{...keys}:null};
            const uuid=await queueValues('animales',row,photoValues(row,photo),delivery);
            if(keys.protected_draft_id){consumedDrafts.add(keys.protected_draft_id);await (await workspaceStore()).protectedDraft({...actor(),generation:vault.generation},keys.protected_draft_id,null,true);volatileDrafts.delete(keys.protected_draft_id);}
            let result='pending';
            try{if(delivery.immediate)result=await confirmInteractive(delivery.operationId);}
            finally{interactiveWrites.delete(delivery.operationId);renderControls();}
            schedule(250);
            return {row:findRecord('animales',uuid),message:result==='confirmed'?'Fotografía confirmada por el servidor.':result==='rejected'?'El cambio requiere revisión. La fotografía y tus valores se conservan.':'Guardado en este dispositivo. Pendiente de sincronizar.'};
        }
        // The veterinary client is not enabled offline yet. Its online write
        // uses the exact same operation endpoint, versions and receipts.
        if(!connected())throw new Error('Las fotografías sin conexión todavía no están habilitadas para esta cuenta. Conserva la selección y vuelve a conectar.');
        const current=await identity();session=current;
        if(!current.account_id)throw new Error('Inicia sesión antes de guardar la fotografía.');
        if(file)await uploadAnimalPhoto(row,keys,file);
        const operation={operation_uuid:keys.link_operation,record_uuid:row.record_uuid,module:'animales',type:'update',base_version:row.version,data:photoValues(row,photo)};
        const reply=validateReply(await api('/operations',{account_id:current.account_id,device_uuid:senderId,operation,...(keys.client_context?{client_context:keys.client_context}:{})}),operation,current.account_id);
        if(![200,201].includes(reply.status))throw new Error(reply.error+' Tus valores permanecen en el formulario.');
        return {row:reply.record,message:'Fotografía confirmada por el servidor.'};
    }
    function installSearch(){searchControl=globalSearch({
        local:async()=>{if(!key||!data)return null;await assertAccount();return {model:projected(),queue:data.queue,complete:data.references.complete_modules};},
        online:connected,
        validate:async expected=>{const current=await (await workspaceStore()).security();if(current.pendingLogout||!current.accountId||expected!==undefined&&String(expected)!==current.accountId)throw new Error('La cuenta cambió.');if(key)await assertAccount();},
        navigate:async row=>{const path=row.path+(row.uuid?'?encontrado='+encodeURIComponent(row.uuid):'');if(!connected()){navigate(path);showSearchTarget();}else location.assign(path);},
    });}
    function showSearchTarget(){
        const target=new URLSearchParams(location.search).get('encontrado');
        if(!target||target!==(localView||shell?main.dataset.offlineRecord:main.dataset.searchRecord))return;
        if(main.querySelector('.global-search-found'))return;
        const heading=main.querySelector('h1,h2');if(!heading)return;
        const note=document.createElement('div');note.className='global-search-found';note.setAttribute('role','status');
        const name=main.querySelector('[data-offline-field="nombre"]')?.textContent?.trim()||heading.textContent.trim();
        note.append(document.createTextNode('Resultado encontrado: '+name));const dismiss=document.createElement('button');dismiss.type='button';dismiss.textContent='Quitar resaltado';
        dismiss.onclick=()=>{heading.classList.remove('global-search-highlight');note.remove();const url=new URL(location.href);url.searchParams.delete('encontrado');history.replaceState({},'',url.pathname+url.search);};note.append(dismiss);main.prepend(note);heading.classList.add('global-search-highlight');heading.scrollIntoView({block:'center',behavior:'auto'});
    }
    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'}[c]));
    const button = (label, attrs = '', secondary = false) => `<button type="button" ${attrs} class="px-4 py-2 rounded-xl font-semibold ${secondary ? 'border border-red-700 text-red-800' : 'bg-red-700 text-white'}">${label}</button>`;
    const link = (path, label) => `<a href="${esc(path)}" class="text-red-800 font-semibold underline underline-offset-4">${esc(label)}</a>`;
    const fmt = stamp => stamp ? new Date(stamp).toLocaleString('es-CO', {timeZone:'America/Bogota'}) : 'Todavía no se ha completado';
    function comparison(value) {
        if (!value || value.deleted) return '<p>Registro eliminado o no disponible.</p>';
        const names = {nombre:'Nombre',codigo:'Código',numero:'Número',area:'Área (ha)',descripcion:'Descripción',direccion:'Dirección',municipio:'Municipio',departamento:'Departamento',latitud:'Latitud',longitud:'Longitud',activa:'Activa',tipo:'Tipo',sexo:'Sexo',raza:'Raza',fecha_nacimiento:'Nacimiento',peso_actual:'Peso (kg)',color:'Color',estado:'Estado',observaciones:'Observaciones',finca_uuid:'Finca',potrero_id:'Potrero'};
        Object.assign(names,{animal_uuid:'Animal',potrero_uuid:'Potrero',capacidad_animales:'Capacidad',animales_actuales:'Ocupación',tipo_pasto:'Tipo de pasto',dias_descanso:'Días de descanso',fecha_ultima_rotacion:'Última rotación',fecha:'Fecha',sesion:'Turno',litros:'Litros',calidad:'Calidad',nombre_producto:'Producto o evento',fecha_aplicacion:'Aplicación',proxima_aplicacion:'Próxima aplicación',costo:'Costo',dias_carencia:'Días de carencia',diagnostico:'Diagnóstico'});
        Object.assign(names,{name:'Nombre de la cuenta',monto:'Importe',categoria:'Categoría',comprador_nombre:'Comprador',comprador_telefono:'Teléfono del comprador',comprador_documento:'Documento del comprador',salud_uuid:'Evento sanitario'});
        return `<p class="text-sm mb-2">Versión ${esc(value.version || 1)}</p><dl class="space-y-2">${Object.entries(names).filter(([field])=>field in value).map(([field,title])=>{
            let text = value[field];
            if (field === 'finca_uuid') text = projected().fincas[text]?.nombre || 'Finca no disponible';
            if (field === 'potrero_id') text = data.references.potreros.find(p=>String(p.id)===String(text))?.nombre || 'Sin asignar';
            if (typeof text === 'boolean') text = text ? 'Sí' : 'No';
            return `<div><dt class="font-semibold">${title}</dt><dd class="text-sm whitespace-pre-wrap break-words">${esc(text ?? 'Sin registrar')}</dd></div>`;
        }).join('')}</dl>`;
    }
    function serverRecord(op, working=data) {
        if(working.removals?.[op.module]?.[op.record_uuid])return null;
        return [op.result?.current,working.base[op.module][op.record_uuid]].filter(Boolean).sort((a,b)=>b.version-a.version)[0];
    }
    const connected = () => navigator.onLine && !connectionLost;
    const coordinate = (name, callback) => navigator.locks ? navigator.locks.request(name, callback) : callback();
    const valid = () => !!vault && !!key;
    function indicator() {
        if (!$('offline-indicator')) return;
        const offline = !connected() && !!key && !!data;
        const pending=data?.queue.some(op=>!interactiveWrites.has(op.operation_uuid)), blocked=data?.queue.some(op=>['error','conflict','blocked'].includes(op.status));
        $('offline-indicator').hidden = !offline && !uploading && !pending && !(syncFailed&&key&&data);
        $('offline-indicator-text').textContent = offline ? 'Estás usando BoviSoft sin conexión' : uploading ? 'Sincronizando cambios…' : blocked ? 'Hay cambios pendientes de revisión' : syncFailed ? 'No se pudo completar la sincronización' : 'Cambios pendientes de sincronizar';
        $('offline-indicator-icon').className = offline ? 'fa-solid fa-cloud-arrow-down mr-1' : uploading ? 'fa-solid fa-arrows-rotate fa-spin mr-1' : 'fa-solid fa-clock mr-1';
    }
    function feedback() {
        const root = $('offline-feedback');
        if (root) root.hidden = $('offline-notice').hidden && $('offline-error').hidden && !$('offline-changes').childElementCount;
    }
    function notice(message = '') {
        if (!$('offline-notice')) return;
        clearTimeout(noticeTimer);
        $('offline-notice').textContent = message; $('offline-notice').hidden = !message;
        if (message) noticeTimer = setTimeout(() => { if ($('offline-notice')) $('offline-notice').hidden = true; feedback(); },5000);
        feedback();
    }
    function error(message = '') {
        if (!$('offline-error')) return;
        $('offline-error').textContent = message; $('offline-error').hidden = !message; feedback();
    }
    function applyProfile(profile) {
        document.querySelectorAll('[data-account-role]').forEach(node=>node.textContent=profile?.account_role==='veterinario'?'Veterinario':profile?.account_role==='propietario'?'Propietario':'Cuenta');
        document.querySelectorAll('[data-account-field]').forEach(node=>node.textContent=profile?.[node.dataset.accountField]||'');
        document.querySelectorAll('[data-account-avatar]').forEach(node=>{
            if(profile?.photoData){if(node.querySelector('img')?.getAttribute('src')===profile.photoData)return;const img=document.createElement('img');img.src=profile.photoData;img.alt='Foto';img.className='w-full h-full object-cover';node.replaceChildren(img);}
            else if(!profile || shell)node.innerHTML='<i class="fa-solid fa-user text-white text-lg"></i>';
        });
    }
    async function accountProfile() {
        const profile={...session.profile};
        if(data?.profile?.photo_url===profile.photo_url)profile.photoData=data.profile.photoData;
        if(profile.photo_url && !profile.photoData){
            try{
                const url=new URL(profile.photo_url,location.origin);
                if(url.origin===location.origin){const response=await fetch(url,{cache:'no-store'});const blob=await response.blob();
                    if(response.ok&&/^image\/(png|jpeg|webp|avif|gif)$/.test(blob.type)&&blob.size<2000000)profile.photoData=await new Promise((resolve,reject)=>{const reader=new FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=reject;reader.readAsDataURL(blob);});}
            }catch{/* Keep the account's text and the existing avatar if its image is unavailable. */}
        }
        return profile;
    }
    async function nativeViews() {
        const account=String(session.account_id),result=await api('/views');
        if(String(result.account_id)!==account)throw new Error('La cuenta cambió durante la actualización de las vistas.');
        for(const module of Object.keys(modules))for(const kind of ['index','create','show','edit','index-empty','create-empty'])if(typeof result.views?.[module]?.[kind]!=='string')throw new Error('Faltan vistas habituales.');
        for(const module of Object.keys(result.views))for(const kind of Object.keys(result.views[module])){
            if(typeof result.views?.[module]?.[kind]!=='string')throw new Error('Faltan vistas habituales. La copia anterior se conserva.');
            const doc=new DOMParser().parseFromString(result.views[module][kind],'text/html');
            if(kind.startsWith('print_')){doc.querySelectorAll('script').forEach(n=>n.remove());result.views[module][kind]=doc.documentElement.outerHTML;continue;}
            const page=extractPage(doc,'/'+module);
            if(!page)throw new Error('La vista habitual está incompleta. La copia anterior se conserva.');
            const root=doc.querySelector('main');root.innerHTML=page.html;
            result.views[module][kind]=root.outerHTML;
        }
        return result.views;
    }
    function lock(message = 'Inicia sesión con Internet para acceder a los datos de tu cuenta.') {
        volatileDrafts.clear();clearTimeout(draftTimer);clearTimeout(draftListTimer);
        photoUI.clear();
        thumbnails.clear();
        clearDashboardMap(main);
        searchControl?.clear();
        projectionSource=projectionModel=projectionDay=null;
        bellRows=null;hydrateBell([]);if($('badge-campanita'))$('badge-campanita').classList.add('hidden');if($('btn-campanita'))$('btn-campanita').disabled=true;
        applyProfile(null);
        key = null; data = null; editing = null; clearTimeout(syncTimer); active = false; uploading = false;
        delete document.body.dataset.offlineReady;
        if (localView || shell) main.innerHTML = '<div class="glass-effect rounded-xl p-6"><h1 class="text-3xl font-bold">BOVISOFT</h1><p class="mt-3">'+esc(message)+'</p><a href="/login" class="text-red-800 underline">Iniciar sesión</a></div>';
        if ($('offline-changes')) $('offline-changes').replaceChildren();
        notice(); error(); indicator();
    }
    async function assertAccount() {
        const current = await (await workspaceStore()).security();
        if (!vault || current.accountId !== vault.accountId || current.epoch !== epoch || current.pendingLogout) {
            lock('La sesión cambió. Los pendientes de la cuenta anterior se conservan.');
            throw new Error('Inicia sesión con la cuenta original para recuperar sus pendientes.');
        }
        if(!accessReady())throw syncError('BOVI_ACCESS_BLOCKED','Actualiza los permisos con conexión. Los pendientes siguen protegidos.');
    }
    const actor = () => ({accountId:vault?.accountId,epoch});
    async function assertActor(expected) {
        if(!key || !sameActor(actor(),expected))throw syncError('BOVI_RUN_SUPERSEDED','La cuenta cambió. Los pendientes anteriores se conservan.');
        const current=await (await workspaceStore()).security();
        if(!sameActor(current,expected)||current.pendingLogout||!sameActor(actor(),expected))throw syncError('BOVI_RUN_SUPERSEDED','La sesión cambió. Los pendientes anteriores se conservan.');
    }
    async function restore() {
        const security = await (await workspaceStore()).security();
        const stored = security.accountId && !security.pendingLogout && await (await workspaceStore()).workspace(security.accountId);
        if (!stored?.automaticKey) return false;
        const reusable=data&&key&&vault?.revision===stored.revision&&vault?.generation===stored.generation&&vault?.accountId===stored.accountId&&epoch===security.epoch;
        const decoded = reusable?data:await readVault(stored);
        const changedAccess=data?.access&&JSON.stringify(data.access)!==JSON.stringify(decoded.access);
        if(changedAccess)captureDrafts();
        const now = await (await workspaceStore()).security();
        if (now.accountId !== stored.accountId || now.epoch !== security.epoch || now.pendingLogout) return false;
        for(const module of Object.keys(modules))decoded.base[module] ||= {};
        vault = stored; data = decoded; key = stored.automaticKey; epoch = now.epoch; active = true;
        accessBlocked=collaborative()&&!accessFence(vault.accountId).allowed(vault.generation,data.access);
        if(accessBlocked){active=false;shieldAccess();}
        if(changedAccess){localView=true;window.dispatchEvent(new Event('bovi:access'));searchControl?.clear();clearDashboardMap(main);}
        if($('btn-campanita'))$('btn-campanita').disabled=false;
        applyProfile(data.profile);
        document.body.dataset.offlineReady = 'true';
        return true;
    }
    async function api(path, body = null, production = false, signal = undefined) {
        const response = await fetch((production ? '/api/offline/v1/produccion' : endpoint) + path, {
            method: body === null ? 'GET' : 'POST', credentials:'same-origin', cache:'no-store', signal,
            headers: {'Accept':'application/json','X-Bovi-Workspace-Schema':'6', ...(body === null ? {} : {'Content-Type':'application/json', 'X-CSRF-TOKEN':session?.csrf_token || ''})},
            ...(body === null ? {} : {body: JSON.stringify(body)}),
        });
        if (!response.ok) {
            const details = await response.json().catch(() => ({}));
            const failure = new Error(details.message || 'No se pudo completar la sincronización. Los pendientes se conservan.');
            failure.status = response.status;
            failure.delay = retryAfterMs(response.headers.get('Retry-After'));
            throw failure;
        }
        return response.json();
    }
    async function downloadApi(path, body, expected) {
        for(let attempt=0;;attempt++){
            const state=await (await workspaceStore()).security();
            if(!sameActor(state,expected)||state.pendingLogout)throw syncError('BOVI_RUN_SUPERSEDED','La cuenta cambió durante la actualización.');
            try{return await api(path,body);}catch(failure){
                if(failure.status!==429||attempt>=4)throw failure;
                await new Promise(resolve=>setTimeout(resolve,Math.max(1000,failure.delay||2000)));
            }
        }
    }
    function projected(source = data) {
        if(source===data&&!accessReady())return Object.fromEntries(Object.keys(modules).map(m=>[m,{}]));
        const day=localDate();
        if(source===data&&projectionSource===source&&projectionDay===day)return projectionModel;
        const result = structuredClone(source.base);
        for (const op of source.queue) {
            if(op.status==='blocked')continue;
            const previous = result[op.module][op.record_uuid] || op.before || {};
            result[op.module][op.record_uuid] = {...previous, ...op.data, record_uuid:op.record_uuid,
                version:op.type === 'create' ? 1 : op.base_version + 1, deleted:op.type === 'delete',
                codigo:previous.codigo || 'Código al sincronizar'};
            if(op.module==='actividades'&&op.data.ocurrencia_fecha)result.actividades[op.record_uuid].excepciones={...previous.excepciones,[op.data.ocurrencia_fecha]:op.data.estado_ocurrencia};
        }
        projectCalves(result,source.queue);
        for(const op of source.queue)if(op.module==='ingresos'){
            const income=result.ingresos[op.record_uuid],animal=result.animales[income?.animal_uuid];
            if(!animal||income.tipo!=='venta_animal')continue;
            if(op.type==='create'){animal.estado='vendido';animal.potrero_uuid=null;animal.potrero_id=null;animal.venta_registrada=true;animal.ingreso_venta_uuid=op.record_uuid;animal.version++;}
            if(op.type==='delete'&&animal.ingreso_venta_uuid===op.record_uuid){animal.estado='activo';animal.venta_registrada=false;animal.ingreso_venta_uuid=null;animal.version++;}
        }
        for(const op of source.queue)if(op.module==='egresos'){
            const expense=result.egresos[op.record_uuid],health=result.salud[expense?.salud_uuid];if(health)health.version++;
        }
        const linkedHealth=new Set(Object.values(result.egresos||{}).filter(e=>!e.deleted&&e.salud_uuid).map(e=>e.salud_uuid));
        for(const health of Object.values(result.salud||{}))health.egreso_vinculado=linkedHealth.has(health.record_uuid);
        const model=enrich(result);
        if(source===data){projectionSource=source;projectionDay=day;projectionModel=model;}
        return model;
    }
    function findRecord(module,id,source=data) {
        if(!source)return null;
        const rows=projected(source)[module];
        return rows[id] || Object.values(rows).find(row=>String(row.id)===String(id)) || null;
    }
    const recordPath=(module,id)=>module==='perfil'?'/perfil':module==='actividades'?'/calendario/'+id:['ingresos','egresos'].includes(module)?'/finanzas/'+module+'/'+(id==='create'?'nuevo':id):'/'+module+'/'+id;
    function routeInfo(path){if(path==='/reportes/reproduccion')return[path,'reproduccion',null,null];const calendar=path.match(/^\/calendario(?:\/([^/]+))?(?:\/(edit))?$/);if(calendar)return[calendar[0],'actividades',calendar[1],calendar[2]];const financial=path.match(/^\/finanzas\/(ingresos|egresos)(?:\/([^/]+))?$/);return financial?[financial[0],financial[1],financial[2]==='nuevo'?'create':financial[2],null]:path==='/perfil'?[path,'perfil','self','edit']:null;}
    function canonicalPath(path, model=null) {
        const url=new URL(path,location.href), match=routeInfo(url.pathname)||url.pathname.match(/^\/(fincas|animales|potreros|produccion|salud|reproduccion)\/([^/]+)(\/edit)?$/);
        if(match&&match[2]&&match[2]!=='create'){const rows=model?.[match[1]],row=rows?(rows[match[2]]||Object.values(rows).find(row=>String(row.id)===String(match[2]))):findRecord(match[1],match[2]);if(row?.id)url.pathname=recordPath(match[1],row.id)+(match[3]&&match[1]!=='perfil'?'/edit':'');}
        return url.pathname+url.search;
    }
    async function seedCurrentRecord() {
        const script=$('offline-record-data');
        if(!script||!data||!key)return;
        let supplied;try{supplied=JSON.parse(script.textContent);}catch{return;}
        if(!Array.isArray(supplied)||!supplied.some(({module,record})=>data.base[module]&&record?.record_uuid&&(!data.base[module][record.record_uuid]||data.base[module][record.record_uuid].version<record.version)))return;
        await mutate(working=>{
            let changed=false;
            for(const {module,record} of supplied){
                if(!working.base[module]||!record?.record_uuid)continue;
                const current=working.base[module][record.record_uuid];
                if(!current||current.version<record.version){working.base[module][record.record_uuid]=record;changed=true;}
            }
            if(!changed)return unchanged;
        });
    }
    function extractPage(doc,path,live=false) {
        const element=doc.querySelector('main');if(!element)return null;
        const clone=element.cloneNode(true);
        if(live){
            const originals=element.querySelectorAll('canvas');
            clone.querySelectorAll('canvas').forEach((canvas,i)=>{
                if(['distribucionChart','produccionChart','chartProduccion','flujoCajaChart'].includes(canvas.id)||canvas.closest('[data-smart-chart]'))return;
                try{const img=document.createElement('img');img.src=originals[i].toDataURL();img.alt='Gráfica guardada';img.className=canvas.className;canvas.replaceWith(img);}catch{canvas.remove();}
            });
        }
        clone.querySelectorAll('script,meta,input[name="_token"],input[type="password"],input[name="photo"],input[type="file"]:not([data-photo-input]),[data-online-sensitive]').forEach(node=>node.remove());
        clone.querySelectorAll('[data-animal-photo] img,[data-animal-thumb] img').forEach(node=>{node.removeAttribute('src');node.hidden=true;});
        // Collection data comes from the complete catalog. Keep only the native
        // row pattern, avoiding thousands of duplicated rows in encrypted HTML.
        if(new URL(path,location.origin).pathname==='/animales')clone.querySelectorAll('#tabla-animales tbody tr').forEach((row,index)=>{if(index)row.remove();});
        // Native collection templates are reconstructed from the full catalog;
        // do not encrypt duplicate rows, pagination controls or generated cards.
        clone.querySelectorAll('[data-alert-list]').forEach(list=>list.querySelectorAll('[data-alert-row]').forEach((row,i)=>{if(i)row.remove();}));
        clone.querySelectorAll('[data-reproduction-rows],[data-reproduction-animals]').forEach(list=>list.replaceChildren());
        clone.querySelectorAll('[data-record-pagination],[data-alert-server-pagination],[data-server-pagination]').forEach(node=>node.remove());
        clone.querySelectorAll('*').forEach(node=>{
            for(const attribute of [...node.attributes])if(attribute.name.startsWith('on'))node.removeAttribute(attribute.name);
            if(node.tagName==='IMG'&&node.src&&!node.src.startsWith('data:')&&new URL(node.src,location.href).origin!==location.origin)node.remove();
        });
        return {html:clone.innerHTML,title:doc.title,path,module:element.dataset.offlineModule||'',uuid:element.dataset.offlineRecord||'',version:Number(element.dataset.offlineVersion||0)};
    }
    async function cacheCurrentPage() {
        if(location.pathname.startsWith('/perfil/seguridad/')||location.pathname==='/perfil/password')return;
        if(!data||!key||localView||shell||!/^\/(dashboard|fincas|animales|potreros|produccion|salud|finanzas|perfil|alertas|reportes|calendario|reproduccion)(\/|$)/.test(location.pathname))return;
        const page=extractPage(document,location.pathname+location.search,true);
        if(!page)return;
        if(JSON.stringify(data.pages?.[page.path])===JSON.stringify(page))return;
        await mutate(working=>{if(JSON.stringify(working.pages?.[page.path])===JSON.stringify(page))return unchanged;working.pages||={};working.pages[page.path]=page;});
    }
    async function warmPages() {
        if(warmPromise||!connected()||!key)return warmPromise;
        warmPromise=(async()=>{
            const expected=actor(),pages={};
            const paths=new Set(['/dashboard','/fincas','/fincas/create','/animales','/animales/create']);
            if(data.views?.animales?.index)paths.delete('/animales');
            if(/^\/(fincas|animales|potreros|produccion|salud|calendario|reproduccion)\/\d+(\/edit)?$/.test(location.pathname)){
                paths.add(location.pathname.replace(/\/edit$/,''));paths.add(location.pathname.replace(/\/edit$/,'')+'/edit');
            }
            for(const path of paths){
                if(!key||!connected())break;
                if(data.pages?.[path])continue;
                try{
                    const response=await fetch(path,{cache:'no-store',headers:{Accept:'text/html'}});
                    await assertActor(expected);
                    if(!response.ok||response.headers.get('X-Bovisoft-Account')!==expected.accountId)continue;
                    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
                    const page=extractPage(doc,path);if(!page)continue;
                    pages[path]=page;
                }catch{break;}
            }
            if(Object.keys(pages).length)await mutate(working=>{working.pages||={};Object.assign(working.pages,pages);},{},null,{actor:expected});
        })().finally(()=>{warmPromise=null;});
        return warmPromise;
    }
    function hydrateFields(row) {
        const model=projected();
        if(main.dataset.offlineModule==='animales')photoUI.refresh(row);
        if(main.dataset.offlineModule==='animales')hydrateAnimalReproduction(main,row,model);
        main.querySelectorAll('[data-offline-field]').forEach(node=>{
            const field=node.dataset.offlineField;let value=row[field];
            if(field==='nombre')value=value||row.codigo||'Sin nombre';
            if(field==='finca_uuid')value=model.fincas[row.finca_uuid]?.nombre;
            if(field==='finca_codigo')value=model.fincas[row.finca_uuid]?.codigo;
            if(field==='potrero_id')value=data.references?.potreros?.find(p=>String(p.id)===String(row.potrero_id))?.nombre;
            if(field==='total_animales')value=Object.values(model.animales).filter(a=>!a.deleted&&a.finca_uuid===row.record_uuid).length;
            if(field==='coordinates')value=row.latitud!=null&&row.longitud!=null?Number(row.latitud).toFixed(6)+', '+Number(row.longitud).toFixed(6):'Sin registrar';
            if(['created_at','updated_at'].includes(field))value=value?new Date(value).toLocaleString('en-GB',{timeZone:'America/Bogota',day:'2-digit',month:'2-digit',year:'numeric',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).replace(',',''):'Sin registrar';
            if(field==='estado'||field==='tipo'||field==='sexo')value=value?value[0].toUpperCase()+value.slice(1):value;
            if(field==='sexo'){const icon=node.parentElement.querySelector('i');if(icon){icon.classList.toggle('fa-mars',row.sexo==='macho');icon.classList.toggle('fa-venus',row.sexo!=='macho');}}
            if(field==='tipo'){
                const color={vaca:'pink',toro:'blue',ternero:'green',novilla:'purple'}[row.tipo]||'purple';
                node.className=node.className.replace(/bg-(pink|blue|green|purple)-500/g,'').trim()+' bg-'+color+'-500';
            }
            if(field==='estado'){
                const small=node.classList.contains('text-xs'),color={activo:'green',vendido:'blue',muerto:'gray',inactivo:'yellow'}[row.estado]||'yellow';
                node.className=node.className.replace(/bg-(green|blue|gray|yellow)-\d+|text-(green|blue|gray|yellow)-\d+|text-white/g,'').trim()+(small?` bg-${color}-${color==='gray'?'200':'100'} text-${color}-${color==='gray'?'700':'800'}`:` bg-${color}-${color==='gray'?'600':'500'} text-white`);
            }
            if(field==='edad'){
                if(row.fecha_nacimiento){const born=new Date(row.fecha_nacimiento+'T12:00:00'),now=new Date(),months=Math.max(0,(now.getFullYear()-born.getFullYear())*12+now.getMonth()-born.getMonth());value=months>=12?Math.floor(months/12)+' años':months+' meses';}else value='N/A';
            }
            if(field==='activa'){value=row.activa?'Activa':'Inactiva';node.classList.toggle('bg-green-500',!!row.activa);node.classList.toggle('bg-gray-500',!row.activa);}
            if(field==='operativa'){value=row.activa?'Operativa':'Inactiva';node.classList.toggle('text-green-600',!!row.activa);node.classList.toggle('text-gray-600',!row.activa);}
            if(field==='peso_actual'&&value)value+=' kg';
            if(field==='fecha_nacimiento'&&value)value=value.split('-').reverse().join('/');
            const empty={numero:'—',raza:'No especificada',peso_actual:'N/A',area:'N/A'};
            node.textContent=value===null||value===undefined||value===''?(empty[field]||'Sin registrar'):value;
        });
        const coordinates=row.latitud!=null&&row.longitud!=null;
        main.querySelectorAll('[data-offline-if]').forEach(node=>{
            const field=node.dataset.offlineIf,value=field==='has_coordinates'?coordinates:field==='has_update'?row.updated_at&&row.created_at&&Date.parse(row.updated_at)!==Date.parse(row.created_at):row[field];
            node.hidden=!value;
        });
        main.querySelectorAll('[data-offline-map]').forEach(node=>node.parentElement.hidden=!coordinates);
        const toggle=$('texto-estado');if(toggle&&'activa'in row){
            toggle.textContent=row.activa?'Desactivar':'Activar';
            const control=$('btn-toggle-estado');
            for(const style of ['bg-gray-600','hover:bg-gray-700'])control.classList.toggle(style,!!row.activa);
            for(const style of ['bg-green-600','hover:bg-green-700'])control.classList.toggle(style,!row.activa);
            const icon=control.querySelector('i');if(icon){icon.classList.toggle('fa-pause-circle',!!row.activa);icon.classList.toggle('fa-play-circle',!row.activa);}
        }
        const labels={Nombre:'nombre',Número:'numero',Raza:'raza',Color:'color',Dirección:'direccion',Municipio:'municipio',Departamento:'departamento',Latitud:'latitud',Longitud:'longitud'};
        main.querySelectorAll('p').forEach(label=>{const field=labels[label.textContent.trim()];if(field&&field in row&&label.nextElementSibling&&!label.nextElementSibling.hasAttribute('data-offline-field')&&['P','SPAN'].includes(label.nextElementSibling.tagName))label.nextElementSibling.textContent=row[field]??'Sin registrar';});
        if(row.finca_uuid){const farm=model.fincas[row.finca_uuid];if(farm)main.querySelectorAll('a[href]').forEach(anchor=>{const url=new URL(anchor.href,location.href);if(/^\/fincas\/[^/]+$/.test(url.pathname)&&anchor.origin===location.origin)anchor.href='/fincas/'+(farm.id||farm.record_uuid);});}
        for(const field of ['observaciones','descripcion'])if(row[field]&&!main.querySelector('[data-offline-field="'+field+'"]')){
            const module=row.finca_uuid?'animales':'fincas',html=data.views?.[module]?.show;
            if(html){const doc=new DOMParser().parseFromString(html,'text/html'),section=doc.querySelector('[data-offline-if="'+field+'"]');
                if(section){section.querySelector('[data-offline-field="'+field+'"]').textContent=row[field];(main.querySelector('.animate-slide-up')||main).append(section);}}
        }
        main.querySelectorAll('input[name="base_version"]').forEach(input=>input.value=row.version);
    }
    function renderCachedPage(force, supplied = null) {
        const path=location.pathname+location.search, cached=supplied || data.pages?.[path] || data.pages?.[location.pathname];
        if(!cached)return false;
        if(!force&&[...main.querySelectorAll('form')].some(form=>dirtyForms.has(form)))return true;
        const row=cached.module&&cached.uuid&&findRecord(cached.module,cached.uuid);
        if(cached.uuid&&(!row||row.deleted))return false;
        const controls=!force?[...main.querySelectorAll('#busqueda,#buscar-finca,#filtro-tipo,#filtro-finca,#filtro-estado,#ordenar')].map(input=>[input.id,input.value]):[];
        main.querySelectorAll('canvas').forEach(canvas=>window.Chart?.getChart(canvas)?.destroy());
        if(main.dataset.cachedPath!==path){delete main.dataset.chartDays;main.dataset.cachedPath=path;}
        clearDashboardMap(main);
        main.id='workspace-main';main.innerHTML=cached.html;document.title=cached.title;document.body.dataset.offlineRendered='true';
        main.dataset.offlineModule=cached.module;main.dataset.offlineRecord=cached.uuid;
        if(row){if(['potreros','produccion','salud','ingresos','egresos'].includes(cached.module))hydrateModule(main,cached.module,row,projected(),data.views,path);else hydrateFields(row);}
        if(!cached.uuid&&!hydrateCollection(location.pathname))return false;
        if(cached.module==='perfil')hydrateProfile();
        if(['ingresos','egresos'].includes(cached.module)&&row){main.querySelectorAll('[data-offline-field=monto]').forEach(n=>n.textContent=formatMoney(row.monto));}
        const linkModel=projected();
        main.querySelectorAll('a[href]').forEach(anchor=>{const url=new URL(anchor.href,location.href);if(url.origin===location.origin)anchor.href=canonicalPath(url.pathname+url.search,linkModel);});
        hydrateNormalForm(row,cached.module);
        // The normal scripts remain outside the cached main. Delegate these actions
        // to the same queue after replacing the main, avoiding stale inline handlers.
        for(const [id,value]of controls){const input=main.querySelector('#'+id);if(input){input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));}}
        enableOfflineForm();
        thumbnails.resume();
        return true;
    }
    function hydrateCollection(path) {
        if(path==='/reproduccion'||path==='/reportes/reproduccion'){hydrateReproduction(main,null,projected(),{local:true});return true;}
        if(path==='/calendario'){
            const model=projected(),params=new URLSearchParams(location.search),range=calendarRange(params);
            for(const select of main.querySelectorAll('[data-calendar-filter]')){
                const value=params.get(select.name)||'';select.replaceChildren(new Option('Todos',''));
                for(const row of Object.values(model[select.dataset.calendarFilter]||{}).filter(r=>!r.deleted))select.add(new Option(row.nombre||row.codigo,String(row.id||row.record_uuid)));
                select.value=value;
            }
            for(const [name,value]of Object.entries({vista:range.vista,fecha:range.fecha,desde:range.desde,hasta:range.hasta,categoria:params.get('categoria')||'',estado:params.get('estado')||''})){const field=main.querySelector('[name="'+name+'"]');if(field)field.value=value;}
            renderCalendar(main,localCalendarEvents(model,range,params),range,true);return true;
        }
        if(path==='/finanzas'||path==='/reportes'){hydrateFinance(main,projected(),data,path==='/reportes'?'/reportes?periodo=todos':location.href);if(path==='/reportes')hydrateReports(main,projected(),navigate);return true;}
        if(path==='/alertas'){hydrateAlerts(main,alerts(projected(),data.references.alert_rules));return true;}

        if(/^\/fincas\/[^/]+\/potreros$/.test(path))path='/potreros';
        if(['potreros','produccion','salud'].includes(path.split('/')[1])){const model=projected();hydrateModule(main,path.split('/')[1],null,model,data.views,location.pathname+location.search);updateDashboard(main,model,data);return true;}
        const model=projected(), farms=Object.values(model.fincas).filter(f=>!f.deleted);
        const animals=Object.values(model.animales).filter(a=>!a.deleted&&model.fincas[a.finca_uuid]&&!model.fincas[a.finca_uuid].deleted);
        const upper=value=>value?String(value)[0].toUpperCase()+String(value).slice(1):'N/A';
        const text=(root,selector,value)=>{const node=root.querySelector(selector);if(node){const icon=node.querySelector(':scope > i');node.replaceChildren(...(icon?[icon,document.createTextNode(' ')]:[]),document.createTextNode(value??'N/A'));}};
        const age=row=>{
            if(!row.fecha_nacimiento)return'N/A';const born=new Date(row.fecha_nacimiento+'T12:00:00'),now=new Date();
            const months=Math.max(0,(now.getFullYear()-born.getFullYear())*12+now.getMonth()-born.getMonth());
            return months>=12?Math.floor(months/12)+' años':months+' meses';
        };
        const patchLinks=(root,module,row)=>{
            const key=row.id||row.record_uuid;
            root.querySelectorAll('a[href]').forEach(a=>{const url=new URL(a.href,location.href);if(new RegExp('^/'+module+'/[^/]+').test(url.pathname))a.href=url.pathname.replace(new RegExp('^/'+module+'/[^/]+'),'/'+module+'/'+key)+url.search;});
            root.querySelectorAll('form[action]').forEach(form=>{form.action='/'+module+'/'+key;form.removeAttribute('onsubmit');form.querySelectorAll('[name="base_version"]').forEach(input=>input.value=row.version);});
        };
        if(path==='/animales'){
            main.querySelector('[data-server-pagination]')?.remove();
            const params=new URLSearchParams(location.search);
            for(const [id,name]of [['busqueda','q'],['filtro-tipo','tipo']]){const input=main.querySelector('#'+id);if(input)input.value=params.get(name)||'';}
            const farmFilter=main.querySelector('#filtro-finca');if(farmFilter){farmFilter.replaceChildren(new Option('Todas las fincas','todas'));for(const farm of farms)farmFilter.add(new Option(farm.nombre,String(farm.id||farm.record_uuid)));farmFilter.value=params.get('finca_id')||'todas';}
            const body=main.querySelector('#tabla-animales tbody'),template=body?.querySelector('tr');
            if(!template)return animals.length===0;
            const pattern=template.cloneNode(true);body.replaceChildren();
            const ordered=[...animals].sort((a,b)=>(b.id||Number.MAX_SAFE_INTEGER)-(a.id||Number.MAX_SAFE_INTEGER));
            const buildRow=row=>{
                const node=pattern.cloneNode(true),cells=node.querySelectorAll('td');node.hidden=false;node.style.display='';
                node.dataset.offlineRow=row.record_uuid;node.dataset.nombre=(row.nombre||'').toLocaleLowerCase('es');node.dataset.codigo=(row.codigo||'').toLocaleLowerCase('es');node.dataset.tipo=row.tipo;node.dataset.finca=String(model.fincas[row.finca_uuid]?.id||row.finca_uuid);
                text(cells[0],'span',row.codigo||'Pendiente');text(cells[1],'span',row.nombre||'Sin nombre');text(cells[2],'span',upper(row.tipo));text(cells[3],'span',upper(row.sexo));
                cells[4].textContent=row.raza||'N/A';text(cells[5],'span',model.fincas[row.finca_uuid]?.nombre);cells[6].textContent=age(row);text(cells[7],'span',row.peso_actual?row.peso_actual+' kg':'N/A');
                const thumb=node.querySelector('[data-animal-thumb]');if(thumb){thumb.dataset.animalThumb=row.record_uuid;thumb.dataset.photoUuid=row.photo_uuid||'';thumb.querySelector('img').hidden=true;thumb.querySelector('img').removeAttribute('src');thumb.querySelector('i').hidden=false;}
                const type=cells[2].querySelector('span'),color={vaca:'pink',toro:'blue',ternero:'green',novilla:'purple'}[row.tipo]||'purple';
                type.className=type.className.replace(/from-\w+-600|to-\w+-800/g,'').trim()+` from-${color}-600 to-${color}-800`;
                const typeIcon=type.querySelector('i');if(typeIcon)typeIcon.className='fas fa-'+(row.tipo==='vaca'?'venus':row.tipo==='toro'?'mars':'baby')+' mr-1';
                const sexIcon=cells[3].querySelector('i');if(sexIcon)sexIcon.className=row.sexo==='macho'?'fas fa-mars text-blue-600 mr-1':'fas fa-venus text-pink-600 mr-1';
                patchLinks(node,'animales',row);return node;
            };
            const show=collectionPages(body,ordered,buildRow);
            const filter=()=>{
                const query=(main.querySelector('#busqueda,#buscar-animal,#buscar')?.value||'').toLocaleLowerCase('es');
                const type=main.querySelector('#filtro-tipo')?.value, farm=main.querySelector('#filtro-finca')?.value;
                const matches=ordered.filter(row=>!(query&&!`${row.nombre||''} ${row.codigo||''}`.toLocaleLowerCase('es').includes(query)||type&&type!=='todos'&&row.tipo!==type||farm&&farm!=='todas'&&String(model.fincas[row.finca_uuid]?.id||row.finca_uuid)!==farm));
                show(matches);
                const noResults=main.querySelector('#sin-resultados');if(noResults)noResults.classList.toggle('hidden',matches.length>0);
            };
            main.querySelectorAll('input[type="text"],input[type="search"],select').forEach(input=>{input.addEventListener('input',filter);input.addEventListener('change',filter);});
            filter();
        }
        if(path==='/fincas'){
            const grid=main.querySelector('#fincas-grid'),template=grid?.querySelector('.finca-card');
            if(!template)return farms.length===0;
            const pattern=template.cloneNode(true);grid.replaceChildren();
            for(const row of [...farms].sort((a,b)=>(b.id||Number.MAX_SAFE_INTEGER)-(a.id||Number.MAX_SAFE_INTEGER))){
                const node=pattern.cloneNode(true);node.hidden=false;node.style.display='';node.dataset.offlineOrder=String(grid.childElementCount);node.dataset.offlineRow=row.record_uuid;node.dataset.nombre=(row.nombre||'').toLocaleLowerCase('es');node.dataset.codigo=(row.codigo||'').toLocaleLowerCase('es');node.dataset.ubicacion=[row.municipio,row.departamento].join(' ').toLocaleLowerCase('es');node.dataset.activa=String(!!row.activa);node.dataset.area=row.area||0;
                text(node,'h3',row.nombre);text(node,'.bg-gradient-to-r p',row.codigo||'Pendiente');text(node,'span.rounded-full',row.activa?'Activa':'Inactiva');
                const badge=node.querySelector('span.rounded-full');if(badge){badge.classList.toggle('bg-green-500',!!row.activa);badge.classList.toggle('bg-gray-500',!row.activa);const icon=badge.querySelector('i');if(icon){icon.classList.toggle('fa-check-circle',!!row.activa);icon.classList.toggle('fa-pause-circle',!row.activa);}}
                const description=node.querySelector('.line-clamp-2');if(description){description.textContent=row.descripcion||'';description.parentElement.hidden=!row.descripcion;}
                text(node,'.border-t-2 p',row.created_at?'Registrada el '+new Date(row.created_at).toLocaleDateString('es-CO',{timeZone:'America/Bogota'}):'Guardado en este dispositivo');
                for(const label of node.querySelectorAll('p')){
                    if(label.textContent.trim()==='Área'&&label.nextElementSibling)label.nextElementSibling.textContent=(row.area||0)+' hectáreas';
                    if(label.textContent.trim()==='Animales'&&label.nextElementSibling)label.nextElementSibling.textContent=animals.filter(a=>a.finca_uuid===row.record_uuid).length+' cabezas';
                    if(label.textContent.trim()==='Ubicación'&&label.nextElementSibling)label.nextElementSibling.textContent=[row.municipio,row.departamento].filter(Boolean).join(', ');
                }
                patchLinks(node,'fincas',row);grid.append(node);
            }
            const filter=()=>{
                const query=(main.querySelector('#buscar-finca')?.value||'').toLocaleLowerCase('es'),status=main.querySelector('#filtro-estado')?.value;
                grid.querySelectorAll('.finca-card').forEach(row=>row.hidden=!!(query&&!`${row.dataset.nombre} ${row.dataset.codigo} ${row.dataset.ubicacion}`.includes(query)||status==='activas'&&row.dataset.activa!=='true'||status==='inactivas'&&row.dataset.activa!=='false'));
            };
            main.querySelectorAll('input,select').forEach(input=>{input.addEventListener('input',filter);input.addEventListener('change',filter);});
            main.querySelector('#ordenar')?.addEventListener('change',event=>{
                const rows=[...grid.children];rows.sort((a,b)=>event.target.value==='nombre'?a.dataset.nombre.localeCompare(b.dataset.nombre,'es'):event.target.value==='area'?Number(b.dataset.area)-Number(a.dataset.area):Number(a.dataset.offlineOrder)-Number(b.dataset.offlineOrder));rows.forEach(row=>grid.append(row));
            });
        }
        const counts={Total:animals.length,'Total Animales':animals.length,'Total Fincas':farms.length,'Fincas Activas':farms.filter(f=>f.activa).length,'Área Total':farms.reduce((sum,f)=>sum+Number(f.area||0),0).toFixed(1),Vacas:animals.filter(a=>a.tipo==='vaca').length,Toros:animals.filter(a=>a.tipo==='toro').length,Novillas:animals.filter(a=>a.tipo==='novilla').length,Terneros:animals.filter(a=>a.tipo==='ternero').length};
        main.querySelectorAll('p').forEach(label=>{const value=counts[label.textContent.trim()];if(value!==undefined&&label.nextElementSibling?.tagName==='H3')label.nextElementSibling.textContent=value;});
        if(main.querySelector('#contador-fincas-card'))main.querySelector('#contador-fincas-card').textContent=farms.filter(f=>f.activa).length;
        if(path==='/dashboard')updateDashboard(main,model,data,vault.accountId);
        return true;
    }
    function hydrateNormalForm(row,module) {
        if(module==='reproduccion'){hydrateReproduction(main,row,projected(),{local:true});return;}
        if(module==='actividades'){hydrateActivity(main,row,projected());return;}
        const form=module==='perfil'?main.querySelector('form:has([name=name])'):main.querySelector('form[action]');
        if(!form||form.method.toUpperCase()==='GET'||form.querySelector('input[name="_method"]')?.value==='DELETE')return;
        if(row){
            for(const input of form.elements){
                if(input.name in row&&input.name!=='codigo'&&input.type!=='hidden'){
                    if(input.type==='checkbox')input.checked=!!row[input.name];else input.value=row[input.name]??'';
                }
            }
        }
        const code=form.querySelector('input[readonly]');if(code)code.value=row?.codigo||'Código al sincronizar';
        if(['ingresos','egresos'].includes(module)){financialForm(form,row,module,projected());return;}
        if(module==='perfil'){hydrateProfile();return;}
        relatedForm(form,row,module,projected());
        if(module==='animales'||location.pathname.startsWith('/animales')){
            const select=form.querySelector('[name="finca_id"]');
            if(select){
                const selected=row?.finca_uuid || new URLSearchParams(location.search).get('finca');
                const prior=select.value;select.replaceChildren(new Option('Selecciona una finca',''));
                for(const farm of Object.values(projected().fincas).filter(f=>!f.deleted&&(f.activa||f.record_uuid===selected)))select.add(new Option(farm.nombre,String(farm.id||farm.record_uuid)));
                const farm=selected&&findRecord('fincas',selected);select.value=farm?String(farm.id||farm.record_uuid):prior;
                populatePotreros(form,row?.potrero_uuid||row?.potrero_id);
            }
        }
    }
    function populatePotreros(form,selected) {
        const select=form.querySelector('[name="potrero_id"]'), farmInput=form.querySelector('[name="finca_id"]');
        if(!select||!farmInput)return;
        const farm=findRecord('fincas',farmInput.value);const prior=selected??select.value;
        select.replaceChildren(new Option('Sin potrero',''));select.disabled=false;
        for(const p of Object.values(projected().potreros||{}).filter(p=>!p.deleted&&p.finca_uuid===farm?.record_uuid&&p.estado==='activo'))select.add(new Option(p.nombre,String(p.id||p.record_uuid)));
        select.value=prior??'';
        const message=form.querySelector('#potrero-message');if(message)message.hidden=true;
    }
    function enableOfflineForm() {
        if(connected()||!data)return;
        if(location.pathname==='/perfil')hydrateProfile();
        const email=main.querySelector('[name=email]');if(email)email.readOnly=true;
        main.querySelectorAll('form').forEach(form=>{
            if(form.querySelector('[name="finca_id"]')&&!form.hasAttribute('data-calendar-form')&&!form.hasAttribute('data-reproduction-form'))populatePotreros(form);
        });
    }
    document.addEventListener('change',event=>{
        if(!connected()&&event.target.name==='finca_id'){
            if(event.target.form?.matches('[data-calendar-form],[data-reproduction-form]'))return;
            event.stopImmediatePropagation();populatePotreros(event.target.form);
        }
    },true);
    function hydrateProfile(){
        const row=Object.values(projected().perfil)[0];if(!row)return;
        const name=main.querySelector('[name=name]');if(name&&!dirtyForms.has(name.form))name.value=row.name;
        const version=name?.form.querySelector('[name=base_version]');if(version)version.value=row.version;
        const email=main.querySelector('[name=email]');if(email){email.value=data.profile.email;email.readOnly=true;email.title='Cambia el correo desde Seguridad y acceso a la cuenta.';}
        const known=(key,yes,no)=>typeof data.profile[key]==='boolean'?(data.profile[key]?yes:no):'No disponible en esta copia';
        for(const [selector,value]of [['[data-account-security-email]',data.profile.email],['[data-account-security-verified]',known('email_verified','Verificado','Sin verificar')],['[data-account-security-google]',known('google_linked','Vinculado','Sin vincular')],['[data-account-security-password]',known('has_user_password','Establecida','Pendiente de establecer o confirmar')]])main.querySelectorAll(selector).forEach(n=>n.textContent=value);
        main.querySelectorAll('[data-offline-security-note]').forEach(n=>n.hidden=connected()&&!!main.querySelector('[data-online-sensitive]'));
        main.querySelectorAll('[data-online-security-link]').forEach(n=>n.hidden=!connected()||!!main.querySelector('[data-online-sensitive]'));
        main.querySelectorAll('[data-online-sensitive]').forEach(n=>n.hidden=!connected());
        main.querySelectorAll('button').forEach(button=>{if(button.querySelector('.fa-camera,.fa-folder-open'))button.dataset.onlineOnly='true';});
        if(localView||shell||!connected()){
            const list=main.querySelector('[data-profile-bindings]');if(list){list.replaceChildren();const farms=Object.values(projected().fincas).filter(f=>!f.deleted);const summary=document.createElement('p');summary.textContent=farms.length+' finca(s) disponibles en esta copia.';list.append(summary);for(const farm of farms){const a=document.createElement('a');a.href='/fincas/'+(farm.id||farm.record_uuid);a.textContent=farm.nombre;a.className='block py-3 font-bold text-red-800 underline';list.append(a);}}
            const note=main.querySelector('[data-profile-bindings-note]');if(note)note.textContent='Datos disponibles en este dispositivo. Las invitaciones y la administración de accesos necesitan Internet.';
        }
        window.dispatchEvent(new Event('bovi:profile-ready'));
    }
    async function queueValues(module,row,values,delivery={}) {
        if(!accessReady())throw new Error('Actualiza tus permisos antes de guardar. El borrador se conserva.');
        if(module==='fincas'&&data.profile.account_role==='veterinario')throw new Error('Solo el propietario puede crear o configurar fincas.');
        const uuid=row?.record_uuid||delivery.recordUuid||crypto.randomUUID();
        const operationId=crypto.randomUUID(),photoOperation=!row&&delivery.photo_upload?crypto.randomUUID():null,client_context=operationContext(connected());
        delivery.operationId=photoOperation||operationId;delivery.relatedOperations=photoOperation?[operationId]:[];
        if(delivery.immediate)for(const id of [operationId,photoOperation].filter(Boolean))interactiveWrites.add(id);
        try{
        await mutate(working=>{
            const current=projected(working);
            if(row&&current[module][uuid]?.version!==row.version)throw new Error('El registro cambió. Revisa los datos actuales antes de guardar.');
            if(module==='reproduccion'){
                if(!working.references.complete_modules?.includes(module))throw new Error('La preparación de Reproducción aún no terminó. Reconecta para completarla.');
                validateReproduction(row,values,current,uuid);
            }else if(module==='actividades'){
                if(!working.references.complete_modules?.includes(module))throw new Error('La copia de Calendario todavía no terminó. Reconecta para completar su preparación.');
                validateActivity(row,values,current);
            }else if(!['ingresos','egresos','perfil'].includes(module))validateLocal(module,row,values,current);
            if(['ingresos','egresos'].includes(module))validateFinancial(module,values,current);
            if(module==='animales'&&(!current.fincas[values.finca_uuid]||current.fincas[values.finca_uuid].deleted))throw new Error('Selecciona una finca disponible.');
            const dependsOn=working.queue.filter(op=>op.record_uuid===uuid||modules[module].parents.some(parent=>op.module===parent.module&&op.record_uuid===values[parent.field]||parent.module==='animales'&&op.module==='reproduccion'&&op.data.crias?.some(c=>c.record_uuid===values[parent.field]))).map(op=>op.operation_uuid);
            working.queue.push({operation_uuid:operationId,record_uuid:uuid,module,type:row?'update':'create',...(row?{base_version:row.version}:{}),data:values,before:row&&structuredClone(row),status:'pending',started:false,dependsOn,client_context,...(delivery.photo_upload&&row?{photo_upload:delivery.photo_upload}:{})});
            if(photoOperation)working.queue.push({operation_uuid:photoOperation,record_uuid:uuid,module:'animales',type:'update',base_version:1,data:{...values,photo_uuid:delivery.photo_upload.photo_uuid},before:{...values,record_uuid:uuid,version:1,deleted:false},status:'pending',started:false,dependsOn:[operationId],client_context,photo_upload:delivery.photo_upload});
        });
        }catch(failure){interactiveWrites.delete(operationId);interactiveWrites.delete(photoOperation);throw failure;}
        if(!delivery.immediate)notice('Guardado en este dispositivo. Pendiente de sincronizar.');
        return uuid;
    }
    async function confirmInteractive(operationId) {
        const expected=actor(),deadline=Date.now()+35000;
        do{
            // Stop waiting as soon as the durable receipt is applied. The pull
            // of unrelated remote changes continues silently in the same run.
            await Promise.race([sync(),new Promise(resolve=>setTimeout(resolve,250))]);await assertActor(expected);
            const operation=data.queue.find(op=>op.operation_uuid===operationId);
            if(!operation)return 'confirmed';
            if(['error','conflict'].includes(operation.status))return 'rejected';
            if(!connected()||syncFailed)return 'pending';
            // Another tab or an already-running pull may own the lease. Share
            // its receipt, never invent a second operation for this submission.
            await new Promise(resolve=>setTimeout(resolve,250));
        }while(Date.now()<deadline);
        return 'pending';
    }
    async function finishWrite(module,uuid,delivery,origin,deleted=false) {
        let result='pending';
        try{
            if(delivery.immediate)result=await confirmInteractive(delivery.operationId);
        }finally{for(const id of [delivery.operationId,...(delivery.relatedOperations||[])])interactiveWrites.delete(id);queueSignature='';renderControls();}
        if(result==='rejected'){
            error('El servidor no confirmó el cambio. Revisa el error o conflicto mostrado; tus valores se conservan.');return;
        }
        if(delivery.immediate&&result!=='confirmed'&&connected()){
            error('No se pudo confirmar el guardado. El envío se conserva con su mismo identificador para reintentar; no vuelvas a crear el registro.');return;
        }
        const destination=deleted?(['ingresos','egresos'].includes(module)?'/finanzas':module==='actividades'?'/calendario':'/'+module):recordPath(module,findRecord(module,uuid)?.id||uuid);
        if(location.href===origin)navigate(destination);else renderRoute(false);
        notice(result==='confirmed'?'Cambio confirmado por el servidor.':'Guardado en este dispositivo. Pendiente de sincronizar.');
        schedule(result==='confirmed'?15000:250);
    }
    async function saveNormalForm(form,module,row) {
        const origin=location.href;
        const values=Object.fromEntries(new FormData(form));
        const version=Number(values.base_version || row?.version || 0);
        if(row&&version&&version!==row.version)throw new Error('El registro cambió desde que abriste la edición. Tus valores siguen en el formulario.');
        for(const field of ['_token','_method','base_version','codigo','operation_uuid','record_uuid','device_uuid'])delete values[field];
        if(module==='perfil'){if(values.email&&values.email!==data.profile.email)throw new Error('Cambiar el correo requiere conexión. Tus datos sensibles no se guardarán en la cola.');const name=values.name;for(const field of Object.keys(values))delete values[field];values.name=name;}
        else if(module!=='fincas'){
            const farm=findRecord('fincas',values.finca_id);
            if(!farm)throw new Error('Selecciona una finca de tu cuenta.');
            values.finca_uuid=farm.record_uuid;delete values.finca_id;
            if(module==='animales'){const p=values.potrero_id&&findRecord('potreros',values.potrero_id);values.potrero_uuid=p?.record_uuid||null;delete values.potrero_id;}
            if(['ingresos','egresos'].includes(module)){const animal=values.animal_id&&findRecord('animales',values.animal_id);values.animal_uuid=animal?.record_uuid||null;delete values.animal_id;if(module==='ingresos'&&values.tipo==='venta_animal'&&animal)values.animal_base_version=animal.version;const health=values.salud_id&&findRecord('salud',values.salud_id);values.salud_uuid=health?.record_uuid||null;delete values.salud_id;}
            if(['produccion','salud'].includes(module)){const animal=findRecord('animales',values.animal_id);if(!animal)throw new Error('Selecciona un animal autorizado.');values.animal_uuid=animal.record_uuid;delete values.animal_id;}
            if(module==='actividades')for(const [field,target]of [['animal_id','animales'],['potrero_id','potreros']]){const parent=values[field]&&findRecord(target,values[field]);if(values[field]&&!parent)throw new Error('La asociación no está disponible en tu cuenta.');values[field.replace('_id','_uuid')]=parent?.record_uuid||null;delete values[field];}
            if(module==='reproduccion'){
                values.sin_servicio_registrado=values.sin_servicio_registrado==='1'||values.sin_servicio_registrado===true;
                for(const field of ['animal','padre']){const parent=values[field+'_id']&&findRecord('animales',values[field+'_id']);if(values[field+'_id']&&!parent)throw new Error('El animal no está disponible en tu cuenta.');values[field+'_uuid']=parent?.record_uuid||null;delete values[field+'_id'];}
                for(const field of Object.keys(values))if(field.startsWith('crias['))delete values[field];
                values.crias=calfValues(form);if(!values.crias.length)delete values.crias;
            }
            for(const [field,value]of Object.entries(values))if(value==='')values[field]=null;
        }else {
            const checkbox=form.querySelector('[name="activa"][type="checkbox"]');
            values.activa=checkbox?checkbox.checked:values.activa===undefined?(row?.activa??true):['1','true','on'].includes(String(values.activa));
        }
        for(const field of ['area','fecha_nacimiento','peso_actual'])if(values[field]==='')values[field]=null;
        const prior=submittedForms.get(form);
        if(prior&&(data.queue.some(op=>op.operation_uuid===prior.operationId)||data.base[module][prior.uuid])){
            interactiveWrites.add(prior.operationId);await finishWrite(module,prior.uuid,{...prior,immediate:connected()},origin);return;
        }
        const recovered=formDrafts.get(form),delivery={immediate:connected(),...(!row&&recovered?{recordUuid:recovered.scope.record_uuid}:{})},photo=module==='animales'&&photoUI.selection(form);
        if(photo?.file){
            delivery.recordUuid=row?.record_uuid||delivery.recordUuid||crypto.randomUUID();
            await persistPhoto({record_uuid:delivery.recordUuid,finca_uuid:values.finca_uuid},photo.keys.photo_uuid,'source',photo.file);
            delivery.photo_upload=photo.keys;if(row)values.photo_uuid=photo.keys.photo_uuid;
        }else if(photo?.remove)values.photo_uuid=null;
        const uuid=await queueValues(module,row,values,delivery);
        if(recovered){consumedDrafts.add(recovered.id);await (await workspaceStore()).protectedDraft({...actor(),generation:vault.generation},recovered.id,null,true);formDrafts.delete(form);volatileDrafts.delete(recovered.id);}
        submittedForms.set(form,{...delivery,uuid});
        await finishWrite(module,uuid,delivery,origin);
    }
    function label(module, uuid) {
        return data.queue.some(op => op.module === module && op.record_uuid === uuid)
            ? 'Guardado en este dispositivo · Pendiente de sincronizar' : 'Sincronizado';
    }
    async function mutate(callback, metadata = {}, expectedRevision = null, guard = null) {
        const expected=guard?.actor || actor();
        return coordinate('bovisoft-workspace-edit', async () => {
          for(let attempt=0;attempt<8;attempt++) {
            await assertActor(expected);
            if(!guard?.allowBlocked&&!accessReady())throw syncError('BOVI_ACCESS_BLOCKED','Los permisos están actualizándose. Tus cambios se conservan.');
            const current = await (await workspaceStore()).workspace(expected.accountId);
            const encryptionKey=current.automaticKey;
            const reusable=data&&key&&vault?.accountId===current.accountId&&vault?.generation===current.generation&&vault?.revision===current.revision&&epoch===expected.epoch;
            const working = reusable?structuredClone(data):await readVault(current,encryptionKey);
            await assertActor(expected);
            if(expectedRevision && current.revision!==expectedRevision){data=working;vault=current;key=encryptionKey;return false;}
            const result = await callback(working);
            if(result===unchanged){await assertActor(expected);if(!reusable){data=working;vault=current;key=encryptionKey;}return false;}
            const saved = await seal(working, encryptionKey, {...current,...metadata,...assetPolicy(working)});
            if(!guard?.allowBlocked&&!accessReady())throw syncError('BOVI_ACCESS_BLOCKED','El acceso cambió durante el guardado.');
            try { await (await workspaceStore()).commitWorkspace(saved, expected.epoch, current.revision, guard?.lease); }
            catch(failure){if(failure.code==='BOVI_REVISION_CHANGED')continue;throw failure;}
            await assertActor(expected);
            data = working; vault = saved;key=encryptionKey;
            if(localView){const path=canonicalPath(location.pathname+location.search);if(path!==location.pathname+location.search)history.replaceState({},'',path);}
            channel?.postMessage({accountId:vault.accountId, revision:vault.revision});
            renderControls(); if(!interactiveWrites.size)renderRoute(false);
            return result;
          }
          throw new Error('Otra pestaña está guardando cambios. Tus datos se conservan; vuelve a intentar.');
        });
    }
    function profileMetadata(delta){
        const p=delta.profile;if(!p||typeof p.name!=='string'||typeof p.email!=='string'||!(p.photo_url===null||typeof p.photo_url==='string'))return null;
        const value={name:p.name,email:p.email,photo_url:p.photo_url};
        if(['propietario','veterinario'].includes(p.account_role))value.account_role=p.account_role;
        for(const field of ['email_verified','google_linked','has_user_password','legacy_email_access'])if(typeof p[field]==='boolean')value[field]=p[field];return value;
    }
    function applyDelta(working, delta, accountId=session?.account_id) {
        applyRemoteChanges(working,delta,accountId);
        const profile=profileMetadata(delta);
        if(profile){const changed=working.profile?.photo_url!==profile.photo_url;working.profile={...working.profile,...profile};if(changed)delete working.profile.photoData;}
        const farmIds=new Set(Object.values(working.base.fincas).map(f=>Number(f.id)));
        working.production=(working.production||[]).filter(r=>farmIds.has(Number(r.finca_id)));
    }
    async function refreshProduction() {
        if(data?.schema>=4)return;
        if(productionRefreshing||!connected()||!key||!session?.production_enabled)return;
        productionRefreshing=true;
        const accountId=vault.accountId,expectedEpoch=epoch;
        const ids=Object.values(data.base.fincas).map(f=>Number(f.id)).sort((a,b)=>a-b);
        try{
            const batches=[];
            for(let offset=0;offset<ids.length;offset+=50){
                const group=ids.slice(offset,offset+50);
                const old=data.productionBatches?.find(batch=>JSON.stringify(batch.ids)===JSON.stringify(group));
                let records=new Map((old?.records||[]).map(r=>[r.record_uuid,r])),cursor=old?.cursor,refs=old?.references;
                if(cursor){try{await api('/changes?cursor='+encodeURIComponent(cursor),null,true);}catch(f){if(f.status===410)cursor=null;else throw f;}}
                if(!cursor){
                    let page=await api('/snapshots',{finca_ids:group,history_days:90,page_size:100},true);
                    const snapshot=page.snapshot_uuid,total=page.total_records;records=new Map();
                    while(true){
                        if(String(page.account_id)!==accountId||page.snapshot_uuid!==snapshot||page.total_records!==total)throw new Error('La cuenta cambió.');
                        for(const row of page.records)records.set(row.record_uuid,row);
                        if(page.complete)break;
                        page=await api(`/snapshots/${snapshot}?page=${page.next_page}`,null,true);
                    }
                    if(records.size!==total)throw new Error('El historial no terminó de actualizarse.');
                    cursor=page.cursor;refs=page.references;
                }
                let delta;
                do{
                    delta=await api('/changes?cursor='+encodeURIComponent(cursor),null,true);
                    if(String(delta.account_id)!==accountId)throw new Error('La cuenta cambió.');
                    for(const change of delta.changes){if(change.action==='remove')records.delete(change.record_uuid);else records.set(change.record.record_uuid,change.record);}
                    const valid=new Set(delta.valid_record_uuids);for(const uuid of records.keys())if(!valid.has(uuid))records.delete(uuid);
                    cursor=delta.cursor;refs=delta.references;
                }while(delta.has_more);
                batches.push({ids:group,cursor,records:[...records.values()],references:refs});
            }
            if(!key||vault.accountId!==accountId||epoch!==expectedEpoch)return;
            const currentIds=Object.values(data.base.fincas).map(f=>Number(f.id)).sort((a,b)=>a-b);
            if(JSON.stringify(ids)!==JSON.stringify(currentIds))return;
            await mutate(working=>{
                working.productionBatches=batches;working.production=batches.flatMap(b=>b.records);
                working.productionReferences={fincas:[...new Map(batches.flatMap(b=>b.references.fincas).map(r=>[r.id,r])).values()],animales:[...new Map(batches.flatMap(b=>b.references.animales).map(r=>[r.id,r])).values()]};
            });
        }catch(failure){if(location.pathname==='/produccion')error('No se pudo actualizar el historial de Producción. Los datos anteriores se conservan y se reintentará.');}
        finally{productionRefreshing=false;}
    }
    async function refreshShell() {
        if (!key || !connected()) return;
        const expected=actor();
        // Public shell checks survive document navigation, never authentication.
        let checked;try{checked=JSON.parse(sessionStorage.getItem('bovi-shell-check-v1'));}catch{}
        const age=Date.now()-(checked?.at||0);
        if(checked?.version===vault.shellVersion&&age>=0&&age<60000&&await workerCall({type:'CHECK_SHELL',version:vault.shellVersion}))return;
        const response=await fetch('/offline/asset-manifest',{cache:'no-store',headers:{Accept:'application/json'}});
        if (!response.ok) throw new Error('No se pudo actualizar la interfaz. La copia anterior y los pendientes se conservan.');
        const manifest=await response.json();
        await assertActor(expected);
        const remember=()=>{try{sessionStorage.setItem('bovi-shell-check-v1',JSON.stringify({version:manifest.version,at:Date.now()}));}catch{}};
        if (manifest.version===vault.shellVersion && await workerCall({type:'CHECK_SHELL',version:manifest.version})){remember();return;}
        await workerCall({type:'PREPARE_SHELL',manifest:{...manifest,automaticMode:true}});
        const views=await nativeViews();
        await mutate(working=>{working.views=views;}, {shellVersion:manifest.version},null,{actor:expected});
        remember();
    }
    async function automaticDownload() {
        if (preparing || !connected() || !session?.account_id || !session.workspace_enabled) return;
        preparing = true;
        try {
            const security = await (await workspaceStore()).security();
            const accountId = String(session.account_id);
            if (security.accountId !== accountId || security.pendingLogout) return;
            const initial = await (await workspaceStore()).workspace(accountId);
            const previous = initial && await readVault(initial);
            const generation=initial?.generation||crypto.randomUUID();
            const response = await fetch('/offline/asset-manifest',{cache:'no-store',headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error('No se pudo guardar la interfaz. Se reintentará automáticamente.');
            const manifest = await response.json();
            await workerCall({type:'PREPARE_SHELL',manifest:{...manifest,automaticMode:true}});
            const expected={accountId,epoch:security.epoch};
            if(!pendingDownload||!sameActor(pendingDownload.actor,expected))pendingDownload={actor:expected,first:await downloadApi('/snapshots',{format:'catalog-chunks-v1'},expected),parts:[]};
            let snapshot = await assembleSnapshot(pendingDownload.first,path=>downloadApi(path,null,expected),accountId,pendingDownload);
            const id = snapshot.snapshot_uuid, total = snapshot.total_records;
            const base = Object.fromEntries(Object.keys(modules).map(m=>[m,{}])); let seen = 0;
            while (true) {
                if (String(snapshot.account_id) !== accountId || snapshot.snapshot_uuid !== id || snapshot.total_records !== total) throw new Error('La cuenta cambió durante la actualización.');
                for (const row of snapshot.records) {
                    if (!base[row.module] || base[row.module][row.record_uuid]) throw new Error('La actualización contiene páginas repetidas.');
                    base[row.module][row.record_uuid] = row; seen++;
                }
                if (snapshot.complete) break;
                snapshot = await downloadApi(`/snapshots/${id}?page=${snapshot.next_page}`,null,expected);
            }
            if (seen !== total || !snapshot.cursor) throw new Error('La actualización no terminó. Se reintentará automáticamente.');
            const views=await nativeViews(),profile=await accountProfile();
            const working = {schema:6,deviceUuid:previous?.deviceUuid || crypto.randomUUID(),base,queue:previous?.queue || [],archive:previous?.archive || [],
                views,profile,quarantine:previous?.quarantine||{},quarantinedArchives:previous?.quarantinedArchives||{},
                removals:Object.fromEntries(Object.keys(modules).map(m=>[m,structuredClone(previous?.removals?.[m]||{})])),
                pages:previous?.pages || {},references:snapshot.references,cursor:snapshot.cursor,production:previous?.production || [],productionReferences:previous?.productionReferences,productionBatches:previous?.productionBatches||[],productionDays:90,lastSync:previous?.lastSync || null};
            for(const module of Object.keys(modules)){
                for(const uuid of Object.keys(previous?.base?.[module]||{}))if(!base[module][uuid])working.removals[module][uuid]=true;
                for(const op of working.queue)if(op.module===module&&op.started&&!base[module][op.record_uuid])working.removals[module][op.record_uuid]=true;
                for(const uuid of Object.keys(base[module]))delete working.removals[module][uuid];
            }
            if(profile.account_role==='veterinario'){
                const access=snapshot.access;if(!access)throw new Error('Falta el manifiesto de acceso de tus fincas. La copia anterior se conserva.');
                const valid=Object.fromEntries(Object.entries(base).map(([module,rows])=>[module,Object.keys(rows)]));
                const codec=initial?quarantineCodec(initial.automaticKey,accountId,initial.generation):null;
                if(!codec&&working.queue.length)throw new Error('Falta la clave de los pendientes anteriores.');
                await applyAccess(working,{account_id:accountId,access,valid},accountId,codec||{seal:()=>{throw new Error('No hay clave de cuarentena.');}});
            }
            let delta;
            do { delta = await api('/changes?cursor='+encodeURIComponent(working.cursor));
                if (String(delta.account_id) !== accountId) throw new Error('La cuenta cambió.');
                if(delta.reset_required){if(collaborative())beginAccess(delta);throw Object.assign(new Error('Las asignaciones cambiaron durante la descarga. Reintentaremos con los permisos actuales.'),{status:409});}
                if(profile.account_role==='veterinario')await applyAccess(working,delta,accountId,initial?quarantineCodec(initial.automaticKey,accountId,generation):{seal:()=>{throw new Error('Falta la clave anterior.');}});
                applyDelta(working,delta);
            } while (delta.has_more);
            const confirmed = await (await workspaceStore()).security();
            if (confirmed.epoch !== security.epoch || confirmed.accountId !== accountId || confirmed.pendingLogout) return;
            const meta = {accountId,generation,preparedAt:Date.now(),serverOffset:0,shellVersion:manifest.version};
            working.accessReset=false;Object.assign(meta,assetPolicy(working));
            let downloadNonce;
            if(profile.account_role==='veterinario'){
                if(collaborative()){captureDrafts();await saveDrafts();}
                downloadNonce=accessFence(accountId).block(generation,working.access);accessBlocked=true;
                meta.collaborative=true;
            }
            const saved = initial ? await seal(working,initial.automaticKey,{...initial,...meta}) : (await createAutomaticVault(working,meta)).envelope;
            await (await workspaceStore()).commitWorkspace(saved,security.epoch,initial?.revision || null);
            pendingDownload=null;
            await restore();
            if(downloadNonce){await releaseAccess(downloadNonce);localView=true;renderRoute(true);}
            await cacheCurrentPage();
            if (shell) renderRoute(true);
            navigator.storage?.persist?.().catch(()=>{});
        } catch (failure) {
            if(collaborative()&&(failure.status===409||accessBlocked)){
                if(!accessBlocked&&data.access){try{beginAccess({account_id:vault.accountId,access:data.access,valid:data.accessValid});}catch{shieldAccess();}}
                shieldAccess('No se pudo confirmar el acceso actualizado. Reconecta y revisa el espacio disponible; los pendientes anteriores siguen protegidos.');
                saveDrafts().catch(()=>{});
            }
            if(failure.code==='BOVI_SNAPSHOT_INVALID'||failure instanceof SyntaxError||[400,401,403,404,409,410,422].includes(failure.status))pendingDownload=null;
            if (!navigator.onLine || failure instanceof TypeError) connectionLost = true;
            if(connected())error('No se pudo completar la actualización offline. La copia anterior y los pendientes se conservan. '+(failure.message||''));
            if (!data && !connected()) error('La conexión se interrumpió antes de completar la copia local. Los datos guardados anteriormente se conservan.');
        } finally {
            preparing = false; indicator();
            if(data)schedule(pendingDownload?5000:500);
            else if(navigator.onLine){clearTimeout(syncTimer);syncTimer=setTimeout(()=>{connectionLost=false;boot().catch(f=>error(f.message));},5000);}
        }
    }
    function renderControls() {
        indicator();
        if(!accessReady()){feedback();return;}
        if(data&&key)window.dispatchEvent(new Event('bovi:search-refresh'));
        const model=data&&(data.base?.perfil||data.references.alert_rules)?projected():null;
        if(data?.base?.perfil){const profile=Object.values(model.perfil)[0];if(profile)applyProfile({...data.profile,name:profile.name});}
        if(data?.references.alert_rules){const rows=alerts(model,data.references.alert_rules),urgent=rows.filter(r=>['critico','urgente'].includes(r.nivel)).length,badge=$('badge-campanita');if(badge){badge.textContent=urgent>9?'9+':String(urgent);badge.classList.toggle('hidden',!urgent);}if(rows!==bellRows){hydrateBell(rows);bellRows=rows;window.dispatchEvent(new Event('bovi:alerts-ready'));}}
        if (!data || !key || !$('offline-changes')) return;
        const signature = JSON.stringify(data.queue);
        if (queueSignature !== signature) {
            $('offline-changes').innerHTML = data.queue.filter(op=>op.status==='blocked'||op.type==='delete'&&!op.started&&!interactiveWrites.has(op.operation_uuid) || ['conflict','error'].includes(op.status)).map(op=>{
                if(op.status==='blocked')return `<article class="bg-white text-gray-800 rounded-xl p-4"><p class="font-bold">Cambio bloqueado por acceso o registro no disponible.</p><p>El original permanece cifrado y no se enviará. Pide al propietario revisar el acceso o restaurar el registro.</p>${button('Revisar acceso recuperado','data-resume-authorized="true"',true)}</article>`;
                const current = serverRecord(op);
                const failed = ['conflict','error'].includes(op.status);
                const details = op.result?.errors ? Object.values(op.result.errors).flat().join(' ') : op.result?.error || '';
                return `<article class="bg-white text-gray-800 rounded-xl p-4 shadow-lg" data-operation="${esc(op.operation_uuid)}"><p class="font-semibold">${esc(op.data.nombre || op.before?.nombre || (op.module==='fincas'?'Finca':'Animal'))}: ${failed ? op.status==='conflict'?'El registro cambió en otro dispositivo.':'No se pudo sincronizar el cambio.' : 'Eliminación pendiente.'}</p>
                    ${!failed ? button('Deshacer eliminación',`data-undo="${op.operation_uuid}"`,true) : `<p class="mt-2 text-red-800">${esc(details)} Tus cambios se conservan.</p><details class="mt-3"><summary class="cursor-pointer font-semibold">Revisar conflicto</summary><div class="grid sm:grid-cols-3 gap-4 mt-3">${[['Al editar',op.before],['Tus cambios',projected()[op.module][op.record_uuid]],['Servidor',current]].map(([title,row])=>`<div class="min-w-0"><h3 class="font-bold">${title}</h3>${comparison(row)}</div>`).join('')}</div><div class="flex flex-wrap gap-3 mt-4">${button('Usar versión del servidor',`data-resolve="remote" data-id="${op.operation_uuid}"`,true)}${current&&!current.deleted&&op.type!=='create'?button('Conservar mis cambios revisados',`data-resolve="local" data-id="${op.operation_uuid}"`):button('Crear como registro nuevo',`data-resolve="copy" data-id="${op.operation_uuid}"`)}</div></details>`}</article>`;
            }).join('');
            queueSignature = signature;
        }
        if(collaborative()&&Object.keys(data.quarantinedArchives||{}).length&&!$('offline-changes').querySelector('[data-recover-archives]')){const b=document.createElement('button');b.type='button';b.dataset.recoverArchives='true';b.className='bg-white text-red-800 rounded-xl p-4 font-bold underline';b.textContent='Recuperar comparaciones con acceso disponible';$('offline-changes').append(b);}
        const archive=JSON.stringify(data.archive||[]);
        if(archiveSignature!==archive||!$('offline-changes').querySelector('[data-comparison-history]')){
            $('offline-changes').querySelector('[data-comparison-history]')?.remove();
            if(data.archive?.length){const box=document.createElement('details');box.dataset.comparisonHistory='true';box.className='bg-white text-gray-800 rounded-xl p-4';box.innerHTML='<summary class="cursor-pointer font-bold">Comparaciones conservadas</summary>'+data.archive.map(entry=>`<article class="mt-4"><p class="font-semibold">Decisión: ${esc(entry.decision)}</p><div class="grid gap-4 sm:grid-cols-2"><div><h3 class="font-bold">Tus cambios</h3>${comparison(entry.draft)}</div><div><h3 class="font-bold">Servidor al revisar</h3>${comparison(entry.remote)}</div></div></article>`).join('');$('offline-changes').append(box);}
            archiveSignature=archive;
        }
        feedback();
        refreshDraftControls();
    }
    function navigate(path) { localView = true; path = canonicalPath(path); history.pushState({}, '', path); editing = null; renderRoute(true); window.scrollTo(0,0); }
    function renderRoute(force) {
        if(!accessReady()){shieldAccess();return;}
        if (!data || !key || !active || !localView && !shell) return;
        if(data.schema<4&&/^\/(potreros|produccion|salud|finanzas|perfil|alertas|reportes)/.test(location.pathname)){error('La ampliación de la copia local aún no terminó. Se completará automáticamente al reconectar.');return;}
        const nested=location.pathname.match(/^\/fincas\/([^/]+)\/potreros$/);
        const historyRoute=location.pathname.match(/^\/(produccion|salud)\/animal\/([^/]+)$/);
        const match=routeInfo(location.pathname)||(historyRoute?[historyRoute[0],historyRoute[1],'animal',null]:(nested?'/potreros':location.pathname).match(/^\/(fincas|animales|potreros|produccion|salud|reproduccion)(?:\/([^/]+))?(?:\/(edit))?$/));
        if (match && data.views) {
            const [,module,id,edit]=match, model=projected();
            const row=module==='perfil'?Object.values(model.perfil)[0]:id&&id!=='create'?findRecord(module,id):null;
            let kind=!id?'index':id==='create'?'create':edit?'edit':'show';
            if(module==='fincas'&&collaborative()&&['create','edit'].includes(kind)){notice('Solo el propietario puede crear o configurar fincas.');history.replaceState({},'','/fincas');return renderRoute(true);}
            if(historyRoute)kind='por_animal';
            if(module==='salud'&&['preventivo','clinico','reproductivo','seguimiento'].includes(id))kind=id;
            if (['show','edit'].includes(kind)&&(!row||row.deleted)) {
                notice('El registro ya no está disponible. Los cambios pendientes se conservan.');
                history.replaceState({},'', '/'+module);return renderRoute(true);
            }
            const rows=Object.values(model[module]).filter(r=>!r.deleted);
            if(kind==='index'&&!rows.length&&module!=='salud')kind='index-empty';
            if(kind==='create'&&module==='animales'&&!Object.values(model.fincas).some(f=>!f.deleted&&f.activa))kind='create-empty';
            const html=data.views[module]?.[kind];
            if (html) {
                const doc=new DOMParser().parseFromString(html,'text/html');
                const page=extractPage(doc,location.pathname+location.search);
                if(page){
                    page.uuid=row?.record_uuid||'';page.module=module;
                    page.title=row?.nombre||row?.codigo||(module==='fincas'?'Mis Fincas':'Ganado');
                    const container=doc.querySelector('main');
                    const farm=module==='fincas'?row:model.fincas[row?.finca_uuid];
                    container.querySelectorAll('a[href],form[action]').forEach(node=>{
                        const attribute=node.tagName==='A'?'href':'action',url=new URL(node.getAttribute(attribute),location.origin);
                        if(url.origin!==location.origin)return;
                        if(row)url.pathname=url.pathname.replace(recordPath(module,0),recordPath(module,row.id||row.record_uuid));
                        if(farm)url.pathname=url.pathname.replace('/fincas/0','/fincas/'+(farm.id||farm.record_uuid));
                        const animal=module==='animales'?row:model.animales[row?.animal_uuid];
                        if(animal&&url.searchParams.get('animal_id')==='0')url.searchParams.set('animal_id',animal.id||animal.record_uuid);
                        if(farm&&url.searchParams.get('finca')==='0')url.searchParams.set('finca',farm.id||farm.record_uuid);
                        node.setAttribute(attribute,url.pathname+url.search);
                    });
                    page.html=extractPage(doc,page.path).html;
                    if(renderCachedPage(force,page))return;
                }
            }
        }
        if(/^\/reportes\/(preview|descargar)\//.test(location.pathname)){renderReport(main,projected(),data,location.href);return;}
        const screen=location.pathname.slice(1);
        if(['finanzas','alertas','reportes'].includes(screen)&&data.views[screen]){
            const kind=screen==='alertas'&&!alerts(projected(),data.references.alert_rules).length?'index-empty':'index';
            const doc=new DOMParser().parseFromString(data.views[screen][kind],'text/html'),page=extractPage(doc,location.href);page.module=screen;
            if(renderCachedPage(force,page))return;
        }
        if(renderCachedPage(force))return;
        main.innerHTML='<div class="glass-effect p-6 rounded-xl"><p>Esta pantalla todavía necesita conexión. Los datos y cambios guardados se conservan.</p><a href="/dashboard" class="text-red-800 underline">Volver al dashboard</a></div>';
    }
    async function remove(module, uuid) {
        if(module==='fincas'&&data.profile.account_role==='veterinario')throw new Error('Solo el propietario puede eliminar fincas.');
        const origin=location.href;
        const previous=data.queue.find(op=>op.module===module&&op.record_uuid===uuid&&op.type==='delete');
        if(previous){const delivery={immediate:connected(),operationId:previous.operation_uuid};if(delivery.immediate)interactiveWrites.add(delivery.operationId);await finishWrite(module,uuid,delivery,origin,true);return;}
        const delivery={immediate:connected(),operationId:crypto.randomUUID()};
        if(delivery.immediate)interactiveWrites.add(delivery.operationId);
        try{
        await mutate(working => {
            const current = projected(working), record = current[module][uuid];
            if (!record || record.deleted) throw new Error('Este registro ya no está disponible.');
            if(module==='potreros'&&Object.values(current.animales).some(a=>!a.deleted&&(a.potrero_uuid===uuid||a.potrero_id&&a.potrero_id===record.id)))throw new Error('Reasigna primero los animales de este potrero.');
            if(module==='salud'&&record.egreso_vinculado)throw new Error('Revisa el egreso vinculado en Finanzas con conexión antes de eliminar el evento.');
            if(module==='reproduccion'&&record.crias?.length)throw new Error('El parto tiene crías vinculadas. Conserva su trazabilidad y corrige sus observaciones.');
            if (module === 'fincas' && (Object.values(current.animales).some(a => a.finca_uuid === uuid && !a.deleted) || Object.values(current.potreros).some(p => !p.deleted&&p.finca_uuid === uuid))) throw new Error('Mueve o elimina primero los animales y potreros de esta finca.');
            const dependencies = working.queue.filter(op => op.record_uuid === uuid || modules[op.module].parents.some(parent=>parent.module===module&&(op.data[parent.field]===uuid||op.before?.[parent.field]===uuid))).map(op => op.operation_uuid);
            working.queue.push({operation_uuid:delivery.operationId, record_uuid:uuid, module, type:'delete', base_version:record.version,
                data:{}, before:record, status:'pending', started:false, dependsOn:dependencies,client_context:operationContext(connected())});
        });
        }catch(failure){interactiveWrites.delete(delivery.operationId);throw failure;}
        await finishWrite(module,uuid,delivery,origin,true);
    }
    async function undo(id) {
        await mutate(working => {
            const op = working.queue.find(op => op.operation_uuid === id);
            if (!op || op.type !== 'delete' || op.started) throw new Error('El envío ya comenzó. No se puede deshacer esta eliminación desde la cola.');
            working.queue = working.queue.filter(op => op.operation_uuid !== id);
        });
        renderRoute(false);
    }
    async function resolve(id, choice) {
        await mutate(working => {
            const op = working.queue.find(op => op.operation_uuid === id);
            if (!op || !['conflict','error'].includes(op.status)) throw new Error('El conflicto ya se resolvió o cambió en otra pestaña.');
            const affected = working.queue.filter(other => other.module === op.module && other.record_uuid === op.record_uuid);
            if (affected.some(other => other.started && other.status === 'sending')) throw new Error('Hay un envío sin confirmar. Reinténtalo antes de resolver.');
            const draft = projected(working)[op.module][op.record_uuid];
            const current = serverRecord(op,working);
            working.archive.push({at:Date.now(), decision:choice, operations:affected, draft, remote:current});
            working.queue = working.queue.filter(other => !affected.includes(other));
            for (const other of working.queue) other.dependsOn = other.dependsOn.filter(dep => !affected.some(old => old.operation_uuid === dep));
            if (current && !current.deleted) working.base[op.module][op.record_uuid] = current;
            else delete working.base[op.module][op.record_uuid];
            if (choice !== 'remote') {
                if (choice === 'local' && (!current || current.deleted)) throw new Error('El registro fue eliminado en el servidor. Créalo como nuevo para conservar tu borrador.');
                const uuid = choice === 'copy' ? crypto.randomUUID() : op.record_uuid;
                const values = {...draft};if(op.module==='ingresos'&&values.tipo==='venta_animal')values.animal_base_version=projected(working).animales[values.animal_uuid]?.version;
                for (const field of ['id','record_uuid','version','codigo','deleted','module','venta_registrada']) delete values[field];
                const type = choice === 'copy' ? 'create' : draft.deleted ? 'delete' : 'update';
                if(op.module==='animales'&&choice==='copy'&&values.photo_uuid)throw new Error('La fotografía pertenece al animal original. Crea primero el nuevo animal y selecciona su imagen desde la ficha; el borrador anterior se conserva.');
                const photoUpload=affected.find(candidate=>candidate.photo_upload?.photo_uuid===values.photo_uuid)?.photo_upload;
                working.queue.push({operation_uuid:crypto.randomUUID(), record_uuid:uuid, module:op.module, type,
                    client_context:operationContext(connected()),
                    ...(type === 'create' ? {} : {base_version:current.version}), data:type === 'delete' ? {} : values,
                    ...(photoUpload?{photo_upload:photoUpload}:{}),
                    before:current, status:'pending', started:false, dependsOn:working.queue.filter(parent=>modules[op.module].parents.some(ref=>parent.module===ref.module&&parent.record_uuid===values[ref.field])).map(parent=>parent.operation_uuid)});
            }
        });
        renderRoute(true); schedule(250);
    }
    function schedule(delay = 15000) {
        clearTimeout(syncTimer);
        if (!data || !key || preparing || !navigator.onLine) return;
        const scheduledActor=actor();
        syncTimer = setTimeout(async () => {
            try {
                await assertActor(scheduledActor);
                // A failed request need not generate a browser "online" event.
                // Probe the session again so an interrupted response cannot stall the queue.
                if (connectionLost) {
                    const verified = await identity();
                    await assertActor(scheduledActor);
                    if(String(verified.account_id)!==scheduledActor.accountId)throw syncError('BOVI_RUN_SUPERSEDED','La cuenta cambió.');
                    session = verified;
                    connectionLost = false;
                    indicator();
                }
                if(pendingDownload){await automaticDownload();if(pendingDownload)return;}
                await sync();
            } catch (failure) {
                if(!sameActor(actor(),scheduledActor)||failure.code==='BOVI_RUN_SUPERSEDED')return;
                if ([401,419].includes(failure.status)) lock('La sesión venció. Inicia sesión con Internet. Los pendientes de tu cuenta se conservan.');
                else if (key) {error('No se pudo recuperar la conexión. Tus cambios se conservan.');schedule(Math.min(30000,Math.max(delay*2,2000)));}
            }
        }, delay);
    }
    function sync() {
        if(syncPromise)return syncPromise;
        syncPromise=performSync().finally(()=>{syncPromise=null;});return syncPromise;
    }
    async function performSync() {
        if (syncing || preparing || !key || !data || !connected()) return;
        if(!accessReady()){await automaticDownload();return;}
        if(data.schema<4){await automaticDownload();if(data?.schema<4||!data||!key)return;}
        syncing = true;
        const run=actor();let leader,busy=false,needsSnapshot=false;
        const change=(callback,revision=null,allowBlocked=false)=>mutate(callback,{},revision,{actor:run,lease:leader.token,allowBlocked});
        try {
            await coordinate('bovisoft-workspace-sync', async () => {
                await assertActor(run);
                leader=await leadership(await workspaceStore(),run,senderId);
                if(!leader){busy=true;return;}
                let writeSession=false;
                const verifySession=async()=>{
                const verified=await leader.request(signal=>identity(signal));
                if(verified.account_id===null)throw Object.assign(new Error('La sesión venció.'),{status:401});
                await assertActor(run);
                if(String(verified.account_id)!==run.accountId)throw syncError('BOVI_RUN_SUPERSEDED','La cuenta cambió.');
                session=verified;
                profileCheckedAt=Date.now();writeSession=true;
                if(JSON.stringify({...data.profile,...verified.profile})!==JSON.stringify(data.profile))await change(working=>{const profile={...working.profile,...verified.profile};if(JSON.stringify(profile)===JSON.stringify(working.profile))return unchanged;if(profile.photo_url!==working.profile.photo_url)delete profile.photoData;working.profile=profile;});
                };
                if(nextOperation(data)||Date.now()-profileCheckedAt>60000)await verifySession();
                if(data.profile.account_role==='veterinario'){
                    if(!writeSession)await verifySession();
                    if(!data.cursor){needsSnapshot=true;return;}
                    const accessDelta=await leader.request(signal=>api('/changes?cursor='+encodeURIComponent(data.cursor),null,false,signal));
                    if(!accessDelta.reset_required)validateDelta(accessDelta,run.accountId);
                    const barrier=accessDelta.reset_required||JSON.stringify(data.access)!==JSON.stringify(accessDelta.access)||Object.entries(data.base).some(([m,rows])=>Object.keys(rows).some(id=>!accessDelta.valid[m]?.includes(id)));
                    const nonce=barrier?beginAccess(accessDelta):null;if(barrier)await saveDrafts();
                    await change(async working=>{
                        await applyAccess(working,accessDelta,run.accountId,quarantineCodec(key,run.accountId,vault.generation));
                        if(accessDelta.reset_required){working.cursor=null;working.accessReset=true;}else applyDelta(working,accessDelta,run.accountId);
                    },null,true);
                    if(nonce&&!accessDelta.reset_required){await releaseAccess(nonce);localView=true;renderRoute(true);}
                    if(accessDelta.reset_required){needsSnapshot=true;localView=true;window.dispatchEvent(new Event('bovi:access'));renderRoute(true);error('Tus asignaciones cambiaron. Se retiraron los datos no autorizados; el catálogo se está actualizando y puede estar incompleto. Los pendientes se conservan.');return;}
                }
                const device=data.deviceUuid;
                renderControls();
                const waitingForParents=new Set();
                while (key && connected()) {
                    await leader.check();await assertActor(run);
                    if(!nextOperation(data))break;
                    if(!writeSession)await verifySession();
                    let sending;
                    await change(working => {
                        const op=nextOperation(working);
                        if(!op)return unchanged;
                        if(op.type!=='delete'&&missingParents(working,op)){waitingForParents.add(op.operation_uuid);return unchanged;}
                        sending=prepareOperation(op);
                    });
                    if(!sending)break;
                    uploading=!interactiveWrites.has(sending.operation_uuid);indicator();
                    if(sending.photo_upload&&!sending.photo_upload.ready){
                        try{
                            const row={record_uuid:sending.record_uuid,photo_uuid:sending.photo_upload.photo_uuid};
                            const file=await localPhoto(row,'source');
                            if(!file)throw Object.assign(new Error('No se encontró la fotografía pendiente. Se conserva la operación para revisión.'),{code:'BOVI_ASSET_MISSING'});
                            await leader.request(signal=>uploadAnimalPhoto(row,sending.photo_upload,file,signal));
                            await assertActor(run);
                            await change(working=>{const op=working.queue.find(op=>op.operation_uuid===sending.operation_uuid);if(op)op.photo_upload.ready=true;});
                        }catch(failure){
                            if([404,409,422].includes(failure.status)||failure.code==='BOVI_ASSET_MISSING'){
                                await change(working=>{const op=working.queue.find(op=>op.operation_uuid===sending.operation_uuid);if(op){op.status='error';op.result={error:failure.message};}});continue;
                            }
                            throw failure;
                        }
                    }
                    const result=await leader.request(signal=>api('/operations',{
                        account_id:Number(run.accountId),device_uuid:device,operation:sending.wire,
                        ...(sending.client_context?{client_context:sending.client_context}:{}),
                    },false,signal));
                    await assertActor(run);
                    await change(working=>acknowledge(working,sending,result,run.accountId));
                }
                uploading=false;indicator();
                let delta;
                do {
                    await assertActor(run);
                    const revision=vault.revision,cursor=data.cursor;
                    delta=await leader.request(signal=>api('/changes?cursor='+encodeURIComponent(cursor),null,false,signal));
                    await assertActor(run);
                    if(data.profile.account_role==='veterinario'&&delta.reset_required){
                        beginAccess(delta);await saveDrafts();
                        await change(async working=>{await applyAccess(working,delta,run.accountId,quarantineCodec(key,run.accountId,vault.generation));working.cursor=null;working.accessReset=true;},null,true);
                        needsSnapshot=true;localView=true;window.dispatchEvent(new Event('bovi:access'));renderRoute(true);return;
                    }
                    let idle=false;
                    let pullNonce=null;
                    if(collaborative()&&(JSON.stringify(data.access)!==JSON.stringify(delta.access)||Object.entries(data.base).some(([m,rows])=>Object.keys(rows).some(id=>!delta.valid[m]?.includes(id))))){pullNonce=beginAccess(delta);await saveDrafts();}
                    const applied=await change(async working=>{
                        if(sameDownloadState(working,delta,run.accountId,profileMetadata(delta))&&working.lastSync&&Date.now()+vault.serverOffset-working.lastSync<60000){idle=true;return unchanged;}
                        if(working.profile.account_role==='veterinario')await applyAccess(working,delta,run.accountId,quarantineCodec(key,run.accountId,vault.generation));
                        applyDelta(working,delta,run.accountId);if(!delta.has_more)working.lastSync=Date.now()+vault.serverOffset;return true;
                    },revision,!!pullNonce);
                    if(pullNonce&&applied){await releaseAccess(pullNonce);localView=true;renderRoute(true);}
                    if(!applied&&!idle){delta={has_more:true};continue;}
                    if(profileMetadata(delta))profileCheckedAt=Date.now();
                    if(interactiveWrites.size)continue;
                    if(delta.changes.length && /^\/(dashboard|fincas|animales|potreros|produccion|salud|finanzas|perfil|alertas|reportes|calendario|reproduccion)(\/|$)/.test(location.pathname)){
                        if(location.pathname==='/perfil'&&!localView&&!shell){hydrateProfile();continue;}
                        if(location.pathname==='/dashboard'){hydrateCollection('/dashboard');continue;}
                        const form=main.querySelector('form'), nativeEdit=!localView&&!shell&&/\/edit$/.test(location.pathname);
                        if(nativeEdit){
                            // Keep online form listeners and map instances alive. A dirty
                            // form retains its original version and is never silently rebased.
                            const module=location.pathname.split('/')[1],row=findRecord(module,location.pathname.split('/')[2]);
                            if(row&&!dirtyForms.has(form)){if(['potreros','produccion','salud'].includes(module))hydrateModule(main,module,row,projected(),data.views,location.pathname+location.search);else hydrateFields(row);hydrateNormalForm(row,module);}
                        }else{localView=true;renderRoute(false);}
                    }
                } while(delta.has_more);
                if(waitingForParents.size)await change(working=>{
                    for(const op of working.queue)if(waitingForParents.has(op.operation_uuid)&&missingParents(working,op)){
                        op.status='error';op.result={error:'La referencia dejó de estar disponible. Tus cambios se conservan.'};
                    }
                });
                retry=1000;syncFailed=false;error();renderControls();
            });
        } catch(failure) {
            // Never apply an older account's response or error to the current account.
            if(!sameActor(actor(),run)||['BOVI_RUN_SUPERSEDED','BOVI_SYNC_LEASE_LOST'].includes(failure.code))return;
            syncFailed=true;
            if([401,419].includes(failure.status))lock('La sesión venció. Inicia sesión con Internet. Los pendientes de tu cuenta se conservan.');
            else {
                if(!navigator.onLine||failure instanceof TypeError||failure.code==='BOVI_REQUEST_TIMEOUT')connectionLost=true;
                error('No se pudieron sincronizar todos los cambios. Se conservan y se reintentará automáticamente.');
                if(key)renderControls();
                retry=backoffMs(retry,failure.delay||0);
                if(leader)await leader.defer(retry).catch(()=>{});
                if([410,422].includes(failure.status))automaticDownload();
            }
        } finally {
            if(leader)await leader.close().catch(()=>{});
            syncing=false;uploading=false;indicator();
            const current=sameActor(actor(),run);
            schedule(!current?0:syncFailed?retry:busy?2000:data?.queue.some(op=>op.status==='pending')?1000:15000);
            if(current&&key&&connected())refreshProduction();
            if(needsSnapshot&&current&&key)await automaticDownload();
        }
    }
    document.addEventListener('input',event=>{if(event.target.form){dirtyForms.add(event.target.form);if(collaborative()&&accessReady()){captureDrafts();clearTimeout(draftTimer);draftTimer=setTimeout(()=>saveDrafts().catch(f=>error('No se pudo guardar el borrador: '+f.message)),500);}}});
    document.addEventListener('change',event=>{if(event.target.matches('[data-photo-input]')&&collaborative()&&accessReady())setTimeout(()=>{captureDrafts();saveDrafts().catch(f=>error('No se pudo guardar el borrador de fotografía: '+f.message));},0);});
    window.addEventListener('bovi:flush-drafts',event=>{if(collaborative()&&key){captureDrafts();event.detail.tasks.push(saveDrafts());}});
    document.addEventListener('submit',event=>{
        const form = event.target, action = new URL(form.action,location.href);
        if(form.method.toUpperCase()==='GET'){
            if(!connected()||localView){event.preventDefault();event.stopImmediatePropagation();navigate(action.pathname+'?'+new URLSearchParams(new FormData(form)));}
            return;
        }
        const match = routeInfo(action.pathname)||action.pathname.match(/^\/(fincas|animales|potreros|produccion|salud|reproduccion)(?:\/([^/]+))?$/);
        if(!match&&!connected()&&action.pathname!=='/logout'&&form.method.toUpperCase()!=='GET'){
            event.preventDefault();event.stopImmediatePropagation();error('Este módulo todavía necesita conexión para guardar. Los valores del formulario se conservan.');return;
        }
        if(!data&&connected()&&match?.[1]==='animales'&&photoUI.selection(form)){event.preventDefault();event.stopImmediatePropagation();error('Espera a que termine el guardado automático antes de confirmar la fotografía. Tu selección se conserva.');return;}
        if (!match || (!data && connected())) return;
        const record = match[1]==='perfil'?Object.values(projected().perfil)[0]:match[2] && findRecord(match[1],match[2]);
        event.preventDefault(); event.stopImmediatePropagation();
        if(busyForms.has(form))return;
        if(form.hasAttribute('onsubmit')&&String(new FormData(form).get('_method')).toUpperCase()==='DELETE'&&!confirm('¿Confirmas la eliminación de este registro?'))return;
        busyForms.add(form);
        const submit=event.submitter||form.querySelector('[type=submit]'),caption=submit?.innerHTML;
        if(submit){submit.disabled=true;submit.textContent=connected()?'Guardando…':'Guardando en este dispositivo…';}
        (async()=>{
            await bootPromise;
            if (!key || !data) throw new Error('Todavía no se completó el guardado automático de estos datos. La pantalla y los valores del formulario se conservan.');
            const method = (new FormData(form).get('_method') || form.method).toUpperCase();
            if(method==='DELETE') { if(!record) throw new Error('El registro no está disponible.'); await remove(match[1],record.record_uuid); }
            else await saveNormalForm(form,match[1],record);
        })().catch(f=>error(f.message)).finally(()=>{busyForms.delete(form);if(submit?.isConnected){submit.disabled=false;submit.innerHTML=caption;}});
    },true);
    document.addEventListener('click',event=>{
        const target = event.target.closest('a,button'); if(!target) return;
        if(target.dataset.recoverArchives){event.preventDefault();if(!accessReady()||data.accessReset){error('Completa la actualización de permisos antes de recuperar comparaciones.');return;}mutate(async working=>{const count=await recoverArchives(working,quarantineCodec(key,vault.accountId,vault.generation));notice(count?'Se recuperaron '+count+' comparaciones autorizadas.':'No hay comparaciones con acceso disponible. Se conservan cifradas.');}).catch(f=>error(f.message));return;}
        if(target.dataset.restoreDraft){event.preventDefault();restoreDraft(target.dataset.restoreDraft).catch(f=>error(f.message));return;}
        if(target.dataset.resumeAuthorized){event.preventDefault();if(!connected()){error('Reconecta para comprobar el acceso antes de reanudar.');return;}sync().then(()=>mutate(async working=>{const count=await resumeAuthorized(working,quarantineCodec(key,vault.accountId,vault.generation));notice(count?'Se reanudaron '+count+' cambios con acceso disponible.':'El acceso o el registro todavía no están disponibles. Los originales se conservan cifrados.');})).then(()=>schedule(0)).catch(f=>error(f.message));return;}
        if(target.closest('[data-online-sensitive]')&&!connected()){event.preventDefault();event.stopImmediatePropagation();notice('Esta acción de seguridad requiere Internet. Puedes seguir consultando tu perfil y editar el nombre.');return;}
        if(target.dataset.reportKind&&key&&(!connected()||localView)){event.preventDefault();event.stopImmediatePropagation();hydrateReports(main,projected(),navigate);target.onclick?.(event);return;}
        if(target.dataset.undo) undo(target.dataset.undo).catch(f=>error(f.message));
        if(target.dataset.resolve) resolve(target.dataset.id,target.dataset.resolve).catch(f=>error(f.message));
        if(target.dataset.delete) remove(target.dataset.module,target.dataset.delete).catch(f=>error(f.message));
        if(target.closest('#btn-campanita') && key && (!connected()||localView||shell)) {event.preventDefault();event.stopImmediatePropagation();hydrateBell(alerts(projected(),data.references.alert_rules));$('dropdown-campanita')?.classList.toggle('hidden');return;}
        if(target.dataset.onlineOnly&&!connected()){event.preventDefault();notice('Esta operación de cuenta requiere conexión.');return;}
        if(target.id==='btn-toggle-estado'&&key&&data) {
            event.preventDefault();event.stopImmediatePropagation();
            const row=findRecord('fincas',location.pathname.split('/')[2]);
            if(row){const origin=location.href,delivery={immediate:connected()};target.disabled=true;queueValues('fincas',row,{...row,activa:!row.activa},delivery).then(uuid=>finishWrite('fincas',uuid,delivery,origin)).catch(f=>error(f.message)).finally(()=>{if(target.isConnected)target.disabled=false;});}
            return;
        }
        if(!active||!key||target.tagName!=='A'||event.ctrlKey||event.metaKey||event.shiftKey||target.target==='_blank'||target.hasAttribute('download'))return;
        const url=new URL(target.href,location.href);
        if(url.origin!==location.origin || url.hash && url.pathname===location.pathname) return;
        if(!connected()&&url.pathname!=='/login') {event.preventDefault();event.stopImmediatePropagation();navigate(url.pathname+url.search);}
    },true);
    window.addEventListener('popstate',()=>{if(!connected()||localView){editing=null;renderRoute(true);}});
    window.addEventListener('offline',()=>{connectionLost=true;clearTimeout(syncTimer);enableOfflineForm();indicator();});
    window.addEventListener('bovi:dashboard-preferences',event=>{
        if(!key||!data||!active)return;
        event.preventDefault();
        (async()=>{
            const row=Object.values(projected().perfil||{}).find(r=>!r.deleted);if(!row)throw new Error('El perfil local aún no está disponible. Reconecta para completar la preparación.');
            if(row.version!==event.detail.version)throw new Error('Tu tablero cambió en otra pestaña. Revisa las preferencias actuales antes de guardar; tu selección se conserva.');
            await queueValues('perfil',row,{dashboard_preferences:event.detail.preferences});dirtyForms.delete(event.detail.form);event.detail.resolve();if(location.pathname==='/dashboard')hydrateCollection('/dashboard');schedule(250);
        })().catch(f=>event.detail.reject(f.message));
    });
    window.addEventListener('bovi:before-reload',event=>{
        if(uploading||preparing||[...main.querySelectorAll('form')].some(form=>dirtyForms.has(form)))event.preventDefault();
    });
    window.addEventListener('online',()=>{connectionLost=false;indicator();boot().then(()=>schedule(0)).catch(retryBoot);});
    window.addEventListener('bovi:pagehide',()=>{key=null;data=null;projectionSource=projectionModel=projectionDay=null;clearTimeout(syncTimer);});
    window.addEventListener('bovi:security',event=>{
        if(pendingDownload&&!sameActor(pendingDownload.actor,event.detail))pendingDownload=null;
        if(key&&(event.detail.accountId!==vault.accountId||event.detail.epoch!==epoch))lock();
        if(event.detail.accountId!==String(session?.account_id))session=null;
        if(event.detail.accountId&&!event.detail.pendingLogout&&!key)setTimeout(()=>boot().catch(f=>error(f.message)),0);
    });
    document.addEventListener('visibilitychange',()=>{if(!document.hidden&&key)assertAccount().then(()=>schedule(0)).catch(f=>error(f.message));});
    channel?.addEventListener('message',async event=>{
        if(!key||event.data.accountId!==vault.accountId)return;
        if(event.data.type==='access-blocked'){captureDrafts();shieldAccess();saveDrafts().catch(f=>error('No se pudo guardar el borrador antes de bloquear: '+f.message));return;}
        try{await assertActor(actor());if(!accessReady()){captureDrafts();shieldAccess();await saveDrafts();}await restore();if(!accessReady())return;renderControls();if(location.pathname==='/dashboard')hydrateCollection('/dashboard');else if(localView)renderRoute(false);}catch(f){if(f.code==='BOVI_RUN_SUPERSEDED')lock();else shieldAccess();}
    });
    window.addEventListener('storage',event=>{if(key&&collaborative()&&event.key==='bovisoft-access-fence:'+vault.accountId){if(!accessReady()){captureDrafts();shieldAccess();saveDrafts().catch(f=>error('No se pudo guardar el borrador: '+f.message));}restore().then(()=>{if(accessReady()){renderControls();localView=true;renderRoute(true);}}).catch(()=>shieldAccess());}});
    async function boot() {
        if(bootPromise&&muted)return bootPromise;
        muted=true;
        bootPromise=(async()=>{
            await ensureWorker();
            if(navigator.onLine){try{session=await identity();profileCheckedAt=Date.now();connectionLost=false;}catch{connectionLost=true;}}
            const restored=await restore();
            if(restored&&data.profile.account_role==='veterinario'&&connected()&&!session?.workspace_enabled){lock('El acceso offline veterinario todavía no está habilitado. Los pendientes anteriores se conservan.');return;}
            if(restored&&connected()&&session?.workspace_enabled&&(data.schema<6||pendingDownload||data.accessReset||!accessReady()))await automaticDownload();
            if(restored&&!accessReady()){shieldAccess();schedule(5000);return;}
            if(restored&&connected()&&session?.workspace_enabled){
                const profile=await accountProfile();
                if(!data.views?.perfil?.edit?.includes('profile-page')){const views=await nativeViews();await mutate(working=>{working.views=views;working.profile=profile;});}
                else if(JSON.stringify(profile)!==JSON.stringify(data.profile))await mutate(working=>{working.profile=profile;});
                applyProfile(data.profile);
            }
            if(restored){await seedCurrentRecord();await cacheCurrentPage();if(shell||data.queue.length&&!(connected()&&location.pathname==='/perfil')){localView=true;renderRoute(false);}renderControls();if(location.pathname==='/perfil')hydrateProfile();schedule(0);}
            if(connected()&&session?.account_id&&session.workspace_enabled){
                if(!restored)await automaticDownload();
                else refreshShell().catch(f=>error(f.message));
                if(data){await seedCurrentRecord();await cacheCurrentPage();warmPages().then(()=>{document.body.dataset.offlineWarm='true';}).catch(()=>{});schedule(0);}
            }
            if(shell&&!data)lock('Aún no hay datos guardados para esta cuenta. Se guardarán automáticamente al iniciar sesión con Internet.');
            enableOfflineForm();indicator();showSearchTarget();
            if(key&&data&&/^\/animales\/[^/]+$/.test(location.pathname))photoUI.refresh(findRecord('animales',location.pathname.split('/')[2]));
            else photoUI.refresh();
            thumbnails.resume();
        })().finally(()=>{muted=false;});
        return bootPromise;
    }
    function retryBoot(failure) {
        error(failure.message);
        if (!key && navigator.onLine) {
            clearTimeout(syncTimer);
            syncTimer=setTimeout(()=>boot().catch(retryBoot),5000);
        }
    }
    installSearch();indicator();boot().catch(retryBoot);
}
