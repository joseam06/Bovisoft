// Only visible thumbnails, at most two requests at once. No original-image
// prefetch and no second persistent queue: assets use the workspace adapter.
export function animalThumbnails(load){
    let seen=new WeakSet(),running=0,epoch=0,enabled=true;const urls=new Map(),jobs=[];
    const observer=new IntersectionObserver(entries=>{
        for(const entry of entries)if(entry.isIntersecting){observer.unobserve(entry.target);jobs.push({node:entry.target,epoch});}
        drain();
    },{rootMargin:'160px'});
    function release(node){const value=urls.get(node);if(value){URL.revokeObjectURL(value);urls.delete(node);}}
    async function drain(){
        while(enabled&&running<2&&jobs.length){
            const job=jobs.shift(),node=job.node;if(!node.isConnected||job.epoch!==epoch)continue;
            running++;
            (async()=>{
                try{
                    const blob=await load({record_uuid:node.dataset.animalThumb,photo_uuid:node.dataset.photoUuid},'thumb');
                    if(job.epoch!==epoch||!node.isConnected)return;
                    const img=node.querySelector('img');release(node);const url=URL.createObjectURL(blob);urls.set(node,url);img.src=url;img.hidden=false;node.querySelector('i').hidden=true;
                }catch{if(node.isConnected)node.title='Fotografía no disponible en esta copia.';}
                finally{running--;drain();}
            })();
        }
    }
    function scan(root=document){
        if(!enabled)return;
        for(const node of root.querySelectorAll('[data-animal-thumb]'))if(!seen.has(node)&&node.dataset.photoUuid&&node.dataset.animalThumb){seen.add(node);observer.observe(node);}
        for(const node of urls.keys())if(!node.isConnected)release(node);
    }
    const changes=new MutationObserver(()=>scan());const main=document.querySelector('main');if(main)changes.observe(main,{childList:true,subtree:true});scan();
    function clear(){enabled=false;epoch++;observer.disconnect();jobs.length=0;for(const node of urls.keys()){release(node);node.querySelector('img')?.removeAttribute('src');node.querySelector('img').hidden=true;node.querySelector('i').hidden=false;}changes.disconnect();}
    function resume(){enabled=true;seen=new WeakSet();if(main)changes.observe(main,{childList:true,subtree:true});scan();}
    window.addEventListener('bovi:security',clear);window.addEventListener('bovi:pagehide',clear);window.addEventListener('pagehide',clear);
    window.addEventListener('bovi:access',clear);
    return {scan,clear,resume};
}
