// One presentation/search contract for authorized server and projected local records.
export const searchModules={fincas:'Fincas',animales:'Animales',potreros:'Potreros',produccion:'Producción',salud:'Salud',ingresos:'Ingresos',egresos:'Egresos',actividades:'Calendario',reproduccion:'Reproducción'};
export const fold=value=>String(value??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('es').trim().replace(/\s+/g,' ');
const fields={reproduccion:['codigo','tipo','fecha','resultado','observaciones'],actividades:['codigo','titulo','categoria','observaciones','fecha'],fincas:['nombre','codigo','municipio','departamento','direccion'],animales:['nombre','codigo','numero','raza','tipo'],potreros:['nombre','codigo','tipo_pasto','estado'],produccion:['codigo','sesion','calidad','fecha'],salud:['codigo','tipo','nombre_producto','diagnostico','enfermedad_prevenida','fecha_aplicacion'],ingresos:['codigo','tipo','descripcion','comprador_nombre','fecha'],egresos:['codigo','categoria','descripcion','fecha']};
export function documentFor(module,row,model,queue=[],pendingKeys=null){
    if(!fields[module]||row.deleted)return null;
    const farm=module==='fincas'?row:model.fincas?.[row.finca_uuid],animal=model.animales?.[row.animal_uuid];
    if(module!=='fincas'&&(!farm||farm.deleted))return null;
    const pending=pendingKeys?pendingKeys.has(module+':'+row.record_uuid):queue.some(op=>op.module===module&&op.record_uuid===row.record_uuid);
    const primary=row.titulo||row.nombre||row.nombre_producto||row.descripcion||animal?.nombre||row.codigo||searchModules[module];
    const title=String(primary).slice(0,120),detail=[row.codigo,animal?.nombre, module!=='fincas'&&farm?.nombre,row.estado,row.fecha||row.fecha_aplicacion,
        row.litros!=null?`${row.litros} L`:null,row.monto!=null?`$ ${row.monto}`:null,pending?'Pendiente de sincronizar':null].filter(Boolean).join(' · ');
    const id=row.id||row.record_uuid;
    return {key:`${module}:${row.record_uuid}`,module,uuid:row.record_uuid,title,detail,farm:module==='fincas'?row.record_uuid:row.finca_uuid,pending,
        path:module==='actividades'?`/calendario/${id}`:['ingresos','egresos'].includes(module)?`/finanzas/${module}/${id}`:`/${module}/${id}`,
        exact:[fold(row.codigo),fold(row.numero),fold(row.nombre)].filter(Boolean),
        text:fold([...fields[module].map(f=>row[f]),farm?.nombre,farm?.codigo,animal?.nombre,animal?.codigo].filter(Boolean).join(' '))};
}
export function localDocuments(model,queue=[]){
    const pending=new Set(queue.map(op=>op.module+':'+op.record_uuid));
    return Object.keys(searchModules).flatMap(module=>Object.values(model[module]||{}).map(row=>documentFor(module,row,model,queue,pending)).filter(Boolean));
}
export function findDocuments(documents,q,{module='',farm=''}={}){
    const term=fold(q),tokens=term.split(' ').filter(Boolean).slice(0,5);
    if(!tokens.length)return [];
    return documents.filter(d=>(!module||d.module===module)&&(!farm||d.farm===farm)&&tokens.every(t=>d.text.includes(t)))
        .sort((a,b)=>Number(b.exact.includes(term))-Number(a.exact.includes(term))||a.module.localeCompare(b.module)||a.title.localeCompare(b.title,'es')||a.key.localeCompare(b.key));
}
export const shortcuts=[
    ['Fincas','Listado de fincas','/fincas'],['Animales','Inventario de ganado','/animales'],['Potreros','Listado ocupacion disponibilidad','/potreros'],
    ['Producción','Leche historial productivo','/produccion'],['Salud','Historial sanitario vacunas tratamientos','/salud'],['Finanzas','Ingresos egresos balances','/finanzas'],
    ['Nueva finca','Registrar crear finca','/fincas/create'],['Registrar animal','Nuevo crear animal','/animales/create'],['Nuevo potrero','Registrar crear potrero','/potreros/create'],
    ['Alertas','Recordatorios vacunas seguimiento rotaciones','/alertas'],['Reportes','Informe inventario productivo sanitario financiero','/reportes'],['Mi perfil','Cuenta nombre configuracion','/perfil'],
    ['Reproducción','Gestación partos crías celo monta inseminación','/reproduccion'],['Registrar evento reproductivo','Nuevo parto diagnóstico gestación','/reproduccion/create'],
    ['Calendario','Agenda actividades planificacion recordatorios','/calendario'],['Crear actividad','Nueva tarea planificar calendario','/calendario/create'],
].map(([title,text,path])=>({title,text:fold(title+' '+text),path,key:path,module:'pantallas',exact:[fold(title)],detail:'Abrir pantalla',uuid:null}));
