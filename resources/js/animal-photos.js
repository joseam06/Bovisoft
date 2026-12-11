// The normal animal detail is the only photo surface. Its operations are
// delegated to the workspace; a veterinarian's offline client remains gated.
import {operationContext} from './sync/operation-context';
export function animalPhotoUI(adapter){
    const states=new WeakMap(),urls=new Set();let revision=0,activeRoot;
    const panel=()=>document.querySelector('[data-animal-photo]');
    const url=blob=>{const value=URL.createObjectURL(blob);urls.add(value);return value;};
    const release=value=>{if(value){URL.revokeObjectURL(value);urls.delete(value);}};
    function state(root){if(!states.has(root))states.set(root,{row:JSON.parse(root.dataset.animalPhoto||'{}')});return states.get(root);}
    const message=(root,text)=>{root.querySelector('[data-photo-feedback]').textContent=text;};
    const show=(root,blob)=>{
        const img=root.querySelector('[data-photo-preview]');release(img.src);img.src=url(blob);img.hidden=false;root.querySelector('[data-photo-empty]').hidden=true;
    };
    async function refresh(row){
        const root=panel();if(!root)return;
        if(activeRoot!==root){for(const value of urls)URL.revokeObjectURL(value);urls.clear();activeRoot=root;}
        const saved=state(root);if(saved.file||saved.busy)return;
        if(row)saved.row=structuredClone(row);
        const token=++revision,current=saved.row;root.dataset.animalPhoto=JSON.stringify(current);
        root.querySelector('[data-photo-remove]').hidden=!current.photo_uuid;
        root.querySelector('[data-photo-full]').hidden=!current.photo_uuid;
        if(!current.photo_uuid){const img=root.querySelector('[data-photo-preview]');release(img.src);img.removeAttribute('src');img.hidden=true;root.querySelector('[data-photo-empty]').hidden=false;root.querySelector('[data-photo-empty]').textContent='Sin fotografía registrada.';return;}
        try{
            const blob=await adapter.load(current,'thumb');
            if(token!==revision||!root.isConnected||saved.file)return;
            show(root,blob);message(root,'Fotografía de esta ficha.');
        }catch(failure){
            if(token!==revision||!root.isConnected)return;
            root.querySelector('[data-photo-preview]').hidden=true;root.querySelector('[data-photo-empty]').hidden=false;
            root.querySelector('[data-photo-empty]').textContent='La fotografía no está disponible en esta copia.';
            message(root,failure.message);
        }
    }
    document.addEventListener('change',event=>{
        if(!event.target.matches('[data-photo-input]'))return;
        const root=event.target.closest('[data-animal-photo]'),saved=state(root),file=event.target.files?.[0];if(!file||saved.busy)return;
        if(file.size>5*1024*1024||!/^image\/(jpeg|png|webp|gif)$/.test(file.type)){message(root,'Selecciona JPEG, PNG, WebP o GIF de hasta 5 MB.');event.target.value='';return;}
        saved.file=file;saved.photo=crypto.randomUUID();saved.upload=crypto.randomUUID();saved.link=crypto.randomUUID();saved.context=null;show(root,file);
        const submit=root.querySelector('[data-photo-save]');if(submit)submit.disabled=false;root.querySelector('[data-photo-full]').hidden=true;saved.remove=false;
        message(root,root.hasAttribute('data-photo-embedded')?'Imagen seleccionada. Se guardará al confirmar el animal.':'Imagen seleccionada. Confirma para guardarla.');
    });
    async function save(root,remove=false){
        const saved=state(root);if(saved.busy||!remove&&!saved.file)return;
        saved.busy=true;const controls=[...root.querySelectorAll('button,input')];controls.forEach(n=>n.disabled=true);
        message(root,navigator.onLine?'Guardando…':'Guardando en este dispositivo…');let feedback;
        try{
            saved.link ||= crypto.randomUUID();
            saved.context ||= operationContext(navigator.onLine);
            const outcome=await adapter.save(saved.row,remove?null:saved.file,{photo_uuid:saved.photo,operation_uuid:saved.upload,link_operation:saved.link,client_context:saved.context,protected_draft_id:root.querySelector('[data-animal-photo-form]')?.dataset.protectedDraft});
            saved.file=null;root.querySelectorAll('[data-photo-input]').forEach(n=>n.value='');
            if(outcome?.row)saved.row=outcome.row;saved.link=null;saved.context=null;
            feedback=outcome?.message||'Guardado en este dispositivo. Pendiente de sincronizar.';
        }catch(failure){feedback=failure.message;}
        finally{saved.busy=false;controls.forEach(n=>n.disabled=false);root.querySelector('[data-photo-save]').disabled=!saved.file;await refresh(saved.row);if(feedback)message(root,feedback);}
    }
    document.addEventListener('submit',event=>{
        if(!event.target.matches('[data-animal-photo-form]'))return;
        event.preventDefault();event.stopImmediatePropagation();save(event.target.closest('[data-animal-photo]'));
    },true);
    document.addEventListener('click',async event=>{
        const button=event.target.closest('[data-photo-remove],[data-photo-full],[data-photo-close]');if(!button)return;
        event.preventDefault();const root=button.closest('[data-animal-photo]');
        if(button.hasAttribute('data-photo-remove')){
            if(root.hasAttribute('data-photo-embedded')){
                const saved=state(root);saved.file=null;saved.remove=true;const img=root.querySelector('[data-photo-preview]');release(img.src);img.hidden=true;
                root.querySelector('[data-photo-empty]').hidden=false;root.querySelector('[data-photo-empty]').textContent='Se quitará al guardar el animal. Las versiones anteriores se conservan.';message(root,'Confirma el formulario del animal para quitar la fotografía.');
                root.querySelector('[data-photo-input]').dispatchEvent(new Event('input',{bubbles:true}));return;
            }
            return save(root,true);
        }
        const dialog=root.querySelector('[data-photo-dialog]');
        if(button.hasAttribute('data-photo-close')){release(root.querySelector('[data-photo-large]').src);dialog.close();return;}
        button.disabled=true;
        try{const token=revision,blob=await adapter.load(state(root).row,'main');if(token!==revision||!root.isConnected)return;const img=root.querySelector('[data-photo-large]');release(img.src);img.src=url(blob);dialog.showModal();}
        catch(failure){message(root,failure.message);}finally{button.disabled=false;}
    },true);
    const clear=()=>{revision++;for(const value of urls)URL.revokeObjectURL(value);urls.clear();document.querySelectorAll('[data-animal-photo] img').forEach(n=>{n.removeAttribute('src');n.hidden=true;});document.querySelectorAll('[data-photo-dialog][open]').forEach(n=>n.close());};
    window.addEventListener('bovi:security',clear);window.addEventListener('bovi:pagehide',clear);window.addEventListener('pagehide',clear);
    window.addEventListener('bovi:access',clear);
    function selection(form){const root=form.closest('[data-animal-photo]')||form.querySelector('[data-photo-embedded]');if(!root)return null;const saved=state(root);return saved.file||saved.remove?{file:saved.file,remove:saved.remove,keys:{photo_uuid:saved.photo,operation_uuid:saved.upload}}:null;}
    function restoreSelection(form,photo){const root=form.closest('[data-animal-photo]')||form.querySelector('[data-photo-embedded]');if(!root||!photo)return;const saved=state(root);saved.file=photo.file;saved.remove=photo.remove;saved.photo=photo.keys?.photo_uuid;saved.upload=photo.keys?.operation_uuid;saved.link=null;if(photo.file)show(root,photo.file);const submit=root.querySelector('[data-photo-save]');if(submit)submit.disabled=!photo.file;message(root,'Borrador recuperado. Revisa y confirma para guardar.');}
    refresh();return {refresh,clear,selection,restoreSelection};
}
