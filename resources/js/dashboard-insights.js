import {localDate,addDays} from './sync/module-views.js';
import {sum,cents,decimal} from './sync/money.js';
import {alerts} from './sync/alerts.js';
import {localCalendarEvents} from './calendar-records.js';
import {reproductiveAnimals} from './reproduction.js';

export const dashboardWidgets={animales:'Animales activos',fincas:'Fincas activas',alertas:'Alertas activas',produccion:'Producción del periodo',potreros:'Potreros y ocupación',salud:'Eventos sanitarios del periodo',finanzas:'Resumen financiero',sanidad:'Estado sanitario',reproduccion:'Estado reproductivo',agenda:'Agenda ganadera',graficas:'Gráficas y comparación entre fincas',mapa:'Mapa de fincas'};
export const dashboardPresets={general:['animales','fincas','alertas','produccion','finanzas','sanidad','reproduccion','agenda','graficas','mapa'],leche:['animales','fincas','produccion','agenda','sanidad','graficas','mapa'],reproduccion:['animales','fincas','alertas','reproduccion','agenda','sanidad','graficas'],finanzas:['animales','fincas','finanzas','agenda','graficas','mapa'],salud:['animales','fincas','alertas','salud','sanidad','agenda','graficas']};
export function dashboardFilters(params=new URLSearchParams(),today=localDate(),model=null){
    const period=['dia','semana','mes','anio','custom'].includes(params.get('periodo'))?params.get('periodo'):'mes';let from=today.slice(0,7)+'-01',to=today;
    if(period==='dia')from=today;if(period==='semana')from=addDays(today,-((new Date(today+'T12:00:00Z').getUTCDay()+6)%7));if(period==='anio')from=today.slice(0,4)+'-01-01';
    if(period==='custom'){from=params.get('desde');to=params.get('hasta');}
    const valid=v=>/^\d{4}-\d{2}-\d{2}$/.test(v||'')&&Number.isFinite(Date.parse(v))&&new Date(v+'T12:00:00Z').toISOString().slice(0,10)===v;
    const days=Math.round((Date.parse(to)-Date.parse(from))/86400000)+1;
    if(!valid(from)||!valid(to)||to>today||days<1||days>367)throw new Error('Elige un rango válido de hasta un año, sin fechas futuras.');
    const selected=params.get('finca_id'),farm=selected&&Object.values(model?.fincas||{}).find(f=>!f.deleted&&(String(f.id)===selected||f.record_uuid===selected));if(selected&&model&&!farm)throw new Error('La finca no está disponible en tu cuenta.');
    return {periodo:period,desde:from,hasta:to,prev_desde:addDays(from,-days),prev_hasta:addDays(from,-1),finca_id:farm?.id||selected||null,finca_uuid:farm?.record_uuid||null,today};
}
export function dashboardInsights(model,f,catalog,completeModules=Object.keys(model)){
    const rows=module=>Object.values(model[module]||{}).filter(r=>!r.deleted&&(!f.finca_uuid||(module==='fincas'?r.record_uuid:r.finca_uuid)===f.finca_uuid));
    const farms=rows('fincas'),animals=rows('animales').filter(a=>a.estado==='activo'),paddocks=rows('potreros'),health=rows('salud').filter(r=>r.estado!=='cancelado'),production=rows('produccion'),income=rows('ingresos'),expense=rows('egresos'),today=f.today,next=addDays(today,14);
    const inRange=(r,from,to,field='fecha')=>r[field]>=from&&r[field]<=to,current=r=>inRange(r,f.desde,f.hasta),previous=r=>inRange(r,f.prev_desde,f.prev_hasta);
    const scoped={...model,salud:Object.fromEntries(health.map(r=>[r.record_uuid,r])),potreros:Object.fromEntries(paddocks.map(r=>[r.record_uuid,r]))};
    const params=new URLSearchParams(f.finca_uuid?{finca_id:f.finca_uuid}:{}),events=localCalendarEvents(model,{desde:addDays(today,-30),hasta:next},params),notifications=alerts(scoped,catalog,today,events);
    const counts={animales:animals.length,fincas:farms.length,fincas_activas:farms.filter(f=>f.activa).length,potreros:paddocks.length,ocupacion:animals.filter(a=>a.potrero_uuid).length,salud:health.filter(r=>inRange(r,f.desde,f.hasta,'fecha_aplicacion')).length,produccion:decimal(sum(production.filter(current),'litros')),alertas:notifications.length,
        carencia:health.filter(r=>r.fin_carencia&&r.fin_carencia>=today).length,proximas:health.filter(r=>r.proxima_aplicacion>=today&&r.proxima_aplicacion<=next).length};
    const sanitary={en_tratamiento:new Set(health.filter(r=>r.estado==='en_tratamiento').map(r=>r.animal_uuid)).size,vacunaciones:health.filter(r=>r.tipo==='vacunacion'&&r.proxima_aplicacion>=today&&r.proxima_aplicacion<=next).length,pendientes:health.filter(r=>r.tipo==='tratamiento'&&r.estado==='pendiente').length,carencia:counts.carencia,controles:health.filter(r=>['control','revision','diagnostico'].includes(r.tipo)&&r.proxima_aplicacion>=today&&r.proxima_aplicacion<=next).length};
    const population=reproductiveAnimals(model,today).filter(r=>!f.finca_uuid||r.animal.finca_uuid===f.finca_uuid),known=population.filter(r=>r.estado!=='sin_historial'),gestating=population.filter(r=>['gestante','proxima_parto'].includes(r.estado)).length;
    const births=rows('reproduccion').filter(r=>r.tipo==='parto'&&current(r));
    const reproduction={elegibles:population.length,gestantes:gestating,vacias:population.filter(r=>r.estado==='vacia').length,diagnosticos:population.filter(r=>r.estado==='pendiente_diagnostico').length,proximos_partos:population.filter(r=>r.estado==='proxima_parto').length,sin_historial:population.length-known.length,tasa:known.length?Math.round(gestating/known.length*1000)/10:null,partos:births.length,nacimientos:births.reduce((n,r)=>n+(r.crias?.length||0),0)};
    const agenda={hoy:[],proximos:[],vencidas:[]};for(const e of events)if(['pendiente','vencida'].includes(e.estado))agenda[e.fecha<today?'vencidas':e.fecha===today?'hoy':'proximos'].push(e);
    const buckets={},long=(Date.parse(f.hasta)-Date.parse(f.desde))/86400000>31,bucket=date=>date.slice(0,long?7:10);
    for(let day=f.desde;day<=f.hasta;day=long?new Date(Date.UTC(Number(day.slice(0,4)),Number(day.slice(5,7)),1,12)).toISOString().slice(0,10):addDays(day,1))buckets[bucket(day)]={litros:0,ingresos:0,egresos:0,altas:0,salud:0};
    for(const [set,field,target]of [[production,'litros','litros'],[income,'monto','ingresos'],[expense,'monto','egresos']])for(const r of set.filter(current))buckets[bucket(r.fecha)][target]+=Number(cents(r[field]));
    for(const r of rows('animales'))if(r.created_at&&inRange(r,f.desde+'T00:00:00',f.hasta+'T23:59:59','created_at'))buckets[bucket(r.created_at)].altas++;
    for(const r of health)if(inRange(r,f.desde,f.hasta,'fecha_aplicacion'))buckets[bucket(r.fecha_aplicacion)].salud++;
    const farmComparison=farms.map(farm=>{const select=r=>r.finca_uuid===farm.record_uuid&&current(r),inc=sum(income.filter(select)),exp=sum(expense.filter(select));return {nombre:farm.nombre,uuid:farm.record_uuid,litros:decimal(sum(production.filter(select),'litros')),ingresos:decimal(inc),egresos:decimal(exp),neto:decimal(inc-exp)};});
    const inc=sum(income.filter(current)),exp=sum(expense.filter(current));
    return {filters:f,counts,money:{ingresos:decimal(inc),egresos:decimal(exp),neto:decimal(inc-exp)},previous:{produccion:decimal(sum(production.filter(previous),'litros')),ingresos:decimal(sum(income.filter(previous))),egresos:decimal(sum(expense.filter(previous))),has_data:[...production,...income,...expense].some(previous)},sanitary,reproduction,agenda,alerts:notifications.slice(0,5),distribution:Object.fromEntries(['vaca','ternero','toro','novilla'].map(type=>[type,animals.filter(a=>a.tipo===type).length])),buckets,farm_comparison:farmComparison,map_farms:farms,availability:Object.fromEntries(completeModules.map(m=>[m,true]))};
}
