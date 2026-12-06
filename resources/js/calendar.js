import {addDays,localDate} from './sync/module-views';

export const calendarCategories={sanidad:'Sanidad',reproduccion:'Reproducción',produccion:'Producción',movimiento:'Movimientos',rotacion:'Rotación',finanzas:'Finanzas',pesaje:'Pesajes',personalizada:'Personalizada'};
const date=value=>new Date(value+'T12:00:00Z');
const iso=value=>value.toISOString().slice(0,10);
const validDate=value=>/^\d{4}-\d{2}-\d{2}$/.test(value||'')&&Number.isFinite(date(value).getTime())&&iso(date(value))===value;
const el=(tag,text,cls='')=>{const n=document.createElement(tag);n.textContent=text;n.className=cls;return n;};
export function calendarRange(params=new URLSearchParams(location.search)) {
    const selected=validDate(params.get('fecha'))?params.get('fecha'):localDate(),view=['mes','semana','dia','agenda'].includes(params.get('vista'))?params.get('vista'):'mes';
    const d=date(selected),monday=value=>addDays(value,-((date(value).getUTCDay()+6)%7));
    let from=selected,to=selected;
    if(view==='mes'){from=monday(selected.slice(0,7)+'-01');to=addDays(from,41);}
    if(view==='semana'){from=monday(selected);to=addDays(from,6);}
    if(view==='agenda'){from=params.get('desde')||selected;to=params.get('hasta')||addDays(from,30);}
    if(!validDate(from)||!validDate(to)||from>to||(Date.parse(to)-Date.parse(from))/86400000>366)throw new Error('Consulta como máximo un año y selecciona un rango de fechas válido.');
    return {fecha:iso(d),vista:view,desde:from,hasta:to};
}
export function renderCalendar(main,events,options,local=false) {
    const root=main.querySelector('[data-calendar-root]');if(!root)return;
    const grid=root.querySelector('[data-calendar-grid]');grid.replaceChildren();grid.dataset.view=options.vista;
    const today=localDate(),selected=date(options.fecha);
    root.querySelector('[data-calendar-title]').textContent=new Intl.DateTimeFormat('es-CO',{month:'long',year:'numeric',timeZone:'UTC'}).format(selected);
    root.querySelector('[data-calendar-source]').textContent=local?'Datos disponibles en este dispositivo, incluidos cambios pendientes. Los eventos automáticos se modifican en su módulo de origen.':'Registros autorizados de tu cuenta. Los eventos automáticos se modifican en su módulo de origen.';
    const url=(changes)=>{const p=new URLSearchParams(location.search);for(const [key,value]of Object.entries(changes))p.set(key,value);return '/calendario?'+p;};
    for(const [selector,step]of [['[data-calendar-previous]',-1],['[data-calendar-next]',1]]){
        const next=new Date(selected);if(options.vista==='mes'){const original=next.getUTCDate();next.setUTCDate(1);next.setUTCMonth(next.getUTCMonth()+step);next.setUTCDate(Math.min(original,new Date(Date.UTC(next.getUTCFullYear(),next.getUTCMonth()+1,0)).getUTCDate()));}else next.setUTCDate(next.getUTCDate()+step*(options.vista==='semana'?7:options.vista==='agenda'?30:1));
        root.querySelector(selector).href=url({fecha:iso(next),...(options.vista==='agenda'?{desde:iso(next),hasta:addDays(iso(next),30)}:{})});
    }
    root.querySelector('[data-calendar-today]').href=url({fecha:today,...(options.vista==='agenda'?{desde:today,hasta:addDays(today,30)}:{})});
    if(options.vista==='mes')for(const label of ['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'])grid.append(el('div',label,'calendar-weekday'));
    const days=[];for(let day=options.desde;day<=options.hasta&&days.length<367;day=addDays(day,1))days.push(day);
    for(const day of days){
        const found=events.filter(e=>e.fecha===day);if(options.vista==='agenda'&&!found.length)continue;
        const cell=el('section','','calendar-day');cell.dataset.today=String(day===today);cell.dataset.outside=String(day.slice(0,7)!==options.fecha.slice(0,7));
        const label=el('a',options.vista==='mes'?String(Number(day.slice(8))):new Intl.DateTimeFormat('es-CO',{weekday:'short',day:'numeric',month:'short',timeZone:'UTC'}).format(date(day)),'calendar-day-title');
        label.href=url({vista:'dia',fecha:day});label.setAttribute('aria-label',day+': '+found.length+' eventos');cell.append(label);
        for(const event of found.slice(0,options.vista==='mes'?3:found.length)){
            const link=el('a','','calendar-event');link.dataset.category=event.categoria;link.dataset.state=event.estado;link.href=event.url;
            link.append(el('strong',(event.hora?event.hora+' · ':'')+event.titulo),el('span',calendarCategories[event.categoria]+' · '+event.estado+(event.editable?'':' · Registro de origen')));cell.append(link);
        }
        if(options.vista==='mes'&&found.length>3){const more=el('a','Ver '+found.length+' eventos','calendar-more');more.href=url({vista:'dia',fecha:day});cell.append(more);}
        grid.append(cell);
    }
    root.querySelector('[data-calendar-empty]').hidden=events.length>0;
}
function initialize(){const main=document.querySelector('main'),payload=main?.querySelector('[data-calendar-initial]');if(!payload)return;try{const data=JSON.parse(payload.textContent);renderCalendar(main,data.eventos,data);}finally{payload.remove();}}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize,{once:true});else initialize();
