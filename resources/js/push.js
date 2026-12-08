import {ensureWorker} from './offline-guard';
const root=()=>document.querySelector('[data-push-settings]');
let status=null,busy=false;
const message=text=>{const n=root()?.querySelector('[data-push-message]');if(n)n.textContent=text;};
const ownerKey='bovisoft-push-owner-v1',deviceKey='bovisoft-push-device-v1';
function securityError(){return new Error('La cuenta o la sesión cambió. Inicia sesión y vuelve a abrir Mi perfil.');}
async function api(path,body=null,method='POST'){
    const expected=root()?.dataset.pushAccount;if(!expected)throw securityError();
    const session=await(await fetch('/offline/session',{cache:'no-store',headers:{Accept:'application/json'}})).json();
    if(String(session.account_id)!==expected)throw securityError();
    const response=await fetch('/perfil/notificaciones/'+path,{method:body===null?'GET':method,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-Bovi-Push-Account':expected,...(body===null?{}:{'Content-Type':'application/json','X-CSRF-TOKEN':session.csrf_token})},...(body===null?{}:{body:JSON.stringify(body)})});
    const value=await response.json();if(!response.ok)throw new Error(Object.values(value.errors||{}).flat().join(' ')||value.message||'No se pudo guardar. Revisa tu conexión.');if(value.account_id&&String(value.account_id)!==expected)throw securityError();
    return value;
}
function preferences(form){return {enabled:form.elements.enabled.checked,categories:[...form.querySelectorAll('[name="categories[]"]:checked')].map(i=>i.value),lead_minutes:Number(form.elements.lead_minutes.value),timezone:form.elements.timezone.value,preferred_time:form.elements.preferred_time.value||null,quiet_start:form.elements.quiet_start.value||null,quiet_end:form.elements.quiet_end.value||null,discreet:form.elements.discreet.checked};}
async function refresh(){
    if(!root()||!root().querySelector('[data-online-sensitive]'))return;
    if(root().dataset.pushEnabled!=='true'){for(const input of root().querySelectorAll('input,select,button'))input.disabled=true;message('Las notificaciones push no est\u00e1n habilitadas en este servidor.');return;}
    if(!navigator.onLine){message('Conéctate para administrar las notificaciones.');return;}
    const result=await api('estado');status=result;const form=root().querySelector('[data-push-preferences]');
    for(const [name,value]of Object.entries(result.preferences)){if(name==='categories'){for(const input of form.querySelectorAll('[name="categories[]"]'))input.checked=value.includes(input.value);}else if(form.elements[name]){if(form.elements[name].type==='checkbox')form.elements[name].checked=value;else form.elements[name].value=value??'';}}
    const devices=root().querySelector('[data-push-devices]');devices.replaceChildren();for(const s of result.subscriptions){const row=document.createElement('article');row.className='flex flex-wrap items-center justify-between gap-3 py-3 border-t';const label=document.createElement('p');label.className='text-sm';label.textContent=s.label+(s.last_accepted_at?' · Último envío aceptado: '+new Date(s.last_accepted_at).toLocaleString('es-CO'):' · Sin envíos aceptados');row.append(label);for(const [text,action]of [['Probar','test'],['Revocar','revoke']]){const b=document.createElement('button');b.type='button';b.className='text-red-800 underline min-h-[44px]';b.textContent=text;b.dataset.pushAction=action;b.dataset.subscription=s.id;b.dataset.device=s.device_uuid;row.append(b);}devices.append(row);}
    const counts=result.delivery_counts;root().querySelector('[data-push-delivery-summary]').textContent='Pendientes: '+Number(counts.pending||0)+' · Aceptados por el servicio: '+Number(counts.accepted||0)+' · Fallidos: '+Number(counts.failed||0);root().querySelector('[data-push-retry]').hidden=!Number(counts.failed||0);
    message(!result.configured?'El servidor todavía necesita las claves y la configuración Web Push.':!result.preferences.enabled?'Los avisos de tu cuenta están desactivados.':!result.subscriptions.length?'Preferencias guardadas. Todavía no hay dispositivos suscritos.':'Preferencias y dispositivos actualizados.');
    root().querySelector('[data-push-enable]').disabled=!result.configured;
}
function applicationKey(value){const raw=atob(value.replace(/-/g,'+').replace(/_/g,'/'));return Uint8Array.from(raw,c=>c.charCodeAt(0));}
async function enable(){
    if(!status?.configured)throw new Error('Primero debe configurarse Web Push en el servidor.');
    const expected=String(status.account_id),publicKey=status.public_key;
    const apple=/iPad|iPhone|iPod/.test(navigator.userAgent)||navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1;
    if(apple&&!matchMedia('(display-mode: standalone)').matches&&!navigator.standalone)throw new Error('En iPhone/iPad abre Compartir → Añadir a pantalla de inicio. Después abre BoviSoft desde ese icono para activar los avisos.');
    if(!window.isSecureContext||!('PushManager'in window)||!('Notification'in window))throw new Error('Este navegador necesita HTTPS y compatibilidad con notificaciones Web Push. En desarrollo utiliza 127.0.0.1.');
    // Called directly by the user's click: never request permission on page load.
    const permission=await Notification.requestPermission();if(permission!=='granted')throw new Error('No se activaron los permisos. Puedes revisarlos en la configuración del navegador.');
    const values=preferences(root().querySelector('form'));values.enabled=true;await api('preferencias',values);
    const registration=await ensureWorker();let subscription=await registration.pushManager.getSubscription();
    const owner=expected;if(root()?.dataset.pushAccount!==owner)throw securityError();if(subscription&&localStorage.getItem(ownerKey)!==owner){await subscription.unsubscribe();subscription=null;}
    subscription ||= await registration.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:applicationKey(publicKey)});
    let device=localStorage.getItem(deviceKey);if(!device){device=crypto.randomUUID();localStorage.setItem(deviceKey,device);}
    const json=subscription.toJSON();await api('dispositivos',{device_uuid:device,label:(apple?'Dispositivo Apple':/Android/.test(navigator.userAgent)?'Dispositivo Android':'Navegador de escritorio'),endpoint:json.endpoint,keys:json.keys});localStorage.setItem(ownerKey,owner);await refresh();message('Este dispositivo quedó activado. Puedes enviarle una notificación de prueba.');
}
async function action(button){if(button.dataset.pushAction==='test'){const result=await api('prueba/'+button.dataset.subscription,{});await refresh();message(result.message);return;}await api('dispositivos/'+button.dataset.subscription,{},'DELETE');if(button.dataset.device===localStorage.getItem(deviceKey)&&localStorage.getItem(ownerKey)===String(status.account_id)){const registration=await navigator.serviceWorker.getRegistration('/');await(await registration?.pushManager.getSubscription())?.unsubscribe();localStorage.removeItem(ownerKey);}await refresh();}
document.addEventListener('submit',e=>{if(!e.target.matches('[data-push-preferences]'))return;e.preventDefault();e.stopImmediatePropagation();if(busy)return;busy=true;api('preferencias',preferences(e.target)).then(refresh).catch(f=>message(f.message)).finally(()=>busy=false);},true);
document.addEventListener('click',e=>{const b=e.target.closest('[data-push-enable],[data-push-action],[data-push-retry]');if(!b||busy)return;busy=true;const task=b.hasAttribute('data-push-enable')?enable():b.hasAttribute('data-push-retry')?api('reintentar',{}).then(refresh):action(b);task.catch(f=>message(f.message)).finally(()=>busy=false);});
window.addEventListener('bovi:security',event=>{navigator.serviceWorker?.controller?.postMessage({type:'BOVI_PUSH_ACCOUNT_CHANGED'});if(event.detail?.pendingLogout||String(event.detail?.accountId)!==root()?.dataset.pushAccount){status=null;message('Inicia sesión para administrar las notificaciones.');}});window.addEventListener('offline',()=>message('Conéctate para administrar las notificaciones.'));window.addEventListener('online',()=>refresh().catch(f=>message(f.message)));
navigator.serviceWorker?.addEventListener('message',e=>{if(e.data?.type==='BOVI_PUSH_REFRESH')message('El navegador renovó su suscripción. Abre Mi perfil y activa nuevamente este dispositivo.');});
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',()=>refresh().catch(f=>message(f.message)),{once:true});else refresh().catch(f=>message(f.message));
