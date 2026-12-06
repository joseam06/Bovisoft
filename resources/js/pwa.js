import {ensureWorker} from './offline-guard';

// Installation is optional. This module never handles credentials or account data.
const buttons = [...document.querySelectorAll('[data-pwa-install]')];
const standalone = matchMedia('(display-mode: standalone)');
const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) || navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
const macSafari = /Macintosh/.test(navigator.userAgent) && /Version\/(?:1[7-9]|[2-9]\d)\..*Safari/.test(navigator.userAgent) && !/Chrome|Edg/.test(navigator.userAgent);
let promptEvent = null, installed = false, dialog = null;
const dirty = new WeakSet();
const text = (tag,value) => {const node=document.createElement(tag);node.textContent=value;return node;};
const isInstalled = () => installed || standalone.matches || navigator.standalone === true;
function refresh() {for(const button of buttons)button.hidden=!window.isSecureContext || isInstalled() || !(promptEvent||ios||macSafari);}

function instructions() {
    if (!dialog) {
        dialog=document.createElement('dialog');dialog.className='pwa-install-dialog';dialog.setAttribute('aria-labelledby','pwa-install-title');
        const title=text('h2','BoviSoft en tu pantalla de inicio');title.id='pwa-install-title';
        const list=document.createElement('ol');
        const steps=ios?['Abre esta página en Safari.','Pulsa Compartir y selecciona «Agregar a inicio».','Confirma el nombre BoviSoft y pulsa Agregar.']:['Abre esta página en Safari.','En el menú Archivo, selecciona «Añadir al Dock».','Confirma el nombre BoviSoft y pulsa Añadir.'];
        for(const step of steps)list.append(text('li',step));
        const note=text('p','La instalación es opcional. Para trabajar sin conexión, primero inicia sesión con Internet y permite que BoviSoft guarde tus datos automáticamente.');
        const close=text('button','Entendido');close.type='button';close.onclick=()=>dialog.close();
        dialog.append(title,list,note,close);document.body.append(dialog);
        dialog.addEventListener('click',event=>{if(event.target===dialog){const box=dialog.getBoundingClientRect();if(event.clientX<box.left||event.clientX>box.right||event.clientY<box.top||event.clientY>box.bottom)dialog.close();}});
    }
    dialog.showModal();
}
for(const button of buttons)button.addEventListener('click',async()=>{
    if(isInstalled())return refresh();
    if(!promptEvent)return instructions();
    const event=promptEvent;promptEvent=null;refresh();
    try {await event.prompt();const result=await event.userChoice;if(result.outcome==='accepted')installed=true;}
    catch { /* The browser retains control of installation; no success is fabricated. */ }
    refresh();
});
window.addEventListener('beforeinstallprompt',event=>{if(!buttons.length)return;event.preventDefault();promptEvent=event;refresh();});
window.addEventListener('appinstalled',()=>{installed=true;promptEvent=null;dialog?.close();refresh();});
standalone.addEventListener('change',refresh);refresh();

// The existing root worker is the only registration. No additional cache or vault.
if(buttons.length && window.isSecureContext && 'serviceWorker' in navigator && navigator.onLine)ensureWorker().catch(()=>{});

document.addEventListener('input',event=>{if(event.target.form)dirty.add(event.target.form);});
document.addEventListener('change',event=>{if(event.target.form)dirty.add(event.target.form);});
document.addEventListener('submit',event=>{if(event.target instanceof HTMLFormElement)dirty.delete(event.target);});
let hasController=!!navigator.serviceWorker?.controller, updateNotice;
navigator.serviceWorker?.addEventListener('controllerchange',()=>{
    if(!hasController){hasController=true;return;}
    if(!buttons.length||updateNotice)return;
    updateNotice=document.createElement('aside');updateNotice.className='pwa-update-notice';updateNotice.setAttribute('role','status');
    const message=text('p','BoviSoft tiene una actualización. Puedes recargar cuando termines tu trabajo; los cambios guardados permanecen en este dispositivo.');
    const reload=text('button','Actualizar ahora');reload.type='button';
    reload.onclick=()=>{
        const event=new Event('bovi:before-reload',{cancelable:true});window.dispatchEvent(event);
        if(event.defaultPrevented||[...document.forms].some(form=>dirty.has(form))){message.textContent='Termina o guarda el formulario antes de actualizar. Tus cambios guardados se conservan.';return;}
        location.reload();
    };
    const later=text('button','Más tarde');later.type='button';later.onclick=()=>updateNotice.remove();
    updateNotice.append(message,reload,later);document.body.append(updateNotice);
});
