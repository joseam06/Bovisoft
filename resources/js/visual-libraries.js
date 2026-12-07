// Public static assets only. One in-flight load, with retry after a real failure.
const pending=new Map();
export function visualLibrary(name){
    const global=name==='leaflet'?'L':'Chart';if(window[global])return Promise.resolve(window[global]);
    if(pending.has(name))return pending.get(name);
    if(name==='leaflet'&&!document.querySelector('link[href="/vendor/leaflet/leaflet.css"]')){const css=document.createElement('link');css.rel='stylesheet';css.href='/vendor/leaflet/leaflet.css';document.head.append(css);}
    const promise=new Promise((resolve,reject)=>{const script=document.createElement('script');script.src=name==='leaflet'?'/vendor/leaflet/leaflet.js':'/vendor/chart/chart.js';script.onload=()=>window[global]?resolve(window[global]):reject(new Error('Biblioteca no disponible'));script.onerror=()=>{script.remove();reject(new Error('No se pudo cargar la biblioteca'));};document.head.append(script);}).catch(error=>{pending.delete(name);throw error;});
    pending.set(name,promise);return promise;
}
