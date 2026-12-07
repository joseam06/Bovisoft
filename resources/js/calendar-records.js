import {addDays,localDate} from './sync/module-views.js';
import {reproductiveState,reproductionTypes} from './reproduction.js';

export function occurrenceDates(row,from,to) {
    const start=row.fecha,end=row.repeticion==='ninguna'?start:row.hasta,dates=[];
    if(!start||!end)return dates;
    let visited=0;
    for(let day=from;day<=to&&visited++<367;day=addDays(day,1)) {
        if(day<start||day>end)continue;
        const diff=Math.round((Date.parse(day)-Date.parse(start))/86400000);
        const lastDay=new Date(Date.UTC(Number(day.slice(0,4)),Number(day.slice(5,7)),0)).getUTCDate();
        if(row.repeticion==='ninguna'&&day===start||row.repeticion==='diaria'||row.repeticion==='semanal'&&diff%7===0||row.repeticion==='mensual'&&Number(day.slice(8))===Math.min(Number(start.slice(8)),lastDay))dates.push(day);
    }
    return dates;
}

export function localCalendarEvents(model,range,params=new URLSearchParams(location.search)) {
    const zones=new Map(),now=new Date();
    const events=[],today=localDate(),rows=module=>Object.values(model[module]||{}).filter(r=>!r.deleted);
    function push(module,row,date,title,category,state='pendiente',field='') {
        const farm=model.fincas?.[row.finca_uuid];if(!farm||farm.deleted||date<range.desde||date>range.hasta)return;
        const animal=model.animales?.[row.animal_uuid],paddock=model.potreros?.[row.potrero_uuid]||(module==='potreros'?row:null);
        for(const [name,parent]of [['finca',farm],['animal',animal],['potrero',paddock]]){const chosen=params.get(name+'_id');if(chosen&&String(parent?.id)!==chosen&&parent?.record_uuid!==chosen)return;}
        if(state==='pendiente'){
            const zone=module==='actividades'?row.zona_horaria:null;
            if(zone&&!zones.has(zone))zones.set(zone,{today:new Intl.DateTimeFormat('en-CA',{timeZone:zone}).format(now),time:new Intl.DateTimeFormat('en-GB',{timeZone:zone,hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).format(now)});
            const localToday=zone?zones.get(zone).today:today,time=zone?zones.get(zone).time:'';
            if(date<localToday||date===localToday&&zone&&time>(row.hora||'23:59'))state='vencida';
        }
        if(params.get('categoria')&&category!==params.get('categoria')||params.get('estado')&&state!==params.get('estado'))return;
        const id=row.id||row.record_uuid,custom=module==='actividades';
        events.push({key:module+(field?':'+field:'')+':'+row.record_uuid+':'+date,titulo:title,fecha:date,hora:custom?row.hora:null,categoria:category,estado:state,editable:custom,
            url:custom?'/calendario/'+id+'?ocurrencia='+date:['ingresos','egresos'].includes(module)?'/finanzas/'+module+'/'+id:'/'+module+'/'+id});
    }
    for(const a of rows('actividades'))for(const date of occurrenceDates(a,range.desde,range.hasta))push('actividades',a,date,a.titulo,a.categoria,a.estado==='cancelada'?'cancelada':a.excepciones?.[date]||a.estado);
    const reproductive=rows('reproduccion').sort((a,b)=>a.fecha.localeCompare(b.fecha)||(a.id??Number.MAX_SAFE_INTEGER)-(b.id??Number.MAX_SAFE_INTEGER));
    for(const row of reproductive){push('reproduccion',row,row.fecha,reproductionTypes[row.tipo],'reproduccion','completada');if(row.fecha_control)push('reproduccion',row,row.fecha_control,'Control reproductivo programado','reproduccion','pendiente','control');}
    const histories=new Map();for(const event of reproductive){if(!histories.has(event.animal_uuid))histories.set(event.animal_uuid,[]);histories.get(event.animal_uuid).push(event);}
    for(const events of histories.values()){const state=reproductiveState(events),row=events.at(-1);for(const [field,title]of [['parto_estimado','Parto estimado'],['diagnostico_estimado','Diagnóstico de gestación sugerido']])if(state[field]&&(field!=='diagnostico_estimado'||!events.some(e=>e.fecha_control===state[field])))push('reproduccion',row,state[field],title+' (estimación)','reproduccion','pendiente',field);}
    for(const row of rows('salud').filter(r=>r.estado!=='cancelado'))for(const [field,title]of [['fecha_aplicacion','Registro sanitario'],['proxima_aplicacion','Próxima aplicación'],['fin_carencia','Fin de carencia']])if(row[field])push('salud',row,row[field],title+': '+(row.nombre_producto||row.tipo),'sanidad',field==='fecha_aplicacion'||field==='fin_carencia'&&row[field]<today?'completada':'pendiente',field);
    for(const row of rows('potreros'))if(row.estado==='activo'&&row.fecha_ultima_rotacion&&row.dias_descanso)push('potreros',row,addDays(row.fecha_ultima_rotacion,row.dias_descanso),'Rotación: '+row.nombre,'rotacion','pendiente','rotacion');
    for(const row of rows('produccion'))push('produccion',row,row.fecha,'Producción: '+row.litros+' L','produccion','completada');
    for(const module of ['ingresos','egresos'])for(const row of rows(module))push(module,row,row.fecha,(module==='ingresos'?'Ingreso registrado: ':'Egreso registrado: ')+row.codigo,'finanzas','completada');
    return events.sort((a,b)=>a.fecha.localeCompare(b.fecha)||(a.hora||'').localeCompare(b.hora||'')||a.key.localeCompare(b.key));
}

export function validateActivity(row,values,model) {
    if(!values.titulo?.trim())throw new Error('Escribe el nombre de la actividad.');
    const farm=model.fincas[values.finca_uuid];if(!farm||farm.deleted||!row&&!farm.activa)throw new Error('Selecciona una finca activa de tu cuenta.');
    if(!/^\d{4}-\d{2}-\d{2}$/.test(values.fecha||'')||new Date(values.fecha+'T12:00:00Z').toISOString().slice(0,10)!==values.fecha)throw new Error('Selecciona una fecha válida.');
    if(values.repeticion!=='ninguna'&&(!values.hasta||values.hasta<values.fecha))throw new Error('Indica hasta cuándo debe repetirse la actividad.');
    for(const [field,module]of [['animal_uuid','animales'],['potrero_uuid','potreros']])if(values[field]){const parent=model[module][values[field]];if(!parent||parent.deleted||parent.finca_uuid!==values.finca_uuid&&(!row||row[field]!==values[field]||row.fecha!==values.fecha))throw new Error('La asociación no pertenece a la finca seleccionada; revisa los datos antes de reprogramar.');}
    if(values.ocurrencia_fecha&&!occurrenceDates(row,values.ocurrencia_fecha,values.ocurrencia_fecha).includes(values.ocurrencia_fecha))throw new Error('La fecha no pertenece a esta actividad.');
}

export function hydrateActivity(main,row,model) {
    if(row)for(const node of main.querySelectorAll('[data-offline-field]'))node.textContent=row[node.dataset.offlineField]??'Sin registrar';
    const selectedDate=new URLSearchParams(location.search).get('ocurrencia')||row?.fecha;
    if(row&&main.querySelector('[data-calendar-selected-date]')){main.querySelector('[data-calendar-selected-date]').textContent=selectedDate;main.querySelector('[data-calendar-selected-state]').textContent=row.estado==='cancelada'?'cancelada':row.excepciones?.[selectedDate]||row.estado;}
    for(const form of main.querySelectorAll('form[data-calendar-form]')) {
        for(const input of form.elements)if(row&&input.name in row&&!['_token','_method'].includes(input.name))input.value=row[input.name]??'';
        const version=form.querySelector('[name=base_version]');if(version&&row)version.value=row.version;
        for(const [field,module]of [['finca_id','fincas'],['animal_id','animales'],['potrero_id','potreros']]) {
            const input=form.querySelector('[name="'+field+'"]');if(!input)continue;
            const previous=row?.[field.replace('_id','_uuid')],prior=input.value;
            input.replaceChildren(new Option(field==='finca_id'?'Selecciona una finca':'Sin asociación',''));
            for(const parent of Object.values(model[module]||{}).filter(r=>!r.deleted)){
                const value=String(parent.id||parent.record_uuid);input.add(new Option(parent.nombre||parent.codigo,value,false,parent.record_uuid===previous||!previous&&value===prior));
            }
        }
        const occurrence=new URLSearchParams(location.search).get('ocurrencia'),section=form.querySelector('[data-calendar-occurrence]');
        if(section){section.hidden=!occurrence;section.querySelector('[data-calendar-occurrence-date]').textContent=occurrence||'';for(const input of section.querySelectorAll('input,select'))input.disabled=!occurrence;if(occurrence){section.querySelector('[name=ocurrencia_fecha]').value=occurrence;section.querySelector('[name=estado_ocurrencia]').value=row?.excepciones?.[occurrence]||row?.estado||'pendiente';}}
    }
    const anchor=main.querySelector('[data-calendar-occurrence-link]');
    if(anchor&&row){const url=new URL(anchor.href,location.href);url.searchParams.set('ocurrencia',new URLSearchParams(location.search).get('ocurrencia')||row.fecha);anchor.href=url.pathname+url.search;}
}
