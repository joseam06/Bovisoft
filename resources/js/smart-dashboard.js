import {dashboardFilters,dashboardInsights,dashboardWidgets,dashboardPresets} from './dashboard-insights.js';
import {format as money,cents,decimal} from './sync/money.js';
import {renderDashboardMap,clearDashboardMap} from './dashboard-map.js';
import {visualLibrary} from './visual-libraries.js';
const contexts=new Map(),drafts=new WeakSet();
const text=(tag,value,cls='')=>{const n=document.createElement(tag);n.textContent=value;n.className=cls;return n;};
const known=(summary,...modules)=>modules.every(m=>summary.availability?.[m]);
function preferenceValues(form){return {focus:form.querySelector('[name="dashboard_preferences[focus]"]').value,widgets:[...form.querySelectorAll('[name="dashboard_preferences[widgets][]"]:checked')].map(i=>i.value)};}
function applyPreferences(main,preferences){const selected=preferences?.widgets||dashboardPresets.general;for(const panel of main.querySelectorAll('[data-dashboard-widget]'))panel.hidden=!selected.includes(panel.dataset.dashboardWidget);}
function paintChart(main,name,summary){
    const figure=main.querySelector('[data-smart-chart="'+name+'"]'),canvas=figure?.querySelector('canvas');if(!canvas||figure.closest('[hidden]'))return;if(!window.Chart){figure.querySelector('[data-smart-chart-note]').textContent='Las gráficas no se pudieron cargar. Los indicadores siguen disponibles.';return;}
    const requirements={distribution:['animales'],production:['produccion'],finance:['ingresos','egresos'],inventory:['animales'],reproduction:['animales','reproduccion'],health:['salud']},note=figure.querySelector('[data-smart-chart-note]');
    if(!known(summary,...requirements[name])){note.textContent='Última información disponible. Faltan datos locales para recalcular esta gráfica.';return;}
    const labels=Object.keys(summary.buckets),values=Object.values(summary.buckets),colors=['#b91c1c','#2563eb','#7c3aed','#ca8a04','#0f766e'],dataset=(label,data,color)=>({label,data,borderColor:color,backgroundColor:color+'bb',borderWidth:2,tension:.2,borderRadius:4});
    let type='bar',chartLabels=labels,datasets=[];
    if(name==='distribution'){type='doughnut';chartLabels=['Vacas','Terneros','Toros','Novillas'];datasets=[{label:'Animales activos',data:Object.values(summary.distribution),backgroundColor:colors}];}
    if(name==='production')datasets=[dataset('Litros',values.map(v=>v.litros/100),'#b91c1c')];
    if(name==='finance')datasets=[dataset('Ingresos',values.map(v=>v.ingresos/100),'#15803d'),dataset('Egresos',values.map(v=>v.egresos/100),'#b91c1c')];
    if(name==='inventory'){type='line';datasets=[dataset('Altas de fichas disponibles',values.map(v=>v.altas),'#2563eb')];}
    if(name==='health'){type='line';datasets=[dataset('Eventos sanitarios',values.map(v=>v.salud),'#0f766e')];}
    if(name==='reproduction'){chartLabels=['Gestantes','Vacías confirmadas','Diagnósticos pendientes','Otros estados conocidos','Sin historial'];const r=summary.reproduction,unknown=r.sin_historial??0;datasets=[{label:'Hembras activas',data:[r.gestantes,r.vacias,r.diagnosticos,Math.max(0,r.elegibles-unknown-r.gestantes-r.vacias-r.diagnosticos),unknown],backgroundColor:colors}];}
    const old=window.Chart.getChart(canvas);if(old){old.data.labels=chartLabels;old.data.datasets=datasets;old.update('none');}else new window.Chart(canvas,{type,data:{labels:chartLabels,datasets},options:{responsive:true,maintainAspectRatio:false,animation:false,plugins:{legend:{display:type==='doughnut'||name==='finance',position:'bottom'}},...(type==='doughnut'?{}:{scales:{y:{beginAtZero:true}}})}});
    if(name!=='inventory')note.textContent=datasets.every(s=>s.data.every(v=>v===0))?'No hay registros para este indicador y periodo.':'';
}
function charts(main,context){
    const figures=[...main.querySelectorAll('[data-smart-chart]')];
    if(!window.Chart){if(!context.chartLoading){context.chartLoading=true;visualLibrary('chart').then(()=>{if(contexts.get(main)===context&&context.root.isConnected&&String(document.body.dataset.boviAccount)===context.accountId)charts(main,context);}).catch(()=>{context.chartLoading=false;});}return;}
    if(!context.observer&&'IntersectionObserver'in window)context.observer=new IntersectionObserver(entries=>{for(const entry of entries)if(entry.isIntersecting){entry.target.dataset.smartVisible='true';paintChart(main,entry.target.dataset.smartChart,context.summary);}},{rootMargin:'160px'});
    for(const figure of figures){if(figure.dataset.smartVisible==='true'||!context.observer)paintChart(main,figure.dataset.smartChart,context.summary);else context.observer.observe(figure);}
}
function listEvents(container,rows){container.replaceChildren();for(const row of rows.slice(0,4)){const a=text('a','');a.href=row.url;a.append(text('strong',row.titulo),text('span',row.fecha+(row.hora?' · '+row.hora:'')));container.append(a);}if(!rows.length)container.append(text('p','No hay actividades en este grupo.','smart-empty'));}
function comparison(summary){
    if(!summary.previous.has_data)return 'Sin datos suficientes del periodo anterior para calcular una variación.';
    const previous=BigInt(cents(summary.previous.ingresos))-BigInt(cents(summary.previous.egresos)),current=BigInt(cents(summary.money.neto)),delta=current-previous;
    const net='Resultado neto anterior: $ '+money(previous)+' · Diferencia: $ '+money(delta)+'.';
    const before=Number(summary.previous.produccion),after=Number(summary.counts.produccion);return net+(before>0?' Producción: '+((after-before)/before*100).toFixed(1)+' % frente al periodo anterior equivalente.':' Sin base productiva anterior para calcular un porcentaje.');
}
export function renderSmartDashboard(main,summary,preferences,{local=false,lastSync=null,pending=0,profile=null,allFarms=null,preferencesPending=false,accountId=document.body.dataset.boviAccount}={}){
    const root=main.querySelector('[data-smart-dashboard]');if(!root)return;
    let context=contexts.get(main);if(context?.root!==root){context?.observer?.disconnect();context={root};contexts.set(main,context);}context.summary=summary;context.preferences=preferences;context.accountId=String(accountId||'');
    if(allFarms)context.allFarms=allFarms;
    applyPreferences(main,preferences);const modules={animales:['animales'],fincas:['fincas'],fincas_activas:['fincas'],alertas:['salud','potreros','actividades','reproduccion'],produccion:['produccion'],potreros:['potreros'],ocupacion:['animales','potreros'],salud:['salud'],carencia:['salud'],proximas:['salud']};
    for(const n of main.querySelectorAll('[data-dashboard-stat]')){const field=n.dataset.dashboardStat;if(known(summary,...(modules[field]||[])))n.textContent=field==='produccion'?money(summary.counts[field]):String(summary.counts[field]);else n.title='Último valor disponible; la copia local no está completa.';}
    if(known(summary,'ingresos','egresos')){for(const n of main.querySelectorAll('[data-smart-money]'))n.textContent='$ '+money(summary.money[n.dataset.smartMoney]);main.querySelector('[data-smart-comparison]').textContent=comparison(summary);}
    if(known(summary,'salud','animales'))for(const n of main.querySelectorAll('[data-smart-sanitary]'))n.textContent=summary.sanitary[n.dataset.smartSanitary];
    if(known(summary,'reproduccion','animales'))for(const n of main.querySelectorAll('[data-smart-reproduction]')){const value=summary.reproduction[n.dataset.smartReproduction];n.textContent=value===null?'Sin datos':String(value)+(n.dataset.smartReproduction==='tasa'?' %':'');}
    if(known(summary,'actividades','salud','potreros','reproduccion'))for(const [group,events]of Object.entries(summary.agenda)){main.querySelector('[data-smart-agenda-count="'+group+'"]').textContent=summary.agenda_counts?.[group]??events.length;listEvents(main.querySelector('[data-smart-agenda="'+group+'"]'),events);}
    const alerts=main.querySelector('[data-smart-alerts]');if(known(summary,'salud','potreros','actividades','reproduccion')){alerts.replaceChildren();for(const row of summary.alerts){const a=text('a','','smart-alert');a.href=row.url||'/salud/'+row.salud_id;a.append(text('strong',row.titulo),text('span',row.descripcion));alerts.append(a);}if(!summary.alerts.length)alerts.append(text('p','No hay alertas en las reglas y fechas consultadas.','smart-empty'));}
    const table=main.querySelector('[data-smart-farm-comparison]');if(known(summary,'fincas','produccion','ingresos','egresos')){table.replaceChildren();for(const row of summary.farm_comparison){const tr=document.createElement('tr');tr.append(text('td',row.nombre));for(const field of ['litros','ingresos','egresos','neto'])tr.append(text('td',(field==='litros'?'':'$ ')+money(row[field])));table.append(tr);}}
    const filters=main.querySelector('[data-dashboard-filters]'),f=summary.filters;
    if(filters&&!drafts.has(filters)){const select=filters.elements.finca_id;select.replaceChildren(new Option('Todas mis fincas',''));for(const farm of context.allFarms||summary.map_farms)select.add(new Option(farm.nombre,String(farm.id||farm.record_uuid),false,farm.record_uuid===f.finca_uuid));for(const field of ['periodo','desde','hasta'])filters.elements[field].value=f[field];}
    const form=main.querySelector('[data-dashboard-preferences]');if(form&&!drafts.has(form)){form.querySelector('[name="dashboard_preferences[focus]"]').value=preferences?.focus||'general';for(const input of form.querySelectorAll('[type=checkbox]'))input.checked=(preferences?.widgets||dashboardPresets.general).includes(input.value);if(profile)form.elements.base_version.value=profile.version;form.querySelector('[data-dashboard-pref-status]').textContent=preferencesPending?'Guardado en este dispositivo. Pendiente de sincronizar.':local?'Preferencias sincronizadas de tu cuenta.':'Preferencias actuales de tu cuenta.';}
    const complete=['fincas','animales','potreros','produccion','salud','ingresos','egresos','actividades','reproduccion'].every(m=>summary.availability?.[m]);
    main.querySelector('[data-smart-source]').textContent=(local?'Datos de este dispositivo'+(pending?' · '+pending+' cambios pendientes':'')+(lastSync?' · Última sincronización: '+new Date(lastSync).toLocaleString('es-CO'):''):'Datos del servidor')+' · '+f.desde+' a '+f.hasta+(complete?'':'. Información parcial: se conservan los últimos valores disponibles.');
    charts(main,context);if(known(summary,'fincas')&&preferences?.widgets?.includes('mapa')!==false)renderDashboardMap(main,summary.map_farms,{accountId:String(accountId),local});
}
export function updateSmartDashboard(main,model,data,accountId){
    if(!main.querySelector('[data-smart-dashboard]'))return false;
    const f=dashboardFilters(new URLSearchParams(location.search),undefined,model),summary=dashboardInsights(model,f,data.references.alert_rules,data.references.complete_modules||[]),profile=Object.values(model.perfil||{}).find(r=>!r.deleted),preferences=profile?.dashboard_preferences||{focus:'general',widgets:dashboardPresets.general};
    renderSmartDashboard(main,summary,preferences,{local:true,lastSync:data.lastSync,pending:data.queue?.length||0,allFarms:Object.values(model.fincas).filter(f=>!f.deleted),preferencesPending:data.queue?.some(op=>op.module==='perfil'&&op.data.dashboard_preferences),profile,accountId});return true;
}
function initialize(){const script=document.querySelector('[data-smart-dashboard-initial]');if(!script)return;const value=JSON.parse(script.textContent);script.remove();renderSmartDashboard(document.querySelector('main'),value.summary,value.preferences,{profile:value.profile,allFarms:value.fincas});}
if(typeof document!=='undefined'){
    document.addEventListener('input',e=>{if(e.target.form?.matches('[data-dashboard-filters],[data-dashboard-preferences]'))drafts.add(e.target.form);});
    document.addEventListener('change',e=>{const form=e.target.form;if(!form?.matches('[data-dashboard-filters],[data-dashboard-preferences]'))return;drafts.add(form);if(form.matches('[data-dashboard-filters]')&&['desde','hasta'].includes(e.target.name))form.elements.periodo.value='custom';if(e.target.name==='dashboard_preferences[focus]'){const selected=dashboardPresets[e.target.value]||dashboardPresets.general;for(const input of form.querySelectorAll('[type=checkbox]'))input.checked=selected.includes(input.value);}});
    document.addEventListener('submit',e=>{const form=e.target;if(form.matches('[data-dashboard-filters]')){try{dashboardFilters(new URLSearchParams(new FormData(form)));}catch(f){e.preventDefault();e.stopImmediatePropagation();document.querySelector('[data-smart-source]').textContent=f.message;}return;}if(!form.matches('[data-dashboard-preferences]'))return;const value=preferenceValues(form);if(!value.widgets.length){e.preventDefault();e.stopImmediatePropagation();form.querySelector('[data-dashboard-pref-status]').textContent='Selecciona al menos un indicador o sección.';return;}
        const request=new CustomEvent('bovi:dashboard-preferences',{cancelable:true,detail:{form,preferences:value,version:Number(form.elements.base_version.value),resolve(){drafts.delete(form);form.querySelector('[data-dashboard-pref-status]').textContent='Guardado en este dispositivo. Pendiente de sincronizar hasta recibir confirmación.';},reject(message){form.querySelector('[data-dashboard-pref-status]').textContent=message;}}});window.dispatchEvent(request);if(request.defaultPrevented){e.preventDefault();e.stopImmediatePropagation();}
    },true);
    window.addEventListener('bovi:security',e=>{if(e.detail?.pendingLogout||String(e.detail?.accountId)!==String(document.body.dataset.boviAccount)){for(const [main,ctx]of contexts){ctx.observer?.disconnect();clearDashboardMap(main);}contexts.clear();}});
    window.addEventListener('bovi:pagehide',()=>{for(const ctx of contexts.values())ctx.observer?.disconnect();contexts.clear();});
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initialize,{once:true});else initialize();
}
