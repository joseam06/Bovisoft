import {searchModules,documentFor,localDocuments,findDocuments,shortcuts} from './search-records';

export function globalSearch({local,online,navigate,validate}){
    const root=document.getElementById('global-search');if(!root)return;
    const input=root.querySelector('input'),panel=root.querySelector('[data-search-panel]'),list=root.querySelector('[data-search-list]'),status=root.querySelector('[data-search-status]');
    const moduleSelect=root.querySelector('[data-search-module]'),farmSelect=root.querySelector('[data-search-farm]'),more=root.querySelector('[data-search-more]'),prev=root.querySelector('[data-search-prev]'),next=root.querySelector('[data-search-next]');
    for(const [value,label] of Object.entries(searchModules)){const o=new Option(label,value);moduleSelect.add(o);}
    let timer,controller,run=0,selected=-1,rows=[],page=1,last=1,expanded=false,shown=false,returningFocus=false;
    const text=(tag,value,cls='')=>{const el=document.createElement(tag);el.textContent=value;el.className=cls;return el;};
    function close(clear=false){run++;controller?.abort();clearTimeout(timer);shown=false;panel.hidden=true;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');selected=-1;if(clear){input.value='';list.replaceChildren();rows=[];moduleSelect.value='';farmSelect.replaceChildren(new Option('Todas las fincas',''));}}
    function reveal(){shown=true;panel.hidden=false;input.setAttribute('aria-expanded','true');}
    function render(items,total,mode){
        rows=items;selected=-1;input.removeAttribute('aria-activedescendant');list.replaceChildren();
        for(const [i,row] of rows.entries()){
            const node=document.createElement('button');node.type='button';node.id=`global-search-result-${i}`;node.setAttribute('role','option');node.setAttribute('aria-selected','false');node.className='global-search-result';
            node.append(text('span',searchModules[row.module]||'Pantalla','global-search-kind'),text('strong',row.title),text('span',row.detail,'global-search-detail'));
            node.addEventListener('click',()=>choose(row));list.append(node);
        }
        status.textContent=mode+' · '+(total?`${total} resultado${total===1?'':'s'}`:'Sin coincidencias. Prueba otro nombre o código.');
        root.querySelector('[data-search-filters]').hidden=!expanded;more.hidden=expanded||!total;prev.hidden=next.hidden=!expanded;prev.disabled=page<=1;next.disabled=page>=last;
        reveal();
    }
    async function choose(row){
        try{await validate();close();await navigate(row);}catch{close(true);}
    }
    async function search(){
        const q=input.value.trim();if(!q){close();return;}
        controller?.abort();controller=new AbortController();const signal=controller.signal,id=++run;
        status.textContent='Buscando…';reveal();
        more.hidden=true;prev.disabled=next.disabled=true;
        // Remove selectable results from the previous query while awaiting data.
        list.replaceChildren();rows=[];selected=-1;input.removeAttribute('aria-activedescendant');
        let state;
        function renderLocal(mode){
            const docs=localDocuments(state.model,state.queue);
            const matches=findDocuments([...docs,...(!moduleSelect.value&&!farmSelect.value?shortcuts:[])],q,{module:moduleSelect.value,farm:farmSelect.value});
            last=Math.max(1,Math.ceil(matches.length/20));page=Math.min(page,last);
            render(matches.slice(expanded?(page-1)*20:0,expanded?page*20:8),matches.length,mode);farms(state.model.fincas);
        }
        try{
            state=await local();if(id!==run)return;
            if(!online()||state?.queue.length){
                if(!state){render([],0,'Aún no hay datos de esta cuenta disponibles sin conexión');return;}
                renderLocal(online()?'Datos del dispositivo, incluidos cambios pendientes':'Datos disponibles en este dispositivo');return;
            }
            const params=new URLSearchParams({q,page:expanded?page:1});if(moduleSelect.value)params.set('module',moduleSelect.value);if(farmSelect.value)params.set('farm',farmSelect.value);
            const response=await fetch('/api/buscar?'+params,{cache:'no-store',credentials:'same-origin',signal,headers:{Accept:'application/json'}});
            if(!response.ok)throw Object.assign(new Error('No se pudo buscar.'),{status:response.status});
            const result=await response.json();await validate(result.account_id);if(id!==run)return;
            const model={fincas:{},animales:{}};
            for(const module of ['fincas','animales'])for(const r of result.references[module])model[module][r.client_uuid]=r;
            let docs=result.records.map(r=>documentFor(r.module,r,model)).filter(Boolean);
            const commands=!moduleSelect.value&&!farmSelect.value?findDocuments(shortcuts,q):[];
            docs=[...docs,...(page===1?commands:[])];last=result.last_page;
            render(expanded?docs:docs.slice(0,8),result.total,'Resultados de tu cuenta');
            if(commands.length){status.textContent=`Resultados de tu cuenta · ${result.total} registros · ${commands.length} accesos a pantallas`;more.hidden=expanded||!docs.length;}
            farms(state?.model.fincas||model.fincas);
        }catch(e){
            if(e.name==='AbortError'||id!==run)return;
            if([401,403,419].includes(e.status)){close(true);return;}
            if(e instanceof TypeError&&state){try{await validate();if(id===run)renderLocal('Sin acceso al servidor; datos disponibles en este dispositivo');return;}catch{close(true);return;}}
            status.textContent='No se pudo completar la búsqueda. Tus datos y pendientes se conservan. Vuelve a intentarlo.';list.replaceChildren();rows=[];
        }
    }
    function farms(model){const value=farmSelect.value;farmSelect.replaceChildren(new Option('Todas las fincas',''));for(const r of Object.values(model||{}).filter(r=>!r.deleted))farmSelect.add(new Option(r.nombre,r.record_uuid||r.client_uuid));farmSelect.value=value;}
    input.addEventListener('input',()=>{page=1;expanded=false;clearTimeout(timer);run++;controller?.abort();list.replaceChildren();rows=[];selected=-1;timer=setTimeout(search,250);});
    input.addEventListener('focus',()=>{if(!returningFocus&&input.value.trim())search();});
    input.addEventListener('keydown',e=>{
        if(e.key==='Escape'){e.preventDefault();close();return;}
        if(['ArrowDown','ArrowUp'].includes(e.key)&&shown&&rows.length){e.preventDefault();selected=selected<0?(e.key==='ArrowDown'?0:rows.length-1):(selected+(e.key==='ArrowDown'?1:-1)+rows.length)%rows.length;for(const [i,node] of [...list.children].entries())node.setAttribute('aria-selected',String(i===selected));input.setAttribute('aria-activedescendant',list.children[selected].id);list.children[selected].scrollIntoView({block:'nearest'});}
        if(e.key==='Enter'){e.preventDefault();if(shown&&selected>=0&&rows[selected])choose(rows[selected]);else{expanded=true;page=1;search();}}
    });
    more.addEventListener('click',()=>{expanded=true;page=1;search();});prev.addEventListener('click',()=>{page--;search();});next.addEventListener('click',()=>{page++;search();});
    for(const select of [moduleSelect,farmSelect])select.addEventListener('change',()=>{page=1;search();});
    document.addEventListener('pointerdown',e=>{if(!root.contains(e.target))close();});
    document.addEventListener('keydown',e=>{if(e.key==='Escape'&&shown){close();returningFocus=true;input.focus();returningFocus=false;}});
    window.addEventListener('bovi:security',()=>close(true));window.addEventListener('pagehide',()=>close(true));
    window.addEventListener('bovi:search-refresh',()=>{if(shown){clearTimeout(timer);timer=setTimeout(search,250);}});
    return {clear:()=>close(true)};
}
