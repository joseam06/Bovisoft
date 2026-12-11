import {recordPages} from './sync/record-pages.js';
import {addDays,localDate} from './sync/module-views.js';
export const reproductionTypes={celo:'Detección de celo',monta:'Monta natural',inseminacion:'Inseminación artificial',diagnostico:'Diagnóstico de gestación',control:'Control reproductivo',parto:'Parto y nacimientos',aborto:'Aborto',destete:'Destete',descanso:'Descanso reproductivo'};
export const reproductionStates={vacia:'Vacía',servida:'Servida',pendiente_diagnostico:'Pendiente de diagnóstico',gestante:'Gestante',proxima_parto:'Próxima al parto',posparto:'Posparto',descanso:'En descanso reproductivo',sin_historial:'Sin historial suficiente'};
const days=(from,to)=>Math.round((Date.parse(to)-Date.parse(from))/86400000);
const ordered=events=>[...events].sort((a,b)=>a.fecha.localeCompare(b.fecha)||(a.id??Number.MAX_SAFE_INTEGER)-(b.id??Number.MAX_SAFE_INTEGER));
export function reproductiveState(events,today=localDate(),strict=false){
    let state='sin_historial',service=null,due=null,lastBirth=null,diagnosis=null,abortions=0;const births=[];
    for(const e of ordered(events).filter(e=>!e.deleted&&e.fecha<=today)){
        const pregnant=['gestante','proxima_parto'].includes(state),served=['servida','pendiente_diagnostico'].includes(state);let valid=true;
        switch(e.tipo){
            case 'celo':valid=!pregnant&&!served;state='vacia';break;
            case 'monta':case 'inseminacion':valid=!pregnant&&!served;state='servida';service=e.fecha;due=addDays(e.fecha,Number(e.dias_gestacion||283));diagnosis=e.fecha_control||addDays(e.fecha,30);break;
            case 'diagnostico':valid=served||pregnant||!!e.sin_servicio_registrado;state=e.resultado==='positivo'?'gestante':'vacia';if(state==='vacia'){due=null;service=null;}diagnosis=null;break;
            case 'parto':valid=pregnant||state==='sin_historial'&&!!e.sin_servicio_registrado;state='posparto';lastBirth=e.fecha;births.push(e.fecha);service=null;due=null;diagnosis=null;break;
            case 'aborto':valid=pregnant||state==='sin_historial'&&!!e.sin_servicio_registrado;state='vacia';abortions++;service=null;due=null;diagnosis=null;break;
            case 'destete':break;
            case 'descanso':valid=!pregnant&&!served;state='descanso';break;
        }
        if(!valid&&strict)throw new Error('El evento '+reproductionTypes[e.tipo]+' del '+e.fecha+' contradice el historial reproductivo. Revisa los eventos de origen.');
    }
    if(state==='servida'&&diagnosis&&diagnosis<=today)state='pendiente_diagnostico';
    if(state==='gestante'&&due&&days(today,due)<=14)state='proxima_parto';
    const intervals=births.slice(1).map((d,i)=>days(births[i],d));
    return {estado:state,servicio:service,parto_estimado:due,diagnostico_estimado:diagnosis,dias_gestacion:service?days(service,today):null,ultimo_parto:lastBirth,partos:births.length,abortos:abortions,intervalo_partos:intervals.length?intervals.reduce((a,b)=>a+b,0)/intervals.length:null,dias_abiertos:lastBirth?days(lastBirth,service||today):null};
}
export function reproductiveAnimals(model,today=localDate()){
    const histories=new Map();for(const e of Object.values(model.reproduccion||{}))if(!e.deleted){if(!histories.has(e.animal_uuid))histories.set(e.animal_uuid,[]);histories.get(e.animal_uuid).push(e);}
    return Object.values(model.animales||{}).filter(a=>!a.deleted&&a.sexo==='hembra'&&['vaca','novilla'].includes(a.tipo)&&a.estado==='activo'&&model.fincas?.[a.finca_uuid]&&!model.fincas[a.finca_uuid].deleted).map(animal=>({animal,...reproductiveState(histories.get(animal.record_uuid)||[],today)}));
}
export function projectCalves(model,queue){
    for(const op of queue)if(op.module==='reproduccion'&&op.type!=='delete')for(const calf of op.data.crias||[]){if(model.animales[calf.record_uuid])continue;model.animales[calf.record_uuid]={...calf,record_uuid:calf.record_uuid,finca_uuid:op.data.finca_uuid,madre_uuid:op.data.animal_uuid,padre_uuid:op.data.padre_uuid||null,fecha_nacimiento:op.data.fecha,tipo:'ternero',estado:'activo',deleted:false,version:1,codigo:'Código al sincronizar'};}
    return model;
}
export function validateReproduction(row,value,model,uuid){
    const farm=model.fincas[value.finca_uuid],animal=model.animales[value.animal_uuid];
    if(!farm||farm.deleted||!animal||animal.deleted||value.tipo!=='destete'&&(animal.sexo!=='hembra'||!['vaca','novilla'].includes(animal.tipo)))throw new Error('Selecciona una hembra reproductora; para un destete selecciona la cría de tu cuenta.');
    if(row&&(row.animal_uuid!==value.animal_uuid||row.finca_uuid!==value.finca_uuid))throw new Error('Se conservan el animal y la finca originales.');
    if((!row||row.fecha!==value.fecha)&&(!farm.activa||animal.estado!=='activo'||animal.finca_uuid!==value.finca_uuid))throw new Error('Para registrar o reprogramar, el animal debe estar activo en la finca seleccionada.');
    if(!value.fecha||value.fecha>localDate()||animal.fecha_nacimiento&&animal.fecha_nacimiento>value.fecha)throw new Error('La fecha debe estar entre el nacimiento y hoy.');
    if(value.tipo==='diagnostico'&&!['positivo','negativo'].includes(value.resultado))throw new Error('Indica el resultado del diagnóstico.');
    if(value.padre_uuid){const father=model.animales[value.padre_uuid];if(!father||father.deleted||father.sexo!=='macho'||father.record_uuid===animal.record_uuid||father.fecha_nacimiento&&father.fecha_nacimiento>value.fecha)throw new Error('Selecciona un padre autorizado y nacido antes del evento.');}
    if(row?.crias?.length&&(value.tipo!==row.tipo||value.fecha!==row.fecha||value.padre_uuid!==row.padre_uuid))throw new Error('El parto tiene crías: conserva tipo, fecha y parentesco.');
    if(value.crias?.length&&value.tipo!=='parto')throw new Error('Solo un parto permite crear fichas de crías.');
    const seen=new Set();for(const baby of value.crias||[]){if(seen.has(baby.record_uuid)||model.animales[baby.record_uuid])throw new Error('Una cría ya está registrada; revisa su ficha.');seen.add(baby.record_uuid);if(baby.potrero_uuid){const p=model.potreros?.[baby.potrero_uuid];if(!p||p.deleted||p.finca_uuid!==value.finca_uuid||p.estado!=='activo')throw new Error('Selecciona un potrero activo de la finca del parto.');}}
    const events=Object.values(model.reproduccion||{}).filter(e=>e.record_uuid!==uuid&&e.animal_uuid===value.animal_uuid&&!e.deleted);events.push({...value,id:row?.id,record_uuid:uuid});reproductiveState(events,localDate(),true);
}
const node=(tag,text,cls='')=>{const n=document.createElement(tag);n.textContent=text;n.className=cls;return n;};
const link=(text,path)=>{const a=node('a',text,'text-red-800 underline inline-flex items-center min-h-[44px]');a.href=path;return a;};
const normalModel=value=>Object.fromEntries(Object.entries(value).map(([m,rows])=>[m,Array.isArray(rows)?Object.fromEntries(rows.map(r=>[r.record_uuid,r])):rows]));
let currentModel=null,currentAccount=null;
function renderCards(root,stats){root.replaceChildren();for(const [label,value]of stats){const card=node('div','','reproduction-stat');card.append(node('span',label),node('strong',String(value)));root.append(card);}}
function fillOptions(input,rows,selected,label){if(!input)return;input.replaceChildren(new Option(label,''));for(const r of rows)input.add(new Option(r.nombre||r.codigo,String(r.id||r.record_uuid),false,selected!==null&&selected!==undefined&&selected!==''&&(r.record_uuid===selected||r.id!==undefined&&String(r.id)===String(selected))));}
export function hydrateReproduction(main,row,model,{local=false,fillForm=true}={}){
    currentModel=model;currentAccount=String(document.body.dataset.boviAccount);const params=new URLSearchParams(location.search),rows=Object.values(model.reproduccion||{}).filter(e=>!e.deleted),animals=Object.values(model.animales||{}).filter(a=>!a.deleted),farms=Object.values(model.fincas||{}).filter(f=>!f.deleted);
    for(const input of main.querySelectorAll('[data-reproduction-filter]'))fillOptions(input,input.dataset.reproductionFilter==='fincas'?farms:animals,params.get(input.name),'Todos');
    for(const name of ['estado','desde','hasta']){const input=main.querySelector('[name='+name+']');if(input)input.value=params.get(name)||'';}
    const chosen=(a)=>!params.get('finca_id')||[String(model.fincas[a.finca_uuid]?.id),a.finca_uuid].includes(params.get('finca_id'));
    const selectedAnimal=(a)=>!params.get('animal_id')||[String(a.id),a.record_uuid].includes(params.get('animal_id'));
    let population=reproductiveAnimals(model).filter(r=>chosen(r.animal)&&selectedAnimal(r.animal));
    const all=population,known=all.filter(r=>r.estado!=='sin_historial'),pregnant=all.filter(r=>['gestante','proxima_parto'].includes(r.estado));
    const stats=main.querySelector('[data-reproduction-stats]');if(stats)renderCards(stats,[['Hembras elegibles',all.length],['Gestantes',pregnant.length],['Vacías confirmadas',all.filter(r=>r.estado==='vacia').length],['Diagnósticos pendientes',all.filter(r=>r.estado==='pendiente_diagnostico').length],['Próximos partos',all.filter(r=>r.estado==='proxima_parto').length],['Preñez / hembras con historial',known.length?(pregnant.length/known.length*100).toFixed(1)+' %':'Sin datos suficientes']]);
    if(stats)for(const [type,label]of [['parto','Partos del rango'],['aborto','Abortos del rango']]){const value=rows.filter(e=>e.tipo===type&&chosen(e)&&model.animales[e.animal_uuid]&&selectedAnimal(model.animales[e.animal_uuid])&&(!params.get('desde')||e.fecha>=params.get('desde'))&&(!params.get('hasta')||e.fecha<=params.get('hasta'))).length;const card=node('div','','reproduction-stat');card.append(node('span',label),node('strong',String(value)));stats.append(card);}
    if(params.get('estado'))population=population.filter(r=>r.estado===params.get('estado'));
    const eligible=new Set(population.map(r=>r.animal.record_uuid));
    const visibleEvents=[...rows].reverse().filter(e=>{const a=model.animales[e.animal_uuid];return a&&chosen(e)&&selectedAnimal(a)&&(!params.get('estado')||eligible.has(e.animal_uuid))&&(!params.get('desde')||e.fecha>=params.get('desde'))&&(!params.get('hasta')||e.fecha<=params.get('hasta'));});
    const table=main.querySelector('[data-reproduction-rows]');if(table){recordPages(table,visibleEvents,e=>{const a=model.animales[e.animal_uuid],tr=node('tr','','border-t');for(const text of [e.fecha,a.nombre||a.codigo,reproductionTypes[e.tipo],e.resultado||'—'])tr.append(node('td',text,'p-3'));const td=node('td','','p-3');td.append(link('Ver evento','/reproduccion/'+(e.id||e.record_uuid)));tr.append(td);return tr;},{label:'eventos',after:table.closest('table').parentElement,printAll:true});main.querySelector('[data-reproduction-empty]').hidden=visibleEvents.length>0;}
    const cards=main.querySelector('[data-reproduction-animals]');if(cards){recordPages(cards,population,s=>{const a=s.animal,card=node('article','','reproduction-animal');card.append(link(a.nombre||a.codigo,'/animales/'+(a.id||a.record_uuid)),node('p',reproductionStates[s.estado]));if(s.parto_estimado)card.append(node('p','Parto estimado: '+s.parto_estimado+' · '+s.dias_gestacion+' días estimados'));card.append(node('p','Partos: '+s.partos+' · Abortos: '+s.abortos+' · Intervalo entre partos: '+(s.intervalo_partos===null?'sin datos':s.intervalo_partos.toFixed(0)+' días')+' · Días abiertos: '+(s.dias_abiertos??'sin datos')));for(const p of ['madre','padre']){const parent=model.animales[a[p+'_uuid']];card.append(node('p',(p==='madre'?'Madre: ':'Padre: ')+(parent?(parent.nombre||parent.codigo):'Sin registrar')));}return card;},{label:'animales',printAll:true});}
    if(row){for(const n of main.querySelectorAll('[data-offline-field]'))n.textContent=n.dataset.offlineField==='tipo'?reproductionTypes[row.tipo]:row[n.dataset.offlineField]??'Sin registrar';const history=main.querySelector('[data-reproduction-history]');if(history)history.href='/reproduccion?animal_id='+(model.animales[row.animal_uuid]?.id||row.animal_uuid);const detail=main.querySelector('[data-reproduction-detail]');if(detail){detail.replaceChildren();const mother=model.animales[row.animal_uuid];if(mother)detail.append(link('Animal: '+(mother.nombre||mother.codigo),'/animales/'+(mother.id||mother.record_uuid)));for(const baby of row.crias||[]){const child=model.animales[baby.record_uuid];if(child)detail.append(node('p','Cría registrada: '+(child.nombre||child.codigo)),link('Abrir ficha de la cría','/animales/'+(child.id||child.record_uuid)));}}main.querySelectorAll('[name=base_version]').forEach(n=>n.value=row.version);}
    const form=main.querySelector('[data-reproduction-form]');if(form){if(fillForm){if(row)for(const input of form.elements)if(input.name in row)input.value=input.name==='sin_servicio_registrado'?String(Number(!!row[input.name])):row[input.name]??'';fillOptions(form.elements.finca_id,farms,row?.finca_uuid,'Selecciona finca');fillOptions(form.elements.animal_id,animals.filter(a=>a.record_uuid===row?.animal_uuid||!a.historical_reference&&((row?.tipo||params.get('tipo')||form.elements.tipo.value)==='destete'||a.sexo==='hembra'&&['vaca','novilla'].includes(a.tipo))),row?.animal_uuid||params.get('animal_id'),'Selecciona vaca o novilla');fillOptions(form.elements.padre_id,animals.filter(a=>a.sexo==='macho'||a.record_uuid===row?.padre_uuid),row?.padre_uuid,'Desconocido / semen externo');}if(!row&&params.get('tipo')&&reproductionTypes[params.get('tipo')])form.elements.tipo.value=params.get('tipo');updateBirth(form);}
    const source=main.querySelector('[data-reproduction-source]');if(source)source.textContent=(local?'Incluye cambios guardados en este dispositivo. ':'')+'Los estados y la tasa corresponden a hoy; el rango filtra eventos, partos y abortos por su finca original. La tasa usa hembras activas con historial conocido, sin suponer vacías las que no tienen registros. Las fechas son estimaciones, no diagnósticos veterinarios.';
}
function reindex(form){form.querySelectorAll('[data-calf]').forEach((row,index)=>row.querySelectorAll('[data-calf-field]').forEach(input=>input.name='crias['+index+']['+input.dataset.calfField+']'));}
function addCalf(form){const rows=form.querySelector('[data-calves-rows]');if(rows.children.length>=10)return;const copy=document.querySelector('[data-calf-template]').content.cloneNode(true);copy.querySelector('[data-calf-field=record_uuid]').value=crypto.randomUUID();const selected=form.elements.finca_id.value,farm=Object.values(currentModel?.fincas||{}).find(f=>String(f.id||f.record_uuid)===selected),input=copy.querySelector('[data-calf-field=potrero_uuid]');for(const p of Object.values(currentModel?.potreros||{}).filter(p=>!p.deleted&&p.estado==='activo'&&p.finca_uuid===farm?.record_uuid))input.add(new Option(p.nombre,p.record_uuid));rows.append(copy);reindex(form);}
function updateBirth(form){const baseline=form.querySelector('[data-reproduction-baseline]');if(baseline){baseline.hidden=!['diagnostico','parto','aborto'].includes(form.elements.tipo.value);baseline.querySelector('select').disabled=baseline.hidden;}const section=form.querySelector('[data-reproduction-birth]');if(!section)return;section.hidden=form.elements.tipo.value!=='parto';const active=!section.hidden&&section.querySelector('[data-create-calves]').checked,field=section.querySelector('[data-calves]');field.disabled=!active;field.hidden=!active;if(active&&!field.querySelector('[data-calf]'))addCalf(form);}
export function calfValues(form){return [...form.querySelectorAll('[data-calf]')].filter(row=>!row.closest('fieldset').disabled).map(row=>Object.fromEntries([...row.querySelectorAll('[data-calf-field]')].map(i=>[i.dataset.calfField,i.value||null])));}
export function hydrateAnimalReproduction(main,animal,model){
    const panel=main.querySelector('[data-animal-reproduction]');if(!panel)return;
    const state=reproductiveState(Object.values(model.reproduccion||{}).filter(e=>e.animal_uuid===animal.record_uuid));
    panel.querySelector('[data-animal-reproduction-state]').textContent=animal.sexo==='hembra'?reproductionStates[state.estado]:'Los estados reproductivos de hembras no se aplican a este animal.';
    panel.querySelector('[data-animal-reproduction-due]').textContent=state.parto_estimado?'Parto estimado: '+state.parto_estimado+' (no es un diagnóstico veterinario).':'';
    for(const n of panel.querySelectorAll('[data-animal-parent]')){const parent=model.animales[animal[n.dataset.animalParent+'_uuid']];n.textContent=parent?.nombre||parent?.codigo||'Sin registrar';}
    panel.querySelector('[data-animal-reproduction-link]').href='/reproduccion?animal_id='+(animal.id||animal.record_uuid);
}
function initialize(){const payload=document.querySelector('[data-reproduction-initial]');if(!payload)return;const model=normalModel(JSON.parse(payload.textContent));payload.remove();const main=document.querySelector('main'),uuid=main?.dataset.offlineRecord;hydrateReproduction(main,model.reproduccion?.[uuid],model,{fillForm:false});}
if(typeof document!=='undefined'){
    document.addEventListener('click',e=>{if(e.target.closest('[data-reproduction-print]'))window.print();});
    document.addEventListener('change',e=>{const form=e.target.closest('[data-reproduction-form]');if(form){if(e.target.name==='tipo'){const previous=form.elements.animal_id.value,row=currentModel?.reproduccion?.[form.closest('main')?.dataset.offlineRecord],animals=Object.values(currentModel?.animales||{}).filter(a=>!a.deleted&&(a.record_uuid===row?.animal_uuid||!a.historical_reference&&(e.target.value==='destete'||a.sexo==='hembra'&&['vaca','novilla'].includes(a.tipo))));fillOptions(form.elements.animal_id,animals,previous,'Selecciona animal');}updateBirth(form);}});
    document.addEventListener('click',e=>{const form=e.target.closest('[data-reproduction-form]');if(!form)return;if(e.target.closest('[data-add-calf]'))addCalf(form);if(e.target.closest('[data-remove-calf]')){e.target.closest('[data-calf]').remove();reindex(form);}});
    window.addEventListener('bovi:security',event=>{if(event.detail?.pendingLogout||String(event.detail?.accountId)!==currentAccount){currentModel=null;currentAccount=null;}});window.addEventListener('bovi:pagehide',()=>{currentModel=null;currentAccount=null;});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize,{once:true});else initialize();
}
